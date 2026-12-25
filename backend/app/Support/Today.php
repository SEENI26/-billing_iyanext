<?php

namespace App\Support;

use App\Modules\Tenancy\TenantContext;

/** The date on the wall in the shop, whatever clock the server keeps. */
class Today
{
    public static function date(): string
    {
        $context = app(TenantContext::class);

        return now($context->isSet() ? $context->get()->timezone : 'Asia/Kolkata')->toDateString();
    }
}
