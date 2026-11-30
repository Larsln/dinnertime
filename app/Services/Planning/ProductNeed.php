<?php

namespace App\Services\Planning;

use App\Models\Product;

/**
 * Everything the meals of a period ask of one product, before the stock
 * is looked at.
 */
final class ProductNeed
{
    /**
     * @var list<Demand>
     */
    public array $demands = [];

    public bool $approximate = false;

    public bool $unquantified = false;

    /**
     * Quantities that cannot be converted, keyed by unit id, with 0 standing for pieces.
     *
     * @var array<int, float>
     */
    public array $unconverted = [];

    /**
     * Ids of the other products whose stock serves these needs too.
     *
     * @var list<int>
     */
    public array $pooled = [];

    public function __construct(public readonly Product $product) {}

    /**
     * Amount the recipes consume in the product's base unit.
     */
    public function total(): float
    {
        return array_sum(array_map(fn (Demand $demand) => $demand->amount, $this->demands));
    }

    /**
     * Answer for the needs of the generic product as well. What was asked
     * of this kind by name keeps to its own stock, the generic needs take
     * whatever is there.
     */
    public function absorb(self $generic): void
    {
        $own = array_map(fn (Demand $demand) => $demand->onlyFrom($this->product->id), $this->demands);
        $this->demands = [...$own, ...$generic->demands];
        usort($this->demands, fn (Demand $a, Demand $b) => $a->date <=> $b->date);
        $this->approximate = $this->approximate || $generic->approximate;
        $this->unquantified = $this->unquantified || $generic->unquantified;

        foreach ($generic->unconverted as $unitKey => $quantity) {
            $this->unconverted[$unitKey] = ($this->unconverted[$unitKey] ?? 0) + $quantity;
        }
    }
}
