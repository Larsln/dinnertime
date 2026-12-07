<?php

namespace App\Services\Catalog;

use App\Enums\BaseUnit;
use App\Enums\ReviewStatus;
use App\Enums\ValueSource;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Support\Collection;

/**
 * Keeps the conversions every product states, so the classic recipe units
 * always carry either an amount or the note that they cannot be converted.
 */
class FixedConversions
{
    /**
     * Keys of the units every product states a conversion for.
     */
    public const array CORE_KEYS = ['gram', 'milliliter', 'tablespoon', 'teaspoon', 'pinch'];

    /**
     * Units every product states a conversion for, pieces included.
     *
     * @return Collection<int, Unit>
     */
    public function units(): Collection
    {
        return Unit::whereIn('key', [...self::CORE_KEYS, Unit::PIECE_KEY])->get();
    }

    /**
     * Whether the unit is settled by rule for the product instead of by a
     * value: pieces never meet weights or volumes, and nothing counted in
     * pieces is measured with a spoon.
     */
    public function isLocked(Product $product, ?Unit $unit): bool
    {
        return $product->base_unit->neverConverts($unit)
            || ($product->base_unit === BaseUnit::Piece && in_array($unit?->key, self::CORE_KEYS, true));
    }

    /**
     * Bring the stored conversions in line with the rules: drop those the
     * base unit measures itself, record the locked units as not convertible
     * and forget locks a changed base unit no longer asks for.
     */
    public function settle(Product $product): void
    {
        foreach ($this->units() as $unit) {
            if ($product->base_unit->isMeasuredBy($unit)) {
                $product->conversions()->where('unit_id', $unit->id)->delete();
            } elseif ($this->isLocked($product, $unit)) {
                $this->lock($product, $unit);
            } else {
                $product->conversions()->where('unit_id', $unit->id)->where('source', ValueSource::Rule)->delete();
            }
        }

        $product->unsetRelation('conversions');
    }

    private function lock(Product $product, Unit $unit): void
    {
        $conversion = $product->conversions()->firstOrNew(['unit_id' => $unit->id]);

        if (! $conversion->exists || $conversion->amount_in_base !== null) {
            $conversion->fill(['amount_in_base' => null, 'status' => ReviewStatus::Confirmed, 'source' => ValueSource::Rule])->save();
        }
    }
}
