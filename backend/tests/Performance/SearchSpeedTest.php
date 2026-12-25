<?php

use App\Modules\Catalog\Models\Unit;
use App\Modules\Stock\StockService;
use Illuminate\Support\Facades\DB;

/* Not part of the normal run: it is about this computer as much as about the code.
   Run it alone, with nothing else busy: php artisan test tests/Performance */

pest()->group('performance');

const PRODUCTS = 20_000;
const LIMIT_MS = 200;

/** Fills a business with products the way ProductService would leave them. */
function fillShop(int $tenantId): void
{
    $kinds = [['Brake shoe', 'பிரேக் ஷூ'], ['Clutch plate', 'கிளட்ச் தட்டு'], ['Engine oil', 'என்ஜின் எண்ணெய்'], ['Chain cover', 'சங்கிலி உறை'], ['Air filter', 'காற்று வடிகட்டி']];
    $brands = ['Bosch', 'Rolon', 'Castrol', 'Minda'];
    $unit = Unit::create(['name' => 'Nos'])->id;
    $location = app(StockService::class)->locationId();
    foreach (array_chunk(range(1, PRODUCTS), 1000) as $chunk) {
        $rows = [];
        foreach ($chunk as $n) {
            [$en, $ta] = $kinds[$n % 5];
            $name = "$en $ta ".$brands[$n % 4]." $n";
            $rows[] = ['tenant_id' => $tenantId, 'name' => $name, 'code' => "C$n", 'barcode' => (string) (8_900_000_000_000 + $n), 'unit_id' => $unit, 'selling_price' => '100', 'attributes' => '{}',
                'search_text' => mb_strtolower("$name c$n ".(8_900_000_000_000 + $n).' splendor plus 2018-2024 rack '.($n % 90)), 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('products')->insert($rows);
    }
    DB::insert('insert into stock_balances (tenant_id, product_id, location_id, quantity, average_cost, created_at, updated_at) select tenant_id, id, ?, 5, 80, now(), now() from products where tenant_id = ?', [$location, $tenantId]);
}

/** The middle of twenty tries, in milliseconds. */
function median(Closure $try): float
{
    $times = [];
    foreach (range(1, 20) as $i) {
        $start = hrtime(true);
        $try();
        $times[] = (hrtime(true) - $start) / 1e6;
    }
    sort($times);

    return round(($times[9] + $times[10]) / 2, 1);
}

it('answers a product search within 200 ms with 20,000 products in each of two businesses', function () {
    $this->seed();
    $owners = [registerBusiness('bike_spares'), registerBusiness('bike_spares')];
    foreach ($owners as $owner) {
        $tenant = tenantOf($owner);
        asTenant($tenant, fn () => fillShop($tenant->id));
    }
    $this->switchTo($owners[0]);

    $took = [];
    foreach (['barcode' => '8900000015000', 'name start' => 'clutch', 'middle word' => 'rolon', 'two words' => 'filter 1999', 'Tamil word' => 'சங்கிலி', 'nothing found' => 'zzzz'] as $what => $text) {
        $url = '/api/v1/products/search?q='.urlencode($text);
        $found = $this->getJson($url)->assertOk()->json('data');
        expect(count($found) > 0)->toBe($what !== 'nothing found', $what);
        $took[$what] = median(fn () => $this->getJson($url)->assertOk());
    }
    foreach (['product list' => '/products', 'list, searched' => '/products?q=rolon', 'stock, low' => '/stock?status=low'] as $what => $path) {
        $took[$what] = median(fn () => $this->getJson("/api/v1$path")->assertOk());
    }
    fwrite(STDERR, "\nMilliseconds, median of 20: ".json_encode($took, JSON_UNESCAPED_UNICODE)."\n");

    foreach (array_slice($took, 0, 6) as $what => $ms) {
        expect($ms)->toBeLessThanOrEqual(LIMIT_MS, "$what took $ms ms");
    }
});
