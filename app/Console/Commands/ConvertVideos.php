<?php

namespace App\Console\Commands;

use App\Models\Recipe;
use App\Services\Recipes\VideoStore;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

#[Signature('recipes:convert-videos')]
#[Description('Convert kept videos that phones and Safari play without sound or not at all')]
class ConvertVideos extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(VideoStore $videos): int
    {
        $paths = Recipe::whereNotNull('video_path')->distinct()->orderBy('video_path')->pluck('video_path');
        $converted = 0;

        foreach ($paths as $path) {
            $directory = storage_path('app/imports/'.Str::uuid());
            File::ensureDirectoryExists($directory);

            try {
                $changed = $videos->makePlayable($path, $directory);
            } finally {
                File::deleteDirectory($directory);
            }

            $converted += $changed ? 1 : 0;
            $this->components->twoColumnDetail($path, $changed ? 'converted' : 'kept');
        }

        $this->components->info("{$converted} of {$paths->count()} videos were converted.");

        return self::SUCCESS;
    }
}
