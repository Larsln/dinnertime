<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MealPlanEntry;
use App\Services\Planning\ShoppingListRefresher;
use App\Services\Planning\SkippedMealStocker;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class MealPlanSkipController extends Controller
{
    /**
     * Drop a meal that is not cooked after all, with its sides and
     * parts. What was bought for it goes to the pantry. Shopping lists
     * covering the day follow.
     */
    public function __invoke(MealPlanEntry $entry, SkippedMealStocker $stocker, ShoppingListRefresher $lists): Response
    {
        abort_if($entry->parent_id !== null || $entry->cooked_at !== null, 422, __('messages.meal_not_skippable'));

        DB::transaction(function () use ($entry, $stocker) {
            $stocker->stock($entry);
            $entry->delete();
        });

        $lists->afterChangesOn([$entry->date]);

        return response()->noContent();
    }
}
