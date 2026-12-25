<?php

use App\Modules\Catalog\Models\Product;
use App\Modules\Parties\Models\Customer;
use App\Modules\Subscription\LimitGuard;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    Storage::fake('local');
    $this->owner = registerBusiness('grocery');
    $this->tenant = tenantOf($this->owner);
    $this->limit = fn (string $key, ?int $value) => subscribe($this->tenant, ['limits' => [$key => $value]]);
    $this->actingAs($this->owner);
});

it('refuses the one past the limit and leaves what is there alone', function (string $key, string $code, string $url, Closure $body, string $model) {
    ($this->limit)($key, 2);
    foreach ([1, 2] as $n) {
        $this->postJson($url, $body($n))->assertCreated();
    }
    $this->postJson($url, $body(3))->assertUnprocessable()->assertJsonPath('code', $code);

    // Lowering it below what is there stops additions only.
    ($this->limit)($key, 1);
    expect(asTenant($this->tenant, fn () => $model::count()))->toBe(2);
    $id = asTenant($this->tenant, fn () => $model::min('id'));
    $this->putJson("$url/$id", $body(9))->assertOk();
    ($this->limit)($key, null);
    $this->postJson($url, $body(3))->assertCreated();
})->with([
    'products' => ['products', 'product_limit_reached', '/api/v1/products', fn ($n) => ['name' => "Rice $n", 'unit' => 'Kg', 'selling_price' => '50'], Product::class],
    'customers' => ['customers', 'customer_limit_reached', '/api/v1/customers', fn ($n) => ['name' => "Customer $n"], Customer::class],
]);

it('does not count suppliers as customers', function () {
    ($this->limit)('customers', 0);
    $this->postJson('/api/v1/suppliers', ['name' => 'Anand Traders'])->assertCreated();
});

it('refuses a file once the storage is full', function () {
    ($this->limit)('storage_mb', 1);
    Storage::disk('local')->put("tenants/{$this->tenant->id}/products/big.png", str_repeat('x', 1024 * 1024));
    $this->postJson('/api/v1/settings/images/logo', ['image' => UploadedFile::fake()->image('logo.png', 50, 50)])->assertUnprocessable()->assertJsonPath('code', 'storage_limit_reached');
    $this->postJson('/api/v1/imports', ['kind' => 'customers', 'file' => UploadedFile::fake()->createWithContent('a.csv', "Name\nMeena\n")])->assertUnprocessable()->assertJsonPath('code', 'storage_limit_reached');
    // Another business's files are not this one's.
    expect(asTenant(tenantOf(registerBusiness('grocery')), fn () => app(LimitGuard::class)->usage()['storage_mb']['used']))->toBe(0);
});

it('leaves the rows of an import that do not fit, and says why', function () {
    ($this->limit)('customers', 1);
    config(['queue.default' => 'sync']);
    $id = $this->postJson('/api/v1/imports', ['kind' => 'customers', 'file' => UploadedFile::fake()->createWithContent('a.csv', "Name\nMeena\nRavi\n")])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/imports/$id/confirm")->assertOk();
    $run = $this->getJson("/api/v1/imports/$id")->assertJsonPath('data.status', 'done')->json('data');
    expect($run['counts'])->toMatchArray(['new' => 1, 'problem' => 1])->and($run['problems'][0]['errors'][0])->toContain('allows 1 customers');
});
