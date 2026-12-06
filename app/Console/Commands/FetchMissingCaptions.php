<?php

namespace App\Console\Commands;

use App\Enums\SourcePlatform;
use App\Models\Recipe;
use App\Services\Import\ImportFailedException;
use App\Services\Import\VideoDownloader;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('recipes:fetch-missing-captions')]
#[Description('Keep the caption of the video of recipes imported before captions were kept')]
class FetchMissingCaptions extends Command
{
    /**
     * Execute the console command. A video without a caption is stored
     * with an empty one, so it is not asked for again.
     */
    public function handle(VideoDownloader $downloader): int
    {
        $groups = Recipe::whereNull('source_caption')
            ->whereNotNull('source_url')
            ->whereIn('source_platform', [SourcePlatform::Tiktok, SourcePlatform::Instagram, SourcePlatform::Youtube])
            ->orderBy('id')
            ->get()
            ->groupBy('source_url');

        $fetched = 0;

        foreach ($groups as $url => $recipes) {
            try {
                $caption = trim((string) ($downloader->metadata((string) $url)['description'] ?? ''));
            } catch (ImportFailedException) {
                $this->components->twoColumnDetail($recipes->pluck('title')->join(', '), '<fg=yellow>not available</>');

                continue;
            }

            $recipes->each(fn (Recipe $recipe) => $recipe->update(['source_caption' => $caption]));
            $fetched++;
            $this->components->twoColumnDetail($recipes->pluck('title')->join(', '), $caption === '' ? 'no caption' : 'caption');
        }

        $this->components->info("The captions of {$fetched} of {$groups->count()} videos were fetched.");

        return self::SUCCESS;
    }
}
