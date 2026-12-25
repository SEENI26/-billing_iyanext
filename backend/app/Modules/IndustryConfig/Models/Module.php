<?php

namespace App\Modules\IndustryConfig\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Module extends Model
{
    protected $table = 'modules';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_core' => 'boolean',
            'is_active' => 'boolean',
            'is_built' => 'boolean',
            'requires_gstin' => 'boolean',
        ];
    }

    public function capabilities(): BelongsToMany
    {
        return $this->belongsToMany(Capability::class, 'module_capabilities', 'module_id', 'capability_key', 'id', 'key');
    }

    public function dependencies(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'module_dependencies', 'module_id', 'depends_on_id');
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(ModulePermission::class);
    }

    public function menuEntries(): HasMany
    {
        return $this->hasMany(MenuEntry::class);
    }

    public function columns(): HasMany
    {
        return $this->hasMany(ModuleColumn::class);
    }

    public function widgets(): HasMany
    {
        return $this->hasMany(ModuleWidget::class);
    }

    public function fields(): HasMany
    {
        return $this->hasMany(FieldDefinition::class);
    }
}
