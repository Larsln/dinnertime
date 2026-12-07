<?php

namespace App\Services\Planning;

use App\Models\MealPlanEntry;
use App\Models\PantryItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Takes what a meal uses out of the pantry when it is cooked, and puts
 * it back when it turns out not to be cooked after all.
 *
 * The amounts are those of the recipe for the portions cooked, unless
 * the household says what it really used, or what is left of stock that
 * is counted in another measure than the recipe asks for. Stock that expires first goes
 * first, a generic ingredient takes any of its
 * kinds, and staples are not counted. A package that is not used up
 * counts as opened from the day of the meal. What was taken is remembered with the
 * entry, so that it can be put back exactly.
 */
class PantryConsumer
{
    /**
     * Days a meal may lie back and still change the stock when it is
     * marked as cooked. Older meals were eaten from stock long gone.
     */
    private const int RECENT_DAYS = 3;

    private const float EPSILON = 1e-6;

    public function __construct(
        private readonly ShoppingForecaster $forecaster,
        private readonly PantryStock $stock,
    ) {}

    /**
     * Bring the stock in line with whether a meal is cooked.
     */
    public function follow(MealPlanEntry $entry): void
    {
        if ($entry->cooked_at !== null && $entry->consumed === null) {
            $this->consume($entry);
        } elseif ($entry->cooked_at === null && $entry->consumed !== null) {
            $this->restore($entry);
        }
    }

    /**
     * Take what a cooked meal, its sides and its parts really used
     * instead of what their recipes say.
     *
     * @param  array<int, float|true|array{left: float, in_pieces: bool}>  $used  Quantities really used, `true` for all there is, or what is left of the stock in a measure, keyed by ingredient id.
     */
    public function correct(MealPlanEntry $meal, array $used): void
    {
        $entries = MealPlanEntry::query()->whereKey($meal->id)->orWhere('parent_id', $meal->id)->get();

        foreach ($entries->filter(fn (MealPlanEntry $entry) => $entry->cooked_at !== null) as $entry) {
            $this->restore($entry);
            $this->consume($entry, $used);
        }
    }

    /**
     * Take the ingredients of a meal out of the stock. A meal that lies
     * further back takes nothing, which is noted all the same.
     *
     * @param  array<int, float|true|array{left: float, in_pieces: bool}>  $used
     */
    public function consume(MealPlanEntry $entry, array $used = [], bool $whenever = false): void
    {
        $taken = [];

        if ($whenever || $entry->date->gte(CarbonImmutable::today()->subDays(self::RECENT_DAYS))) {
            $entry->loadMissing(array_map(fn (string $relation) => "recipe.{$relation}", ShoppingForecaster::RECIPE_RELATIONS));
            $meal = new PlannedMeal($entry->date, $entry->recipe, $entry->portions ?? $entry->servings, $entry->id, $entry->parts()->pluck('makes_product_id')->all());

            foreach ($this->forecaster->amountsOf($meal, $used) as $row) {
                [$product, $amount, $inPieces] = $row;
                $lots = $this->stock->servingNeedFor($product, $inPieces);
                $amount = ($row[3] ?? false) ? max(0, $lots->sum('amount') - $amount) : $amount;
                array_push($taken, ...$this->take($lots, $amount, $entry->date));
            }
        }

        $entry->forceFill(['consumed' => $taken])->saveQuietly();
    }

    /**
     * Put back what a meal took.
     */
    public function restore(MealPlanEntry $entry): void
    {
        foreach ($entry->consumed ?? [] as $row) {
            $lot = PantryItem::find($row['pantry_item_id']);
            $dates = ['opened_on' => $row['opened_on'], 'expires_on' => $row['expires_on']];

            if ($lot !== null) {
                $lot->update(['amount' => $lot->amount + $row['amount'], ...$dates]);
            } else {
                PantryItem::create([
                    'product_id' => $row['product_id'],
                    'amount' => $row['amount'],
                    'in_pieces' => $row['in_pieces'] ?? false,
                    'shopping_list_item_id' => $row['shopping_list_item_id'],
                    ...$dates,
                ]);
            }
        }

        $entry->forceFill(['consumed' => null])->saveQuietly();
    }

    /**
     * @param  Collection<int, PantryItem>  $lots
     * @return list<array<string, mixed>>
     */
    private function take(Collection $lots, float $amount, CarbonImmutable $day): array
    {
        $taken = [];

        foreach ($lots as $lot) {
            $part = min($lot->amount, $amount);

            if ($part <= self::EPSILON) {
                continue;
            }

            $taken[] = $this->note($lot, $part);
            $amount -= $part;

            if ($lot->amount - $part <= self::EPSILON) {
                $lot->delete();
            } else {
                $lot->update(['amount' => $lot->amount - $part, ...$this->opening($lot, $day)]);
            }
        }

        return $taken;
    }

    /**
     * What a lot looked like before an amount was taken from it.
     *
     * @return array<string, mixed>
     */
    private function note(PantryItem $lot, float $amount): array
    {
        return [
            'pantry_item_id' => $lot->id,
            'product_id' => $lot->product_id,
            'shopping_list_item_id' => $lot->shopping_list_item_id,
            'amount' => $amount,
            'in_pieces' => $lot->in_pieces,
            'opened_on' => $lot->opened_on?->toDateString(),
            'expires_on' => $lot->expires_on?->toDateString(),
        ];
    }

    /**
     * The dates of a package that is opened on the day of a meal; nothing
     * for one that was open before. The day of the meal is the household's
     * own day, which the clock of the server need not share.
     *
     * @return array<string, CarbonImmutable>
     */
    private function opening(PantryItem $lot, CarbonImmutable $day): array
    {
        if ($lot->opened_on !== null) {
            return [];
        }

        $shelfLife = $lot->product->shelf_life_opened_days;
        $expiresOn = $shelfLife === null ? $lot->expires_on : $day->addDays($shelfLife)->min($lot->expires_on ?? $day->addDays($shelfLife));

        return array_filter(['opened_on' => $day, 'expires_on' => $expiresOn]);
    }
}
