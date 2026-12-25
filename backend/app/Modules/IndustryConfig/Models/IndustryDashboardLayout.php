<?php

namespace App\Modules\IndustryConfig\Models;

use Illuminate\Database\Eloquent\Model;

class IndustryDashboardLayout extends Model
{
    public $timestamps = false;

    protected $table = 'industry_dashboard_layouts';

    protected $guarded = ['id'];

    public $incrementing = false;

    protected $primaryKey = 'industry_id';

    protected function casts(): array
    {
        return ['widgets' => 'array'];
    }
}
