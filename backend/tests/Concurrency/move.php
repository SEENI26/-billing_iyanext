<?php

/* One person of StockRaceTest: takes one of each product. Arguments: business, source, products. */

use App\Modules\Stock\MovementKind;
use App\Modules\Stock\StockService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

[, $tenant, $source] = $argv;
$lines = array_map(fn ($id) => ['product_id' => (int) $id, 'quantity' => '-1'], array_slice($argv, 3));
app(TenantContext::class)->run(Tenant::findOrFail($tenant), fn () => DB::transaction(fn () => app(StockService::class)->move(MovementKind::Adjustment, 'test', (int) $source, $lines, '2026-12-26')));
