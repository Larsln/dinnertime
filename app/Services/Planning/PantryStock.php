<?php

namespace App\Services\Planning;

use App\Models\PantryItem;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * Reads the pantry the way meals take from it.
 */
class PantryStock
{
    /**
     * Stock a need for the product is served from, soonest expiry first.
     * A generic product is served by its kinds as well. A need in pieces
     * is served from the stock counted in pieces only, and the other way
     * round.
     *
     * @return Collection<int, PantryItem>
     */
    public function servingNeedFor(Product $product, bool $inPieces = false): Collection
    {
        return PantryItem::query()
            ->with('product')
            ->where('in_pieces', $inPieces)
            ->whereIn('product_id', [$product->id, ...$this->kindsOf($product)])
            ->orderByRaw('expires_on is null')
            ->orderBy('expires_on')
            ->orderBy('id')
            ->get();
    }

    /**
     * Ids of the kinds of a generic product that are counted together
     * with it, which takes the same base unit.
     *
     * @return list<int>
     */
    public function kindsOf(Product $product): array
    {
        return Product::query()
            ->where('generic_id', $product->id)
            ->where('base_unit', $product->base_unit->value)
            ->pluck('id')
            ->all();
    }
}
