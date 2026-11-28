<?php

namespace App\Services\Homemade;

use App\Models\MealPlanEntry;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Services\Planning\IngredientConverter;
use App\Services\Planning\ShoppingForecaster;

/**
 * Works out how much of a recipe has to be made at home to cover what a
 * planned meal needs of the product the recipe yields.
 */
class BatchSize
{
    public function __construct(private readonly IngredientConverter $converter) {}

    /**
     * Portions of the recipe that yield what the meal needs. A recipe
     * whose yield cannot be compared with the need, or that does not say
     * how many it serves, is made once as it is written.
     */
    public function portionsFor(MealPlanEntry $meal, Recipe $recipe): float
    {
        $written = (float) ($recipe->servings ?? 1);
        $needed = $this->needOf($meal, $recipe->yields_product_id);
        $yield = $this->yieldOf($recipe);

        if ($needed === null || $yield === null || $recipe->servings === null) {
            return $written;
        }

        return max(0.01, round($needed / $yield * $recipe->servings, 2));
    }

    /**
     * Whether a dish uses a product, directly or as what it is bought as.
     */
    public function uses(Recipe $dish, int $productId): bool
    {
        return $dish->loadMissing('ingredients.product')->ingredients->contains(fn (RecipeIngredient $line) => $this->names($line, $productId));
    }

    /**
     * Amount of the product the meal needs in its base unit, or null when
     * a line cannot be converted.
     */
    private function needOf(MealPlanEntry $meal, int $productId): ?float
    {
        $dish = $meal->recipe->loadMissing(ShoppingForecaster::RECIPE_RELATIONS);
        $scale = $dish->servings ? ($meal->portions ?? $meal->servings) / $dish->servings : 1;
        $needed = 0.0;

        foreach ($dish->ingredients as $line) {
            if ($this->names($line, $productId)) {
                $amount = $this->converter->convert($line);

                if ($amount === null) {
                    return null;
                }

                $needed += $amount->amount * $scale;
            }
        }

        return $needed > 0 ? $needed : null;
    }

    /**
     * Amount of its product the recipe yields as written, in the base
     * unit of the product.
     */
    private function yieldOf(Recipe $recipe): ?float
    {
        $line = new RecipeIngredient(['quantity' => $recipe->yields_quantity]);
        $line->setRelation('product', Product::with('conversions.unit')->find($recipe->yields_product_id));
        $line->setRelation('unit', $recipe->yieldsUnit);
        $amount = $this->converter->convert($line);

        return $amount !== null && $amount->amount > 0 ? $amount->amount : null;
    }

    private function names(RecipeIngredient $line, int $productId): bool
    {
        return $line->product_id === $productId || $line->product?->buy_as_id === $productId;
    }
}
