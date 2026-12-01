<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MealPlanEntry;
use App\Services\Planning\PostponedMealSpoilage;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MealPlanSpoilageController extends Controller
{
    /**
     * Tell which ingredients of a meal no longer keep when it is moved
     * to a day, so that the household can think again before moving it.
     * Nothing is changed.
     */
    public function __invoke(Request $request, MealPlanEntry $entry, PostponedMealSpoilage $spoilage): JsonResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['data' => $spoilage->on($entry, CarbonImmutable::parse($data['date']))]);
    }
}
