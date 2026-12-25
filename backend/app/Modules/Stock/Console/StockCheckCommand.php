<?php

namespace App\Modules\Stock\Console;

use App\Modules\Stock\Models\StockBalance;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\StockMath;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Support\Decimal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Replays every stock ledger and says where the running balance disagrees. It never changes anything. */
class StockCheckCommand extends Command
{
    protected $signature = 'stock:check';

    protected $description = 'Check that every stock balance matches its movements';

    public function handle(TenantContext $context): int
    {
        $wrong = 0;
        foreach (Tenant::query()->lazyById(100) as $tenant) {
            $context->run($tenant, function () use ($tenant, &$wrong) {
                StockBalance::query()->chunkById(200, function ($balances) use ($tenant, &$wrong) {
                    foreach ($balances as $row) {
                        // The balance is held while its movements are read, so a sale made meanwhile is not mistaken for a fault.
                        [$balance, $replayed] = DB::transaction(fn () => [StockBalance::whereKey($row->getKey())->sharedLock()->first(), $this->replay($row)]);
                        if ($balance && (Decimal::cmp($balance->quantity, $replayed[0]) || Decimal::cmp($balance->average_cost, $replayed[1]))) {
                            $wrong++;
                            $message = "Business {$tenant->id}, product {$row->product_id}: the balance says {$balance->quantity} at {$balance->average_cost}, its movements say {$replayed[0]} at {$replayed[1]}.";
                            $this->error($message);
                            Log::error($message);
                        }
                    }
                });
            });
        }
        $this->info($wrong === 0 ? 'Every balance matches its movements.' : "$wrong balances do not match.");

        return $wrong === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return array{0: string, 1: string} */
    private function replay(StockBalance $balance): array
    {
        $now = ['0.000', '0.000000'];
        foreach (StockMovement::where('location_id', $balance->location_id)->where('product_id', $balance->product_id)->lazyById(500) as $m) {
            $now = StockMath::apply(...$now, change: $m->quantity, cost: $m->unit_cost);
        }

        return $now;
    }
}
