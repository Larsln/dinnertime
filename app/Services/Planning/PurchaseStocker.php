<?php

namespace App\Services\Planning;

use App\Models\PantryItem;
use App\Models\ShoppingListItem;

/**
 * Puts what a shopping position bought into the pantry the moment it is
 * checked off, and takes it out again when the position is opened.
 *
 * Only a position whose own product was bought counts: a skipped one
 * bought nothing, and of a substitute nobody knows the amount. A generic
 * position is stocked as the kind that was taken, and products bought as
 * the position's one are stocked under their own name.
 */
class PurchaseStocker
{
    /**
     * Bring the stock in line with the state of a position.
     */
    public function follow(ShoppingListItem $item): void
    {
        PantryItem::query()->where('shopping_list_item_id', $item->id)->get()->each->delete();

        if (! $item->isBought() || $item->product_id === null) {
            return;
        }

        $rows = [
            ['product_id' => $item->bought_product_id ?? $item->product_id, 'purchase_amount' => $item->purchase_amount],
            ...($item->variants ?? []),
        ];

        foreach ($rows as $row) {
            if (($row['purchase_amount'] ?? 0) > 0) {
                PantryItem::create([
                    'product_id' => $row['product_id'],
                    'amount' => $row['purchase_amount'],
                    'shopping_list_item_id' => $item->id,
                ]);
            }
        }
    }
}
