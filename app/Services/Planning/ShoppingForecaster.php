<?php

namespace App\Services\Planning;

use App\Models\MealPlanEntry;
use App\Models\PantryItem;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use WeakMap;

/**
 * Works out what has to be bought for planned meals, given the pantry.
 */
class ShoppingForecaster
{
    /**
     * Relations a recipe needs to have loaded to be forecast.
     */
    public const array RECIPE_RELATIONS = [
        'ingredients.unit',
        'ingredients.product.conversions.unit',
        'ingredients.product.offers.store',
    ];

    /**
     * Converted ingredient lines per recipe, kept while the recipe is in use.
     *
     * @var WeakMap<Recipe, list<array{ingredient: RecipeIngredient, product: ?Product, amount: ?ConvertedAmount, text: ?string, quantity: ?float, unitId: ?int}>>
     */
    private WeakMap $recipeLines;

    public function __construct(
        private readonly IngredientConverter $converter,
        private readonly ProductLedger $ledger,
        private readonly GenericNeeds $generics,
    ) {
        $this->recipeLines = new WeakMap;
    }

    /**
     * Forecast the meals planned between two days that are not cooked yet
     * against the pantry. What was bought is in the pantry, and what was
     * cooked has left it.
     */
    public function forecastPeriod(CarbonImmutable $from, CarbonImmutable $to): ShoppingForecast
    {
        $meals = PlannedMeal::fromEntries(MealPlanEntry::query()
            ->with(array_map(fn (string $relation) => "recipe.{$relation}", self::RECIPE_RELATIONS))
            ->whereBetween('date', [$from, $to])
            ->whereNull('cooked_at')
            ->get());

        return $this->forecast($meals, PantryItem::all());
    }

    /**
     * Amounts a meal uses of the products that are counted in the pantry,
     * each product once. Staples, what is made at home for the meal and
     * lines without an amount in the base unit are left out.
     *
     * The household can say what it really used of a line: another
     * quantity in the unit of the line, which is not scaled any more and
     * may be nothing, or everything that is at home, told as an endless
     * amount.
     *
     * @param  array<int, float|true>  $used  Quantities really used, or `true` for all there is, keyed by ingredient id.
     * @return list<array{0: Product, 1: float}>
     */
    public function amountsOf(PlannedMeal $meal, array $used = []): array
    {
        $scale = $meal->recipe->servings ? $meal->servings / $meal->recipe->servings : 1;
        $amounts = [];

        foreach ($this->linesOf($meal->recipe) as ['product' => $product, 'amount' => $amount, 'ingredient' => $ingredient]) {
            if ($product === null || $product->isStaple() || array_intersect([$product->id, $product->buy_as_id], $meal->homemade) !== []) {
                continue;
            }

            $stated = $used[$ingredient->id] ?? null;
            $taken = match (true) {
                $stated === true => INF,
                $stated !== null => $this->converter->convert($ingredient->replicate()->fill(['quantity' => $stated]))?->amount,
                default => $amount === null ? null : $amount->amount * $scale,
            };

            if ($taken !== null) {
                $amounts[$product->id] = [$product, ($amounts[$product->id][1] ?? 0) + $taken];
            }
        }

        return array_values($amounts);
    }

    /**
     * @param  list<PlannedMeal>  $meals
     * @param  Collection<int, PantryItem>  $pantry
     */
    public function forecast(array $meals, Collection $pantry): ShoppingForecast
    {
        usort($meals, fn (PlannedMeal $a, PlannedMeal $b) => $a->date <=> $b->date);

        $needs = [];
        $unresolved = [];
        $staples = [];
        $stapleUses = [];

        foreach ($meals as $meal) {
            $scale = $meal->recipe->servings ? $meal->servings / $meal->recipe->servings : 1;

            foreach ($this->linesOf($meal->recipe) as $line) {
                ['product' => $product, 'amount' => $amount] = $line;

                if ($product !== null && array_intersect([$product->id, $product->buy_as_id], $meal->homemade) !== []) {
                    continue;
                }

                if ($product === null) {
                    $unresolved[$line['text']] = true;
                } elseif ($product->isStaple()) {
                    $staples[$product->id] = $product;
                    $stapleUses[$product->id][$meal->date->toDateString().'-'.$meal->recipe->id] = new Demand($meal->date, $meal->recipe, 0);
                } else {
                    $need = $needs[$product->id] ??= new ProductNeed($product);

                    if ($amount === null && $line['quantity'] === null) {
                        $need->unquantified = true;
                    } elseif ($amount === null) {
                        $unitKey = $line['unitId'] ?? 0;
                        $need->unconverted[$unitKey] = ($need->unconverted[$unitKey] ?? 0) + $line['quantity'] * $scale;
                    } else {
                        $need->demands[] = new Demand($meal->date, $meal->recipe, $amount->amount * $scale);
                        $need->approximate = $need->approximate || $amount->approximate;
                    }
                }
            }
        }

        $lots = $pantry->groupBy('product_id');

        return new ShoppingForecast(
            array_values(array_map(fn (ProductNeed $need) => $this->ledger->forecast(
                $need->product,
                $need->demands,
                $this->lotsOf($lots, [$need->product->id, ...$need->pooled]),
                $need->approximate,
                $need->unquantified,
                $this->unconvertedAmounts($need->unconverted),
                $need->pooled,
            ), $this->generics->pool($needs))),
            array_keys($unresolved),
            array_values(array_map(fn (Product $product) => new StapleNeed($product, array_values($stapleUses[$product->id])), $staples)),
        );
    }

    /**
     * Ingredient lines of a recipe that name a product or carry a text.
     *
     * @return list<array{ingredient: RecipeIngredient, product: ?Product, amount: ?ConvertedAmount, text: ?string, quantity: ?float, unitId: ?int}>
     */
    private function linesOf(Recipe $recipe): array
    {
        if (isset($this->recipeLines[$recipe])) {
            return $this->recipeLines[$recipe];
        }

        $lines = [];

        foreach ($recipe->ingredients as $ingredient) {
            $text = $ingredient->raw_text ?? $ingredient->note;

            if ($ingredient->product !== null || filled($text)) {
                $lines[] = [
                    'ingredient' => $ingredient,
                    'product' => $ingredient->product,
                    'amount' => $this->converter->convert($ingredient),
                    'text' => $text,
                    'quantity' => $ingredient->quantity,
                    'unitId' => $ingredient->unit_id,
                ];
            }
        }

        return $this->recipeLines[$recipe] = $lines;
    }

    /**
     * @param  array<int, float>  $quantities  Quantities keyed by unit id, with 0 standing for pieces.
     * @return list<UnconvertedAmount>
     */
    private function unconvertedAmounts(array $quantities): array
    {
        return array_map(
            fn (int $unitId, float $quantity) => new UnconvertedAmount($unitId ?: null, $quantity),
            array_keys($quantities),
            $quantities,
        );
    }

    /**
     * Stock on hand of the products, each lot naming the one it belongs to.
     *
     * @param  Collection<int|string, Collection<int, PantryItem>>  $lots  Pantry items grouped by product id.
     * @param  list<int>  $productIds
     * @return list<StockLot>
     */
    private function lotsOf(Collection $lots, array $productIds): array
    {
        return collect($productIds)
            ->flatMap(fn (int $id) => $lots->get($id, collect()))
            ->map(fn (PantryItem $item) => new StockLot($item->amount, $item->opened_on, $item->expires_on, $item->product_id))
            ->values()
            ->all();
    }
}
