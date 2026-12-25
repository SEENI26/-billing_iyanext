<?php

namespace App\Modules\Access\Models;

use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use BelongsToTenant;

    protected $fillable = ['key', 'name', 'name_ta', 'permissions', 'data_access'];

    protected $attributes = ['data_access' => 'all'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'is_owner' => 'boolean'];
    }
}
