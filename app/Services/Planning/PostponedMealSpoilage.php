<?php

namespace App\Services\Planning;

use App\Models\MealPlanEntry;
use App\Models\PantryItem;
use App\Models\Product;
use App\Models\RecipeIngredient;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Tells which ingredients of a meal no longer keep when the meal is
 * cooked on a later day.
 *
 * Two things are known to spoil: stock in the pantry with a day it
 * expires on or a day it was opened on, and packages bought for the
 * meal that another meal opens earlier. A package nothing opens before
 * the meal keeps, as only the shelf life of opened products is known.
 */
class PostponedMealSpoilage
{
    /**
     * Products of a meal, its sides and its parts that expire before a
     * day, each with the last day it keeps, the earliest first.
     *
     * @return list<array{product_id: int, name: string, expires_on: string}>
     */
    public function on(MealPlanEntry $meal, CarbonImmutable $day): array
    {
        $recipeIds = collect([$meal, ...$meal->sides, ...$meal->parts])->pluck('recipe_id');
        $expiries = [];

        foreach ([...$this->stockOf($recipeIds), ...$this->purchasesFor($recipeIds, $meal->date)] as [$product, $expiresOn]) {
            if ($expiresOn->lt($day) && $expiresOn->lt($expiries[$product->id][1] ?? $day)) {
                $expiries[$product->id] = [$product, $expiresOn];
            }
        }

        return collect($expiries)
            ->sortBy(fn (array $expiry) => [$expiry[1]->getTimestamp(), $expiry[0]->name])
            ->map(fn (array $expiry) => [
                'product_id' => $expiry[0]->id,
                'name' => $expiry[0]->name,
                'expires_on' => $expiry[1]->toDateString(),
            ])
            ->values()
            ->all();
    }

    /**
     * Stock of what the recipes use, each lot with the last day it keeps.
     * A generic ingredient counts the stock of its kinds, and one bought
     * as another product the stock of that product.
     *
     * @param  Collection<int, int>  $recipeIds
     * @return list<array{Product, CarbonImmutable}>
     */
    private function stockOf(Collection $recipeIds): array
    {
        $products = Product::query()
            ->whereIn('id', RecipeIngredient::query()->whereIn('recipe_id', $recipeIds)->select('product_id'))
            ->get();
        $productIds = Product::query()
            ->whereIn('generic_id', $products->modelKeys())
            ->pluck('id')
            ->merge($products->modelKeys())
            ->merge($products->pluck('buy_as_id')->filter());

        return PantryItem::query()
            ->with('product')
            ->whereIn('product_id', $productIds)
            ->get()
            ->map(fn (PantryItem $item) => [$item->product, $item->expires_on ?? $this->expiry($item->product, $item->opened_on)])
            ->filter(fn (array $lot) => $lot[1] !== null)
            ->values()
            ->all();
    }

    /**
     * Packages bought for the recipes on a day that another meal opens,
     * each with the last day it keeps after that.
     *
     * @param  Collection<int, int>  $recipeIds
     * @return list<array{Product, CarbonImmutable}>
     */
    private function purchasesFor(Collection $recipeIds, CarbonImmutable $date): array
    {
        $day = $date->toDateString();
        $rows = ShoppingListItem::query()
            ->whereIn('shopping_list_id', ShoppingList::query()
                ->whereDate('starts_on', '<=', $day)
                ->whereDate('ends_on', '>=', $day)
                ->select('id'))
            ->whereNotNull('checked_at')
            ->get()
            ->filter(fn (ShoppingListItem $item) => $item->isBought())
            ->flatMap(fn (ShoppingListItem $item) => [
                ['product_id' => $item->bought_product_id ?? $item->product_id, 'uses' => $item->uses],
                ...($item->variants ?? []),
            ]);
        $products = Product::query()->findMany($rows->pluck('product_id')->filter())->keyBy('id');
        $opened = [];

        foreach ($rows as $row) {
            /** @var list<array{date: string, recipe_id: int, amount: float}> $listed */
            $listed = $row['uses'] ?? [];
            $uses = collect($listed);
            $isOwn = fn (array $use) => $use['date'] === $day && $recipeIds->contains($use['recipe_id']);
            $openedOn = $uses->reject($isOwn)->min('date');
            $product = $products->get($row['product_id']);
            $expiresOn = $product !== null && $openedOn !== null ? $this->expiry($product, CarbonImmutable::parse($openedOn)) : null;

            if ($expiresOn !== null && $uses->contains($isOwn)) {
                $opened[] = [$product, $expiresOn];
            }
        }

        return $opened;
    }

    /**
     * Last day a product keeps once opened; `null` where that is unknown.
     */
    private function expiry(Product $product, ?CarbonImmutable $openedOn): ?CarbonImmutable
    {
        return $openedOn !== null && $product->shelf_life_opened_days !== null
            ? $openedOn->addDays($product->shelf_life_opened_days)
            : null;
    }
}
