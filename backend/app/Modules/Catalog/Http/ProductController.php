<?php

namespace App\Modules\Catalog\Http;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\ProductPayload;
use App\Modules\Catalog\ProductService;
use App\Modules\Tenancy\TenantContext;
use App\Support\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController
{
    public function __construct(private ProductService $products, private ProductPayload $payload) {}

    public function index(Request $request): JsonResponse
    {
        $filter = $request->validate(['q' => ['nullable', 'string', 'max:200'], 'active' => ['nullable', 'boolean'], 'category' => ['nullable', 'integer'], 'brand' => ['nullable', 'integer']]);
        $page = Listing::matching(Product::with(Product::NAMES), $filter['q'] ?? null)
            ->where('is_active', (bool) ($filter['active'] ?? true))
            ->when($filter['category'] ?? null, fn ($q, $id) => $q->where(fn ($q) => $q->where('category_id', $id)->orWhere('subcategory_id', $id)))
            ->when($filter['brand'] ?? null, fn ($q, $id) => $q->where('brand_id', $id))
            ->orderBy('name')->orderBy('id')->paginate(Listing::PER_PAGE);
        $rows = $this->payload->many($page->items(), $request->user());

        return new JsonResponse(['data' => $rows, 'meta' => Listing::meta($page)]);
    }

    public function search(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:200'], 'limit' => ['nullable', 'integer', 'between:1,50']]);

        return new JsonResponse(['data' => $this->payload->many($this->products->search($data['q'] ?? '', (int) ($data['limit'] ?? 20)), $request->user())]);
    }

    public function show(Request $request, Product $product): JsonResponse
    {
        return $this->respond($request, $product);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->respond($request, $this->products->save(null, $request->all(), $request->user()), 201);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        return $this->respond($request, $this->products->save($product, $request->all(), $request->user()));
    }

    public function active(Request $request, Product $product): JsonResponse
    {
        $this->products->setActive($product, $request->validate(['is_active' => ['required', 'boolean']])['is_active']);

        return $this->respond($request, $product);
    }

    public function suppliers(Request $request, Product $product, TenantContext $context): JsonResponse
    {
        $rows = $request->validate([
            'suppliers' => ['present', 'array', 'list', 'max:50'],
            'suppliers.*.supplier_id' => ['required', 'integer', 'distinct', Rule::exists('suppliers', 'id')->where('tenant_id', $context->id())],
            'suppliers.*.supplier_code' => ['nullable', 'string', 'max:60'],
        ])['suppliers'];
        $this->products->setSuppliers($product, $rows);

        return $this->respond($request, $product);
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->products->delete($product);

        return new JsonResponse(null, 204);
    }

    private function respond(Request $request, Product $product, int $status = 200): JsonResponse
    {
        return new JsonResponse(['data' => $this->payload->one($product, $request->user())], $status);
    }
}
