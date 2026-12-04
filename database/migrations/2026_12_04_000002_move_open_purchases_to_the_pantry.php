<?php

use App\Models\MealPlanEntry;
use App\Models\PantryItem;
use App\Models\ShoppingList;
use App\Models\ShoppingListItem;
use App\Services\Planning\PantryConsumer;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Carry lists that are still running over to a pantry that follows
     * purchases and cooking: what their checked positions bought goes
     * into the pantry, less what went there for skipped meals, and what
     * their cooked meals used leaves it. Lists whose leftovers were
     * stocked are in the pantry already.
     */
    public function up(): void
    {
        foreach (ShoppingList::query()->whereNull('leftovers_stocked_at')->with('items')->get() as $list) {
            foreach ($list->items->filter(fn (ShoppingListItem $item) => $item->isBought() && $item->product_id !== null) as $item) {
                $rows = [
                    ['product_id' => $item->bought_product_id ?? $item->product_id, 'purchase_amount' => $item->purchase_amount],
                    ...($item->variants ?? []),
                ];

                foreach ($rows as $row) {
                    $amount = ($row['purchase_amount'] ?? 0) - ($item->stocked_amounts[$row['product_id']] ?? 0);

                    if ($amount > 0) {
                        PantryItem::create(['product_id' => $row['product_id'], 'amount' => $amount, 'shopping_list_item_id' => $item->id]);
                    }
                }
            }

            MealPlanEntry::query()
                ->whereBetween('date', [$list->starts_on, $list->ends_on])
                ->whereNotNull('cooked_at')
                ->whereNull('consumed')
                ->orderBy('date')
                ->get()
                ->each(fn (MealPlanEntry $entry) => app(PantryConsumer::class)->consume($entry, whenever: true));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        PantryItem::query()->whereNotNull('shopping_list_item_id')->delete();
        MealPlanEntry::query()->whereNotNull('consumed')->update(['consumed' => null]);
    }
};
