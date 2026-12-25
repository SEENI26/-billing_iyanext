<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Brand extends Model
{
    use BelongsToTenant;

    protected $table = 'brands';

    protected $guarded = ['id', 'tenant_id'];
}
