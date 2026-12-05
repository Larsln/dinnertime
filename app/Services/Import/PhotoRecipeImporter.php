<?php

namespace App\Services\Import;

use App\Enums\ImportError;
use App\Enums\ImportStage;
use App\Models\Recipe;
use App\Services\Ai\GeminiClient;
use App\Services\Ai\GeminiException;
use App\Services\Ai\PhotoPageRules;
use App\Services\Ai\RecipeExtractionPrompt;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Imports the recipes of photographed cookbook pages or handwritten notes.
 *
 * All photos are handed to Gemini at once, so a recipe that runs over
 * several pages stays one recipe and a page with several recipes yields
 * one recipe each. A picture of the dish on a page becomes the cover.
 */
class PhotoRecipeImporter
{
    public function __construct(
        private readonly GeminiClient $gemini,
        private readonly RecipeDraftWriter $writer,
        private readonly PhotoCoverCutter $covers,
    ) {}

    /**
     * @param  list<string>  $photos  Paths of the photos in reading order.
     * @param  ?int  $dishCount  Number of recipes the person expects, null to let the AI decide.
     * @param  Closure(ImportStage): void  $report  Called whenever the import enters a new stage.
     * @return Collection<int, Recipe>
     *
     * @throws ImportFailedException
     * @throws GeminiException
     */
    public function import(array $photos, ?int $dishCount, Closure $report): Collection
    {
        if ($photos === []) {
            throw new ImportFailedException(ImportError::PhotosGone);
        }

        $report(ImportStage::Analyzing);
        $drafts = $this->extract($photos, $dishCount);

        $report(ImportStage::Saving);
        $recipes = DB::transaction(fn () => array_map(fn (array $draft) => $this->writer->write($draft, null), $drafts));

        foreach ($recipes as $index => $recipe) {
            rescue(fn () => $this->covers->cut($recipe, $photos, $drafts[$index]));
        }

        return new Collection($recipes);
    }

    /**
     * Let Gemini read the photos and return the recipes on them.
     *
     * @param  list<string>  $photos
     * @return non-empty-list<array<string, mixed>>
     */
    private function extract(array $photos, ?int $dishCount): array
    {
        $files = [];
        $parts = [];

        try {
            foreach ($photos as $index => $photo) {
                $files[] = $this->gemini->uploadFile($photo, File::mimeType($photo) ?: 'image/jpeg');
                array_push($parts, ['text' => 'Photo '.($index + 1).':'], end($files)->asPart());
            }

            $prompt = new RecipeExtractionPrompt(PhotoPageRules::SOURCE, '', $dishCount, fromPhotos: true);

            $answer = $this->gemini->generate(
                config('services.gemini.video_model'),
                [...$parts, ['text' => $prompt->text()]],
                $prompt->schema(),
            );
        } finally {
            array_map($this->gemini->deleteFile(...), $files);
        }

        if ($answer['recipes'] === []) {
            throw new ImportFailedException(ImportError::NoRecipeFound);
        }

        return $answer['recipes'];
    }
}
