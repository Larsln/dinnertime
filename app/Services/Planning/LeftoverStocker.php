<?php

namespace App\Services\Planning;

use App\Models\PantryItem;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use Illuminate\Support\Facades\DB;

/**
 * Moves what remains after a shopping list's period into the pantry.
 *
 * Products whose position was skipped or replaced by a substitute keep
 * their stock as it is: they were not bought, and nobody knows how much
 * of what was there got used. A purchase that gave something back to the
 * pantry for a skipped meal counts with what it really bought, since the
 * plan no longer tells.
 */
class LeftoverStocker
{
    public function __construct(
        private readonly ShoppingForecaster $forecaster,
        private readonly ShoppingListSynchronizer $synchronizer,
    ) {}

    /**
     * Replace the pantry stock of every product the period used with the
     * amounts the forecast expects to remain. What was bought of a
     * generic product is stocked as the kind that was taken.
     */
    public function stock(ShoppingList $list): void
    {
        $restocked = $list->items->filter(fn (ShoppingListItem $item) => $item->isBought() && $item->stocked_amounts !== null);
        $forecast = $this->forecaster->forecastPeriod($list->starts_on, $list->ends_on, $this->synchronizer->boughtAmounts($restocked));

        $dropped = $list->items
            ->reject(fn (ShoppingListItem $item) => $item->is_manual || ! $item->isSettled() || $item->isBought())
            ->flatMap(fn (ShoppingListItem $item) => $item->productIds());

        $taken = $list->items
            ->filter(fn (ShoppingListItem $item) => $item->isBought() && $item->bought_product_id !== null)
            ->pluck('bought_product_id', 'product_id');

        DB::transaction(function () use ($list, $forecast, $dropped, $taken) {
            foreach ($forecast->products as $product) {
                if ($dropped->contains($product->product->id)) {
                    continue;
                }

                PantryItem::whereIn('product_id', [$product->product->id, ...$product->pooled])->delete();

                foreach ($product->remainingLots as $lot) {
                    PantryItem::create([
                        'product_id' => ($lot->isBought ? $taken->get($product->product->id) : null) ?? $lot->productId ?? $product->product->id,
                        'amount' => $lot->amount,
                        'opened_on' => $lot->openedOn,
                        'expires_on' => $lot->expiresOn,
                    ]);
                }
            }

            $list->update(['leftovers_stocked_at' => now()]);
        });
    }
}
