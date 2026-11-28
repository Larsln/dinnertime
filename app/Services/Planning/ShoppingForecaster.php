<?php

namespace App\Services\Planning;

use App\Models\MealPlanEntry;
use App\Models\PantryItem;
use App\Models\Product;
use App\Models\Recipe;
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
     * @var WeakMap<Recipe, list<array{product: ?Product, amount: ?ConvertedAmount, text: ?string, quantity: ?float, unitId: ?int}>>
     */
    private WeakMap $recipeLines;

    public function __construct(
        private readonly IngredientConverter $converter,
        private readonly ProductLedger $ledger,
    ) {
        $this->recipeLines = new WeakMap;
    }

    /**
     * Forecast the meals planned between two days against the current pantry
     * and what has been bought for them already.
     *
     * @param  array<int, float>  $bought  Amounts in the base unit keyed by product id.
     */
    public function forecastPeriod(CarbonImmutable $from, CarbonImmutable $to, array $bought = []): ShoppingForecast
    {
        $meals = PlannedMeal::fromEntries(MealPlanEntry::query()
            ->with(array_map(fn (string $relation) => "recipe.{$relation}", self::RECIPE_RELATIONS))
            ->whereBetween('date', [$from, $to])
            ->get());

        $purchases = collect($bought)->map(fn (float $amount, int $productId) => new PantryItem(['product_id' => $productId, 'amount' => $amount]));

        return $this->forecast($meals, PantryItem::all()->concat($purchases->values()));
    }

    /**
     * @param  list<PlannedMeal>  $meals
     * @param  Collection<int, PantryItem>  $pantry
     */
    public function forecast(array $meals, Collection $pantry): ShoppingForecast
    {
        usort($meals, fn (PlannedMeal $a, PlannedMeal $b) => $a->date <=> $b->date);

        $products = [];
        $demands = [];
        $approximate = [];
        $unquantified = [];
        $unconverted = [];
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
                    $products[$product->id] = $product;

                    if ($amount === null && $line['quantity'] === null) {
                        $unquantified[$product->id] = true;
                    } elseif ($amount === null) {
                        $unitKey = $line['unitId'] ?? 0;
                        $unconverted[$product->id][$unitKey] = ($unconverted[$product->id][$unitKey] ?? 0) + $line['quantity'] * $scale;
                    } else {
                        $demands[$product->id][] = new Demand($meal->date, $meal->recipe, $amount->amount * $scale);
                        $approximate[$product->id] = ($approximate[$product->id] ?? false) || $amount->approximate;
                    }
                }
            }
        }

        $lots = $pantry->groupBy('product_id');

        return new ShoppingForecast(
            array_values(array_map(fn (Product $product) => $this->ledger->forecast(
                $product,
                $demands[$product->id] ?? [],
                $this->lotsOf($lots->get($product->id, collect())),
                $approximate[$product->id] ?? false,
                $unquantified[$product->id] ?? false,
                $this->unconvertedAmounts($unconverted[$product->id] ?? []),
            ), $products)),
            array_keys($unresolved),
            array_values(array_map(fn (Product $product) => new StapleNeed($product, array_values($stapleUses[$product->id])), $staples)),
        );
    }

    /**
     * Ingredient lines of a recipe that name a product or carry a text.
     *
     * @return list<array{product: ?Product, amount: ?ConvertedAmount, text: ?string, quantity: ?float, unitId: ?int}>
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
     * @param  Collection<int, PantryItem>  $items
     * @return list<StockLot>
     */
    private function lotsOf(Collection $items): array
    {
        return $items
            ->map(fn (PantryItem $item) => new StockLot($item->amount, $item->opened_on, $item->expires_on))
            ->values()
            ->all();
    }
}
