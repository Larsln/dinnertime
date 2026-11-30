<?php

namespace App\Services\Planning;

use App\Models\Product;

/**
 * Decides which product answers for what recipes ask of a generic one.
 *
 * A generic product such as onion has kinds such as red onion. A recipe
 * that asks for the generic is content with any kind, one that asks for
 * a kind is not content with another. So when a period needs both, the
 * kind is bought for both. What is at home of kinds nobody asks for by
 * name serves the generic needs as well.
 */
class GenericNeeds
{
    /**
     * @param  array<int, ProductNeed>  $needs  Keyed by product id.
     * @return array<int, ProductNeed>
     */
    public function pool(array $needs): array
    {
        foreach ($this->kinds() as $genericId => $kindIds) {
            if (! isset($needs[$genericId])) {
                continue;
            }

            $asked = array_values(array_filter($kindIds, fn (int $id) => isset($needs[$id])));
            usort($asked, fn (int $a, int $b) => $needs[$b]->total() <=> $needs[$a]->total());
            $target = $needs[$asked[0] ?? $genericId];
            $target->pooled = array_values(array_diff([$genericId, ...$kindIds], $asked, [$target->product->id]));

            if ($target !== $needs[$genericId]) {
                $target->absorb($needs[$genericId]);
                unset($needs[$genericId]);
            }
        }

        return $needs;
    }

    /**
     * Ids of the kinds of every generic product, keyed by its id. Kinds
     * measured in another base unit are left out, since their stock
     * cannot be counted together.
     *
     * @return array<int, list<int>>
     */
    private function kinds(): array
    {
        return Product::query()
            ->whereNotNull('generic_id')
            ->with('generic:id,base_unit')
            ->get(['id', 'generic_id', 'base_unit'])
            ->filter(fn (Product $kind) => $kind->generic?->base_unit === $kind->base_unit)
            ->groupBy('generic_id')
            ->map(fn ($kinds) => $kinds->pluck('id')->all())
            ->all();
    }
}
