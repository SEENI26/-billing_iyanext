<?php

namespace App\Modules\Catalog;

use App\Modules\Access\PermissionChecker;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\IndustryConfig\EntityFields;
use App\Modules\Stock\StockLevel;
use App\Modules\Stock\StockService;
use Illuminate\Support\Collection;

/** What one person is shown of products. */
class ProductPayload
{
    public function __construct(private EntityFields $fields, private PermissionChecker $permissions, private StockService $stock) {}

    /** @param  list<Product>|Collection<int, Product>  $products */
    public function many(array|Collection $products, User $user, bool $full = false): array
    {
        $allowed = $this->permissions->for($user);
        $fields = array_filter($this->fields->for('product', $user), fn ($f) => $f['key'] !== 'opening_stock');
        $levels = in_array('stock.view', $allowed, true) ? $this->stock->levels(collect($products)->pluck('id')->all()) : null;
        $costs = in_array('products.see_purchase_price', $allowed, true);
        $payload = [];
        foreach ($products as $p) {
            $payload[] = ['id' => $p->id, 'is_active' => $p->is_active, 'has_image' => $p->image_path !== null, 'values' => $this->fields->values($fields, $p), 'updated_at' => $p->updated_at?->toIso8601String()]
                + ($levels === null ? [] : ['stock' => $this->level($p, $levels[$p->id], $costs)])
                + ($full ? ['has_history' => $this->stock->hasMoved($p->id)] : [])
                + ($full && in_array('suppliers.view', $allowed, true) ? ['suppliers' => $this->suppliers($p)] : []);
        }

        return $payload;
    }

    public function one(Product $product, User $user): array
    {
        return $this->many([$product], $user, full: true)[0];
    }

    private function level(Product $product, array $level, bool $costs): array
    {
        return ['quantity' => $level['quantity'], 'status' => StockLevel::status($product, $level['quantity'])]
            + ($costs ? ['average_cost' => $level['average_cost'], 'value' => StockLevel::value($level['quantity'], $level['average_cost'])] : []);
    }

    private function suppliers(Product $product): array
    {
        return $product->loadMissing('suppliers.supplier')->suppliers->map(fn ($s) => ['supplier_id' => $s->supplier_id, 'name' => $s->supplier->name, 'supplier_code' => $s->supplier_code])->all();
    }
}
