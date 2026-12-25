<?php

namespace App\Modules\Stock\Models;

use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Location extends Model
{
    use BelongsToTenant;

    protected $table = 'locations';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }
}
