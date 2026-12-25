<?php

namespace App\Modules\IndustryConfig\Models;

use Illuminate\Database\Eloquent\Model;

class ModulePermission extends Model
{
    public $timestamps = false;

    protected $table = 'module_permissions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_special' => 'boolean'];
    }
}
