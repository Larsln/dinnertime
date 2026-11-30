<?php

namespace App\Services\Planning;

use App\Models\Recipe;
use Carbon\CarbonImmutable;

/**
 * Amount of a product a recipe consumes on a day.
 *
 * A demand served together with those for a generic product names the
 * one product whose stock it takes, when the recipe asks for that kind.
 */
final readonly class Demand
{
    public function __construct(
        public CarbonImmutable $date,
        public Recipe $recipe,
        public float $amount,
        public ?int $only = null,
    ) {}

    /**
     * The same demand, served by the stock of one product alone.
     */
    public function onlyFrom(int $productId): self
    {
        return new self($this->date, $this->recipe, $this->amount, $productId);
    }
}
