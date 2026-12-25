<?php

namespace App\Modules\Stock\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAdjustmentLine extends Model
{
    use BelongsToTenant;

    protected $table = 'stock_adjustment_lines';

    protected $guarded = ['id', 'tenant_id'];

    public $timestamps = false;

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
