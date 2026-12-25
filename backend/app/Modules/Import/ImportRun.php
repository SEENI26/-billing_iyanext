<?php

namespace App\Modules\Import;

use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One CSV file sent in: first checked, then imported once the person agrees. */
class ImportRun extends Model
{
    use BelongsToTenant;

    protected $table = 'import_runs';

    protected $guarded = ['id', 'tenant_id'];

    protected $attributes = ['ignored' => '[]', 'problems' => '[]'];

    protected function casts(): array
    {
        return ['ignored' => 'array', 'problems' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
