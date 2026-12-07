<?php

namespace App\Models;

use App\Models\Concerns\BroadcastsChanges;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Shopping list covering the meals planned for a period.
 *
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property ?CarbonImmutable $leftovers_stocked_at
 * @property ?list<array<string, mixed>> $in_stock
 * @property ?array<int, array{answer: string, basis: string}> $stock_answers Whether stock in another measure covers a need, keyed by product id.
 */
#[Fillable(['starts_on', 'ends_on', 'leftovers_stocked_at', 'in_stock', 'stock_answers'])]
class ShoppingList extends Model
{
    use BroadcastsChanges;

    public static function broadcastArea(): string
    {
        return 'shopping';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'leftovers_stocked_at' => 'immutable_datetime',
            'in_stock' => 'array',
            'stock_answers' => 'array',
        ];
    }

    /**
     * Positions on the list.
     *
     * @return HasMany<ShoppingListItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ShoppingListItem::class);
    }
}
