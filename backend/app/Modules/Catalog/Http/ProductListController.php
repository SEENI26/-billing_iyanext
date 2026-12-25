<?php

namespace App\Modules\Catalog\Http;

use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Catalog\ProductLists;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProductListController
{
    public function __construct(private ProductLists $lists, private ConfigResolver $config, private TenantContext $context) {}

    public function index(): JsonResponse
    {
        $grouped = $this->hasGroups();

        return new JsonResponse(['data' => [
            'categories' => $grouped ? ProductCategory::orderBy('name')->get(['id', 'name', 'parent_id']) : [],
            'brands' => $grouped ? Brand::orderBy('name')->get(['id', 'name']) : [],
            'units' => Unit::orderBy('name')->get(['id', 'name', 'gst_code']),
            'common_units' => array_keys(ProductLists::COMMON_UNITS),
        ]]);
    }

    public function update(Request $request, string $kind, int $id): JsonResponse
    {
        $row = $this->find($kind, $id);
        $data = $request->validate(['name' => ['required', 'string', $kind === 'units' ? 'max:30' : 'max:100']] + ($kind === 'units' ? ['gst_code' => ['nullable', 'regex:/^[A-Z]{3}$/']] : []));
        $this->lists->update($kind, $row, ['name' => Str::squish($data['name'])] + $data);

        return new JsonResponse(['data' => $row->only(['id', 'name', 'parent_id', 'gst_code'])]);
    }

    public function destroy(string $kind, int $id): JsonResponse
    {
        $this->lists->delete($this->find($kind, $id));

        return new JsonResponse(null, 204);
    }

    private function find(string $kind, int $id): Model
    {
        // A product always has a unit; categories and brands are a module of their own.
        abort_unless($kind === 'units' || $this->hasGroups(), 403);

        return (ProductLists::KINDS[$kind])::findOrFail($id);
    }

    private function hasGroups(): bool
    {
        return $this->config->for($this->context->get())->hasModule('categories');
    }
}
