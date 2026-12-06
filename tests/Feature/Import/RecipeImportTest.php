<?php

namespace Tests\Feature\Import;

use App\Enums\Course;
use App\Enums\ImportError;
use App\Enums\ImportStatus;
use App\Enums\ReviewStatus;
use App\Enums\SourcePlatform;
use App\Jobs\EnrichProduct;
use App\Jobs\ImportRecipe;
use App\Models\Recipe;
use App\Models\RecipeImport;
use App\Models\Tool;
use App\Models\User;
use App\Services\Ai\GeminiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCatalog;
use Tests\TestCase;

class RecipeImportTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    private const string VIDEO_URL = 'https://vm.tiktok.com/ZNabc123/';

    private const string RESOLVED_URL = 'https://www.tiktok.com/@koch/video/7668426929069903137';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Sleep::fake();
        Storage::fake('public');
        Http::preventStrayRequests();
        Process::preventStrayProcesses();
        config(['services.gemini.key' => 'secret', 'services.gemini.base_url' => 'https://gemini.test']);
        Sanctum::actingAs(User::factory()->create());
    }

    public function test_it_queues_an_import_and_reports_its_outcome(): void
    {
        Queue::fake();

        $id = $this->postJson('/api/v1/imports', ['url' => self::VIDEO_URL])
            ->assertAccepted()
            ->assertJsonPath('data.status', 'pending')
            ->json('data.id');

        Queue::assertPushedOn('imports', ImportRecipe::class);
        $this->getJson("/api/v1/imports/{$id}")->assertJsonPath('data.url', self::VIDEO_URL);
        $this->getJson('/api/v1/imports')->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/imports', ['url' => 'ftp://example.com/x'])->assertUnprocessable();
    }

    public function test_a_video_becomes_a_recipe_with_products_and_cover(): void
    {
        Queue::fake([EnrichProduct::class]);
        $soySauce = $this->product('Sojasoße');
        $soySauce->aliases()->create(['name' => 'Sojasauce']);
        Tool::create(['name' => 'Airfryer']);
        $this->fakeVideoTools();
        $this->fakeGemini(['recipes' => [$this->draft()]]);

        $import = $this->runImport(self::VIDEO_URL);

        $this->assertSame(ImportStatus::Completed, $import->status);
        $recipe = $import->recipes->sole()->load('ingredients.product', 'ingredients.unit', 'steps', 'tags', 'tools');
        $this->assertSame('Hot-Honey Chicken Tenders', $recipe->title);
        $this->assertSame(SourcePlatform::Tiktok, $recipe->source_platform);
        $this->assertSame('7668426929069903137', $recipe->source_video_id);
        $this->assertSame(self::RESOLVED_URL, $recipe->source_url);
        $this->assertSame('Rezept in der Caption #fyp', $recipe->source_caption);
        Process::assertRan(fn (PendingProcess $process) => $process->command[0] === 'yt-dlp'
            && in_array('all,-generic', $process->command, true));
        $this->assertFalse($recipe->meal_tags_locked);
        $this->assertSame(Course::Main, $recipe->course);
        $this->assertEqualsCanonicalizing(['dinner', 'quick'], $recipe->tags->pluck('key')->all());
        $this->assertSame(['Airfryer', 'Backblech'], $recipe->tools->pluck('name')->all());
        $this->assertSame(2, Tool::count());
        $this->assertSame(['Soße', null], $recipe->steps->pluck('section')->all());

        [$sauce, $chicken] = $recipe->ingredients;
        $this->assertTrue($sauce->product->is($soySauce));
        $this->assertSame('tablespoon', $sauce->unit->key);
        $this->assertSame('Soße', $sauce->section);
        $this->assertTrue($sauce->is_estimated);
        $this->assertSame('Hähnchenbrustfilet', $chicken->product->name);
        $this->assertSame(ReviewStatus::Suggested, $chicken->product->status);
        $this->assertNull($chicken->unit);

        Storage::disk('public')->assertExists($recipe->cover_image_path);
        Storage::disk('public')->assertExists($recipe->video_path);
        $this->assertSame('video-bytes', Storage::disk('public')->get($recipe->video_path));
        $this->getJson("/api/v1/recipes/{$recipe->id}")->assertJsonPath('data.video_url', asset("storage/{$recipe->video_path}"))
            ->assertJsonPath('data.source_caption', 'Rezept in der Caption #fyp');
        Queue::assertPushed(EnrichProduct::class, 2);
        $this->assertSame([], File::directories(storage_path('app/imports')));

        Http::assertSent(fn (Request $request) => str_contains($request->url(), ':generateContent')
            && isset($request['contents'][0]['parts'][0]['fileData'])
            && str_contains($request['contents'][0]['parts'][1]['text'], 'Rezept in der Caption'));
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_contains($request->url(), 'files/abc'));
    }

    public function test_a_video_with_several_dishes_becomes_one_recipe_per_dish(): void
    {
        Queue::fake([EnrichProduct::class]);
        $this->fakeVideoTools();
        $this->fakeGemini(['recipes' => [
            $this->draft(),
            [...$this->draft(), 'title' => 'Mango-Lassi', 'course' => 'drink', 'cover_seconds' => []],
        ]]);

        $import = $this->runImport(self::VIDEO_URL, 2);

        $this->assertSame(ImportStatus::Completed, $import->status);
        $this->assertSame(['Hot-Honey Chicken Tenders', 'Mango-Lassi'], $import->recipes->pluck('title')->all());
        $this->assertSame(['7668426929069903137'], $import->recipes->pluck('source_video_id')->unique()->all());
        $this->assertNotNull($import->recipes[0]->cover_image_path);
        $this->assertNull($import->recipes[1]->cover_image_path);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), ':generateContent')
            && str_contains($request['contents'][0]['parts'][1]['text'] ?? '', 'exactly 2 dishes'));

        $this->getJson("/api/v1/imports/{$import->id}")
            ->assertJsonPath('data.dish_count', 2)
            ->assertJsonPath('data.recipe.title', 'Hot-Honey Chicken Tenders')
            ->assertJsonPath('data.recipes.1.title', 'Mango-Lassi');

        $this->postJson('/api/v1/imports', ['url' => self::RESOLVED_URL])
            ->assertOk()
            ->assertJsonCount(2, 'data.recipes');
        $this->assertSame(2, Recipe::count());
    }

    public function test_recipes_of_one_video_share_its_copy_until_the_last_is_deleted(): void
    {
        Queue::fake([EnrichProduct::class]);
        $this->fakeVideoTools();
        $this->fakeGemini(['recipes' => [$this->draft(), [...$this->draft(), 'title' => 'Mango-Lassi', 'cover_seconds' => []]]]);
        [$first, $second] = $this->runImport(self::VIDEO_URL, 2)->recipes;

        $this->assertSame($first->video_path, $second->video_path);
        $this->deleteJson("/api/v1/recipes/{$first->id}")->assertNoContent();
        Storage::disk('public')->assertExists($second->video_path);

        $this->deleteJson("/api/v1/recipes/{$second->id}")->assertNoContent();
        Storage::disk('public')->assertMissing($second->video_path);
    }

    public function test_videos_are_not_kept_when_that_is_turned_off_or_they_are_too_large(): void
    {
        Queue::fake([EnrichProduct::class]);
        $this->fakeVideoTools();
        $this->fakeGemini(['recipes' => [$this->draft()]]);
        config(['services.ytdlp.max_video_mb' => 0]);

        $this->assertNull($this->runImport(self::VIDEO_URL)->recipes->sole()->video_path);
    }

    public function test_videos_of_earlier_imports_can_be_fetched(): void
    {
        $recipes = Recipe::factory()->count(2)->create(['source_platform' => SourcePlatform::Tiktok, 'source_url' => self::RESOLVED_URL]);
        Recipe::factory()->create(['source_platform' => SourcePlatform::Web, 'source_url' => 'https://example.com/rezept']);
        $this->fakeVideoTools();

        $this->artisan('recipes:fetch-missing-videos')->assertSuccessful();

        $path = $recipes[0]->refresh()->video_path;
        Storage::disk('public')->assertExists($path);
        $this->assertSame($path, $recipes[1]->refresh()->video_path);
        $this->assertSame(1, Recipe::whereNull('video_path')->count());
    }

    public function test_the_number_of_dishes_is_stored_with_the_import(): void
    {
        Queue::fake();

        $this->postJson('/api/v1/imports', ['url' => self::VIDEO_URL, 'dish_count' => 3])
            ->assertAccepted()
            ->assertJsonPath('data.dish_count', 3)
            ->assertJsonPath('data.recipes', []);
        $this->postJson('/api/v1/imports', ['url' => self::VIDEO_URL])->assertAccepted()->assertJsonPath('data.dish_count', null);
        $this->postJson('/api/v1/imports', ['url' => self::VIDEO_URL, 'dish_count' => 0])->assertUnprocessable();
        $this->postJson('/api/v1/imports', ['url' => self::VIDEO_URL, 'dish_count' => 11])->assertUnprocessable();
    }

    public function test_a_running_import_reports_its_stage(): void
    {
        $stages = [];
        RecipeImport::updated(function (RecipeImport $import) use (&$stages) {
            $stages[] = $import->stage?->value;
        });
        Queue::fake([EnrichProduct::class]);
        $this->fakeVideoTools();
        $this->fakeGemini(['recipes' => [$this->draft()]]);

        $import = $this->runImport(self::VIDEO_URL);

        $this->assertSame(['downloading', 'analyzing', 'saving'], array_values(array_unique(array_filter($stages))));
        $this->assertNull($import->stage);
        $this->getJson("/api/v1/imports/{$import->id}")->assertJsonPath('data.stage', null);
    }

    public function test_waiting_answers_once_the_import_is_finished(): void
    {
        $import = RecipeImport::create(['url' => self::VIDEO_URL, 'status' => ImportStatus::Processing, 'stage' => 'analyzing']);
        Sleep::whenFakingSleep(function () use ($import) {
            RecipeImport::whereKey($import->id)->update(['status' => ImportStatus::Failed, 'stage' => null, 'error' => ImportError::NoRecipeFound]);
        });

        $this->getJson("/api/v1/imports/{$import->id}/wait")
            ->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error', 'no_recipe_found');

        Sleep::assertSleptTimes(1);
    }

    public function test_waiting_for_a_finished_import_answers_at_once(): void
    {
        $import = RecipeImport::create(['url' => self::VIDEO_URL, 'status' => ImportStatus::Completed]);

        $this->getJson("/api/v1/imports/{$import->id}/wait")->assertOk()->assertJsonPath('data.status', 'completed');

        Sleep::assertNeverSlept();
    }

    public function test_a_video_imported_before_is_not_imported_again(): void
    {
        $existing = Recipe::factory()->create([
            'source_platform' => SourcePlatform::Tiktok,
            'source_video_id' => '7668426929069903137',
        ]);
        $this->fakeVideoTools();

        $this->postJson('/api/v1/imports', ['url' => self::RESOLVED_URL])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.recipe.id', $existing->id);

        $import = $this->runImport(self::VIDEO_URL);

        $this->assertTrue($import->recipes->sole()->is($existing));
        $this->assertSame(1, Recipe::count());
        Http::assertNothingSent();
    }

    public function test_it_explains_why_an_import_failed(): void
    {
        $this->fakeVideoTools();
        $this->fakeGemini(['recipes' => []]);

        $import = $this->runImport(self::VIDEO_URL);

        $this->assertSame(ImportError::NoRecipeFound, $import->status === ImportStatus::Failed ? $import->error : null);
        $this->getJson("/api/v1/imports/{$import->id}", ['Accept-Language' => 'de'])
            ->assertJsonPath('data.error', 'no_recipe_found')
            ->assertJsonPath('data.error_message', 'Es wurde kein Rezept gefunden.');
        $this->assertSame(0, Recipe::count());
    }

    public function test_a_failed_download_is_retried_and_reported(): void
    {
        Process::fake(['*' => Process::result(errorOutput: 'HTTP Error 403', exitCode: 1)]);

        $import = $this->runImport(self::VIDEO_URL);

        $this->assertSame(ImportError::DownloadFailed, $import->error);
        Process::assertRanTimes(fn (PendingProcess $process) => in_array('--dump-single-json', $process->command), 3);

        Queue::fake();
        $this->postJson("/api/v1/imports/{$import->id}/retry")->assertAccepted()->assertJsonPath('data.status', 'pending');
        $this->postJson("/api/v1/imports/{$import->id}/retry")->assertConflict();
    }

    public function test_a_blocked_ai_answer_fails_the_import(): void
    {
        $this->fakeVideoTools();
        Http::fake([
            'gemini.test/upload/*' => Http::response(['file' => $this->geminiFile()], headers: ['X-Goog-Upload-URL' => 'https://gemini.test/upload/session']),
            'gemini.test/v1beta/models/*' => Http::response(['promptFeedback' => ['blockReason' => 'PROHIBITED_CONTENT']]),
            'gemini.test/*' => Http::response([]),
        ]);

        $this->assertSame(ImportError::AiFailed, $this->runImport(self::VIDEO_URL)->error);
    }

    public function test_a_web_page_becomes_a_recipe(): void
    {
        Queue::fake([EnrichProduct::class]);
        Http::fake([
            'blog.test/lasagne' => Http::response('<html><head><meta property="og:image" content="https://blog.test/cover.jpg">'
                .'<script type="application/ld+json">{"@type":"Recipe","name":"Lasagne"}</script><style>p{}</style></head>'
                .'<body><p>Die beste Lasagne</p></body></html>'),
            'blog.test/cover.jpg' => Http::response('jpeg-bytes', headers: ['Content-Type' => 'image/jpeg']),
            'gemini.test/*' => Http::response($this->geminiAnswer(['recipes' => [[...$this->draft(), 'cover_seconds' => []]]])),
        ]);

        $import = $this->runImport('https://blog.test/lasagne');

        $this->assertSame(ImportStatus::Completed, $import->status);
        $recipe = $import->recipes->sole();
        $this->assertSame(SourcePlatform::Web, $recipe->source_platform);
        $this->assertMatchesRegularExpression("~^covers/{$recipe->id}-[a-z0-9]+\.jpg$~", $recipe->cover_image_path);
        Storage::disk('public')->assertExists($recipe->cover_image_path);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), ':generateContent')
            && str_contains($request['contents'][0]['parts'][0]['text'], '"@type":"Recipe"')
            && str_contains($request['contents'][0]['parts'][0]['text'], 'Die beste Lasagne')
            && ! str_contains($request['contents'][0]['parts'][0]['text'], 'p{}'));

        $this->assertTrue($this->runImport('https://blog.test/lasagne')->recipes->sole()->is($recipe));
    }

    public function test_without_an_ai_key_the_link_is_kept_as_an_empty_recipe(): void
    {
        config(['services.gemini.key' => null]);
        $this->app->forgetInstance(GeminiClient::class);

        $import = $this->runImport(self::RESOLVED_URL);

        $this->assertSame(ImportStatus::Completed, $import->status);
        $this->assertSame('www.tiktok.com', $import->recipes->sole()->title);
        $this->assertSame('7668426929069903137', $import->recipes->sole()->source_video_id);
        Http::assertNothingSent();
    }

    private function runImport(string $url, ?int $dishCount = null): RecipeImport
    {
        $import = RecipeImport::create(['url' => $url, 'dish_count' => $dishCount]);

        ImportRecipe::dispatchSync($import);

        return $import->refresh();
    }

    /**
     * Fake yt-dlp and ffmpeg. The download writes a file where yt-dlp
     * would, frame extraction writes the requested image.
     */
    private function fakeVideoTools(): void
    {
        Process::fake(function (PendingProcess $process) {
            $command = $process->command;

            if (in_array('--dump-single-json', $command)) {
                return Process::result(json_encode([
                    'id' => '7668426929069903137',
                    'webpage_url' => self::RESOLVED_URL,
                    'description' => 'Rezept in der Caption #fyp',
                ]));
            }

            if ($command[0] === 'yt-dlp') {
                File::put(str_replace('%(ext)s', 'mp4', $command[array_search('--output', $command) + 1]), 'video-bytes');

                return Process::result();
            }

            if (in_array('-frames:v', $command)) {
                File::put(end($command), 'jpeg-bytes');

                return Process::result();
            }

            return Process::result("frame:0 pts:1 pts_time:0.1\nlavfi.blur=9.5\nframe:1 pts:2 pts_time:0.4\nlavfi.blur=2.5\n");
        });
    }

    /**
     * @param  array<string, mixed>  $answer
     */
    private function fakeGemini(array $answer): void
    {
        Http::fake([
            'gemini.test/upload/v1beta/files' => Http::response([], headers: ['X-Goog-Upload-URL' => 'https://gemini.test/upload/session']),
            'gemini.test/upload/session' => Http::response(['file' => [...$this->geminiFile(), 'state' => 'PROCESSING']]),
            'gemini.test/v1beta/files/abc' => Http::response($this->geminiFile()),
            'gemini.test/v1beta/models/gemini-3.8-flash*' => Http::response($this->geminiAnswer($answer)),
            'gemini.test/v1beta/models/gemini-3.5-flash-lite*' => Http::response($this->geminiAnswer(['index' => 1])),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function geminiFile(): array
    {
        return ['name' => 'files/abc', 'uri' => 'https://gemini.test/files/abc', 'mimeType' => 'video/mp4', 'state' => 'ACTIVE'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function geminiAnswer(array $data): array
    {
        return ['candidates' => [['content' => ['parts' => [['text' => json_encode($data)]]]]]];
    }

    /**
     * @return array<string, mixed>
     */
    private function draft(): array
    {
        return [
            'title' => 'Hot-Honey Chicken Tenders',
            'description' => 'Knusprige Tenders mit scharfem Honig.',
            'servings' => 2,
            'yield_text' => null,
            'prep_minutes' => 15,
            'cook_minutes' => 12,
            'ingredients' => [
                ['section' => 'Soße', 'name' => 'sojasauce', 'quantity' => 2, 'unit' => 'tablespoon', 'note' => null, 'is_estimated' => true],
                ['section' => null, 'name' => 'Hähnchenbrustfilet', 'quantity' => 2, 'unit' => null, 'note' => 'in Streifen', 'is_estimated' => false],
            ],
            'steps' => [
                ['section' => 'Soße', 'text' => 'Sojasoße und Honig verrühren.'],
                ['section' => null, 'text' => 'Tenders 12 Minuten im Airfryer garen.'],
            ],
            'tools' => ['airfryer', 'Backblech'],
            'meals' => ['dinner'],
            'course' => 'main',
            'tags' => ['quick'],
            'cover_seconds' => [3.5, 12],
        ];
    }
}
