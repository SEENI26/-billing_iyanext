<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Parties\Models\Supplier;
use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductSupplier extends Model
{
    use BelongsToTenant;

    protected $table = 'product_suppliers';

    protected $guarded = ['id', 'tenant_id'];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
