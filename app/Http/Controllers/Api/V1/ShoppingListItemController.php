<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ShoppingListItemRequest;
use App\Http\Resources\ShoppingListItemResource;
use App\Models\Product;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use App\Services\Catalog\ProductResolver;
use App\Services\Planning\PurchaseStocker;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ShoppingListItemController extends Controller
{
    private const array RELATIONS = ['product.storeSection', 'product.offers.store', 'product.kinds', 'substituteProduct', 'boughtProduct'];

    /**
     * Add a manual position: a product, or free text that is linked to the
     * product known under that name. A product that was added by hand
     * before is put back on the list instead of being listed twice. How
     * much to buy can be said in the household's own words.
     */
    public function store(ShoppingListItemRequest $request, ShoppingList $shoppingList, ProductResolver $products): ShoppingListItemResource
    {
        $product = $request->has('product_id')
            ? Product::findOrFail($request->validated('product_id'))
            : $products->find($request->validated('label'));

        $quantity = $request->has('quantity') ? ['quantity' => $request->validated('quantity') ?: null] : [];

        $item = $product === null
            ? $shoppingList->items()->create(['label' => $request->validated('label'), 'is_manual' => true, ...$quantity])
            : $shoppingList->items()->updateOrCreate(
                ['product_id' => $product->id, 'is_manual' => true],
                ['checked_at' => null, 'checked_by' => null, 'skipped_at' => null, 'substitute_product_id' => null, 'substitute_label' => null, 'bought_product_id' => null, ...$quantity],
            );

        return new ShoppingListItemResource($item->refresh()->load(self::RELATIONS));
    }

    /**
     * Settle a position or open it again, or rename a manual one or say
     * how much to buy of it. Checking
     * it off states it was bought, with a substitute that something else
     * was bought in its place, and skipping it that it is not bought at
     * all. A position for a generic product is checked off with the kind
     * that was taken. A position that is opened again forgets its
     * substitute and its kind. What a checked position bought goes into
     * the pantry, and leaves it when the position is opened again.
     */
    public function update(ShoppingListItemRequest $request, ShoppingListItem $item, ProductResolver $products, PurchaseStocker $stocker): ShoppingListItemResource
    {
        if ($request->has('label') && $item->is_manual) {
            $item->label = $request->validated('label');
        }

        if ($request->has('quantity') && $item->is_manual) {
            $item->quantity = $request->validated('quantity') ?: null;
        }

        if ($request->has('checked')) {
            $item->checked_at = $request->boolean('checked') ? CarbonImmutable::now() : null;
            $item->checked_by = $request->boolean('checked') ? $request->user()->id : null;
        }

        if ($request->has('skipped')) {
            $item->skipped_at = $request->boolean('skipped') ? CarbonImmutable::now() : null;
        }

        if ($request->hasAny(['substitute_product_id', 'substitute_label'])) {
            $label = $request->validated('substitute_label');
            $item->substitute_product_id = $request->validated('substitute_product_id') ?? (filled($label) ? $products->find($label)?->id : null);
            $item->substitute_label = $item->substitute_product_id === null && filled($label) ? $label : null;
        }

        if ($request->has('bought_product_id')) {
            $bought = $request->validated('bought_product_id');
            abort_if($bought !== null && ! $item->product?->kinds()->whereKey($bought)->exists(), 422, __('messages.not_a_kind'));
            $item->bought_product_id = $bought;
        }

        if ($item->checked_at === null) {
            $item->substitute_product_id = null;
            $item->substitute_label = null;
            $item->bought_product_id = null;
        }

        $settlesAnew = $item->isDirty(['checked_at', 'skipped_at', 'substitute_product_id', 'substitute_label', 'bought_product_id']);

        DB::transaction(function () use ($item, $settlesAnew, $stocker) {
            $item->save();

            if ($settlesAnew) {
                $stocker->follow($item);
            }
        });

        return new ShoppingListItemResource($item->load(self::RELATIONS));
    }

    /**
     * Remove a position.
     */
    public function destroy(ShoppingListItem $item): Response
    {
        $item->delete();

        return response()->noContent();
    }
}
