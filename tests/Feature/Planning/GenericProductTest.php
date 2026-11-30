<?php

namespace Tests\Feature\Planning;

use App\Enums\MealType;
use App\Models\MealPlanEntry;
use App\Models\PantryItem;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsCatalog;
use Tests\TestCase;

class GenericProductTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    private Product $onion;

    private Product $red;

    private Product $shallot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        Sanctum::actingAs(User::factory()->create());
        $this->onion = $this->product('Zwiebel', [1], ['base_unit' => 'piece']);
        $this->red = $this->product('Rote Zwiebel', [1], ['base_unit' => 'piece', 'generic_id' => $this->onion->id]);
        $this->shallot = $this->product('Schalotte', [1], ['base_unit' => 'piece', 'generic_id' => $this->onion->id]);
    }

    public function test_a_kind_that_is_needed_anyway_is_bought_for_the_generic_need_too(): void
    {
        $this->plan('2026-11-16', $this->recipe('Suppe', [[$this->onion, 2]]));
        $this->plan('2026-11-17', $this->recipe('Salat', [[$this->red, 1]]));

        $items = $this->items();

        $this->assertSame(['Rote Zwiebel'], $items->keys()->all());
        $this->assertEquals(3, $items['Rote Zwiebel']['purchase_amount']);
        $this->assertSame(['Suppe', 'Salat'], array_column($items['Rote Zwiebel']['uses'], 'title'));
        $this->assertSame([], $items['Rote Zwiebel']['choices']);
    }

    public function test_a_generic_need_alone_is_listed_with_the_kinds_to_choose_from(): void
    {
        $this->plan('2026-11-16', $this->recipe('Suppe', [[$this->onion, 2]]));

        $item = $this->items()->sole();

        $this->assertSame('Zwiebel', $item['product']['name']);
        $this->assertSame(['Rote Zwiebel', 'Schalotte'], array_column($item['choices'], 'name'));
        $this->assertNull($item['bought']);
    }

    public function test_the_kind_that_was_taken_goes_into_the_stock(): void
    {
        $this->onion->offers()->update(['amount' => 5]);
        $this->plan('2026-11-16', $this->recipe('Suppe', [[$this->onion, 2]]));
        $list = $this->postJson('/api/v1/shopping-lists', ['from' => '2026-11-16', 'to' => '2026-11-22'])->json('data');
        $itemId = $list['items'][0]['id'];

        $this->patchJson("/api/v1/shopping-list-items/{$itemId}", ['checked' => true, 'bought_product_id' => $this->red->id])
            ->assertOk()
            ->assertJsonPath('data.bought.name', 'Rote Zwiebel');
        $this->postJson("/api/v1/shopping-lists/{$list['id']}/stock-leftovers")->assertOk();

        $stock = PantryItem::sole();
        $this->assertSame($this->red->id, $stock->product_id);
        $this->assertSame(3.0, $stock->amount);
    }

    public function test_only_a_kind_of_the_position_can_be_taken_and_opening_it_again_forgets_the_kind(): void
    {
        $pepper = $this->product('Paprika', [1], ['base_unit' => 'piece']);
        $this->plan('2026-11-16', $this->recipe('Suppe', [[$this->onion, 2]]));
        $itemId = $this->items()->sole()['id'];

        $this->patchJson("/api/v1/shopping-list-items/{$itemId}", ['checked' => true, 'bought_product_id' => $pepper->id])->assertUnprocessable();
        $this->patchJson("/api/v1/shopping-list-items/{$itemId}", ['checked' => true, 'bought_product_id' => $this->shallot->id])->assertOk();
        $this->patchJson("/api/v1/shopping-list-items/{$itemId}", ['checked' => false])
            ->assertOk()
            ->assertJsonPath('data.bought', null);
    }

    public function test_kinds_at_home_serve_a_generic_need_but_not_another_kind(): void
    {
        PantryItem::create(['product_id' => $this->shallot->id, 'amount' => 3]);
        $this->plan('2026-11-16', $this->recipe('Suppe', [[$this->onion, 2]]));
        $this->plan('2026-11-17', $this->recipe('Salat', [[$this->red, 1]]));

        $items = $this->items();

        $this->assertSame(['Rote Zwiebel'], $items->keys()->all());
        $this->assertEquals(1, $items['Rote Zwiebel']['purchase_amount']);
    }

    public function test_what_remains_of_a_kind_at_home_stays_that_kind(): void
    {
        PantryItem::create(['product_id' => $this->shallot->id, 'amount' => 3]);
        $this->plan('2026-11-16', $this->recipe('Suppe', [[$this->onion, 2]]));
        $listId = $this->postJson('/api/v1/shopping-lists', ['from' => '2026-11-16', 'to' => '2026-11-22'])->json('data.id');

        $this->postJson("/api/v1/shopping-lists/{$listId}/stock-leftovers")->assertOk();

        $stock = PantryItem::sole();
        $this->assertSame($this->shallot->id, $stock->product_id);
        $this->assertSame(1.0, $stock->amount);
    }

    public function test_kinds_go_one_level_deep_and_share_the_base_unit(): void
    {
        $leek = $this->product('Lauch', [], ['base_unit' => 'g']);

        $this->patchJson("/api/v1/products/{$this->onion->id}", ['generic_id' => $leek->id])->assertJsonValidationErrors('generic_id');
        $this->patchJson("/api/v1/products/{$leek->id}", ['generic_id' => $this->red->id])->assertJsonValidationErrors('generic_id');
        $this->patchJson("/api/v1/products/{$leek->id}", ['generic_id' => $this->onion->id])->assertJsonValidationErrors('generic_id');
        $this->patchJson("/api/v1/products/{$this->red->id}", ['generic_id' => null])
            ->assertOk()
            ->assertJsonPath('data.generic', null);
    }

    private function plan(string $date, Recipe $recipe): MealPlanEntry
    {
        return MealPlanEntry::create(['date' => $date, 'meal' => MealType::Dinner, 'recipe_id' => $recipe->id, 'servings' => 2]);
    }

    /**
     * Positions of a new list for the week, keyed by the name of their product.
     *
     * @return Collection<string, array<string, mixed>>
     */
    private function items(): Collection
    {
        return collect($this->postJson('/api/v1/shopping-lists', ['from' => '2026-11-16', 'to' => '2026-11-22'])->json('data.items'))->keyBy('product.name');
    }
}
