<?php

namespace App\Services\Planning;

use App\Models\MealPlanEntry;
use App\Models\Product;
use App\Models\RecipeIngredient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Tells what cooking a meal leaves behind in opened packages.
 *
 * Only rests worth a thought are named: of products that spoil once
 * opened, and that no meal planned for the coming days uses. The
 * household decides whether it used such a rest up with the meal.
 */
class MealRests
{
    /**
     * Days ahead in which a planned meal counts as a use for a rest.
     */
    private const int PLANNED_DAYS = 14;

    private const float EPSILON = 1e-6;

    public function __construct(
        private readonly ShoppingForecaster $forecaster,
        private readonly PantryStock $stock,
    ) {}

    /**
     * Rests a meal, its sides and its parts leave when they are cooked
     * now, by name.
     *
     * @return list<array{product_id: int, name: string, base_unit: string, amount: float}>
     */
    public function after(MealPlanEntry $meal): array
    {
        $entries = MealPlanEntry::query()
            ->with(array_map(fn (string $relation) => "recipe.{$relation}", ShoppingForecaster::RECIPE_RELATIONS))
            ->whereKey($meal->id)
            ->orWhere('parent_id', $meal->id)
            ->get();
        $planned = $this->plannedProducts($entries->modelKeys());
        $rests = [];

        foreach ($this->amounts($entries) as [$product, $amount]) {
            foreach ($this->stock->servingNeedFor($product) as $lot) {
                $taken = min($lot->amount, $amount);
                $amount -= $taken;
                $rest = $lot->amount - $taken;
                $spoils = $lot->product->shelf_life_opened_days !== null;
                $isPlanned = $planned->contains($lot->product_id) || $planned->contains($lot->product->generic_id);

                if ($taken > self::EPSILON && $rest > self::EPSILON && $spoils && ! $isPlanned) {
                    $rests[$lot->product_id] = [
                        'product_id' => $lot->product_id,
                        'name' => $lot->product->name,
                        'base_unit' => $lot->product->base_unit->value,
                        'amount' => round(($rests[$lot->product_id]['amount'] ?? 0) + $rest, 3),
                    ];
                }
            }
        }

        usort($rests, fn (array $a, array $b) => mb_strtolower($a['name']) <=> mb_strtolower($b['name']));

        return $rests;
    }

    /**
     * What the entries use together, each product once.
     *
     * @param  Collection<int, MealPlanEntry>  $entries
     * @return list<array{0: Product, 1: float}>
     */
    private function amounts(Collection $entries): array
    {
        $amounts = [];

        foreach (PlannedMeal::fromEntries($entries) as $meal) {
            foreach ($this->forecaster->amountsOf($meal) as [$product, $amount]) {
                $amounts[$product->id] = [$product, ($amounts[$product->id][1] ?? 0) + $amount];
            }
        }

        return array_values($amounts);
    }

    /**
     * Ids of the products other meals not cooked yet use in the coming
     * days.
     *
     * @param  list<int>  $except  Entries that do not count.
     * @return Collection<int, int>
     */
    private function plannedProducts(array $except): Collection
    {
        $today = CarbonImmutable::today();
        $recipes = MealPlanEntry::query()
            ->whereNull('cooked_at')
            ->whereKeyNot($except)
            ->whereBetween('date', [$today, $today->addDays(self::PLANNED_DAYS)])
            ->select('recipe_id');

        return RecipeIngredient::query()->whereIn('recipe_id', $recipes)->whereNotNull('product_id')->pluck('product_id');
    }
}
