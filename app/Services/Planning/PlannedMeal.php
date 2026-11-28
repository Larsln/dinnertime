<?php

namespace App\Services\Planning;

use App\Models\MealPlanEntry;
use App\Models\Recipe;
use Carbon\CarbonImmutable;

/**
 * Recipe cooked on a day for a number of servings, which need not be whole.
 * A meal, its sides and the parts made for it carry the same `$table`.
 */
final readonly class PlannedMeal
{
    /**
     * @param  list<int>  $homemade  Products of the recipe that are made at home and not bought.
     */
    public function __construct(
        public CarbonImmutable $date,
        public Recipe $recipe,
        public float $servings,
        public ?int $table = null,
        public array $homemade = [],
    ) {}

    /**
     * The meals of plan entries. A meal that makes an ingredient at home
     * does not buy it.
     *
     * @param  iterable<MealPlanEntry>  $entries
     * @return list<self>
     */
    public static function fromEntries(iterable $entries): array
    {
        $entries = collect($entries)->values();
        $homemade = $entries->whereNotNull('makes_product_id')->groupBy('parent_id');

        return $entries->map(fn (MealPlanEntry $entry) => new self(
            $entry->date,
            $entry->recipe,
            $entry->portions ?? $entry->servings,
            $entry->parent_id ?? $entry->id,
            $homemade->get($entry->id, collect())->pluck('makes_product_id')->all(),
        ))->all();
    }
}
