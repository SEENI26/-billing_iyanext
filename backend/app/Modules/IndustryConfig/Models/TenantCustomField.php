<?php

namespace App\Modules\IndustryConfig\Models;

use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class TenantCustomField extends Model
{
    use BelongsToTenant;

    protected $table = 'tenant_custom_fields';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['options' => 'array', 'is_required' => 'boolean', 'is_hidden' => 'boolean'];
    }
}
