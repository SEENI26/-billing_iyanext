<?php

namespace App\Modules\IndustryConfig\Models;

use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class TenantFieldOverride extends Model
{
    use BelongsToTenant;

    protected $table = 'tenant_field_overrides';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['is_hidden' => 'boolean', 'is_required' => 'boolean'];
    }
}
