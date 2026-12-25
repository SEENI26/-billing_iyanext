<?php

namespace App\Modules\Tenancy\Models;

use App\Modules\Tenancy\TenantStatus;
use Illuminate\Database\Eloquent\Model;

/** A registered business. */
class Tenant extends Model
{
    protected $guarded = ['id', 'public_code'];

    protected $attributes = ['status' => 'draft', 'timezone' => 'Asia/Kolkata', 'currency' => 'INR', 'created_via' => 'sign_up'];

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'activated_at' => 'datetime',
            'archived_at' => 'datetime',
            'suspended_at' => 'datetime',
            'support_access_enabled' => 'boolean',
            'config_version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $tenant): void {
            $tenant->public_code ??= strtoupper(bin2hex(random_bytes(5)));
            $tenant->business_code ??= $tenant->public_code;
        });
    }
}
