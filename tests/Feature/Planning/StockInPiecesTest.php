<?php

namespace Tests\Feature\Planning;

use App\Enums\BaseUnit;
use App\Enums\MealType;
use App\Models\MealPlanEntry;
use App\Models\PantryItem;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCatalog;
use Tests\TestCase;

class StockInPiecesTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->travelTo('2026-11-16');
        Sanctum::actingAs(User::factory()->create());
    }

    public function test_the_list_names_pieces_next_to_the_weight(): void
    {
        $potatoes = $this->product('Kartoffeln', [1000]);
        $this->plan('2026-11-16', $this->recipe('Püree', [[$potatoes, 800, 'gram']]));
        $this->plan('2026-11-17', $this->recipe('Ofenkartoffeln', [[$potatoes, 4]]));
        $this->plan('2026-11-18', $this->recipe('Folienkartoffeln', [[$potatoes, 2, 'piece']]));

        $item = $this->items()[0];

        $this->assertEquals(1000, $item['purchase_amount']);
        $this->assertEquals([['quantity' => 6, 'unit_code' => 'pc']], $item['extra_amounts']);
        $this->assertNull($item['stock_question']);
    }

    public function test_the_pantry_counts_pieces_of_a_product_sold_by_weight(): void
    {
        $potatoes = $this->product('Kartoffeln');
        $egg = $this->product('Ei', attributes: ['base_unit' => BaseUnit::Piece]);

        $this->postJson('/api/v1/pantry', ['product_id' => $potatoes->id, 'amount' => 3, 'in_pieces' => true])
            ->assertCreated()
            ->assertJsonPath('data.in_pieces', true);
        $this->postJson('/api/v1/pantry', ['product_id' => $potatoes->id, 'amount' => 700])
            ->assertCreated()
            ->assertJsonPath('data.in_pieces', false);
        $this->postJson('/api/v1/pantry', ['product_id' => $egg->id, 'amount' => 6, 'in_pieces' => true])->assertUnprocessable();
    }

    public function test_pieces_at_home_serve_the_pieces_a_recipe_asks_for(): void
    {
        $potatoes = $this->product('Kartoffeln', [1000]);
        $this->stock($potatoes, 3, true);
        $this->plan('2026-11-17', $this->recipe('Ofenkartoffeln', [[$potatoes, 4]]));

        $item = $this->items()[0];

        $this->assertEquals([['quantity' => 1, 'unit_code' => 'pc']], $item['extra_amounts']);
        $this->assertNull($item['purchase_amount']);
        $this->assertNull($item['stock_question']);
    }

    public function test_bought_pieces_reach_the_pantry_and_cooking_takes_them(): void
    {
        $potatoes = $this->product('Kartoffeln', [1000]);
        $meal = $this->plan('2026-11-16', $this->recipe('Ofenkartoffeln', [[$potatoes, 4]]));
        $this->stock($potatoes, 1, true);
        $item = $this->items()[0];

        $this->patchJson("/api/v1/shopping-list-items/{$item['id']}", ['checked' => true])->assertOk();

        $this->assertEquals([1, 3], PantryItem::where('in_pieces', true)->orderBy('id')->pluck('amount')->all());
        $this->assertSame([$item['id']], array_column($this->items(), 'id'));

        $this->patchJson("/api/v1/meal-plan/{$meal->id}", ['cooked' => true])->assertOk();
        $this->assertFalse(PantryItem::exists());

        $this->patchJson("/api/v1/meal-plan/{$meal->id}", ['cooked' => false])->assertOk();
        $this->assertEquals(4, PantryItem::where('in_pieces', true)->sum('amount'));
    }

    public function test_cooking_leaves_what_the_household_says_is_left_of_the_other_measure(): void
    {
        $potatoes = $this->product('Kartoffeln');
        $recipe = $this->recipe('Ofenkartoffeln', [[$potatoes, 4]]);
        $meal = $this->plan('2026-11-16', $recipe);
        $this->stock($potatoes, 700);
        $line = $recipe->ingredients->sole()->id;

        $this->patchJson("/api/v1/meal-plan/{$meal->id}", ['cooked' => true])->assertOk();
        $this->assertSame(700.0, PantryItem::sole()->amount);

        $this->patchJson("/api/v1/meal-plan/{$meal->id}", ['cooked' => true, 'used' => [['ingredient_id' => $line, 'left' => 150]]])->assertOk();
        $this->assertSame(150.0, PantryItem::sole()->amount);

        $this->patchJson("/api/v1/meal-plan/{$meal->id}", ['cooked' => false])->assertOk();
        $this->assertSame(700.0, PantryItem::sole()->amount);
    }

    public function test_it_asks_whether_weighed_stock_covers_pieces(): void
    {
        $potatoes = $this->product('Kartoffeln', [1000]);
        $this->stock($potatoes, 700);
        $this->plan('2026-11-17', $this->recipe('Ofenkartoffeln', [[$potatoes, 4]]));
        $soup = $this->recipe('Suppe', [[$potatoes, 300, 'gram']]);

        $list = $this->list();
        $this->assertSame(['stock_amount' => 700, 'stock_in_pieces' => false, 'answer' => null], $list['items'][0]['stock_question']);

        $list = $this->answer($list['id'], $potatoes, 'covered');
        $this->assertSame([], $list['items']);
        $this->assertSame('covered', $list['in_stock'][0]['stock_question']['answer']);

        $this->plan('2026-11-18', $soup);
        $list = $this->list();
        $this->assertSame(['stock_amount' => 400, 'stock_in_pieces' => false, 'answer' => null], $list['items'][0]['stock_question']);

        $list = $this->answer($list['id'], $potatoes, 'covered');
        $this->assertEquals(1000, $list['items'][0]['purchase_amount']);
        $this->assertSame([], $list['items'][0]['extra_amounts']);

        $list = $this->answer($list['id'], $potatoes, 'buy');
        $this->assertNull($list['items'][0]['purchase_amount']);
        $this->assertEquals(4, $list['items'][0]['extra_amounts'][0]['quantity']);
        $this->assertSame('buy', $list['items'][0]['stock_question']['answer']);

        $list = $this->answer($list['id'], $potatoes, null);
        $this->assertNull($list['items'][0]['stock_question']['answer']);
    }

    public function test_an_answer_only_holds_while_need_and_stock_stay_the_same(): void
    {
        $potatoes = $this->product('Kartoffeln', [1000]);
        $lot = $this->stock($potatoes, 700);
        $this->plan('2026-11-17', $this->recipe('Ofenkartoffeln', [[$potatoes, 4]]));
        $this->answer($this->list()['id'], $potatoes, 'covered');

        $lot->update(['amount' => 200]);
        $list = $this->list();

        $this->assertEquals(200, $list['items'][0]['stock_question']['stock_amount']);
        $this->assertNull($list['items'][0]['stock_question']['answer']);
    }

    public function test_it_asks_whether_pieces_cover_a_weight(): void
    {
        $potatoes = $this->product('Kartoffeln', [1000]);
        $this->stock($potatoes, 5, true);
        $this->plan('2026-11-17', $this->recipe('Püree', [[$potatoes, 500, 'gram']]));

        $list = $this->list();
        $this->assertSame(['stock_amount' => 5, 'stock_in_pieces' => true, 'answer' => null], $list['items'][0]['stock_question']);

        $list = $this->answer($list['id'], $potatoes, 'covered');
        $this->assertSame([], $list['items']);
        $this->assertEquals(500, $list['in_stock'][0]['needed_amount']);
        $this->assertSame('covered', $list['in_stock'][0]['stock_question']['answer']);
    }

    public function test_there_is_nothing_to_answer_without_a_question(): void
    {
        $potatoes = $this->product('Kartoffeln', [1000]);
        $this->plan('2026-11-17', $this->recipe('Püree', [[$potatoes, 500, 'gram']]));

        $this->putJson("/api/v1/shopping-lists/{$this->list()['id']}/stock-answers/{$potatoes->id}", ['answer' => 'covered'])->assertConflict();
    }

    private function plan(string $date, Recipe $recipe): MealPlanEntry
    {
        return MealPlanEntry::create(['date' => $date, 'meal' => MealType::Dinner, 'recipe_id' => $recipe->id, 'servings' => 2]);
    }

    private function stock(Product $product, float $amount, bool $inPieces = false): PantryItem
    {
        return PantryItem::create(['product_id' => $product->id, 'amount' => $amount, 'in_pieces' => $inPieces]);
    }

    /**
     * @return array<string, mixed>
     */
    private function list(): array
    {
        return $this->postJson('/api/v1/shopping-lists', ['from' => '2026-11-16', 'to' => '2026-11-22'])->json('data');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function items(): array
    {
        return $this->list()['items'];
    }

    /**
     * @return array<string, mixed>
     */
    private function answer(int $listId, Product $product, ?string $answer): array
    {
        return $this->putJson("/api/v1/shopping-lists/{$listId}/stock-answers/{$product->id}", ['answer' => $answer])->assertOk()->json('data');
    }
}
