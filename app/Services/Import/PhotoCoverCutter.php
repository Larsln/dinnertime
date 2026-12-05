<?php

namespace App\Services\Import;

use App\Models\Recipe;
use App\Services\Recipes\CoverStore;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * Cuts the picture of a dish out of a photographed page and stores it as
 * cover of the recipe.
 */
class PhotoCoverCutter
{
    /**
     * Smallest share of the page a picture has to span in each direction.
     * Anything smaller is a vignette or a misreading.
     */
    private const float MIN_SHARE = 0.1;

    private const int BOX_SCALE = 1000;

    public function __construct(private readonly CoverStore $covers) {}

    /**
     * Store the picture the draft points to, if it names one.
     *
     * @param  list<string>  $photos  Paths of the photos in reading order.
     * @param  array<string, mixed>  $draft  Recipe as the AI returned it.
     */
    public function cut(Recipe $recipe, array $photos, array $draft): void
    {
        $photo = $photos[(int) ($draft['cover_photo'] ?? 0) - 1] ?? null;
        $box = array_values($draft['cover_box'] ?? []);

        if ($photo === null || count($box) !== 4) {
            return;
        }

        [$top, $left, $bottom, $right] = array_map(
            fn (mixed $value) => max(0, min(self::BOX_SCALE, (int) $value)) / self::BOX_SCALE,
            $box,
        );

        if ($bottom - $top < self::MIN_SHARE || $right - $left < self::MIN_SHARE) {
            return;
        }

        [$width, $height] = getimagesize($photo) ?: [0, 0];
        $crop = implode(':', array_map(intval(...), [
            ($right - $left) * $width,
            ($bottom - $top) * $height,
            $left * $width,
            $top * $height,
        ]));

        $this->store($recipe, $photo, $crop);
    }

    /**
     * @param  string  $crop  Width, height, left and top of the picture in pixels, as ffmpeg takes them.
     */
    private function store(Recipe $recipe, string $photo, string $crop): void
    {
        $target = sys_get_temp_dir().'/'.Str::uuid().'.jpg';

        try {
            $result = Process::timeout(60)->run([
                'ffmpeg', '-hide_banner', '-loglevel', 'error', '-y',
                '-i', $photo,
                '-vf', "crop={$crop}",
                '-frames:v', '1', '-q:v', '3',
                $target,
            ]);

            if ($result->successful() && File::exists($target)) {
                $this->covers->put($recipe, File::get($target), 'jpg');
            }
        } finally {
            File::delete($target);
        }
    }
}
