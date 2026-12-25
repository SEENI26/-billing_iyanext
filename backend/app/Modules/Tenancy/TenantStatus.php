<?php

namespace App\Modules\Tenancy;

enum TenantStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';

    public function canUseApp(): bool
    {
        return $this === self::Trial || $this === self::Active;
    }
}
