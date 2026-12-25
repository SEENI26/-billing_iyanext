<?php

namespace App\Modules\IndustryConfig\Models;

use Illuminate\Database\Eloquent\Model;

class ModuleWidget extends Model
{
    public $timestamps = false;

    protected $table = 'module_widgets';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_standard' => 'boolean'];
    }
}
