<?php

namespace App\Services\Planning;

use App\Enums\ReviewStatus;
use App\Enums\StockLevel;
use App\Models\Product;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Creates or refreshes the shopping list of a period from the meal plan.
 *
 * Only what is still open changes. Checked positions stay as they are;
 * what they bought is in the pantry, so a refresh adds a position only
 * for what is missing beyond that. Meals that were cooked need nothing
 * any more. Skipped positions and those replaced by a substitute stay too, add
 * nothing to the stock and keep their product off the list. Manual
 * positions survive a refresh. An open
 * position keeps its record, so changes clients made to it offline still
 * find it. Products bought as another one share its position. What the
 * meals need without a purchase is noted on the list itself. A staple
 * that runs low or is out gets a position without amounts. What the
 * household said about stock in another measure is kept as long as the
 * question it answered is still the same.
 */
class ShoppingListSynchronizer
{
    public function __construct(
        private readonly ShoppingForecaster $forecaster,
        private readonly ShoppingItemAttributes $attributes,
        private readonly StockedNeeds $stocked,
    ) {}

    public function sync(CarbonImmutable $from, CarbonImmutable $to): ShoppingList
    {
        return DB::transaction(function () use ($from, $to) {
            $list = ShoppingList::firstOrCreate(['starts_on' => $from, 'ends_on' => $to]);
            [$settled, $open] = $list->items()->where('is_manual', false)->get()
                ->partition(fn (ShoppingListItem $item) => $item->isSettled());
            [$checked, $dropped] = $settled->partition(fn (ShoppingListItem $item) => $item->isBought());
            $forecast = $this->forecaster->forecastPeriod($from, $to, $list->stock_answers ?? []);
            $bought = $this->boughtProducts($checked);
            $kept = [];

            foreach ($this->positions($forecast, $bought) as $productId => $parts) {
                if (! $dropped->contains('product_id', $productId)) {
                    $item = $open->firstWhere('product_id', $productId) ?? $list->items()->make();
                    $item->fill($this->attributes->of($productId, $parts))->save();
                    $kept[] = $item->id;
                }
            }

            foreach ($this->staplesToBuy() as $productId) {
                if (! isset($bought[$productId]) && ! $dropped->contains('product_id', $productId)) {
                    $item = $open->firstWhere('product_id', $productId) ?? $list->items()->create(['product_id' => $productId]);
                    $kept[] = $item->id;
                }
            }

            foreach ($forecast->unresolved as $text) {
                if (! $settled->whereNull('product_id')->contains('label', $text)) {
                    $kept[] = ($open->whereNull('product_id')->firstWhere('label', $text) ?? $list->items()->create(['label' => $text]))->id;
                }
            }

            $open->whereNotIn('id', $kept)->each->delete();
            $list->update([
                'in_stock' => $this->stocked->of($forecast, $bought + array_fill_keys($dropped->pluck('product_id')->filter()->all(), true)),
                'stock_answers' => $this->standingAnswers($forecast, $list->stock_answers ?? []),
            ]);

            return $list;
        });
    }

    /**
     * Answers whose question is still asked the same way.
     *
     * @param  array<int, array{answer: string, basis: string}>  $answers
     * @return ?array<int, array{answer: string, basis: string}>
     */
    private function standingAnswers(ShoppingForecast $forecast, array $answers): ?array
    {
        $asked = [];

        foreach ($forecast->products as $product) {
            if ($product->question?->answer !== null) {
                $asked[$product->product->id] = true;
            }
        }

        return array_intersect_key($answers, $asked) ?: null;
    }

    /**
     * Ids of the staples that run low or are out. They are bought whether
     * or not a meal of the period uses them.
     *
     * @return list<int>
     */
    private function staplesToBuy(): array
    {
        return Product::query()
            ->where('is_pantry_staple', true)
            ->where('status', ReviewStatus::Confirmed)
            ->whereIn('stock_level', [StockLevel::Low, StockLevel::Out])
            ->pluck('id')
            ->all();
    }

    /**
     * Forecasts that call for a purchase, grouped by the product they are
     * bought as. Needs without an amount count as covered once a position
     * of the product was checked off.
     *
     * @param  array<int, true>  $bought  Ids of products that were checked off.
     * @return array<int, list<ProductForecast>>
     */
    private function positions(ShoppingForecast $forecast, array $bought): array
    {
        $positions = [];

        foreach ($forecast->products as $product) {
            $missing = $product->purchased > 0 || (! isset($bought[$product->product->id]) && $product->requiresPurchase());

            if ($missing) {
                $positions[$product->product->buy_as_id ?? $product->product->id][] = $product;
            }
        }

        return $positions;
    }

    /**
     * Ids of the products checked positions answer for: their own, their
     * variants and the kind that was taken of a generic one.
     *
     * @param  Collection<int, ShoppingListItem>  $checked
     * @return array<int, true>
     */
    private function boughtProducts(Collection $checked): array
    {
        $ids = $checked->flatMap(fn (ShoppingListItem $item) => [...$item->productIds(), $item->bought_product_id])->filter();

        return array_fill_keys($ids->all(), true);
    }
}
