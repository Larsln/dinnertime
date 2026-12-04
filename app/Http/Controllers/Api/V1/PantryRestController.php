<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PantryItemResource;
use App\Http\Resources\RecipeSummaryResource;
use App\Services\Planning\PantryRests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PantryRestController extends Controller
{
    /**
     * Show what is left in opened packages with nothing planned for it,
     * and dishes that would use it up, for a household that wants to
     * cook its rests before they spoil.
     */
    public function __invoke(Request $request, PantryRests $pantry): JsonResponse
    {
        $rests = $pantry->rests();

        return response()->json(['data' => [
            'rests' => PantryItemResource::collection($rests),
            'recipes' => array_map(fn (array $row) => [
                'recipe' => new RecipeSummaryResource($row['recipe']),
                'uses' => $row['uses'],
                'missing_count' => $row['missing_count'],
            ], $rests->isEmpty() ? [] : $pantry->recipesFor($rests, $request->user())),
        ]]);
    }
}
