<?php

namespace App\Services\Planning;

use App\Enums\StockLevel;
use App\Models\PantryItem;
use App\Models\Product;
use App\Models\ShoppingListItem;
use Carbon\CarbonImmutable;

/**
 * Puts what a shopping position bought into the pantry the moment it is
 * checked off, and takes it out again when the position is opened.
 *
 * Only a position whose own product was bought counts: a skipped one
 * bought nothing, and of a substitute nobody knows the amount. A generic
 * position is stocked as the kind that was taken, and products bought as
 * the position's one are stocked under their own name. Pieces that were
 * bought next to or instead of packages are stocked as pieces. An
 * unopened package keeps for the shelf life of its product from that day.
 *
 * A staple is counted roughly: checking its position off says it is
 * there again, and opening the position that it is out.
 */
class PurchaseStocker
{
    /**
     * Bring the stock in line with the state of a position.
     */
    public function follow(ShoppingListItem $item): void
    {
        PantryItem::query()->where('shopping_list_item_id', $item->id)->get()->each->delete();

        if ($item->product?->isStaple()) {
            $item->product->update(['stock_level' => $item->isBought() ? StockLevel::There : StockLevel::Out]);

            return;
        }

        if (! $item->isBought() || $item->product_id === null) {
            return;
        }

        $rows = [
            ['product_id' => $item->bought_product_id ?? $item->product_id, 'purchase_amount' => $item->purchase_amount, 'extra_amounts' => $item->extra_amounts],
            ...($item->variants ?? []),
        ];
        $shelfLives = Product::query()->whereKey(array_column($rows, 'product_id'))->pluck('shelf_life_days', 'id');

        foreach ($rows as $row) {
            $shelfLife = $shelfLives->get($row['product_id']);
            $pieces = array_sum(array_column(array_filter($row['extra_amounts'] ?? [], fn (array $extra) => $extra['unit_id'] === null), 'quantity'));

            foreach ([[$row['purchase_amount'] ?? 0, false], [$pieces, true]] as [$amount, $inPieces]) {
                if ($amount > 0) {
                    PantryItem::create([
                        'product_id' => $row['product_id'],
                        'amount' => $amount,
                        'in_pieces' => $inPieces,
                        'expires_on' => $shelfLife === null ? null : CarbonImmutable::today()->addDays($shelfLife),
                        'shopping_list_item_id' => $item->id,
                    ]);
                }
            }
        }
    }
}
