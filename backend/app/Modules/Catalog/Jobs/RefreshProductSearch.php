<?php

namespace App\Modules\Catalog\Jobs;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\ProductService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** After a brand or category is renamed, its products are found by the new name. */
class RefreshProductSearch implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $kind, private int $id) {}

    public function handle(ProductService $products): void
    {
        $products->refreshSearch(Product::query()->where(fn ($q) => $this->kind === 'brands'
            ? $q->where('brand_id', $this->id)
            : $q->where('category_id', $this->id)->orWhere('subcategory_id', $this->id)));
    }
}
