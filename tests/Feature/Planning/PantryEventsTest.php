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

class PantryEventsTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    private const array PERIOD = ['from' => '2026-11-16', 'to' => '2026-11-22'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->travelTo('2026-11-16');
        Sanctum::actingAs(User::factory()->create());
    }

    public function test_it_names_the_rest_of_an_opened_package_nothing_planned_uses(): void
    {
        $cream = $this->product('Sahne', [200], ['shelf_life_opened_days' => 4]);
        $rice = $this->product('Reis', [500]);
        $milk = $this->product('Milch', [1000], ['shelf_life_opened_days' => 4]);
        $curry = $this->plan('2026-11-16', $this->recipe('Curry', [[$cream, 350, 'gram'], [$rice, 150, 'gram'], [$milk, 200, 'gram']]));
        $this->plan('2026-11-18', $this->recipe('Milchreis', [[$milk, 500, 'gram']]));
        PantryItem::create(['product_id' => $cream->id, 'amount' => 400]);
        PantryItem::create(['product_id' => $rice->id, 'amount' => 500]);
        PantryItem::create(['product_id' => $milk->id, 'amount' => 1000]);

        $this->getJson("/api/v1/meal-plan/{$curry->id}/rests")->assertOk()->assertExactJson(['data' => [
            ['product_id' => $cream->id, 'name' => 'Sahne', 'base_unit' => 'g', 'amount' => 50],
        ]]);
        $this->assertSame(400.0, PantryItem::where('product_id', $cream->id)->sole()->amount);
    }

    public function test_a_rest_that_was_used_up_leaves_the_pantry_and_comes_back_with_the_meal(): void
    {
        $cream = $this->product('Sahne', [200], ['shelf_life_opened_days' => 4]);
        $rice = $this->product('Reis', [500]);
        $curry = $this->plan('2026-11-16', $this->recipe('Curry', [[$cream, 350, 'gram'], [$rice, 150, 'gram']]));
        PantryItem::create(['product_id' => $cream->id, 'amount' => 400]);
        PantryItem::create(['product_id' => $rice->id, 'amount' => 500]);

        $this->patchJson("/api/v1/meal-plan/{$curry->id}", ['cooked' => true, 'used_up_product_ids' => [$cream->id, $rice->id + 100]])->assertOk();

        $this->assertFalse(PantryItem::where('product_id', $cream->id)->exists());
        $this->assertSame(350.0, PantryItem::where('product_id', $rice->id)->sole()->amount);

        $this->patchJson("/api/v1/meal-plan/{$curry->id}", ['cooked' => false])->assertOk();

        $this->assertSame(400.0, (float) PantryItem::where('product_id', $cream->id)->sum('amount'));
        $this->assertSame(500.0, PantryItem::where('product_id', $rice->id)->sole()->amount);
    }

    public function test_a_product_that_is_missing_at_home_is_put_on_the_list(): void
    {
        $rice = $this->product('Reis', [500]);
        $salt = $this->product('Salz', [500], ['is_pantry_staple' => true]);
        $this->plan('2026-11-16', $this->recipe('Curry', [[$rice, 150, 'gram'], [$salt, 5, 'gram']]));
        PantryItem::create(['product_id' => $rice->id, 'amount' => 500]);
        $list = $this->postJson('/api/v1/shopping-lists', self::PERIOD)->assertJsonCount(0, 'data.items')->json('data');

        $this->postJson("/api/v1/shopping-lists/{$list['id']}/missing", ['product_id' => $rice->id])
            ->assertOk()
            ->assertJsonPath('data.items.0.product.name', 'Reis')
            ->assertJsonPath('data.items.0.is_manual', false);
        $this->assertSame(0, PantryItem::count());

        $this->postJson("/api/v1/shopping-lists/{$list['id']}/missing", ['product_id' => $salt->id])
            ->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.1.product.name', 'Salz')
            ->assertJsonPath('data.items.1.is_manual', true);
    }

    public function test_a_running_list_follows_the_stock(): void
    {
        $rice = $this->product('Reis', [500]);
        $this->plan('2026-11-16', $this->recipe('Curry', [[$rice, 150, 'gram']]));
        $this->postJson('/api/v1/shopping-lists', self::PERIOD)->assertJsonCount(1, 'data.items');

        $id = $this->postJson('/api/v1/pantry', ['product_id' => $rice->id, 'amount' => 200])->assertCreated()->json('data.id');
        $this->getJson('/api/v1/shopping-lists/current')->assertJsonCount(0, 'data.items');

        $this->deleteJson("/api/v1/pantry/{$id}")->assertNoContent();
        $this->getJson('/api/v1/shopping-lists/current')->assertJsonCount(1, 'data.items');
    }

    private function plan(string $date, Recipe $recipe): MealPlanEntry
    {
        return MealPlanEntry::create(['date' => $date, 'meal' => MealType::Dinner, 'recipe_id' => $recipe->id, 'servings' => 2]);
    }
}
