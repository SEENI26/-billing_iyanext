<?php

namespace App\Modules\Stock\Models;

use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class StockBalance extends Model
{
    use BelongsToTenant;

    protected $table = 'stock_balances';

    protected $guarded = ['id', 'tenant_id'];
}
