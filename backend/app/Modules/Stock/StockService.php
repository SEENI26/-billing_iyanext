<?php

namespace App\Modules\Stock;

use App\Modules\Catalog\Models\Product;
use App\Modules\IndustryConfig\Models\TenantSetting;
use App\Modules\Stock\Models\Location;
use App\Modules\Stock\Models\StockAdjustmentLine;
use App\Modules\Stock\Models\StockBalance;
use App\Modules\Stock\Models\StockMovement;
use App\Support\ApiProblem;
use App\Support\Decimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

/** The only way stock changes: a movement and the running balance, saved together. */
class StockService
{
    /** Gives a new product its row in the stock, so there is always one to lock. */
    public function open(Product $product): void
    {
        StockBalance::firstOrCreate(['location_id' => $this->locationId(), 'product_id' => $product->id]);
    }

    /**
     * @param  list<array{product_id: int, quantity: string, unit_cost?: ?string}>  $lines  above zero comes in, below zero goes out
     * @return list<StockMovement> none for services
     */
    public function move(MovementKind $kind, string $sourceType, int $sourceId, array $lines, string $date): array
    {
        $balances = $this->lock(array_column($lines, 'product_id'));
        $products = Product::whereIn('id', array_column($lines, 'product_id'))->get(['id', 'tenant_id', 'name', 'is_service'])->keyBy('id');
        $mayGoBelowZero = $this->allowsNegative();
        $movements = [];

        foreach ($lines as $line) {
            $product = $products->get($line['product_id']) ?? throw new LogicException("There is no product {$line['product_id']} in this business.");
            if ($product->is_service || Decimal::cmp($line['quantity'], '0') === 0) {
                continue;
            }
            $balance = $balances[$product->id];
            if (! $mayGoBelowZero && Decimal::cmp($line['quantity'], '0') < 0 && Decimal::cmp(Decimal::add($balance->quantity, $line['quantity'], 3), '0') < 0) {
                throw new ApiProblem('not_enough_stock', __('There is not enough :product in stock. You have :quantity.', ['product' => $product->name, 'quantity' => $this->tidy($balance->quantity)]));
            }
            $movements[] = $this->write($balance, $line['quantity'], $line['unit_cost'] ?? null, ['kind' => $kind, 'source_type' => $sourceType, 'source_id' => $sourceId, 'happened_on' => $date]);
        }

        return $movements;
    }

    /** Undoes everything one source did, with movements of its own. @return list<StockMovement> */
    public function reverse(string $sourceType, int $sourceId, string $date): array
    {
        $done = StockMovement::where('source_type', $sourceType)->where('source_id', $sourceId)->where('kind', '!=', MovementKind::Reversal)->orderByDesc('id')->get();
        $balances = $this->lock($done->pluck('product_id')->all());

        // Looked up after the lock, so two people cannot both find nothing. A locking read sees what the other saved.
        if (StockMovement::whereIn('reverses_id', $done->modelKeys())->lockForUpdate()->exists()) {
            throw new ApiProblem('already_reversed', __('This has already been undone.'), 409);
        }

        return $done->map(fn (StockMovement $m) => $this->write($balances[$m->product_id], Decimal::mul($m->quantity, '-1', 3), $m->unit_cost, [
            'kind' => MovementKind::Reversal, 'source_type' => $sourceType, 'source_id' => $sourceId, 'happened_on' => $date, 'reverses_id' => $m->id,
        ]))->all();
    }

    /** Whether anything refers to this product's stock, so that it can no longer be deleted. */
    public function hasMoved(int $productId): bool
    {
        return StockMovement::where('product_id', $productId)->exists() || StockAdjustmentLine::where('product_id', $productId)->exists();
    }

    /** @return array<int, array{quantity: string, average_cost: string}> by product id */
    public function levels(array $productIds, bool $lock = false): array
    {
        $rows = $lock ? $this->lock($productIds) : StockBalance::where('location_id', $this->locationId())->whereIn('product_id', $productIds)->orderBy('product_id')->get();

        return $rows
            ->mapWithKeys(fn ($b) => [$b->product_id => $b->only(['quantity', 'average_cost'])])->all();
    }

    public function allowsNegative(): bool
    {
        return (bool) (TenantSetting::where('group', 'stock')->first()?->value['allow_negative'] ?? true);
    }

    public function locationId(): int
    {
        return (Location::where('is_default', true)->first() ?? Location::firstOrCreate(['name' => 'Main'], ['is_default' => true]))->id;
    }

    /** "12.500" is written 12.5 in a sentence. */
    public function tidy(string $quantity): string
    {
        return str_contains($quantity, '.') ? rtrim(rtrim($quantity, '0'), '.') : $quantity;
    }

    /** Always in the same order, so two people moving the same products wait instead of blocking each other. */
    private function lock(array $productIds): Collection
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Stock moves inside the transaction that saves its reason.');
        }

        return StockBalance::where('location_id', $this->locationId())->whereIn('product_id', array_unique($productIds))->orderBy('product_id')->lockForUpdate()->get()->keyBy('product_id');
    }

    private function write(StockBalance $balance, string $change, ?string $cost, array $about): StockMovement
    {
        [$quantity, $average] = StockMath::apply($balance->quantity, $balance->average_cost, $change, $cost);
        $movement = StockMovement::create($about + [
            'location_id' => $balance->location_id, 'product_id' => $balance->product_id, 'user_id' => Auth::guard('web')->id(),
            'quantity' => Decimal::round($change, 3), 'unit_cost' => Decimal::round($cost ?? $balance->average_cost, 6), 'balance_after' => $quantity, 'average_after' => $average,
        ]);
        $balance->update(['quantity' => $quantity, 'average_cost' => $average]);

        return $movement;
    }
}
