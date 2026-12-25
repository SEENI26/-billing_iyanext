<?php

namespace App\Modules\IndustryConfig\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Industry extends Model
{
    protected $table = 'industries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function modules(): BelongsToMany
    {
        return $this->belongsToMany(Module::class, 'industry_modules')->withPivot('on_by_default');
    }

    public function documentLayouts(): HasMany
    {
        return $this->hasMany(IndustryDocumentLayout::class);
    }

    public function dashboardLayout(): HasOne
    {
        return $this->hasOne(IndustryDashboardLayout::class);
    }
}
