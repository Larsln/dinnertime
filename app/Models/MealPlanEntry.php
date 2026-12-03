<?php

namespace App\Models;

use App\Enums\MealType;
use App\Models\Concerns\BroadcastsChanges;
use App\Services\Planning\PantryConsumer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Recipe scheduled for one meal on one day.
 *
 * `servings` counts the people who eat. `eaters` names the household
 * members among them with the share of a standard portion each gets, and
 * `guests` the others, who get a standard portion. `portions` is what is
 * cooked and shopped for, the servings while it is not set. An entry with
 * a `parent_id` hangs on that meal: it is a side served with it, or with
 * `makes_product_id` a part that makes one of its ingredients at home.
 *
 * @property CarbonImmutable $date
 * @property MealType $meal
 * @property ?list<array{user_id: int, factor: float}> $eaters
 * @property ?float $portions
 * @property ?list<array<string, mixed>> $consumed What the meal took out of the pantry when it was cooked.
 */
#[Fillable(['date', 'meal', 'recipe_id', 'servings', 'cooked_at', 'eaters', 'guests', 'portions', 'parent_id', 'makes_product_id'])]
class MealPlanEntry extends Model
{
    use BroadcastsChanges;

    public static function broadcastArea(): string
    {
        return 'plan';
    }

    /**
     * Let the pantry follow whenever a meal is marked as cooked or not.
     */
    protected static function booted(): void
    {
        static::updated(function (self $entry) {
            if ($entry->wasChanged('cooked_at')) {
                app(PantryConsumer::class)->follow($entry);
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'meal' => MealType::class,
            'cooked_at' => 'immutable_datetime',
            'eaters' => 'array',
            'portions' => 'float',
            'consumed' => 'array',
        ];
    }

    /**
     * Recipe that is cooked.
     *
     * @return BelongsTo<Recipe, $this>
     */
    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }

    /**
     * Sides served with the meal.
     *
     * @return HasMany<MealPlanEntry, $this>
     */
    public function sides(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->whereNull('makes_product_id');
    }

    /**
     * Ingredients of the meal that are made at home.
     *
     * @return HasMany<MealPlanEntry, $this>
     */
    public function parts(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->whereNotNull('makes_product_id');
    }

    /**
     * Meal the side or part hangs on.
     *
     * @return BelongsTo<MealPlanEntry, $this>
     */
    public function servedWith(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * What those who ate said about their portion.
     *
     * @return HasMany<PortionFeedback, $this>
     */
    public function feedback(): HasMany
    {
        return $this->hasMany(PortionFeedback::class);
    }

    /**
     * Share of a standard portion cooked for a member. Whoever is not
     * named among the eaters counts as a guest.
     */
    public function factorOf(int $userId): float
    {
        return (float) (collect($this->eaters)->firstWhere('user_id', $userId)['factor'] ?? 1);
    }
}
