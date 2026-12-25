<?php

namespace App\Modules\Stock\Models;

use App\Modules\Audit\AppendOnly;
use App\Modules\Stock\MovementKind;
use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    use AppendOnly, BelongsToTenant;

    protected $table = 'stock_movements';

    protected $guarded = ['id', 'tenant_id'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['kind' => MovementKind::class, 'happened_on' => 'date', 'created_at' => 'datetime'];
    }
}
