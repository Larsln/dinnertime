<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MealPlanEntry;
use App\Services\Planning\ShoppingListRefresher;
use Illuminate\Http\Response;

class MealPlanSkipController extends Controller
{
    /**
     * Drop a meal that is not cooked after all, with its sides and
     * parts. What was bought for it stays in the pantry. Shopping lists
     * covering the day follow.
     */
    public function __invoke(MealPlanEntry $entry, ShoppingListRefresher $lists): Response
    {
        abort_if($entry->parent_id !== null || $entry->cooked_at !== null, 422, __('messages.meal_not_skippable'));

        $entry->delete();

        $lists->afterChangesOn([$entry->date]);

        return response()->noContent();
    }
}
