<?php

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Stock\MovementKind;
use App\Modules\Stock\StockService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

/* Real connections and committed rows, so no wrapping transaction here. Each test removes what it made. */

beforeEach(function () {
    // In a parallel run these tests stay on the plain test database, which may be old or hold rows of a run that was stopped.
    Artisan::call('migrate:fresh');
    $this->tenant = makeTenant();
    $this->ids = asTenant($this->tenant, function () {
        $unit = Unit::create(['name' => 'Nos'])->id;

        return array_map(function ($name) use ($unit) {
            $product = Product::create(['name' => $name, 'unit_id' => $unit, 'selling_price' => '1', 'attributes' => []]);
            app(StockService::class)->open($product);

            return $product->id;
        }, ['One', 'Two']);
    });
});

afterEach(function () {
    Schema::withoutForeignKeyConstraints(function () {
        foreach (['stock_movements', 'stock_balances', 'locations', 'products', 'units', 'customers', 'subscription_limits', 'subscriptions', 'tenants', 'industries', 'plans', 'states'] as $table) {
            DB::table($table)->delete();
        }
    });
});

it('counts every change when ten people move the same two products at once', function () {
    asTenant($this->tenant, fn () => DB::transaction(fn () => app(StockService::class)->move(MovementKind::Opening, 'test', 0, array_map(fn ($id) => ['product_id' => $id, 'quantity' => '100', 'unit_cost' => '5'], $this->ids), '2026-12-26')));

    $people = [];
    foreach (range(1, 10) as $n) {
        $ids = $n % 2 ? $this->ids : array_reverse($this->ids);
        $people[] = $p = new Process([PHP_BINARY, __DIR__.'/move.php', $this->tenant->id, $n, ...$ids], base_path(), ['APP_ENV' => 'testing', 'DB_DATABASE' => DB::connection()->getDatabaseName()]);
        $p->start();
    }
    foreach ($people as $p) {
        $p->wait();
        expect($p->getExitCode())->toBe(0, $p->getOutput().$p->getErrorOutput());
    }

    $levels = asTenant($this->tenant, fn () => app(StockService::class)->levels($this->ids));
    expect(array_column($levels, 'quantity'))->toBe(['90.000', '90.000']);
    $this->artisan('stock:check')->assertSuccessful();
});

it('refuses to move stock outside a transaction', function () {
    asTenant($this->tenant, fn () => app(StockService::class)->move(MovementKind::Adjustment, 'test', 1, [['product_id' => $this->ids[0], 'quantity' => '1']], '2026-12-26'));
})->throws(LogicException::class);

it('gives the last place in a subscription to one person only', function () {
    subscribe($this->tenant, ['limits' => ['customers' => 3]]);
    $people = array_map(fn ($n) => new Process([PHP_BINARY, __DIR__.'/add.php', $this->tenant->id, "Person $n"], base_path(), ['APP_ENV' => 'testing', 'DB_DATABASE' => DB::connection()->getDatabaseName()]), range(1, 6));
    foreach ($people as $p) {
        $p->start();
    }
    $codes = array_map(fn ($p) => $p->wait(), $people);
    sort($codes);
    expect($codes)->toBe([0, 0, 0, 3, 3, 3], implode("\n", array_map(fn ($p) => $p->getOutput().$p->getErrorOutput(), $people)));
    expect(DB::table('customers')->count())->toBe(3);
});

it('lets many new businesses start at the same moment', function () {
    $people = array_map(fn ($n) => new Process([PHP_BINARY, __DIR__.'/subscribe.php', $this->tenant->id, "Business $n"], base_path(), ['APP_ENV' => 'testing', 'DB_DATABASE' => DB::connection()->getDatabaseName()]), range(1, 8));
    foreach ($people as $p) {
        $p->start();
    }
    $codes = array_map(fn ($p) => $p->wait(), $people);
    expect(array_sum($codes))->toBe(0, implode("\n", array_map(fn ($p) => substr($p->getOutput().$p->getErrorOutput(), 0, 400), $people)));
    expect(DB::table('customers')->count())->toBe(8);
});
