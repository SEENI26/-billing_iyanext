<?php

namespace App\Modules\Stock;

use App\Support\Decimal;

/** Quantity and weighted average cost after one change. */
class StockMath
{
    /**
     * @param  string  $change  above zero comes in, below zero goes out
     * @param  string|null  $cost  what one unit of the change cost, or null for the current average
     * @return array{0: string, 1: string} quantity and average cost
     */
    public static function apply(string $qty, string $avg, string $change, ?string $cost): array
    {
        $new = Decimal::add($qty, $change, 3);
        $same = [$new, Decimal::round($avg, 6)];

        if ($cost === null) {
            return $same;
        }
        // Nothing was there to average with, so the goods coming in set the cost.
        if (Decimal::cmp($change, '0') > 0 && Decimal::cmp($qty, '0') <= 0) {
            return [$new, Decimal::round($cost, 6)];
        }
        if (Decimal::cmp($new, '0') <= 0) {
            return $same;
        }
        // The same sum serves both ways: what comes in adds its value, what is taken back removes it.
        $value = Decimal::add(Decimal::mul($qty, $avg, 9), Decimal::mul($change, $cost, 9), 9);

        return Decimal::cmp($value, '0') < 0 ? $same : [$new, Decimal::div($value, $new, 6)];
    }
}
