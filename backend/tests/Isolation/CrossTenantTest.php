<?php

use App\Modules\Access\Models\Role;
use App\Modules\Audit\Models\LoginEvent;
use App\Modules\Catalog\ProductService;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\Session;
use App\Modules\Import\ImportRun;
use App\Modules\IndustryConfig\Models\TenantCustomField;
use App\Modules\IndustryConfig\Models\TenantSetting;
use App\Modules\Parties\PartyService;
use App\Modules\Stock\Models\StockAdjustment;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Isolation\IsolationCases;

const MARK = 'ZZOTHERBUSINESS';

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    Storage::fake('local');
    $this->a = registerBusiness('medical');
    $owner = registerBusiness('medical', ['business_name' => MARK, 'owner_name' => MARK, 'address' => MARK]);
    $tenant = tenantOf($owner);
    $tenant->update(['logo_path' => 'tenants/'.$tenant->id.'/logo.png']);
    Storage::disk('local')->put($tenant->logo_path, MARK);
    Session::create(['id' => MARK, 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
    $this->b = asTenant($tenant, function () use ($tenant, $owner) {
        LoginEvent::create(['user_id' => $owner->id, 'outcome' => 'success', 'user_agent' => MARK]);
        TenantSetting::where('group', 'invoice')->sole()->update(['value' => ['terms' => MARK] + TenantSetting::where('group', 'invoice')->sole()->value]);

        return (object) [
            'tenant' => $tenant->id, 'user' => $owner->id, 'session' => MARK,
            'role' => Role::create(['key' => 'mark', 'name' => MARK, 'permissions' => []])->id,
            'invitation' => Invitation::create(['name' => MARK, 'email' => 'mark@other.test'])->id,
            'field' => TenantCustomField::create(['entity' => 'product', 'key' => 'mark', 'type' => 'text', 'label' => MARK, 'label_ta' => MARK])->id,
            'customer' => app(PartyService::class)->save('customer', null, ['name' => MARK], $owner)->id,
            'supplier' => app(PartyService::class)->save('supplier', null, ['name' => MARK], $owner)->id,
            'product' => ($product = app(ProductService::class)->save(null, ['name' => MARK, 'brand' => MARK, 'category' => MARK, 'unit' => 'Nos', 'selling_price' => '1'], $owner))->id,
            'brand' => $product->brand_id,
            'adjustment' => StockAdjustment::create(['reason' => 'found', 'note' => MARK, 'adjusted_on' => '2026-12-26', 'status' => 'waiting', 'created_by' => $owner->id, 'client_key' => (string) Str::uuid()])->id,
            'import' => ImportRun::create(['user_id' => $owner->id, 'kind' => 'products', 'status' => 'ready', 'file_path' => 'tenants/'.$tenant->id.'/imports/a.csv', 'file_name' => MARK, 'total' => 1])->id,
            'builtInField' => DB::table('field_definitions')->where('key', 'brand')->value('id'),
        ];
    });
    $this->everythingOfB = function () {
        $rows = [DB::table('tenants')->find($this->b->tenant), DB::table('sessions')->where('id', MARK)->get()];
        foreach (DB::select("select table_name as t from information_schema.columns where table_schema = database() and column_name = 'tenant_id'") as $table) {
            $rows[$table->t] = DB::table($table->t)->where('tenant_id', $this->b->tenant)->orderBy('id')->get();
        }

        return json_encode($rows);
    };
});

it('hides and protects another business on every route', function () {
    $before = ($this->everythingOfB)();
    expect($before)->toContain(MARK);
    $this->actingAs($this->a);

    foreach (IsolationCases::aimedAtOther($this->b) as $name => $case) {
        $response = $this->json($case[0], "/api/v1/$case[1]", $case[2] ?? []);
        expect($response->getStatusCode())->toBe(404, "$name gave {$response->getStatusCode()}");
        expect($response->getContent())->not->toContain(MARK);
    }
    foreach (IsolationCases::ownOnly($this->b) as $name => $case) {
        $response = $this->json($case[0], "/api/v1/$case[1]", $case[2] ?? []);
        isset($case[3])
            ? expect($response->getStatusCode())->toBe($case[3], "$name gave {$response->getStatusCode()}")
            : expect($response->isSuccessful())->toBeTrue("$name gave {$response->getStatusCode()}: ".$response->getContent());
        $text = $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : $response->getContent();
        expect($text)->not->toContain(MARK, $name);
    }

    expect(($this->everythingOfB)())->toBe($before);
    expect(Storage::disk('local')->get("tenants/{$this->b->tenant}/logo.png"))->toBe(MARK);
});
