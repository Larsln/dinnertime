<?php

namespace App\Services\Planning;

use App\Models\MealPlanEntry;
use App\Models\PantryItem;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use Illuminate\Support\Collection;

/**
 * Puts what was bought for a meal that is not cooked into the pantry.
 *
 * Only positions that were checked off count: what is still open was
 * never bought, and what the pantry covered is in there already. A
 * position remembers what it gave back, so its purchase is not counted
 * as stock a second time.
 */
class SkippedMealStocker
{
    /**
     * Stock what was bought for a meal, its sides and its parts.
     */
    public function stock(MealPlanEntry $meal): void
    {
        $recipeIds = collect([$meal, ...$meal->sides, ...$meal->parts])->pluck('recipe_id');
        $date = $meal->date->toDateString();

        $items = ShoppingListItem::query()
            ->whereIn('shopping_list_id', ShoppingList::query()
                ->whereDate('starts_on', '<=', $date)
                ->whereDate('ends_on', '>=', $date)
                ->select('id'))
            ->whereNotNull('checked_at')
            ->get()
            ->filter(fn (ShoppingListItem $item) => $item->isBought());

        foreach ($items as $item) {
            $freed = $this->freedBy($item, $recipeIds, $date);

            if ($freed === []) {
                continue;
            }

            $stocked = $item->stocked_amounts ?? [];

            foreach ($freed as $productId => $amount) {
                PantryItem::create(['product_id' => $productId, 'amount' => $amount]);
                $stocked[$productId] = ($stocked[$productId] ?? 0) + $amount;
            }

            $item->update(['stocked_amounts' => $stocked]);
        }
    }

    /**
     * Amounts of a position and of its variants the recipes would have
     * used on the day, keyed by product id. A purchase nothing else
     * uses is given back as a whole.
     *
     * @param  Collection<int, int>  $recipeIds
     * @return array<int, float>
     */
    private function freedBy(ShoppingListItem $item, Collection $recipeIds, string $date): array
    {
        $rows = [
            ['product_id' => $item->bought_product_id ?? $item->product_id, 'uses' => $item->uses, 'purchase_amount' => $item->purchase_amount],
            ...($item->variants ?? []),
        ];
        $freed = [];

        foreach ($rows as $row) {
            /** @var list<array{date: string, recipe_id: int, amount: float}> $uses */
            $uses = $row['uses'] ?? [];
            $skipped = [];

            foreach ($recipeIds as $recipeId) {
                $index = array_find_key($uses, fn (array $use) => $use['date'] === $date && $use['recipe_id'] === $recipeId);

                if ($index !== null) {
                    $skipped[$index] = $uses[$index]['amount'];
                }
            }

            if ($row['product_id'] === null || $skipped === []) {
                continue;
            }

            $unused = (float) ($row['purchase_amount'] ?? 0) - ($item->stocked_amounts[$row['product_id']] ?? 0);
            $amount = count($skipped) === count($uses) ? $unused : min($unused, (float) array_sum($skipped));

            if ($amount > 0) {
                $freed[$row['product_id']] = $amount;
            }
        }

        return $freed;
    }
}
