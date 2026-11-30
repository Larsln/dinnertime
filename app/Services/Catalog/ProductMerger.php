<?php

namespace App\Services\Catalog;

use App\Models\PantryItem;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\RecipeIngredient;
use App\Models\ShoppingListItem;
use Illuminate\Support\Facades\DB;

/**
 * Merges a duplicate product into another one.
 *
 * Everything that refers to the duplicate is moved, and its name and
 * aliases become aliases of the remaining product. Its own conversions
 * and packages are discarded. Products bought as the duplicate are bought
 * as the remaining product, or as what that one is bought as, and its
 * kinds become kinds of the remaining product the same way.
 */
class ProductMerger
{
    public function merge(Product $duplicate, Product $target): void
    {
        DB::transaction(function () use ($duplicate, $target) {
            RecipeIngredient::where('product_id', $duplicate->id)->update(['product_id' => $target->id]);
            PantryItem::where('product_id', $duplicate->id)->update(['product_id' => $target->id]);
            ShoppingListItem::where('product_id', $duplicate->id)->update(['product_id' => $target->id]);
            ShoppingListItem::where('substitute_product_id', $duplicate->id)->update(['substitute_product_id' => $target->id]);
            ProductAlias::where('product_id', $duplicate->id)->update(['product_id' => $target->id]);
            $root = $target->buy_as_id === null || $target->buy_as_id === $duplicate->id ? $target->id : $target->buy_as_id;
            $duplicate->variants->each(fn (Product $variant) => $variant->update(['buy_as_id' => $variant->id === $root ? null : $root]));
            $generic = $target->generic_id === null || $target->generic_id === $duplicate->id ? $target->id : $target->generic_id;
            $duplicate->kinds->each(fn (Product $kind) => $kind->update(['generic_id' => $kind->id === $generic ? null : $generic]));
            ShoppingListItem::where('bought_product_id', $duplicate->id)->update(['bought_product_id' => $target->id]);

            $duplicate->delete();
            ProductAlias::firstOrCreate(['name' => $duplicate->name], ['product_id' => $target->id]);
        });
    }
}
