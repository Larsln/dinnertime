<?php

namespace Tests\Feature\Import;

use App\Enums\ImportError;
use App\Enums\ImportStatus;
use App\Jobs\EnrichProduct;
use App\Jobs\ImportRecipe;
use App\Models\RecipeImport;
use App\Models\User;
use App\Services\Ai\GeminiClient;
use App\Services\Import\ImportPhotos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCatalog;
use Tests\TestCase;

class PhotoImportTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    /**
     * Recipes the faked AI answers with.
     *
     * @var list<array<string, mixed>>
     */
    private array $answer = [];

    private bool $isAiFaked = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Sleep::fake();
        Storage::fake('public');
        Storage::fake('local');
        Http::preventStrayRequests();
        Process::preventStrayProcesses();
        Queue::fake([EnrichProduct::class]);
        config(['services.gemini.key' => 'secret', 'services.gemini.base_url' => 'https://gemini.test']);
        Sanctum::actingAs(User::factory()->create());
    }

    public function test_photos_of_several_pages_become_one_recipe_per_dish(): void
    {
        $this->fakeGemini([
            [...$this->draft(), 'title' => 'Linsensuppe', 'cover_photo' => 2, 'cover_box' => [100, 0, 600, 1000]],
            [...$this->draft(), 'title' => 'Apfelkuchen', 'cover_photo' => null, 'cover_box' => []],
        ]);
        Process::fake(function (PendingProcess $process) {
            File::put(end($process->command), 'jpeg-bytes');

            return Process::result();
        });

        $this->upload([$this->page(), $this->page()], ['dish_count' => 2])
            ->assertAccepted()
            ->assertJsonPath('data.url', null)
            ->assertJsonPath('data.photo_count', 2);

        [$soup, $cake] = RecipeImport::sole()->recipes;
        $this->assertSame(['Linsensuppe', 'Apfelkuchen'], [$soup->title, $cake->title]);
        $this->assertNull($soup->source_url);
        $this->assertNull($soup->source_platform);
        $this->assertSame('jpeg-bytes', Storage::disk('public')->get($soup->cover_image_path));
        $this->assertNull($cake->cover_image_path);
        Process::assertRan(fn (PendingProcess $process) => in_array('crop=400:150:0:30', $process->command, true));
        $this->assertSame([], Storage::disk('local')->allFiles('import-photos'));

        Http::assertSent(function (Request $request) {
            $parts = $request['contents'][0]['parts'] ?? [];

            return str_contains($request->url(), ':generateContent')
                && array_column($parts, 'text') === ['Photo 1:', 'Photo 2:', $parts[4]['text']]
                && isset($parts[1]['fileData'], $parts[3]['fileData'])
                && str_contains($parts[4]['text'], 'exactly 2 dishes')
                && str_contains($parts[4]['text'], 'continues on the next page')
                && isset($request['generationConfig']['responseSchema']['properties']['recipes']['items']['properties']['cover_box']);
        });
    }

    public function test_a_picture_that_is_too_small_is_not_used_as_cover(): void
    {
        $this->fakeGemini([[...$this->draft(), 'cover_photo' => 1, 'cover_box' => [0, 0, 50, 1000]]]);

        $this->upload([$this->page()])->assertAccepted();

        $this->assertNull(RecipeImport::sole()->recipes->sole()->cover_image_path);
        Process::assertNothingRan();
    }

    public function test_photos_of_a_failed_import_are_kept_for_a_retry_and_removed_later(): void
    {
        $this->fakeGemini([]);

        $id = $this->upload([$this->page()])->json('data.id');
        $this->getJson("/api/v1/imports/{$id}")
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error', ImportError::NoRecipeFound->value);
        $this->assertCount(1, Storage::disk('local')->allFiles('import-photos'));

        $this->fakeGemini([$this->photoDraft()]);
        $this->postJson("/api/v1/imports/{$id}/retry")->assertAccepted();
        $this->assertSame(ImportStatus::Completed, RecipeImport::sole()->status);

        $failed = RecipeImport::create(['photos' => ['import-photos/9/01.png'], 'status' => ImportStatus::Failed]);
        Storage::disk('local')->put("import-photos/{$failed->id}/01.png", 'x');
        $this->travel(15)->days();
        app(ImportPhotos::class)->prune();
        ImportRecipe::dispatchSync($failed);

        $this->assertSame([], Storage::disk('local')->allFiles('import-photos'));
        $this->assertSame(ImportError::PhotosGone, $failed->refresh()->error);
    }

    public function test_only_a_few_images_are_taken_and_only_with_ai(): void
    {
        $this->upload([])->assertJsonValidationErrors('photos');
        $this->upload(array_fill(0, 13, $this->page()))->assertJsonValidationErrors('photos');
        $this->upload([UploadedFile::fake()->create('recipe.pdf', 10, 'application/pdf')])->assertJsonValidationErrors('photos.0');

        config(['services.gemini.key' => null]);
        $this->app->forgetInstance(GeminiClient::class);

        $this->upload([$this->page()])->assertUnprocessable();
        $this->assertSame(0, RecipeImport::count());
    }

    /**
     * @param  list<UploadedFile>  $photos
     * @param  array<string, mixed>  $fields
     */
    private function upload(array $photos, array $fields = []): TestResponse
    {
        return $this->post('/api/v1/imports/photos', ['photos' => $photos, ...$fields], ['Accept' => 'application/json']);
    }

    /**
     * @return array<string, mixed>
     */
    private function photoDraft(): array
    {
        return [...$this->draft(), 'cover_photo' => null, 'cover_box' => []];
    }

    /**
     * @return array<string, mixed>
     */
    private function draft(): array
    {
        return [
            'title' => 'Pfannkuchen',
            'description' => 'Dünne Pfannkuchen nach Omas Karte.',
            'servings' => 4,
            'yield_text' => null,
            'prep_minutes' => 10,
            'cook_minutes' => 20,
            'ingredients' => [
                ['section' => null, 'name' => 'Weizenmehl', 'quantity' => 250, 'unit' => 'gram', 'note' => null, 'is_estimated' => false],
            ],
            'steps' => [['section' => null, 'text' => '{250} g Mehl mit Milch und Eiern verrühren und ausbacken.']],
            'tools' => ['Pfanne'],
            'meals' => ['dinner'],
            'course' => 'main',
            'side_kind' => null,
            'side_options' => [],
            'tags' => [],
            'cover_seconds' => [],
        ];
    }

    /**
     * White page of 400 by 300 pixels as PNG.
     */
    private function page(): UploadedFile
    {
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $rows = str_repeat("\0".str_repeat("\xff\xff\xff", 400), 300);

        return UploadedFile::fake()->createWithContent('page.png', "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', 400, 300, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress($rows))
            .$chunk('IEND', ''));
    }

    /**
     * @param  list<array<string, mixed>>  $recipes
     */
    private function fakeGemini(array $recipes): void
    {
        $this->answer = $recipes;

        if ($this->isAiFaked) {
            return;
        }

        $this->isAiFaked = true;

        $file = ['name' => 'files/abc', 'uri' => 'https://gemini.test/files/abc', 'mimeType' => 'image/png', 'state' => 'ACTIVE'];

        Http::fake([
            'gemini.test/upload/v1beta/files' => Http::response([], headers: ['X-Goog-Upload-URL' => 'https://gemini.test/upload/session']),
            'gemini.test/upload/session' => Http::response(['file' => $file]),
            'gemini.test/v1beta/files/abc' => Http::response($file),
            'gemini.test/v1beta/models/*' => fn () => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['recipes' => $this->answer])]]]]]]),
        ]);
    }
}
