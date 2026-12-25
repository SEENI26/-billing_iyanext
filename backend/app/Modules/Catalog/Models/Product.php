<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Category, subcategory, brand and unit read as names, the way the form and a CSV file give them. */
class Product extends Model
{
    use BelongsToTenant;

    public const NAMES = ['categoryRow', 'subcategoryRow', 'brandRow', 'unitRow'];

    protected $table = 'products';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['attributes' => 'array', 'is_active' => 'boolean', 'is_service' => 'boolean'];
    }

    public function categoryRow(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function subcategoryRow(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'subcategory_id');
    }

    public function brandRow(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function unitRow(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function suppliers(): HasMany
    {
        return $this->hasMany(ProductSupplier::class);
    }

    public function getCategoryAttribute(): ?string
    {
        return $this->categoryRow?->name;
    }

    public function getSubcategoryAttribute(): ?string
    {
        return $this->subcategoryRow?->name;
    }

    public function getBrandAttribute(): ?string
    {
        return $this->brandRow?->name;
    }

    public function getUnitAttribute(): ?string
    {
        return $this->unitRow?->name;
    }
}
