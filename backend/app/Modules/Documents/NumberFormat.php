<?php

namespace App\Modules\Documents;

/** How a document's number is written, for example INV/26-27/0042. */
class NumberFormat
{
    /** GST's limit for the number of an invoice. */
    public const LONGEST = 16;

    /** The financial year a date is in: "26-27", or "2026" when the year starts in January. */
    public static function year(string $date, int $startMonth): string
    {
        [$year, $month] = array_map(intval(...), explode('-', $date));
        if ($startMonth === 1) {
            return (string) $year;
        }
        $from = $month < $startMonth ? $year - 1 : $year;

        return sprintf('%02d-%02d', $from % 100, ($from + 1) % 100);
    }

    /** @param  array{prefix: ?string, digits: int, reset_yearly: bool}  $series */
    public static function write(array $series, int $number, string $date, int $startMonth): string
    {
        return $series['prefix'].($series['reset_yearly'] ? self::year($date, $startMonth).'/' : '').str_pad((string) $number, (int) $series['digits'], '0', STR_PAD_LEFT);
    }

    /** @param  array{prefix: ?string, next_number: int, digits: int, reset_yearly: bool}  $series */
    public static function fits(array $series, int $startMonth): bool
    {
        // Every year is written with the same number of characters.
        return strlen(self::write($series, (int) $series['next_number'], '2026-01-01', $startMonth)) <= self::LONGEST;
    }

    public static function tooLong(): string
    {
        return __('This number would be longer than :max characters, the most GST allows. Use a shorter prefix or fewer digits.', ['max' => self::LONGEST]);
    }
}
