<?php

namespace Tests\Feature\Planning;

use App\Enums\BaseUnit;
use App\Enums\ReviewStatus;
use App\Enums\ValueSource;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\Unit;
use App\Services\Planning\IngredientConverter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsCatalog;
use Tests\TestCase;

class IngredientConverterTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_it_converts_mass_units_by_their_factor(): void
    {
        $amount = $this->convertLine($this->recipe('A', [[$this->product('Mehl'), 1.5, 'kilogram']]));

        $this->assertSame(1500.0, $amount->amount);
        $this->assertFalse($amount->approximate);
    }

    public function test_it_uses_the_product_conversion_for_spoons_and_cans(): void
    {
        $flour = $this->product('Mehl');
        $this->convert($flour, 'tablespoon', 10);
        $tomatoes = $this->product('Tomaten');
        $this->convert($tomatoes, 'can', 400, ReviewStatus::Suggested);

        $spoons = $this->convertLine($this->recipe('A', [[$flour, 3, 'tablespoon']]));
        $cans = $this->convertLine($this->recipe('B', [[$tomatoes, 2, 'can']]));

        $this->assertSame(30.0, $spoons->amount);
        $this->assertFalse($spoons->approximate);
        $this->assertSame(800.0, $cans->amount);
        $this->assertTrue($cans->approximate);
    }

    public function test_pieces_never_convert_into_a_weight_or_back(): void
    {
        $onion = $this->product('Zwiebel');
        $this->convert($onion, 'piece', 100);
        $egg = $this->product('Ei', attributes: ['base_unit' => BaseUnit::Piece]);
        $this->convert($egg, 'gram', 0.017);

        $this->assertNull($this->convertLine($this->recipe('A', [[$onion, 2]])));
        $this->assertNull($this->convertLine($this->recipe('B', [[$onion, 2, 'piece']])));
        $this->assertNull($this->convertLine($this->recipe('C', [[$egg, 100, 'gram']])));
        $this->assertNull($this->convertLine($this->recipe('D', [[$egg, 0.1, 'liter']])));
    }

    public function test_it_counts_pieces_of_products_sold_by_the_piece(): void
    {
        $lemon = $this->product('Zitrone', attributes: ['base_unit' => BaseUnit::Piece]);

        $this->assertSame(2.0, $this->convertLine($this->recipe('A', [[$lemon, 2]]))->amount);
        $this->assertSame(3.0, $this->convertLine($this->recipe('B', [[$lemon, 3, 'piece']]))->amount);
    }

    public function test_it_scales_a_volume_conversion_to_larger_units(): void
    {
        $cream = $this->product('Sahne');
        $this->convert($cream, 'milliliter', 1.01);

        $amount = $this->convertLine($this->recipe('A', [[$cream, 0.2, 'liter']]));

        $this->assertEqualsWithDelta(202.0, $amount->amount, 0.001);
        $this->assertFalse($amount->approximate);
    }

    public function test_it_assumes_no_density_without_a_conversion(): void
    {
        $this->assertNull($this->convertLine($this->recipe('A', [[$this->product('Sahne'), 200, 'milliliter']])));
    }

    public function test_it_respects_units_marked_as_not_convertible(): void
    {
        $apple = $this->product('Apfel');
        $apple->conversions()->create([
            'unit_id' => Unit::where('key', 'piece')->value('id'),
            'amount_in_base' => null,
            'status' => ReviewStatus::Confirmed,
            'source' => ValueSource::User,
        ]);
        $cream = $this->product('Sahne');
        $cream->conversions()->create([
            'unit_id' => Unit::where('key', 'milliliter')->value('id'),
            'amount_in_base' => null,
            'status' => ReviewStatus::Confirmed,
            'source' => ValueSource::User,
        ]);

        $this->assertNull($this->convertLine($this->recipe('A', [[$apple, 3]])));
        $this->assertNull($this->convertLine($this->recipe('B', [[$cream, 100, 'milliliter']])));
        $this->assertNull($this->convertLine($this->recipe('C', [[$cream, 0.1, 'liter']])));
        $this->assertSame(500.0, $this->convertLine($this->recipe('D', [[$apple, 500, 'gram']]))->amount);
    }

    public function test_it_gives_up_without_quantity_or_conversion(): void
    {
        $salt = $this->product('Salz');

        $this->assertNull($this->convertLine($this->recipe('A', [[$salt, null]])));
        $this->assertNull($this->convertLine($this->recipe('B', [[$salt, 1, 'pinch']])));
        $this->assertNull($this->convertLine($this->recipe('C', [[$salt, 2]])));
    }

    private function convertLine(Recipe $recipe): mixed
    {
        /** @var RecipeIngredient $ingredient */
        $ingredient = $recipe->ingredients()->with('unit', 'product.conversions.unit')->sole();

        return (new IngredientConverter)->convert($ingredient);
    }
}
