<?php

namespace App\Modules\IndustryConfig\Models;

use Illuminate\Database\Eloquent\Model;

class MenuEntry extends Model
{
    public $timestamps = false;

    protected $table = 'menu_entries';

    protected $guarded = ['id'];
}
