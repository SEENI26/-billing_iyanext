<?php

namespace App\Modules\Identity\Support;

class Gstin
{
    private const DIGITS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public static function normalise(string $gstin): string
    {
        return strtoupper(preg_replace('/\s/', '', $gstin));
    }

    public static function isValid(string $gstin): bool
    {
        $gstin = self::normalise($gstin);

        return preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin) === 1
            && $gstin[14] === self::checkDigit($gstin);
    }

    public static function stateCode(string $gstin): string
    {
        return substr(self::normalise($gstin), 0, 2);
    }

    private static function checkDigit(string $gstin): string
    {
        $sum = 0;
        for ($i = 0; $i < 14; $i++) {
            $value = strpos(self::DIGITS, $gstin[$i]) * ($i % 2 ? 2 : 1);
            $sum += intdiv($value, 36) + $value % 36;
        }

        return self::DIGITS[(36 - $sum % 36) % 36];
    }
}
