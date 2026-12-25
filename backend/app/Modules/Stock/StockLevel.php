<?php

namespace App\Modules\Stock;

use App\Modules\Catalog\Models\Product;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;

/** What a quantity means for a product: fine, low, out or too much. */
class StockLevel
{
    public const FILTERS = ['low', 'out', 'over'];

    /** @return 'service'|'out'|'low'|'over'|'ok' */
    public static function status(Product $product, string $quantity): string
    {
        return match (true) {
            $product->is_service => 'service',
            Decimal::cmp($quantity, '0') <= 0 => 'out',
            $product->min_stock !== null && Decimal::cmp($quantity, $product->min_stock) <= 0 => 'low',
            $product->max_stock !== null && Decimal::cmp($quantity, $product->max_stock) > 0 => 'over',
            default => 'ok',
        };
    }

    /** The same rules in the database. "Low" also lists what has run out: both need buying. */
    public static function filter(Builder $query, string $status): void
    {
        match ($status) {
            'out' => $query->where('stock_balances.quantity', '<=', 0),
            'low' => $query->where(fn ($q) => $q->where('stock_balances.quantity', '<=', 0)->orWhereColumn('stock_balances.quantity', '<=', 'products.min_stock')),
            'over' => $query->whereColumn('stock_balances.quantity', '>', 'products.max_stock'),
        };
    }

    /** Stock below zero is worth nothing, not less than nothing. */
    public static function value(string $quantity, string $cost): string
    {
        return Decimal::cmp($quantity, '0') > 0 ? Decimal::mul($quantity, $cost, 2) : '0.00';
    }
}
