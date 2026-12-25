<?php

namespace App\Modules\Subscription;

use App\Support\ApiProblem;

/** What a subscription can put a number on. */
enum Limit: string
{
    case Users = 'users';
    case Storage = 'storage_mb';
    case Products = 'products';
    case Customers = 'customers';

    /** Where a plan keeps the number that new subscriptions start with. */
    public function planColumn(): string
    {
        return match ($this) {
            self::Users => 'user_limit',
            self::Storage => 'storage_limit_mb',
            self::Products => 'product_limit',
            self::Customers => 'customer_limit',
        };
    }

    public function reached(int $limit): ApiProblem
    {
        return match ($this) {
            self::Users => new ApiProblem('user_limit_reached', __('Your plan allows :limit active users.', ['limit' => $limit])),
            self::Storage => new ApiProblem('storage_limit_reached', __('Your plan allows :limit MB of files.', ['limit' => $limit])),
            self::Products => new ApiProblem('product_limit_reached', __('Your plan allows :limit products.', ['limit' => $limit])),
            self::Customers => new ApiProblem('customer_limit_reached', __('Your plan allows :limit customers.', ['limit' => $limit])),
        };
    }
}
