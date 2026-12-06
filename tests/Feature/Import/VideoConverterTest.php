<?php

namespace Tests\Feature\Import;

use App\Models\Recipe;
use App\Services\Recipes\VideoConverter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VideoConverterTest extends TestCase
{
    use RefreshDatabase;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = storage_path('app/imports/converter-test');
        File::ensureDirectoryExists($this->directory);
        File::put("{$this->directory}/video.mp4", 'video-bytes');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_a_video_every_client_plays_is_left_as_it_is(): void
    {
        $this->fakeTools(['hevc'], ['aac']);

        $this->assertSame("{$this->directory}/video.mp4", app(VideoConverter::class)->playable("{$this->directory}/video.mp4"));
        Process::assertDidntRun(fn (PendingProcess $process) => $process->command[0] === 'ffmpeg');
    }

    public function test_only_the_sound_is_converted_when_the_picture_plays(): void
    {
        $this->fakeTools(['h264'], ['opus']);

        $this->assertSame("{$this->directory}/playable.mp4", app(VideoConverter::class)->playable("{$this->directory}/video.mp4"));
        Process::assertRan(fn (PendingProcess $process) => $process->command[0] === 'ffmpeg'
            && $this->follows($process->command, '-c:v', 'copy')
            && $this->follows($process->command, '-c:a', 'aac'));
    }

    public function test_a_picture_phones_cannot_show_is_converted(): void
    {
        $this->fakeTools(['vp9'], ['aac']);

        app(VideoConverter::class)->playable("{$this->directory}/video.mp4");

        Process::assertRan(fn (PendingProcess $process) => $process->command[0] === 'ffmpeg'
            && $this->follows($process->command, '-c:v', 'libx264')
            && $this->follows($process->command, '-c:a', 'copy'));
    }

    public function test_the_video_stays_when_it_cannot_be_read_or_converted(): void
    {
        Process::fake(['*' => Process::result(exitCode: 1)]);
        $this->assertSame("{$this->directory}/video.mp4", app(VideoConverter::class)->playable("{$this->directory}/video.mp4"));

        $this->fakeTools(['av1'], ['opus'], converts: false);
        $this->assertSame("{$this->directory}/video.mp4", app(VideoConverter::class)->playable("{$this->directory}/video.mp4"));
    }

    public function test_kept_videos_are_converted_for_all_their_recipes(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('videos/old.mp4', 'video-bytes');
        $recipes = Recipe::factory()->count(2)->create(['video_path' => 'videos/old.mp4']);
        $this->fakeTools(['av1'], ['opus']);

        $this->artisan('recipes:convert-videos')->assertSuccessful();

        $path = $recipes[0]->refresh()->video_path;
        $this->assertNotSame('videos/old.mp4', $path);
        $this->assertSame($path, $recipes[1]->refresh()->video_path);
        $this->assertSame('converted-bytes', Storage::disk('public')->get($path));
        Storage::disk('public')->assertMissing('videos/old.mp4');
    }

    /**
     * Fake ffprobe reporting the codecs for the download and those of a
     * converted file for everything else, and ffmpeg writing its target.
     *
     * @param  list<string>  $video
     * @param  list<string>  $audio
     */
    private function fakeTools(array $video, array $audio, bool $converts = true): void
    {
        Process::fake(function (PendingProcess $process) use ($video, $audio, $converts) {
            $command = $process->command;

            if ($command[0] === 'ffprobe') {
                [$video, $audio] = str_ends_with(end($command), 'playable.mp4') ? [['h264'], ['aac']] : [$video, $audio];

                return Process::result(json_encode(['streams' => [
                    ...array_map(fn (string $codec) => ['codec_type' => 'video', 'codec_name' => $codec], $video),
                    ...array_map(fn (string $codec) => ['codec_type' => 'audio', 'codec_name' => $codec], $audio),
                ]]));
            }

            if ($converts) {
                File::put(end($command), 'converted-bytes');
            }

            return Process::result(exitCode: $converts ? 0 : 1);
        });
    }

    /**
     * @param  list<string>  $command
     */
    private function follows(array $command, string $option, string $value): bool
    {
        return ($command[array_search($option, $command, true) + 1] ?? null) === $value;
    }
}
