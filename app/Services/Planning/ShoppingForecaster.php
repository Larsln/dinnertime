<?php

namespace App\Services\Planning;

use App\Enums\BaseUnit;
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
        private readonly MeasureBridge $bridge,
        private readonly GenericNeeds $generics,
    ) {
        $this->recipeLines = new WeakMap;
    }

    /**
     * Forecast the meals planned between two days that are not cooked yet
     * against the pantry. What was bought is in the pantry, and what was
     * cooked has left it.
     *
     * @param  array<int, array{answer: string, basis: string}>  $answers  What the household said about stock in another measure, keyed by product id.
     */
    public function forecastPeriod(CarbonImmutable $from, CarbonImmutable $to, array $answers = []): ShoppingForecast
    {
        $meals = PlannedMeal::fromEntries(MealPlanEntry::query()
            ->with(array_map(fn (string $relation) => "recipe.{$relation}", self::RECIPE_RELATIONS))
            ->whereBetween('date', [$from, $to])
            ->whereNull('cooked_at')
            ->get());

        return $this->forecast($meals, PantryItem::all(), $answers);
    }

    /**
     * Amounts a meal uses of the products that are counted in the pantry,
     * each product once per measure. Staples, what is made at home for the
     * meal and lines without an amount are left out. Pieces of a product
     * sold by weight or volume are taken from its stock counted in pieces.
     *
     * The household can say what it really used of a line: another
     * quantity in the unit of the line, which is not scaled any more and
     * may be nothing, or everything that is at home, told as an endless
     * amount. Where the line was served from stock in another measure, it
     * says what is left of that stock, and the line itself takes nothing.
     *
     * @param  array<int, float|true|array{left: float, in_pieces: bool}>  $used  Quantities really used, `true` for all there is, or what is left of the stock in a measure, keyed by ingredient id.
     * @return list<array{0: Product, 1: float, 2: bool, 3?: bool}> Product, amount, whether the amount counts pieces, and whether it is what stays instead of what goes.
     */
    public function amountsOf(PlannedMeal $meal, array $used = []): array
    {
        $scale = $meal->recipe->servings ? $meal->servings / $meal->recipe->servings : 1;
        $amounts = [];

        foreach ($this->linesOf($meal->recipe) as $line) {
            ['product' => $product, 'amount' => $amount, 'ingredient' => $ingredient] = $line;

            if ($product === null || $product->isStaple() || array_intersect([$product->id, $product->buy_as_id], $meal->homemade) !== []) {
                continue;
            }

            $stated = $used[$ingredient->id] ?? null;

            if (is_array($stated)) {
                $amounts[$product->id.($stated['in_pieces'] ? 'pl' : 'l')] = [$product, $stated['left'], $stated['in_pieces'], true];

                continue;
            }

            $inPieces = $this->countsPieces($line);
            $taken = match (true) {
                $stated === true => INF,
                $stated !== null && $inPieces => (float) $stated,
                $stated !== null => $this->converter->convert($ingredient->replicate()->fill(['quantity' => $stated]))?->amount,
                $inPieces => $line['quantity'] * $scale,
                default => $amount === null ? null : $amount->amount * $scale,
            };

            foreach ($stated === true ? [false, true] : [$inPieces] as $measure) {
                if ($taken !== null) {
                    $key = $product->id.($measure ? 'p' : '');
                    $amounts[$key] = [$product, ($amounts[$key][1] ?? 0) + $taken, $measure];
                }
            }
        }

        return array_values($amounts);
    }

    /**
     * Whether a line states pieces of a product sold by weight or volume,
     * which never convert and are counted on their own.
     *
     * @param  array{ingredient: RecipeIngredient, product: ?Product, quantity: ?float}  $line
     */
    private function countsPieces(array $line): bool
    {
        return $line['product'] !== null
            && $line['quantity'] !== null
            && $line['product']->base_unit !== BaseUnit::Piece
            && $line['product']->base_unit->neverConverts($line['ingredient']->unit);
    }

    /**
     * @param  list<PlannedMeal>  $meals
     * @param  Collection<int, PantryItem>  $pantry
     * @param  array<int, array{answer: string, basis: string}>  $answers  What the household said about stock in another measure, keyed by product id.
     */
    public function forecast(array $meals, Collection $pantry, array $answers = []): ShoppingForecast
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
                        $unitKey = $this->countsPieces($line) ? 0 : $line['unitId'] ?? 0;
                        $need->unconverted[$unitKey] = ($need->unconverted[$unitKey] ?? 0) + $line['quantity'] * $scale;
                    } else {
                        $need->demands[] = new Demand($meal->date, $meal->recipe, $amount->amount * $scale);
                        $need->approximate = $need->approximate || $amount->approximate;
                    }
                }
            }
        }

        [$pieces, $measured] = $pantry->partition('in_pieces');
        $lots = $measured->groupBy('product_id');
        $today = CarbonImmutable::today();
        $counted = $pieces
            ->reject(fn (PantryItem $item) => $item->expires_on?->lt($today) ?? false)
            ->groupBy('product_id')
            ->map(fn (Collection $items) => (float) $items->sum('amount'));

        return new ShoppingForecast(
            array_values(array_map(fn (ProductNeed $need) => $this->bridge->forecast(
                $need,
                $this->lotsOf($lots, [$need->product->id, ...$need->pooled]),
                $counted->get($need->product->id, 0.0),
                $answers[$need->product->id] ?? null,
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
