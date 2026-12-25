<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    use BelongsToTenant;

    protected $table = 'units';

    protected $guarded = ['id', 'tenant_id'];
}
