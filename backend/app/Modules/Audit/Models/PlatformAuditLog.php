<?php

namespace App\Modules\Audit\Models;

use App\Modules\Audit\AppendOnly;
use Illuminate\Database\Eloquent\Model;

class PlatformAuditLog extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }
}
