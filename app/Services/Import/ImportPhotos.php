<?php

namespace App\Services\Import;

use App\Enums\ImportStatus;
use App\Models\RecipeImport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Keeps the photographed pages of an import until its recipes are stored.
 *
 * The photos are only needed to read the recipes, and again when a failed
 * import is retried. They are private and never served.
 */
class ImportPhotos
{
    private const string DISK = 'local';

    private const string DIRECTORY = 'import-photos';

    private const int KEEP_FAILED_DAYS = 14;

    /**
     * Store the photos in the order they were taken and note them on the
     * import.
     *
     * @param  list<UploadedFile>  $photos
     */
    public function store(RecipeImport $import, array $photos): void
    {
        $paths = [];

        foreach ($photos as $index => $photo) {
            $name = sprintf('%02d.%s', $index + 1, $photo->extension() ?: 'jpg');
            $paths[] = $photo->storeAs($this->directory($import), $name, self::DISK);
        }

        $import->update(['photos' => $paths]);
    }

    /**
     * Absolute paths of the photos that are still kept, in their order.
     *
     * @return list<string>
     */
    public function paths(RecipeImport $import): array
    {
        $disk = Storage::disk(self::DISK);
        $kept = array_filter($import->photos ?? [], fn (string $path) => $disk->exists($path));

        return array_values(array_map(fn (string $path) => $disk->path($path), $kept));
    }

    /**
     * Delete the photos of the import, which keeps their number.
     */
    public function delete(RecipeImport $import): void
    {
        Storage::disk(self::DISK)->deleteDirectory($this->directory($import));
    }

    /**
     * Delete the photos of imports that failed a while ago and were not
     * tried again.
     */
    public function prune(): void
    {
        RecipeImport::whereNotNull('photos')
            ->where('status', ImportStatus::Failed)
            ->where('updated_at', '<', now()->subDays(self::KEEP_FAILED_DAYS))
            ->each(fn (RecipeImport $import) => $this->delete($import));
    }

    private function directory(RecipeImport $import): string
    {
        return self::DIRECTORY."/{$import->id}";
    }
}
