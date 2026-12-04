<?php

namespace Tests\Feature\Planning;

use App\Enums\MealType;
use App\Enums\StockLevel;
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

    public function test_cooking_takes_what_the_household_says_it_really_used(): void
    {
        $cream = $this->product('Sahne', [200], ['shelf_life_opened_days' => 4]);
        $rice = $this->product('Reis', [500]);
        $beans = $this->product('Bohnen', [400]);
        $corn = $this->product('Mais', [300]);
        $recipe = $this->recipe('Curry', [[$cream, 350, 'gram'], [$rice, 150, 'gram'], [$beans, 200, 'gram'], [$corn, 100, 'gram']]);
        $curry = $this->plan('2026-11-16', $recipe);
        [$creamLine, $riceLine, $beanLine] = $recipe->ingredients->pluck('id')->all();

        foreach ([[$cream, 400], [$rice, 500], [$beans, 400], [$corn, 300]] as [$product, $amount]) {
            PantryItem::create(['product_id' => $product->id, 'amount' => $amount]);
        }

        $this->patchJson("/api/v1/meal-plan/{$curry->id}", ['cooked' => true, 'used' => [
            ['ingredient_id' => $creamLine, 'all' => true],
            ['ingredient_id' => $riceLine, 'quantity' => 0.2, 'all' => false],
            ['ingredient_id' => $beanLine, 'quantity' => 0],
        ]])->assertOk();

        $this->assertFalse(PantryItem::where('product_id', $cream->id)->exists());
        $this->assertSame(499.8, PantryItem::where('product_id', $rice->id)->sole()->amount);
        $this->assertSame(400.0, PantryItem::where('product_id', $beans->id)->sole()->amount);
        $this->assertNull(PantryItem::where('product_id', $beans->id)->sole()->opened_on);
        $this->assertSame(200.0, PantryItem::where('product_id', $corn->id)->sole()->amount);

        $this->patchJson("/api/v1/meal-plan/{$curry->id}", ['cooked' => true])->assertOk();
        $this->assertSame(499.8, PantryItem::where('product_id', $rice->id)->sole()->amount);

        $this->patchJson("/api/v1/meal-plan/{$curry->id}", ['cooked' => false])->assertOk();

        $this->assertSame(400.0, (float) PantryItem::where('product_id', $cream->id)->sum('amount'));
        $this->assertSame(500.0, (float) PantryItem::where('product_id', $rice->id)->sum('amount'));
        $this->assertSame(300.0, (float) PantryItem::where('product_id', $corn->id)->sum('amount'));
    }

    public function test_what_was_really_used_counts_for_the_sides_of_a_meal_too(): void
    {
        $rice = $this->product('Reis', [500]);
        $sideRecipe = $this->recipe('Reis', [[$rice, 150, 'gram']]);
        $curry = $this->plan('2026-11-16', $this->recipe('Curry', []));
        MealPlanEntry::create(['date' => '2026-11-16', 'meal' => MealType::Dinner, 'recipe_id' => $sideRecipe->id, 'servings' => 2, 'parent_id' => $curry->id]);
        PantryItem::create(['product_id' => $rice->id, 'amount' => 500]);

        $this->patchJson("/api/v1/meal-plan/{$curry->id}", ['cooked' => true, 'used' => [
            ['ingredient_id' => $sideRecipe->ingredients->first()->id, 'quantity' => 300],
        ]])->assertOk();

        $this->assertSame(200.0, PantryItem::sole()->amount);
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
            ->assertJsonPath('data.items.1.is_manual', false);
        $this->assertSame(StockLevel::Out, $salt->refresh()->stock_level);
    }

    public function test_a_staple_that_runs_low_is_bought_until_its_position_is_checked_off(): void
    {
        $salt = $this->product('Salz', [500], ['is_pantry_staple' => true]);
        $oil = $this->product('Öl', [1000], ['is_pantry_staple' => true]);
        $this->plan('2026-11-16', $this->recipe('Curry', [[$salt, 5, 'gram'], [$oil, 10, 'gram']]));
        $list = $this->postJson('/api/v1/shopping-lists', self::PERIOD)->assertJsonCount(0, 'data.items')->assertJsonCount(2, 'data.in_stock')->json('data');

        $this->patchJson("/api/v1/products/{$salt->id}", ['stock_level' => 'low'])->assertOk()->assertJsonPath('data.stock_level', 'low');
        $this->getJson('/api/v1/pantry/staples')->assertOk()->assertJsonPath('data.*.name', ['Salz', 'Öl']);

        $item = $this->getJson('/api/v1/shopping-lists/current')
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.product.name', 'Salz')
            ->assertJsonPath('data.items.0.purchase_amount', null)
            ->assertJsonCount(1, 'data.in_stock')
            ->json('data.items.0');

        $this->patchJson("/api/v1/shopping-list-items/{$item['id']}", ['checked' => true])->assertOk();

        $this->assertSame(StockLevel::There, $salt->refresh()->stock_level);
        $this->assertSame(0, PantryItem::count());
        $this->postJson('/api/v1/shopping-lists', self::PERIOD)->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $item['id']);

        $this->patchJson("/api/v1/shopping-list-items/{$item['id']}", ['checked' => false])->assertOk();

        $this->assertSame(StockLevel::Out, $salt->refresh()->stock_level);
        $this->assertSame($list['id'], $this->getJson('/api/v1/shopping-lists/current')->json('data.id'));
    }

    public function test_an_unopened_purchase_keeps_for_the_shelf_life_of_its_product(): void
    {
        $mince = $this->product('Hackfleisch', [500], ['shelf_life_days' => 3, 'shelf_life_opened_days' => 1]);
        $rice = $this->product('Reis', [500]);
        $meal = $this->plan('2026-11-18', $this->recipe('Pfanne', [[$mince, 400, 'gram'], [$rice, 100, 'gram']]));
        $items = $this->postJson('/api/v1/shopping-lists', self::PERIOD)->json('data.items');

        foreach ($items as $item) {
            $this->patchJson("/api/v1/shopping-list-items/{$item['id']}", ['checked' => true])->assertOk();
        }

        $this->assertSame('2026-11-19', PantryItem::where('product_id', $mince->id)->sole()->expires_on->toDateString());
        $this->assertNull(PantryItem::where('product_id', $rice->id)->sole()->expires_on);
        $this->getJson("/api/v1/meal-plan/{$meal->id}/spoilage?date=2026-11-21")->assertExactJson(['data' => [
            ['product_id' => $mince->id, 'name' => 'Hackfleisch', 'expires_on' => '2026-11-19'],
        ]]);

        $this->patchJson("/api/v1/meal-plan/{$meal->id}", ['cooked' => true])->assertOk();

        $this->assertSame('2026-11-19', PantryItem::where('product_id', $mince->id)->sole()->expires_on->toDateString());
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

    public function test_it_names_opened_rests_nothing_planned_uses_and_the_dishes_that_use_them(): void
    {
        $cream = $this->product('Sahne', [200], ['shelf_life_opened_days' => 4]);
        $milk = $this->product('Milch', [1000], ['shelf_life_opened_days' => 4]);
        $rice = $this->product('Reis', [500]);
        $beans = $this->product('Bohnen', [400]);
        $soup = $this->recipe('Suppe', [[$cream, 50, 'gram'], [$beans, 200, 'gram']]);
        $gratin = $this->recipe('Gratin', [[$cream, 50, 'gram'], [$rice, 100, 'gram']]);
        $this->recipe('Bohnensalat', [[$beans, 200, 'gram']]);
        $this->plan('2026-11-18', $this->recipe('Milchreis', [[$milk, 500, 'gram']]));
        PantryItem::create(['product_id' => $cream->id, 'amount' => 50, 'opened_on' => '2026-11-15', 'expires_on' => '2026-11-19']);
        PantryItem::create(['product_id' => $milk->id, 'amount' => 800, 'opened_on' => '2026-11-15', 'expires_on' => '2026-11-19']);
        PantryItem::create(['product_id' => $rice->id, 'amount' => 300, 'opened_on' => '2026-11-15']);
        PantryItem::create(['product_id' => $beans->id, 'amount' => 400]);

        $data = $this->getJson('/api/v1/pantry/rests')->assertOk()->json('data');

        $this->assertSame(['Sahne'], array_column(array_column($data['rests'], 'product'), 'name'));
        $this->assertSame([$gratin->id, $soup->id], array_column(array_column($data['recipes'], 'recipe'), 'id'));
        $this->assertSame([['product_id' => $cream->id, 'name' => 'Sahne']], $data['recipes'][0]['uses']);
        $this->assertSame([0, 0], array_column($data['recipes'], 'missing_count'));
    }

    public function test_without_rests_no_dishes_are_named(): void
    {
        $this->getJson('/api/v1/pantry/rests')->assertOk()->assertExactJson(['data' => ['rests' => [], 'recipes' => []]]);
    }

    private function plan(string $date, Recipe $recipe): MealPlanEntry
    {
        return MealPlanEntry::create(['date' => $date, 'meal' => MealType::Dinner, 'recipe_id' => $recipe->id, 'servings' => 2]);
    }
}
