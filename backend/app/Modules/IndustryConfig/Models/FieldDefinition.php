<?php

namespace App\Modules\IndustryConfig\Models;

use Illuminate\Database\Eloquent\Model;

class FieldDefinition extends Model
{
    protected $table = 'field_definitions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['options' => 'array', 'rules' => 'array', 'is_required' => 'boolean', 'is_locked' => 'boolean', 'is_searchable' => 'boolean', 'show_in_list' => 'boolean'];
    }
}
