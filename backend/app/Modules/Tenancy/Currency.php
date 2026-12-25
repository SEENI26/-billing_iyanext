<?php

namespace App\Modules\Tenancy;

/** Currencies a business can keep its books in. All of them have two decimals, which is what amounts are stored with. */
class Currency
{
    public const NAMES = [
        'INR' => 'Indian rupee', 'AED' => 'UAE dirham', 'EUR' => 'Euro', 'GBP' => 'British pound',
        'LKR' => 'Sri Lankan rupee', 'MYR' => 'Malaysian ringgit', 'SGD' => 'Singapore dollar', 'USD' => 'US dollar',
    ];
}
