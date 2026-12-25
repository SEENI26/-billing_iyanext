<?php

use App\Modules\Catalog\ProductService;
use App\Modules\Stock\Models\StockBalance;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Stock\MovementKind;
use App\Modules\Stock\StockService;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\ApiProblem;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->owner = registerBusiness('grocery');
    $this->tenant = Tenant::find($this->owner->tenant_id);
    $this->in = fn (Closure $do) => asTenant($this->tenant, $do);
    $this->product = fn (array $v = []) => ($this->in)(fn () => app(ProductService::class)->save(null, $v + ['name' => 'Rice', 'unit' => 'Kg', 'selling_price' => '60'], $this->owner));
    $this->move = fn (int $source, array $lines) => ($this->in)(fn () => DB::transaction(fn () => app(StockService::class)->move(MovementKind::Adjustment, 'test', $source, $lines, '2026-12-26')));
    $this->reverse = fn (int $source) => ($this->in)(fn () => DB::transaction(fn () => app(StockService::class)->reverse('test', $source, '2026-12-27')));
    $this->level = fn (int $id) => ($this->in)(fn () => app(StockService::class)->levels([$id])[$id]);
});

it('starts every product at nothing', function () {
    expect(($this->level)(($this->product)()->id))->toBe(['quantity' => '0.000', 'average_cost' => '0.000000']);
});

it('puts everything back when a source is reversed, once', function () {
    $p = ($this->product)()->id;
    ($this->move)(1, [['product_id' => $p, 'quantity' => '10', 'unit_cost' => '100']]);
    ($this->move)(2, [['product_id' => $p, 'quantity' => '10', 'unit_cost' => '120']]);
    ($this->move)(3, [['product_id' => $p, 'quantity' => '-4']]);
    expect(($this->level)($p))->toBe(['quantity' => '16.000', 'average_cost' => '110.000000']);
    ($this->reverse)(3);
    ($this->reverse)(2);
    expect(($this->level)($p))->toBe(['quantity' => '10.000', 'average_cost' => '100.000000']);
    expect(fn () => ($this->reverse)(2))->toThrow(fn (ApiProblem $e) => expect($e->problemCode)->toBe('already_reversed')->and($e->status)->toBe(409));
    expect(($this->level)($p)['quantity'])->toBe('10.000');
});

it('records what each movement left behind', function () {
    $p = ($this->product)()->id;
    ($this->move)(1, [['product_id' => $p, 'quantity' => '10', 'unit_cost' => '100'], ['product_id' => $p, 'quantity' => '-2.5']]);
    $rows = ($this->in)(fn () => StockMovement::where('product_id', $p)->orderBy('id')->get());
    expect($rows->pluck('balance_after')->all())->toBe(['10.000', '7.500'])->and($rows[1]->unit_cost)->toBe('100.000000')->and($rows[1]->happened_on->toDateString())->toBe('2026-12-26');
});

it('never touches the stock of a service', function () {
    $service = ($this->product)(['name' => 'Delivery', 'is_service' => true])->id;
    expect(($this->move)(1, [['product_id' => $service, 'quantity' => '-1']]))->toBe([])->and(($this->level)($service)['quantity'])->toBe('0.000');
});

it('will not let a movement be changed or removed', function () {
    $p = ($this->product)()->id;
    [$m] = ($this->move)(1, [['product_id' => $p, 'quantity' => '1']]);
    ($this->in)(function () use ($m) {
        expect(fn () => $m->update(['quantity' => '5']))->toThrow(LogicException::class)->and(fn () => $m->delete())->toThrow(LogicException::class);
    });
});

it('agrees with itself after two hundred mixed movements, and says when it does not', function () {
    mt_srand(7);
    $ids = [($this->product)()->id, ($this->product)(['name' => 'Dal'])->id];
    $open = [];
    for ($i = 1; $i <= 200; $i++) {
        if ($open && mt_rand(1, 5) === 1) {
            $key = array_rand($open);
            ($this->reverse)($open[$key]);
            unset($open[$key]);

            continue;
        }
        $in = mt_rand(0, 1);
        ($this->move)($i, array_map(fn ($id) => ['product_id' => $id, 'quantity' => ($in ? '' : '-').mt_rand(1, 9999) / 1000] + ($in ? ['unit_cost' => (string) (mt_rand(1, 99999) / 100)] : []), $ids));
        $open[] = $i;
    }
    $this->artisan('stock:check')->assertSuccessful();
    ($this->in)(fn () => StockBalance::where('product_id', $ids[0])->update(['quantity' => '1']));
    $this->artisan('stock:check')->expectsOutputToContain("product {$ids[0]}")->assertExitCode(1);
    expect(($this->level)($ids[0])['quantity'])->toBe('1.000');
});
