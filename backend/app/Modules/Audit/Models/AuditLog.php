<?php

namespace App\Modules\Audit\Models;

use App\Modules\Audit\AppendOnly;
use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use AppendOnly, BelongsToTenant;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }
}
