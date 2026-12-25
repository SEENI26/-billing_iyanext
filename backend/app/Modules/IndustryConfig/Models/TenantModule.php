<?php

namespace App\Modules\IndustryConfig\Models;

use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class TenantModule extends Model
{
    use BelongsToTenant;

    protected $table = 'tenant_modules';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
