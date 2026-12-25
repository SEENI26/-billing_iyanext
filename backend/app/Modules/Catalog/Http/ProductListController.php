<?php

namespace App\Modules\Catalog\Http;

use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\ProductCategory;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Catalog\ProductLists;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProductListController
{
    public function __construct(private ProductLists $lists) {}

    public function index(): JsonResponse
    {
        return new JsonResponse(['data' => [
            'categories' => ProductCategory::orderBy('name')->get(['id', 'name', 'parent_id']),
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
            'units' => Unit::orderBy('name')->get(['id', 'name', 'gst_code']),
            'common_units' => array_keys(ProductLists::COMMON_UNITS),
        ]]);
    }

    public function update(Request $request, string $kind, int $id): JsonResponse
    {
        $row = (ProductLists::KINDS[$kind])::findOrFail($id);
        $data = $request->validate(['name' => ['required', 'string', $kind === 'units' ? 'max:30' : 'max:100']] + ($kind === 'units' ? ['gst_code' => ['nullable', 'regex:/^[A-Z]{3}$/']] : []));
        $this->lists->update($kind, $row, ['name' => Str::squish($data['name'])] + $data);

        return new JsonResponse(['data' => $row->only(['id', 'name', 'parent_id', 'gst_code'])]);
    }

    public function destroy(string $kind, int $id): JsonResponse
    {
        $this->lists->delete((ProductLists::KINDS[$kind])::findOrFail($id));

        return new JsonResponse(null, 204);
    }
}
