<?php

namespace Tests\Feature\Planning;

use App\Models\Product;
use App\Models\Recipe;
use App\Models\Unit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCatalog;
use Tests\TestCase;

class HomemadeTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    private Product $tortillas;

    private Recipe $tacos;

    private Recipe $dough;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        CarbonImmutable::setTestNow('2026-11-16 12:00');
        Sanctum::actingAs(User::factory()->create(['name' => 'Anna']));

        $this->tortillas = $this->product('Tortillas', [400]);
        $this->tacos = $this->recipe('Tacos', [[$this->tortillas, 200, 'gram'], [$this->product('Hähnchen', [500]), 300, 'gram']]);
        $this->dough = $this->recipe('Weizentortillas', [[$this->product('Mehl', [1000]), 250, 'gram']]);
        $this->dough->update([
            'yields_product_id' => $this->tortillas->id,
            'yields_quantity' => 300,
            'yields_unit_id' => Unit::where('key', 'gram')->value('id'),
        ]);
    }

    public function test_a_recipe_says_which_product_it_yields(): void
    {
        $soup = $this->recipe('Suppe', []);

        $this->patchJson("/api/v1/recipes/{$soup->id}", ['yields_product_id' => $this->tortillas->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('yields_quantity');

        $this->patchJson("/api/v1/recipes/{$soup->id}", ['yields_product_id' => $this->tortillas->id, 'yields_quantity' => 8])
            ->assertOk()
            ->assertJsonPath('data.yields_product_id', $this->tortillas->id)
            ->assertJsonPath('data.yields_product.name', 'Tortillas')
            ->assertJsonPath('data.yields_quantity', 8);
    }

    public function test_a_dish_lists_the_ingredients_that_can_be_made_at_home(): void
    {
        $this->getJson("/api/v1/recipes/{$this->tacos->id}/homemade")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.product', ['id' => $this->tortillas->id, 'name' => 'Tortillas'])
            ->assertJsonPath('data.0.recipes.*.title', ['Weizentortillas']);

        $this->getJson("/api/v1/recipes/{$this->dough->id}/homemade")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_part_is_made_in_the_amount_the_meal_needs_and_shopped_for_in_place_of_the_product(): void
    {
        $meal = $this->plan($this->tacos, '2026-11-17', 3)->json('data.id');

        $this->assertEqualsCanonicalizing(['Tortillas', 'Hähnchen'], $this->shopping());

        $this->make($meal, $this->dough)
            ->assertCreated()
            ->assertJsonPath('data.parent_id', $meal)
            ->assertJsonPath('data.makes_product_id', $this->tortillas->id)
            ->assertJsonPath('data.date', '2026-11-17')
            ->assertJsonPath('data.eaters', null)
            ->assertJsonPath('data.portions', 2);

        $this->assertEqualsCanonicalizing(['Mehl', 'Hähnchen'], $this->shopping());
    }

    public function test_parts_follow_their_meal(): void
    {
        $soup = $this->recipe('Suppe', []);
        $meal = $this->plan($this->tacos, '2026-11-17', 3)->json('data.id');
        $part = $this->make($meal, $this->dough)->json('data.id');

        $this->patchJson("/api/v1/meal-plan/{$meal}", ['servings' => 6, 'date' => '2026-11-18'])->assertOk();
        $this->assertDatabaseHas('meal_plan_entries', ['id' => $part, 'date' => '2026-11-18', 'portions' => 4]);

        $this->patchJson("/api/v1/meal-plan/{$meal}", ['recipe_id' => $soup->id])->assertOk();
        $this->assertDatabaseMissing('meal_plan_entries', ['id' => $part]);
    }

    public function test_the_household_keeps_making_a_product_at_home_until_it_buys_it_again(): void
    {
        $first = $this->plan($this->tacos, '2026-11-17', 3)->json('data.id');
        $part = $this->make($first, $this->dough)->json('data.id');

        $second = $this->plan($this->tacos, '2026-11-19', 3)->json('data.id');
        $this->assertDatabaseHas('meal_plan_entries', ['parent_id' => $second, 'recipe_id' => $this->dough->id]);

        $this->deleteJson("/api/v1/meal-plan/{$part}")->assertNoContent();

        $third = $this->plan($this->tacos, '2026-11-20', 3)->json('data.id');
        $this->assertDatabaseMissing('meal_plan_entries', ['parent_id' => $third]);
        $this->assertDatabaseHas('meal_plan_entries', ['parent_id' => $second]);
    }

    public function test_a_meal_can_name_what_it_makes_at_home(): void
    {
        $this->getJson("/api/v1/recipes/{$this->tacos->id}/homemade")->assertJsonPath('data.0.chosen_recipe_id', null);

        $first = $this->postJson('/api/v1/meal-plan', ['date' => '2026-11-17', 'meal' => 'dinner', 'recipe_id' => $this->tacos->id, 'servings' => 3, 'homemade_recipe_ids' => [$this->dough->id]])
            ->assertCreated()
            ->json('data.id');

        $this->assertDatabaseHas('meal_plan_entries', ['parent_id' => $first, 'recipe_id' => $this->dough->id, 'portions' => 2]);
        $this->getJson("/api/v1/recipes/{$this->tacos->id}/homemade")->assertJsonPath('data.0.chosen_recipe_id', $this->dough->id);

        $this->patchJson("/api/v1/meal-plan/{$first}", ['homemade_recipe_ids' => []])->assertOk();

        $this->assertDatabaseMissing('meal_plan_entries', ['parent_id' => $first]);
        $this->assertEqualsCanonicalizing(['Tortillas', 'Hähnchen'], $this->shopping());
        $this->getJson("/api/v1/recipes/{$this->tacos->id}/homemade")->assertJsonPath('data.0.chosen_recipe_id', null);

        $this->postJson('/api/v1/meal-plan', ['date' => '2026-11-18', 'meal' => 'dinner', 'recipe_id' => $this->tacos->id, 'homemade_recipe_ids' => [$this->recipe('Suppe', [])->id]])
            ->assertUnprocessable();
        $this->assertDatabaseMissing('meal_plan_entries', ['date' => '2026-11-18']);
    }

    public function test_a_recipe_that_yields_nothing_the_dish_needs_is_refused(): void
    {
        $meal = $this->plan($this->tacos, '2026-11-17', 3)->json('data.id');
        $bread = $this->recipe('Brot', []);
        $bread->update(['yields_product_id' => $this->product('Brot')->id, 'yields_quantity' => 1]);

        $this->make($meal, $bread)->assertUnprocessable()->assertJsonValidationErrors('recipe_id');
        $this->make($meal, $this->recipe('Suppe', []))->assertUnprocessable();
    }

    private function plan(Recipe $recipe, string $date, int $servings): TestResponse
    {
        return $this->postJson('/api/v1/meal-plan', ['date' => $date, 'meal' => 'dinner', 'recipe_id' => $recipe->id, 'servings' => $servings])
            ->assertCreated();
    }

    private function make(int $entryId, Recipe $recipe): TestResponse
    {
        return $this->postJson("/api/v1/meal-plan/{$entryId}/homemade", ['recipe_id' => $recipe->id]);
    }

    /**
     * @return list<string>
     */
    private function shopping(): array
    {
        $list = $this->postJson('/api/v1/shopping-lists', ['from' => '2026-11-16', 'to' => '2026-11-22'])->json('data');

        return array_column(array_column($list['items'], 'product'), 'name');
    }
}
