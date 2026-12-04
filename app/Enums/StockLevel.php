<?php

namespace App\Enums;

/**
 * How much there is of a product that is counted roughly: a staple the
 * household does not weigh, such as salt or oil.
 */
enum StockLevel: string
{
    case There = 'there';
    case Low = 'low';
    case Out = 'out';

    /**
     * Whether more has to be bought.
     */
    public function callsForPurchase(): bool
    {
        return $this !== self::There;
    }
}
