<?php

namespace App\Services\Planning;

use Carbon\CarbonImmutable;

/**
 * Opened amount of a product together with the day it stops being usable.
 * It names its product where the stock of several kinds is used together,
 * and tells whether it is at home already or still to be bought.
 */
final class StockLot
{
    public function __construct(
        public float $amount,
        public readonly ?CarbonImmutable $openedOn,
        public readonly ?CarbonImmutable $expiresOn,
        public readonly ?int $productId = null,
        public readonly bool $isBought = false,
    ) {}

    public function isExpiredOn(CarbonImmutable $date): bool
    {
        return $this->expiresOn !== null && $this->expiresOn->lt($date);
    }
}
