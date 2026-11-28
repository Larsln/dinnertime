<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\MealPlanEntryResource;
use App\Http\Resources\RecipeSummaryResource;
use App\Models\MealPlanEntry;
use App\Models\Recipe;
use App\Services\Homemade\HomemadeParts;
use App\Services\Planning\ShoppingListRefresher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomemadePartController extends Controller
{
    /**
     * List the ingredients of a dish that can be made at home, each with
     * the recipes that yield it and the one the household makes it with.
     */
    public function index(Request $request, Recipe $recipe, HomemadeParts $parts): JsonResponse
    {
        return response()->json([
            'data' => $parts->optionsFor($recipe, $request->user())->map(fn (array $option) => [
                'product' => ['id' => $option['product']->id, 'name' => $option['product']->name],
                'chosen_recipe_id' => $option['product']->homemade_recipe_id,
                'recipes' => RecipeSummaryResource::collection($option['recipes']),
            ]),
        ]);
    }

    /**
     * Make an ingredient of a planned meal at home with a recipe that
     * yields it. Shopping lists covering the day follow.
     */
    public function store(Request $request, MealPlanEntry $entry, HomemadeParts $parts, ShoppingListRefresher $lists): JsonResponse
    {
        $data = $request->validate([
            'recipe_id' => ['required', 'integer', 'exists:recipes,id'],
        ]);

        $part = $parts->make($entry, Recipe::findOrFail($data['recipe_id']));
        $lists->afterChangesOn([$part->date]);

        return (new MealPlanEntryResource($part->load(['recipe.tags', 'feedback'])))
            ->response()
            ->setStatusCode(201);
    }
}
