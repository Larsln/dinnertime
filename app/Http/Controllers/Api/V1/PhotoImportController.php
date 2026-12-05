<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ImportStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\RecipeImportResource;
use App\Jobs\ImportRecipe;
use App\Models\RecipeImport;
use App\Services\Ai\GeminiClient;
use App\Services\Import\ImportPhotos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PhotoImportController extends Controller
{
    /**
     * Queue the import of photographed cookbook pages or handwritten
     * recipes. The photos are read together, in the order they are sent.
     */
    public function store(Request $request, GeminiClient $gemini, ImportPhotos $photos): JsonResponse
    {
        $data = $request->validate([
            'photos' => ['required', 'array', 'max:'.RecipeImport::MAX_PHOTOS],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:'.RecipeImport::MAX_PHOTO_KILOBYTES],
            'dish_count' => ['nullable', 'integer', 'between:1,'.RecipeImport::MAX_DISHES],
        ]);

        abort_unless($gemini->isConfigured(), 422, __('imports.needs_ai'));

        $import = RecipeImport::create([
            'user_id' => $request->user()->id,
            'dish_count' => $data['dish_count'] ?? null,
            'status' => ImportStatus::Pending,
        ]);
        $photos->store($import, array_values($data['photos']));

        ImportRecipe::dispatch($import);

        return (new RecipeImportResource($import->load('recipes.tags')))->response()->setStatusCode(202);
    }
}
