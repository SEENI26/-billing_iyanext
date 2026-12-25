<?php

namespace App\Modules\IndustryConfig\Models;

use Illuminate\Database\Eloquent\Model;

class ModuleColumn extends Model
{
    public $timestamps = false;

    protected $table = 'module_columns';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_numeric' => 'boolean'];
    }
}
