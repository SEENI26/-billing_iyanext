<?php

namespace App\Modules\Identity\Models;

use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** That a person works in a business. It is never deleted, so old records keep their names. */
class Membership extends Model
{
    use BelongsToTenant;

    protected $table = 'tenant_user_memberships';

    protected $fillable = ['user_id', 'status', 'last_login_at'];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return ['last_login_at' => 'datetime'];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
