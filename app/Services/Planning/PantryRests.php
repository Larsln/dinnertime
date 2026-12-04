<?php

namespace App\Services\Planning;

use App\Models\MealPlanEntry;
use App\Models\PantryItem;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\User;
use App\Services\Dinner\RecipeAvailability;
use App\Services\HouseholdSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Finds what is left in opened packages with nothing planned for it, and
 * the dishes that would use it up.
 *
 * A rest is opened stock that spoils and that no meal of the coming days
 * uses. Dishes are ranked by how many of the rests they use, then by how
 * little else has to be bought for them.
 */
class PantryRests
{
    /**
     * Days ahead in which a planned meal counts as a use for a rest.
     */
    private const int PLANNED_DAYS = 14;

    private const int MAX_RECIPES = 12;

    public function __construct(
        private readonly RecipeAvailability $availability,
        private readonly HouseholdSettings $household,
    ) {}

    /**
     * Opened stock that spoils and that nothing planned uses, soonest
     * expiry first.
     *
     * @return Collection<int, PantryItem>
     */
    public function rests(): Collection
    {
        $today = CarbonImmutable::today()->subDay();
        $recipes = MealPlanEntry::query()
            ->whereNull('cooked_at')
            ->whereBetween('date', [$today, $today->addDays(self::PLANNED_DAYS)])
            ->select('recipe_id');
        $planned = RecipeIngredient::query()->whereIn('recipe_id', $recipes)->whereNotNull('product_id')->pluck('product_id');

        return PantryItem::query()
            ->with('product.storeSection')
            ->whereNotNull('opened_on')
            ->whereNotNull('expires_on')
            ->orderBy('expires_on')
            ->orderBy('id')
            ->get()
            ->reject(fn (PantryItem $item) => $item->product->isStaple()
                || $planned->contains($item->product_id)
                || $planned->contains($item->product->generic_id))
            ->values();
    }

    /**
     * Dishes that use the rests, each with the rests it uses and the
     * number of products that would have to be bought for it.
     *
     * @param  Collection<int, PantryItem>  $rests
     * @return list<array{recipe: Recipe, uses: list<array{product_id: int, name: string}>, missing_count: int}>
     */
    public function recipesFor(Collection $rests, User $user): array
    {
        $products = $rests->pluck('product')->unique('id');
        $names = collect();

        foreach ($products as $product) {
            $names->put($product->id, $product->id);
            $names->when($product->generic_id !== null, fn (Collection $names) => $names->put($product->generic_id, $product->id));
        }

        $pantry = PantryItem::all();
        $servings = $this->household->defaultServings();

        $recipes = Recipe::query()
            ->withMarksOf($user)
            ->with(['tags', 'ingredients.unit', 'ingredients.product.conversions.unit'])
            ->whereNull('side_kind')
            ->whereHas('ingredients', fn ($query) => $query->whereIn('product_id', $names->keys()))
            ->get();

        return $recipes
            ->map(function (Recipe $recipe) use ($names, $products, $pantry, $servings) {
                $used = $recipe->ingredients->pluck('product_id')->map(fn (?int $id) => $names->get($id))->filter()->unique();

                return [
                    'recipe' => $recipe,
                    'uses' => $products->whereIn('id', $used)->map(fn ($product) => ['product_id' => $product->id, 'name' => $product->name])->values()->all(),
                    'missing_count' => $this->availability->missingCount($recipe, $servings, $pantry),
                ];
            })
            ->sortBy(fn (array $row) => [-count($row['uses']), $row['missing_count'], $row['recipe']->title])
            ->take(self::MAX_RECIPES)
            ->values()
            ->all();
    }
}
