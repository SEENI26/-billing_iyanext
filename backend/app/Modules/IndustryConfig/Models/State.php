<?php

namespace App\Modules\IndustryConfig\Models;

use Illuminate\Database\Eloquent\Model;

class State extends Model
{
    public $timestamps = false;

    protected $table = 'states';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_union_territory' => 'boolean', 'uses_utgst' => 'boolean'];
    }
}
