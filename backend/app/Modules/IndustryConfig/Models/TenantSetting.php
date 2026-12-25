<?php

namespace App\Modules\IndustryConfig\Models;

use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class TenantSetting extends Model
{
    use BelongsToTenant;

    protected $table = 'tenant_settings';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
