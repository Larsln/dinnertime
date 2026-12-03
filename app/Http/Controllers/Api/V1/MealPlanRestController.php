<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MealPlanEntry;
use App\Services\Planning\MealRests;
use Illuminate\Http\JsonResponse;

class MealPlanRestController extends Controller
{
    /**
     * Tell what cooking a meal leaves behind in opened packages that
     * spoil and that nothing planned uses, so that the household can say
     * which of them it used up. Nothing is changed.
     */
    public function __invoke(MealPlanEntry $entry, MealRests $rests): JsonResponse
    {
        return response()->json(['data' => $entry->cooked_at === null ? $rests->after($entry) : []]);
    }
}
