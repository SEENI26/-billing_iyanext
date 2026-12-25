<?php

namespace App\Modules\Tenancy;

/** What a person decided. Whether the subscription has run out is worked out by BusinessAccess. */
enum TenantStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';
    case Archived = 'archived';
}
