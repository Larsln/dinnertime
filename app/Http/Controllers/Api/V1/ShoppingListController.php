<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StockLevel;
use App\Http\Controllers\Controller;
use App\Http\Requests\PeriodRequest;
use App\Http\Resources\ShoppingListResource;
use App\Models\PantryItem;
use App\Models\Product;
use App\Models\ShoppingList;
use App\Services\Planning\PantryStock;
use App\Services\Planning\ProductForecast;
use App\Services\Planning\ShoppingForecaster;
use App\Services\Planning\ShoppingListSynchronizer;
use App\Services\Planning\StockQuestion;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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
     * Say whether stock of a product that is counted in another measure
     * than the meals need covers that need. With `covered` nothing is
     * bought for it and the stock is set aside, with `buy` it is bought,
     * and without an answer the list asks again.
     */
    public function answerStock(Request $request, ShoppingList $shoppingList, Product $product, ShoppingListSynchronizer $synchronizer, ShoppingForecaster $forecaster): ShoppingListResource
    {
        $data = $request->validate([
            'answer' => ['present', 'nullable', Rule::in([StockQuestion::COVERED, StockQuestion::BUY])],
        ]);

        $answers = $shoppingList->stock_answers ?? [];
        unset($answers[$product->id]);

        if ($data['answer'] !== null) {
            $question = collect($forecaster->forecastPeriod($shoppingList->starts_on, $shoppingList->ends_on, $answers)->products)
                ->first(fn (ProductForecast $forecast) => $forecast->product->is($product))
                ?->question;
            abort_if($question === null, 409, __('messages.no_stock_question'));

            $answers[$product->id] = ['answer' => $data['answer'], 'basis' => $question->basis];
        }

        $shoppingList->update(['stock_answers' => $answers ?: null]);

        return new ShoppingListResource($synchronizer->sync($shoppingList->starts_on, $shoppingList->ends_on)->load(self::ITEM_RELATIONS));
    }

    /**
     * Note that a product the list counts on is not at home after all.
     * Its stock is emptied, that of its kinds included, and the list is
     * refreshed, so that it is bought. A staple, which is counted
     * roughly, is noted as out.
     */
    public function missing(Request $request, ShoppingList $shoppingList, ShoppingListSynchronizer $synchronizer, PantryStock $stock): ShoppingListResource
    {
        $product = Product::findOrFail($request->validate(['product_id' => ['required', 'integer']])['product_id']);

        if ($product->isStaple()) {
            $product->update(['stock_level' => StockLevel::Out]);
        } else {
            PantryItem::query()->whereIn('product_id', [$product->id, ...$stock->kindsOf($product)])->get()->each->delete();
        }

        return new ShoppingListResource($synchronizer->sync($shoppingList->starts_on, $shoppingList->ends_on)->load(self::ITEM_RELATIONS));
    }
}
