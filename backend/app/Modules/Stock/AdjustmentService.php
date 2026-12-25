<?php

namespace App\Modules\Stock;

use App\Modules\Access\PermissionChecker;
use App\Modules\Audit\AuditLogger;
use App\Modules\Catalog\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Stock\Models\StockAdjustment;
use App\Support\ApiProblem;
use App\Support\Decimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Stock corrected by hand, with a reason, and with approval when the person may not decide alone. */
class AdjustmentService
{
    public const SOURCE = 'stock_adjustment';

    /** Reason => the way stock may go: -1 out, 1 in, 0 either. */
    public const REASONS = ['damaged' => -1, 'lost' => -1, 'own_use' => -1, 'found' => 1, 'count' => 0, 'other' => 0];

    public function __construct(private StockService $stock, private PermissionChecker $permissions, private AuditLogger $audit) {}

    /** @param  array{client_key: string, reason: string, note?: ?string, adjusted_on: string, lines: list<array{product_id: int, change?: string, counted?: string}>}  $data */
    public function create(array $data, User $by): StockAdjustment
    {
        $earlier = fn () => StockAdjustment::where('client_key', $data['client_key'])->first();
        if ($found = $earlier()) {
            return $found;
        }

        try {
            return DB::transaction(function () use ($data, $by) {
                $now = $this->stock->levels(array_column($data['lines'], 'product_id'), lock: true);
                $adjustment = StockAdjustment::create(['status' => 'waiting', 'created_by' => $by->id, 'note' => $data['note'] ?? null] + array_intersect_key($data, array_flip(['client_key', 'reason', 'adjusted_on'])));
                foreach ($data['lines'] as $line) {
                    $system = $now[$line['product_id']]['quantity'];
                    $counted = $data['reason'] === 'count' ? (string) $line['counted'] : null;
                    $adjustment->lines()->create([
                        'product_id' => $line['product_id'], 'system_quantity' => $system, 'counted' => $counted,
                        'change' => $counted === null ? (string) $line['change'] : Decimal::sub($counted, $system, 3),
                    ]);
                }
                $this->audit->record('stock.adjustment_created', $adjustment, [], ['reason' => $adjustment->reason, 'products' => count($data['lines'])]);
                if ($this->permissions->allows($by, 'stock.approve')) {
                    $this->apply($adjustment, $by);
                }

                return $adjustment;
            });
        } catch (UniqueConstraintViolationException $e) {
            // The same form arrived twice at the same moment; the other one was saved.
            return $earlier() ?? throw $e;
        }
    }

    public function approve(int $id, User $by): StockAdjustment
    {
        return DB::transaction(function () use ($id, $by) {
            $adjustment = $this->undecided($id);
            $this->apply($adjustment, $by);
            $this->audit->record('stock.adjustment_approved', $adjustment);

            return $adjustment;
        });
    }

    public function reject(int $id, string $note, User $by): StockAdjustment
    {
        return DB::transaction(function () use ($id, $note, $by) {
            $adjustment = $this->undecided($id);
            $adjustment->update(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
            $this->audit->record('stock.adjustment_rejected', $adjustment, [], ['note' => $note]);

            return $adjustment;
        });
    }

    private function undecided(int $id): StockAdjustment
    {
        $adjustment = StockAdjustment::lockForUpdate()->findOrFail($id);
        if ($adjustment->status !== 'waiting') {
            throw new ApiProblem('already_decided', __('Someone has already decided this.'), 409);
        }

        return $adjustment;
    }

    private function apply(StockAdjustment $adjustment, User $by): void
    {
        $lines = $adjustment->lines()->get();
        $ids = $lines->pluck('product_id')->all();
        $now = $this->stock->levels($ids, lock: true);
        $prices = Product::whereIn('id', $ids)->pluck('purchase_price', 'id');

        $this->stock->move(MovementKind::Adjustment, self::SOURCE, $adjustment->id, $lines->map(fn ($line) => [
            'product_id' => $line->product_id, 'quantity' => $line->change,
            // Goods that never had a cost take the product's purchase price instead of counting as free.
            'unit_cost' => Decimal::cmp($line->change, '0') > 0 && Decimal::cmp($now[$line->product_id]['average_cost'], '0') === 0 ? $prices[$line->product_id] : null,
        ])->all(), $adjustment->adjusted_on->toDateString());
        $adjustment->update(['status' => 'applied', 'decided_by' => $by->id, 'decided_at' => now()]);
    }
}
