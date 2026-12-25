<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class ProductCategory extends Model
{
    use BelongsToTenant;

    protected $table = 'product_categories';

    protected $guarded = ['id', 'tenant_id'];
}
