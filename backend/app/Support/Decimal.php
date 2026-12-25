<?php

namespace App\Support;

/** Exact arithmetic on numbers kept as text. Money and quantities never become floats. */
class Decimal
{
    /** Enough places for a price times a quantity times a rate, before the one rounding at the end. */
    private const WORK = 20;

    /** Rounds half away from zero, the way people round money. */
    public static function round(string $n, int $scale): string
    {
        // Adding zero writes the full number of places and turns "-0.00" into "0.00".
        return bcadd(bcround($n, $scale), '0', $scale);
    }

    public static function add(string $a, string $b, int $scale): string
    {
        return self::round(bcadd($a, $b, self::WORK), $scale);
    }

    public static function sub(string $a, string $b, int $scale): string
    {
        return self::round(bcsub($a, $b, self::WORK), $scale);
    }

    public static function mul(string $a, string $b, int $scale): string
    {
        return self::round(bcmul($a, $b, self::WORK), $scale);
    }

    public static function div(string $a, string $b, int $scale): string
    {
        return self::round(bcdiv($a, $b, self::WORK), $scale);
    }

    public static function cmp(string $a, string $b): int
    {
        return bccomp($a, $b, self::WORK);
    }
}
