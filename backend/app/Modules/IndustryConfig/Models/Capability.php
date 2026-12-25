<?php

namespace App\Modules\IndustryConfig\Models;

use Illuminate\Database\Eloquent\Model;

class Capability extends Model
{
    public $timestamps = false;

    protected $table = 'capabilities';

    protected $guarded = ['id'];

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';
}
