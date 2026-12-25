<?php

namespace App\Modules\Identity\Support;

class IndianMobile
{
    /** Ten digits starting 6-9, however it was typed, or null. */
    public static function normalise(string $raw): ?string
    {
        if (! preg_match('/^[\d\s()+.\-]+$/', trim($raw))) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $raw);
        $digits = preg_replace('/^(?:0091|91|0)(?=\d{10}$)/', '', $digits);

        return preg_match('/^[6-9]\d{9}$/', $digits) ? $digits : null;
    }
}
