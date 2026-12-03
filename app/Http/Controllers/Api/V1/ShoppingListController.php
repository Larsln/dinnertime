<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PeriodRequest;
use App\Http\Resources\ShoppingListResource;
use App\Models\PantryItem;
use App\Models\Product;
use App\Models\ShoppingList;
use App\Services\Planning\PantryStock;
use App\Services\Planning\ShoppingListSynchronizer;
use Illuminate\Http\Request;

class ShoppingListController extends Controller
{
    private const array ITEM_RELATIONS = ['items.product.storeSection', 'items.product.offers.store', 'items.product.kinds', 'items.substituteProduct', 'items.boughtProduct'];

    /**
     * Show the list of the latest period.
     */
    public function current(): ShoppingListResource
    {
        return new ShoppingListResource(
            ShoppingList::with(self::ITEM_RELATIONS)->orderByDesc('starts_on')->firstOrFail(),
        );
    }

    /**
     * Show a list.
     */
    public function show(ShoppingList $shoppingList): ShoppingListResource
    {
        return new ShoppingListResource($shoppingList->load(self::ITEM_RELATIONS));
    }

    /**
     * Create the list of a period from the meal plan, or refresh it.
     */
    public function store(PeriodRequest $request, ShoppingListSynchronizer $synchronizer): ShoppingListResource
    {
        $list = $synchronizer->sync($request->from(), $request->to());

        return new ShoppingListResource($list->load(self::ITEM_RELATIONS));
    }

    /**
     * Answer clients that still move leftovers into the pantry by hand.
     * Purchases reach the pantry when they are checked off and leave it
     * when a meal is cooked, so nothing is left to do here.
     */
    public function stockLeftovers(ShoppingList $shoppingList): ShoppingListResource
    {
        return new ShoppingListResource($shoppingList->load(self::ITEM_RELATIONS));
    }

    /**
     * Note that a product the list counts on is not at home after all.
     * Its stock is emptied, that of its kinds included, and the list is
     * refreshed, so that it is bought. A staple, which is never counted,
     * is put on the list by hand instead.
     */
    public function missing(Request $request, ShoppingList $shoppingList, ShoppingListSynchronizer $synchronizer, PantryStock $stock): ShoppingListResource
    {
        $product = Product::findOrFail($request->validate(['product_id' => ['required', 'integer']])['product_id']);

        if ($product->isStaple()) {
            $shoppingList->items()->updateOrCreate(['product_id' => $product->id, 'is_manual' => true], ['checked_at' => null, 'checked_by' => null, 'skipped_at' => null]);
        } else {
            PantryItem::query()->whereIn('product_id', [$product->id, ...$stock->kindsOf($product)])->get()->each->delete();
        }

        return new ShoppingListResource($synchronizer->sync($shoppingList->starts_on, $shoppingList->ends_on)->load(self::ITEM_RELATIONS));
    }
}
