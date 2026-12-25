<?php

use App\Modules\Catalog\Models\Product;
use App\Modules\Import\ImportRun;
use App\Modules\Import\ProcessImport;
use App\Modules\Parties\Models\Customer;
use App\Modules\Stock\Models\StockMovement;
use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    Storage::fake('local');
    $this->owner = registerBusiness('grocery');
    $this->tenant = Tenant::find($this->owner->tenant_id);
    $this->actingAs($this->owner);
    $this->send = fn (string $text, string $kind = 'products') => $this->post('/api/v1/imports', ['kind' => $kind, 'file' => UploadedFile::fake()->createWithContent('list.csv', $text)], ['Accept' => 'application/json']);
    $this->run = fn (string $text, string $kind = 'products') => ($this->send)($text, $kind)->assertCreated()->json('data');
    $this->confirm = fn (int $id) => $this->postJson("/api/v1/imports/$id/confirm");
    $this->products = fn () => asTenant($this->tenant, fn () => Product::orderBy('id')->get());
});

it('offers a sample with this business\'s own headings', function () {
    $this->postJson('/api/v1/settings/custom-fields', ['entity' => 'product', 'type' => 'text', 'label' => 'Rack colour'])->assertSuccessful();
    $text = $this->get('/api/v1/imports/sample/products')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->streamedContent();
    expect($text)->toStartWith("\u{FEFF}")->toContain('Purchase price')->toContain('Rack colour')->and(substr_count($text, "\n"))->toBe(1);
    $this->owner->update(['language' => 'ta']);
    expect($this->get('/api/v1/imports/sample/customers')->streamedContent())->toContain('மாநிலம்');
    $this->getJson('/api/v1/imports/sample/invoices')->assertNotFound();
});

it('saves nothing before it is confirmed, then the good rows', function () {
    $this->postJson('/api/v1/products', ['name' => 'Sugar', 'unit' => 'Kg', 'selling_price' => '45'])->assertCreated();
    $run = ($this->run)("Name,Unit,Selling price,Purchase price,Opening stock,Colour of box\nRice,Kg,60,40,\"1,250.00\",red\nDal,Kg,\"1,25,000\",,,\nOil,Litre,₹ 150,,,\nBad,Kg,abc,,,\nsugar,Kg,45,,,\n");
    expect($run)->toMatchArray(['status' => 'ready', 'counts' => ['total' => 5, 'new' => 3, 'exists' => 1, 'problem' => 1], 'ignored' => ['Colour of box']])
        ->and($run['problems'][0]['line'])->toBe(5)->and($run['problems'][0]['errors'][0])->toStartWith('Selling price: ')
        ->and(($this->products)())->toHaveCount(1);

    ($this->confirm)($run['id'])->assertOk();
    expect($this->getJson("/api/v1/imports/{$run['id']}")->json('data'))->toMatchArray(['status' => 'done', 'counts' => ['total' => 5, 'new' => 3, 'exists' => 1, 'problem' => 1]]);
    $all = ($this->products)()->keyBy('name');
    expect($all->keys()->all())->toBe(['Sugar', 'Rice', 'Dal', 'Oil'])->and($all['Dal']->selling_price)->toBe('125000.0000')->and($all['Oil']->selling_price)->toBe('150.0000');
    $move = asTenant($this->tenant, fn () => StockMovement::sole());
    expect($move->quantity)->toBe('1250.000')->and($move->unit_cost)->toBe('40.000000')->and($move->user_id)->toBe($this->owner->id);
    expect(collect($this->getJson('/api/v1/activity')->json('data'))->pluck('action')->all())->toContain('import.finished');
});

it('adds nothing the second time, nor a name twice in one file', function () {
    $file = "Name,Unit,Selling price\nRice,Kg,60\nRICE,Kg,61\nDal,Kg,90\n";
    $first = ($this->run)($file);
    expect($first['counts'])->toMatchArray(['new' => 2, 'exists' => 1]);
    ($this->confirm)($first['id'])->assertOk()->assertJsonPath('data.counts.new', 2);
    ($this->confirm)($first['id'])->assertStatus(409)->assertJsonPath('code', 'already_started');
    expect(($this->run)($file)['counts'])->toMatchArray(['new' => 0, 'exists' => 3])->and(($this->products)())->toHaveCount(2);
});

it('takes a good row after a bad one of the same name', function () {
    $run = ($this->run)("Name,Unit,Selling price\nRice,Kg,x\nRice,Kg,60\n");
    expect($run['counts'])->toMatchArray(['new' => 1, 'exists' => 0, 'problem' => 1]);
});

it('keeps zeros in a barcode and notices what Excel broke', function () {
    $run = ($this->run)("Name,Unit,Selling price,Code,Barcode\nRice,Kg,60,007,0012345\nDal,Kg,60,,1.2E+12\nOil,Kg,60,8.9E+5,\n");
    expect($run['counts'])->toMatchArray(['new' => 1, 'problem' => 2])->and($run['problems'][0]['errors'][0])->toContain('Barcode')->toContain('Excel changed this number');
    ($this->confirm)($run['id']);
    expect(($this->products)()->sole()->only(['code', 'barcode']))->toBe(['code' => '007', 'barcode' => '0012345']);
});

it('matches by code, then barcode, then name', function () {
    $this->postJson('/api/v1/products', ['name' => 'Shirt', 'unit' => 'Nos', 'selling_price' => '1', 'code' => 'S1', 'barcode' => '111'])->assertCreated();
    $run = ($this->run)("Name,Unit,Selling price,Code,Barcode\nShirt,Nos,1,S2,\nOther,Nos,1,s1,\nOther,Nos,1,,111\nShirt,Nos,1,,\n");
    expect($run['counts'])->toMatchArray(['new' => 1, 'exists' => 3]);
});

it('understands headings and answers in both languages', function () {
    $run = ($this->run)("NAME ,அலகு,selling_price,சேவை (இருப்பு இல்லை),GST rate\nDelivery,Nos,50,ஆம்,\nRice,Kg,60,no,5\nWhat,Kg,60,maybe,\n");
    expect($run['ignored'])->toBe([])->and($run['counts'])->toMatchArray(['new' => 2, 'problem' => 1]);
    ($this->confirm)($run['id']);
    expect(($this->products)()->pluck('is_service', 'name')->all())->toBe(['Delivery' => true, 'Rice' => false]);
});

it('imports customers with a state by name and Indian numbers', function () {
    $run = ($this->run)("Name,Mobile,State,GSTIN\nAnbu,+91 98400 12345,Tamil Nadu,\nBala,9840012345,தமிழ்நாடு,\nWrong,12345,,\nPlace,9840054321,Atlantis,\n", 'customers');
    expect($run['counts'])->toMatchArray(['new' => 1, 'exists' => 1, 'problem' => 2]);
    ($this->confirm)($run['id']);
    expect(asTenant($this->tenant, fn () => Customer::sole()->only(['name', 'mobile', 'state_code'])))->toBe(['name' => 'Anbu', 'mobile' => '9840012345', 'state_code' => '33']);
});

it('refuses a file it cannot use', function (string $text, string $says) {
    expect(($this->send)($text)->assertStatus(422)->assertJsonValidationErrors('file')->json('errors.file.0'))->toContain($says);
    expect(asTenant($this->tenant, fn () => ImportRun::count()))->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'not utf-8' => ["Name,Unit,Selling price\nCaf\xE9,Kg,1\n", 'CSV UTF-8'],
    'a column missing' => ["Name,Unit\nRice,Kg\n", 'Selling price'],
    'a column twice' => ["Name,Unit,Selling price,name\nRice,Kg,1,Rice\n", 'twice: Product name'],
    'no rows' => ["Name,Unit,Selling price\n", 'no rows'],
    'empty' => ['', 'no rows'],
    'too many rows' => ["Name,Unit,Selling price\n".str_repeat("Rice,Kg,1\n", 10001), '10,000'],
]);

it('notices a row with more cells than headings', function () {
    $run = ($this->run)("Name,Unit,Selling price\nRice, raw,Kg,60\nDal,Kg,60,,\n");
    expect($run['counts'])->toMatchArray(['new' => 1, 'problem' => 1]);
});

it('keeps the purchase price from those who may not see it', function () {
    $this->switchTo(staffMember($this->owner, ['products.view', 'products.create']));
    expect($this->get('/api/v1/imports/sample/products')->streamedContent())->toContain('Selling price')->not->toContain('Purchase price');
    expect(($this->send)("Name,Unit,Selling price,Purchase price\nRice,Kg,60,40\n")->assertStatus(422)->json('errors.file.0'))->toContain('Purchase price');
    $this->getJson('/api/v1/imports/sample/customers')->assertForbidden();
    ($this->send)("Name\nAnbu\n", 'customers')->assertForbidden();
});

it('gives back the rows that need mending', function () {
    $run = ($this->run)("Name,Unit,Selling price,Extra\n=1+1,Kg,abc,-5\nRice,Kg,60,\n");
    $text = $this->get("/api/v1/imports/{$run['id']}/skipped")->assertOk()->streamedContent();
    expect($text)->toStartWith("\u{FEFF}Name,Unit,\"Selling price\",Extra,Problem\n'=1+1,Kg,abc,-5,")->not->toContain('Rice');
    // Mended and sent again, the mark and the last column are understood.
    $again = ($this->run)(str_replace('abc', '20', $text));
    expect($again['ignored'])->toBe(['Extra'])->and($again['counts'])->toMatchArray(['new' => 1]);
    ($this->confirm)($again['id']);
    expect(($this->products)()->sole()->name)->toBe('=1+1');
});

it('works through many rows, and a repeated job adds nothing', function () {
    $file = "Name,Unit,Selling price\n".implode('', array_map(fn ($i) => "Item $i,Nos,$i\n", range(1, 450)));
    $run = ($this->run)($file);
    expect($run['counts']['new'])->toBe(450);
    ($this->confirm)($run['id'])->assertJsonPath('data.status', 'done');
    asTenant($this->tenant, fn () => ProcessImport::dispatchSync($run['id']));
    expect(($this->products)())->toHaveCount(450);
    // Stopped half-way: it goes on from where it was.
    asTenant($this->tenant, function () use ($run) {
        ImportRun::find($run['id'])->update(['status' => 'importing', 'position' => 200]);
        ProcessImport::dispatchSync($run['id']);
        expect(ImportRun::find($run['id'])->status)->toBe('done');
    });
    expect(($this->products)())->toHaveCount(450);
});

it('works in the name and language of the person, and leaves the worker as it was', function () {
    asTenant($this->tenant, fn () => $this->owner->update(['language' => 'ta']));
    Queue::fake();
    $id = ($this->send)("Name,Unit,Selling price\nRice,Kg,x\n")->assertCreated()->assertJsonPath('data.status', 'checking')->json('data.id');
    ($this->confirm)($id)->assertStatus(409)->assertJsonPath('code', 'not_ready');
    Auth::guard('web')->forgetUser();
    app()->setLocale('en');
    asTenant($this->tenant, function () use ($id) {
        app()->call([new ProcessImport($id), 'handle']);
        expect(ImportRun::find($id)->problems[0]['errors'][0])->toContain('எண்ணாக');
    });
    expect(app()->getLocale())->toBe('en')->and(Auth::guard('web')->hasUser())->toBeFalse();
});

it('says so when it fails', function () {
    $run = ($this->run)("Name,Unit,Selling price\nRice,Kg,1\n");
    asTenant($this->tenant, fn () => (new ProcessImport($run['id']))->failed(new Exception));
    $this->getJson("/api/v1/imports/{$run['id']}")->assertJsonPath('data.status', 'failed');
});

it('shows a run only to the person who sent the file', function () {
    $run = ($this->run)("Name,Unit,Selling price\nRice,Kg,1\n");
    $this->switchTo(staffMember($this->owner, ['products.view', 'products.create']));
    $this->getJson("/api/v1/imports/{$run['id']}")->assertNotFound();
    $this->getJson("/api/v1/imports/{$run['id']}/skipped")->assertNotFound();
    ($this->confirm)($run['id'])->assertNotFound();
});
