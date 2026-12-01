<?php

namespace Tests\Feature\Planning;

use App\Enums\MealType;
use App\Models\MealPlanEntry;
use App\Models\PantryItem;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCatalog;
use Tests\TestCase;

class PostponedMealTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Sanctum::actingAs(User::factory()->create());
    }

    public function test_it_names_stock_that_expires_before_the_new_day(): void
    {
        $cream = $this->product('Sahne', [200], ['shelf_life_opened_days' => 3]);
        $mince = $this->product('Hackfleisch', [500]);
        $rice = $this->product('Reis', [500]);
        $meal = $this->plan('2026-11-16', $this->recipe('Auflauf', [[$cream, 100, 'gram'], [$mince, 300, 'gram'], [$rice, 100, 'gram']]));
        PantryItem::create(['product_id' => $cream->id, 'amount' => 150, 'opened_on' => '2026-11-15']);
        PantryItem::create(['product_id' => $mince->id, 'amount' => 500, 'expires_on' => '2026-11-17']);
        PantryItem::create(['product_id' => $rice->id, 'amount' => 500]);

        $this->getJson("/api/v1/meal-plan/{$meal->id}/spoilage?date=2026-11-17")->assertOk()->assertExactJson(['data' => []]);
        $this->getJson("/api/v1/meal-plan/{$meal->id}/spoilage?date=2026-11-19")->assertOk()->assertExactJson(['data' => [
            ['product_id' => $mince->id, 'name' => 'Hackfleisch', 'expires_on' => '2026-11-17'],
            ['product_id' => $cream->id, 'name' => 'Sahne', 'expires_on' => '2026-11-18'],
        ]]);
    }

    public function test_it_names_a_bought_package_another_meal_opens_earlier(): void
    {
        $cream = $this->product('Sahne', [200], ['shelf_life_opened_days' => 3]);
        $beans = $this->product('Bohnen', [400], ['shelf_life_opened_days' => 3]);
        $this->plan('2026-11-16', $this->recipe('Lasagne', [[$cream, 100, 'gram']]));
        $soup = $this->plan('2026-11-17', $this->recipe('Suppe', [[$cream, 100, 'gram'], [$beans, 400, 'gram']]));
        $items = $this->postJson('/api/v1/shopping-lists', ['from' => '2026-11-16', 'to' => '2026-11-22'])->json('data.items');

        $this->getJson("/api/v1/meal-plan/{$soup->id}/spoilage?date=2026-11-21")->assertExactJson(['data' => []]);

        foreach ($items as $item) {
            $this->patchJson("/api/v1/shopping-list-items/{$item['id']}", ['checked' => true])->assertOk();
        }

        $this->getJson("/api/v1/meal-plan/{$soup->id}/spoilage?date=2026-11-19")->assertExactJson(['data' => []]);
        $this->getJson("/api/v1/meal-plan/{$soup->id}/spoilage?date=2026-11-21")->assertExactJson(['data' => [
            ['product_id' => $cream->id, 'name' => 'Sahne', 'expires_on' => '2026-11-19'],
        ]]);
        $this->assertSame('2026-11-17', $soup->refresh()->date->toDateString());
    }

    public function test_it_asks_for_the_day(): void
    {
        $meal = $this->plan('2026-11-16', $this->recipe('Suppe', []));

        $this->getJson("/api/v1/meal-plan/{$meal->id}/spoilage")->assertUnprocessable();
    }

    private function plan(string $date, Recipe $recipe): MealPlanEntry
    {
        return MealPlanEntry::create(['date' => $date, 'meal' => MealType::Dinner, 'recipe_id' => $recipe->id, 'servings' => 2]);
    }
}
