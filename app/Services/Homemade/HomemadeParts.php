<?php

namespace App\Services\Homemade;

use App\Models\MealPlanEntry;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Lets a planned meal make an ingredient at home instead of buying it.
 *
 * A recipe can yield a product, such as tortillas. A meal that needs the
 * product gets the recipe as a part: an entry of its own that hangs on
 * the meal, is made in the amount the meal needs and is shopped for in
 * place of the product. The household's choice is remembered per
 * product, so the next meal that needs it makes it at home again.
 */
class HomemadeParts
{
    public function __construct(private readonly BatchSize $batches) {}

    /**
     * Products of a dish that can be made at home, each with the recipes
     * that yield it and what the user thinks of them. The product tells
     * with `homemade_recipe_id` what the household makes it with, if it
     * does.
     *
     * @return Collection<int, array{product: Product, recipes: Collection<int, Recipe>}>
     */
    public function optionsFor(Recipe $dish, User $user): Collection
    {
        $dish->loadMissing('ingredients.product');
        $recipes = Recipe::query()
            ->whereNotNull('yields_product_id')
            ->whereKeyNot($dish->id)
            ->withMarksOf($user)
            ->with('tags')
            ->orderBy('title')
            ->get()
            ->filter(fn (Recipe $recipe) => $this->batches->uses($dish, $recipe->yields_product_id))
            ->groupBy('yields_product_id');

        return Product::findMany($recipes->keys())
            ->sortBy('name')
            ->map(fn (Product $product) => ['product' => $product, 'recipes' => $recipes[$product->id]->values()->toBase()])
            ->values();
    }

    /**
     * Make a product of a planned meal at home with a recipe, in place
     * of whatever made it before, and remember the choice.
     *
     * @throws ValidationException When the recipe yields nothing the dish uses.
     */
    public function make(MealPlanEntry $meal, Recipe $recipe): MealPlanEntry
    {
        $productId = $recipe->yields_product_id;

        if ($meal->parent_id !== null || $productId === null || $recipe->is($meal->recipe) || ! $this->batches->uses($meal->recipe, $productId)) {
            throw ValidationException::withMessages(['recipe_id' => __('messages.part_not_used')]);
        }

        Product::whereKey($productId)->update(['homemade_recipe_id' => $recipe->id]);
        $meal->parts()->where('makes_product_id', $productId)->get()->each->delete();

        $part = new MealPlanEntry(['parent_id' => $meal->id, 'recipe_id' => $recipe->id, 'makes_product_id' => $productId]);
        $part->setRelation('recipe', $recipe);
        $this->size($meal, $part);
        $part->cooked_at = $meal->cooked_at;
        $part->save();

        return $part;
    }

    /**
     * Buy the product of a part again and forget that it was made at home.
     */
    public function buy(MealPlanEntry $part): void
    {
        Product::whereKey($part->makes_product_id)->update(['homemade_recipe_id' => null]);
        $part->delete();
    }

    /**
     * Give a newly planned meal the parts the household makes at home.
     */
    public function makeRemembered(MealPlanEntry $meal): void
    {
        $dish = $meal->recipe()->with('ingredients.product')->first();
        $made = $meal->parts()->pluck('makes_product_id')->all();

        $remembered = Recipe::query()
            ->whereIn('id', Product::whereNotNull('homemade_recipe_id')->select('homemade_recipe_id'))
            ->whereNotIn('yields_product_id', $made)
            ->whereKeyNot($dish->id)
            ->get()
            ->filter(fn (Recipe $recipe) => $this->batches->uses($dish, $recipe->yields_product_id));

        $meal->setRelation('recipe', $dish);
        $remembered->each(fn (Recipe $recipe) => $this->make($meal, $recipe));
    }

    /**
     * Make exactly the given recipes for a meal: parts made with another
     * recipe are bought again, and so is what the household used to make
     * at home for this dish and did not choose now.
     *
     * @param  list<int>  $recipeIds
     *
     * @throws ValidationException When a recipe yields nothing the dish uses.
     */
    public function choose(MealPlanEntry $meal, array $recipeIds): void
    {
        $dish = $meal->recipe()->with('ingredients.product')->first();
        $meal->setRelation('recipe', $dish);
        $meal->parts()->whereNotIn('recipe_id', $recipeIds)->get()->each($this->buy(...));

        Product::query()
            ->whereNotNull('homemade_recipe_id')
            ->whereNotIn('homemade_recipe_id', $recipeIds)
            ->get()
            ->filter(fn (Product $product) => $this->batches->uses($dish, $product->id))
            ->each->update(['homemade_recipe_id' => null]);

        Recipe::findMany(array_diff($recipeIds, $meal->parts()->pluck('recipe_id')->all()))
            ->each(fn (Recipe $recipe) => $this->make($meal, $recipe));
    }

    /**
     * Let the parts follow what is about to change on their meal. Call
     * it before the meal is saved. Parts another dish does not need are
     * dropped.
     */
    public function follow(MealPlanEntry $meal): void
    {
        if ($meal->parent_id !== null || ! $meal->isDirty(['date', 'meal', 'servings', 'portions', 'recipe_id', 'cooked_at'])) {
            return;
        }

        $dish = Recipe::with('ingredients.product')->find($meal->recipe_id);
        $meal->setRelation('recipe', $dish);

        foreach ($meal->parts()->with('recipe')->get() as $part) {
            if (! $this->batches->uses($dish, $part->makes_product_id)) {
                $part->delete();

                continue;
            }

            $this->size($meal, $part);
            $part->cooked_at = $meal->cooked_at;
            $part->save();
        }
    }

    /**
     * Bring the parts of the meals on some days up to what those meals
     * need now.
     *
     * @param  list<CarbonImmutable>  $days
     */
    public function resizeOn(array $days): void
    {
        $parts = MealPlanEntry::query()
            ->whereNotNull('makes_product_id')
            ->whereIn('date', array_map(fn (CarbonImmutable $day) => $day->toDateString(), $days))
            ->with(['recipe', 'servedWith.recipe'])
            ->get();

        foreach ($parts as $part) {
            $this->size($part->servedWith, $part);
            $part->save();
        }
    }

    /**
     * Give a part the day and the meal of its meal and the amount the
     * meal needs.
     */
    private function size(MealPlanEntry $meal, MealPlanEntry $part): void
    {
        $part->fill([
            'date' => $meal->date,
            'meal' => $meal->meal,
            'servings' => $meal->servings,
            'eaters' => null,
            'guests' => 0,
            'portions' => $this->batches->portionsFor($meal, $part->recipe),
        ]);
    }
}
