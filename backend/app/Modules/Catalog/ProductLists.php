<?php

namespace App\Modules\Catalog;

use App\Modules\Audit\AuditLogger;
use App\Modules\Catalog\Jobs\RefreshProductSearch;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\Unit;
use App\Support\InUse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Categories, brands and units. They come into being by being typed on a product. */
class ProductLists
{
    public const KINDS = ['categories' => ProductCategory::class, 'brands' => Brand::class, 'units' => Unit::class];

    /** Offered from the start, with the code GST returns use. Added to a business only once used. */
    public const COMMON_UNITS = ['Nos' => 'NOS', 'Kg' => 'KGS', 'g' => 'GMS', 'Litre' => 'LTR', 'ml' => 'MLT', 'Metre' => 'MTR', 'Box' => 'BOX', 'Pack' => 'PAC', 'Dozen' => 'DOZ', 'Pair' => 'PRS'];

    public function __construct(private AuditLogger $audit) {}

    /** Finds a name whatever its capitals and spaces, or adds it. */
    public function resolve(string $kind, string $name, ?int $parentId = null): int
    {
        $row = ['name' => Str::squish($name)] + ($kind === 'categories' ? ['parent_id' => $parentId] : []);
        $more = [];
        if ($kind === 'units') {
            $common = array_find_key(self::COMMON_UNITS, fn ($code, $unit) => mb_strtolower($unit) === mb_strtolower($row['name']));
            $row['name'] = $common ?? $row['name'];
            $more = ['gst_code' => self::COMMON_UNITS[$common] ?? null];
        }

        return (self::KINDS[$kind])::firstOrCreate($row, $more)->id;
    }

    public function update(string $kind, Model $row, array $data): void
    {
        $before = $row->getAttributes();
        try {
            DB::transaction(function () use ($kind, $row, $data, $before) {
                $row->update($data);
                $this->audit->changed('product_list.updated', $row, array_intersect_key($before, $data));
                if ($row->wasChanged('name') && $kind !== 'units') {
                    RefreshProductSearch::dispatch($kind, $row->id)->afterCommit();
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('This name is already in the list.')]);
        }
    }

    public function delete(Model $row): void
    {
        InUse::check(fn () => DB::transaction(function () use ($row) {
            $row->delete();
            $this->audit->record('product_list.deleted', $row, ['name' => $row->name]);
        }), __('Products use this, so it cannot be deleted.'));
    }
}
