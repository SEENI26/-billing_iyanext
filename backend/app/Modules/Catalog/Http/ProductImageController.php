<?php

namespace App\Modules\Catalog\Http;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\ProductService;
use App\Support\ImageRedraw;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImageController
{
    private const MAX_SIDE = 800;

    public function show(Product $product): StreamedResponse
    {
        abort_unless($product->image_path && Storage::disk('local')->exists($product->image_path), 404);

        return Storage::disk('local')->response($product->image_path, 'product.png', ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=0, must-revalidate', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function store(Request $request, Product $product, ProductService $products): JsonResponse
    {
        $request->validate(['image' => ImageRedraw::RULES]);
        $products->setImage($product, ImageRedraw::png($request->file('image')->getContent(), self::MAX_SIDE));

        return new JsonResponse(null, 204);
    }

    public function destroy(Product $product, ProductService $products): JsonResponse
    {
        $products->setImage($product, null);

        return new JsonResponse(null, 204);
    }
}
