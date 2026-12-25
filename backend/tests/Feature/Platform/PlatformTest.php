<?php

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Models\PlatformAuditLog;
use App\Modules\IndustryConfig\Models\FieldDefinition;
use App\Modules\IndustryConfig\Models\TenantModule;
use App\Modules\Platform\Models\PlatformAdmin;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->admin = PlatformAdmin::create(['name' => 'Asha', 'email' => 'asha@platform.test', 'password' => 'Platform12345']);
    $this->owner = registerBusiness('medical');
    $this->tenant = tenantOf($this->owner);
    $this->asAdmin = fn () => $this->actingAs($this->admin, 'platform');
    $this->url = "/api/v1/platform/businesses/{$this->tenant->id}";
});

function platformUrls(bool $platform): array
{
    return collect(Route::getRoutes())->filter(fn ($r) => in_array($platform ? 'auth:platform' : 'tenant', $r->gatherMiddleware()))
        ->map(fn ($r) => [$r->methods()[0], '/'.preg_replace('/\{\w+\}/', '1', $r->uri())])->values()->all();
}

it('keeps business people out of every platform route', function () {
    $this->actingAs($this->owner);
    expect(platformUrls(true))->not->toBeEmpty();
    foreach (platformUrls(true) as [$method, $url]) {
        expect($this->json($method, $url)->status())->toBeIn([401, 404], "$method $url");
    }
    $this->getJson('/api/v1/platform/overview')->assertUnauthorized();
});

it('keeps platform admins out of every business route', function () {
    ($this->asAdmin)();
    auth()->shouldUse('web');
    expect(platformUrls(false))->not->toBeEmpty();
    foreach (platformUrls(false) as [$method, $url]) {
        expect($this->json($method, $url)->status())->toBeIn([401, 404], "$method $url");
    }
    $this->getJson('/api/v1/tenant/config')->assertUnauthorized();
});

it('signs in with a separate session cookie and token cookie', function () {
    $response = $this->postJson('/api/v1/platform/auth/login', ['email' => 'Asha@platform.test', 'password' => 'Platform12345'])->assertOk()->assertJsonPath('data.name', 'Asha');
    $cookies = array_map(fn ($c) => $c->getName(), $response->headers->getCookies());
    expect($cookies)->toContain('XSRF-PLATFORM')->not->toContain('XSRF-TOKEN');
    expect(implode(' ', $cookies))->toContain('-platform');
    $business = $this->getJson('/api/v1/health');
    expect(array_map(fn ($c) => $c->getName(), $business->headers->getCookies()))->toContain('XSRF-TOKEN')->not->toContain('XSRF-PLATFORM');
});

it('changes the password from the console and signs the administrator out everywhere else', function () {
    ($this->asAdmin)();
    $change = fn (array $data) => $this->postJson('/api/v1/platform/auth/password', $data + ['current_password' => 'Platform12345', 'password' => 'Console987654', 'password_confirmation' => 'Console987654']);
    $change(['current_password' => 'nope'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
    $change(['password' => 'short1', 'password_confirmation' => 'short1'])->assertUnprocessable()->assertJsonValidationErrors('password');
    $change(['password_confirmation' => 'Different987654'])->assertUnprocessable()->assertJsonValidationErrors('password');

    DB::table('platform_sessions')->insert(['id' => 'elsewhere', 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => time()]);
    $change([])->assertOk()->assertJsonPath('data.email', 'asha@platform.test');
    expect(DB::table('platform_sessions')->where('id', 'elsewhere')->exists())->toBeFalse();
    expect(PlatformAuditLog::where('action', 'admin.password_changed')->exists())->toBeTrue();

    Auth::guard('platform')->logout();
    $this->postJson('/api/v1/platform/auth/login', ['email' => 'asha@platform.test', 'password' => 'Platform12345'])->assertUnprocessable();
    $this->postJson('/api/v1/platform/auth/login', ['email' => 'asha@platform.test', 'password' => 'Console987654'])->assertOk();
});

it('refuses a wrong password and slows guessing', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/platform/auth/login', ['email' => 'asha@platform.test', 'password' => 'nope'])->assertUnprocessable();
    }
    $this->postJson('/api/v1/platform/auth/login', ['email' => 'asha@platform.test', 'password' => 'Platform12345'])->assertTooManyRequests();
});

it('needs an authenticator code once set up, and takes each code only once', function () {
    ($this->asAdmin)();
    $secret = $this->postJson('/api/v1/platform/auth/totp')->assertOk()->json('data.secret');
    $engine = new Google2FA;
    $this->postJson('/api/v1/platform/auth/totp/confirm', ['code' => '000000'])->assertUnprocessable();
    $code = $engine->oathTotp($secret, $engine->getTimestamp());
    $this->postJson('/api/v1/platform/auth/totp/confirm', ['code' => $code])->assertOk()->assertJsonPath('data.totp_enabled', true);
    $this->postJson('/api/v1/platform/auth/totp')->assertUnprocessable()->assertJsonPath('code', 'totp_already_set');

    $login = ['email' => 'asha@platform.test', 'password' => 'Platform12345'];
    $this->postJson('/api/v1/platform/auth/login', $login)->assertUnprocessable()->assertJsonPath('code', 'totp_required');
    $this->postJson('/api/v1/platform/auth/login', $login + ['code' => $code])->assertUnprocessable()->assertJsonValidationErrors('code');
    $this->postJson('/api/v1/platform/auth/login', $login + ['code' => $engine->oathTotp($secret, $engine->getTimestamp() + 1)])->assertOk();
    expect(DB::table('platform_admins')->value('totp_secret'))->not->toContain($secret);
});

it('makes the authenticator compulsory in production', function () {
    ($this->asAdmin)();
    app()->detectEnvironment(fn () => 'production');
    $this->withHeader('X-Requested-With', 'x');
    $this->getJson('/api/v1/platform/overview')->assertForbidden()->assertJsonPath('code', 'totp_setup_required');
    $this->getJson('/api/v1/platform/auth/me')->assertOk()->assertJsonPath('data.must_set_totp', true);
});

it('shows only profile, status, plan and counts in the list', function () {
    ($this->asAdmin)();
    $row = $this->getJson('/api/v1/platform/businesses?q='.urlencode($this->tenant->public_code))->assertOk()->assertJsonCount(1, 'data')->json('data.0');
    expect(array_keys($row))->toEqualCanonicalizing(['id', 'public_code', 'business_name', 'owner_name', 'mobile', 'email', 'district', 'status', 'created_via', 'created_at', 'state', 'ends_on', 'industry', 'plan', 'users_count', 'modules_count', 'business_code']);
    $this->getJson('/api/v1/platform/overview')->assertOk()->assertJsonPath('data.total', 1)->assertJsonCount(30, 'data.sign_ups')->assertJsonPath('data.sign_ups.29.total', 1);
    $this->getJson($this->url)->assertOk()->assertJsonPath('data.users_count', 1);
});

it('suspends with a reason, shuts the business out, and lets it back in', function () {
    ($this->asAdmin)();
    $this->postJson("$this->url/suspend")->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->postJson("$this->url/suspend", ['reason' => 'Unpaid for three months'])->assertNoContent();
    $this->flushSession()->actingAs($this->owner, 'web');
    $this->getJson('/api/v1/tenant/config')->assertForbidden()->assertJsonPath('code', 'tenant_suspended');
    ($this->asAdmin)();
    $this->postJson("$this->url/activate")->assertOk()->assertJsonPath('data.email_sent', null);
    expect($this->tenant->fresh()->suspension_reason)->toBeNull();
    expect(PlatformAuditLog::where('about_business_id', $this->tenant->id)->pluck('action')->all())->toBe(['business.suspended', 'business.activated']);
    asTenant($this->tenant, fn () => expect(AuditLog::where('action', 'business.suspended')->sole()->actor_type)->toBe('platform'));
});

it('moves the last day and switches a module on for one business only', function () {
    $other = tenantOf(registerBusiness('medical'));
    ($this->asAdmin)();
    $this->putJson("$this->url/subscription", ['ends_on' => now()->subDay()->toDateString()])->assertUnprocessable();
    $this->putJson("$this->url/subscription", ['ends_on' => now()->addDays(40)->toDateString()])->assertNoContent();
    $has = array_column(array_filter($this->getJson($this->url)->json('data.modules'), fn ($m) => $m['chosen'] && ! $m['is_core']), 'key');
    $this->putJson("$this->url/modules", ['modules' => [...$has, 'flavours']])->assertNoContent();
    $rows = fn ($t) => asTenant($t, fn () => TenantModule::pluck('module_id'))->count();
    expect($rows($this->tenant))->toBeGreaterThan($rows($other));
    expect(collect($this->getJson($this->url)->json('data.modules'))->firstWhere('key', 'flavours')['working'])->toBeTrue();
});

it('limits a business to its plan and keeps one default plan', function () {
    ($this->asAdmin)();
    $plan = ['name' => 'Lite', 'trial_days' => 7, 'user_limit' => 2, 'includes_all_modules' => false, 'is_default' => false, 'is_active' => true, 'modules' => []];
    $id = $this->postJson('/api/v1/platform/plans', $plan)->assertCreated()->json('data.id');
    $this->putJson("$this->url/subscription", ['plan_id' => $id])->assertNoContent();
    expect(collect($this->getJson($this->url)->json('data.modules'))->firstWhere('key', 'medicine')['working'])->toBeFalse();
    $standard = DB::table('plans')->where('key', 'standard')->value('id');
    $this->putJson("/api/v1/platform/plans/$standard", ['name' => 'Standard', 'is_default' => false] + $plan)->assertUnprocessable();
    $this->putJson("/api/v1/platform/plans/$id", ['is_default' => true] + $plan)->assertOk();
    expect(DB::table('plans')->where('is_default', true)->pluck('id')->all())->toBe([$id]);
});

it('brings a new industry, module and field to the next business that registers', function () {
    ($this->asAdmin)();
    $module = $this->postJson('/api/v1/platform/modules', ['name' => 'Pet Details', 'name_ta' => 'செல்லப்பிராணி விவரம்', 'description' => '', 'description_ta' => '', 'group' => 'industry', 'requires_gstin' => false, 'is_active' => true, 'capabilities' => [], 'needs' => ['batch_expiry']])->assertCreated()->json('data.key');
    $field = ['module' => $module, 'entity' => 'product', 'type' => 'select', 'label' => 'Animal', 'label_ta' => 'விலங்கு', 'unit' => null, 'is_required' => true, 'is_searchable' => true, 'show_in_list' => true, 'rules' => null];
    $this->postJson('/api/v1/platform/fields', $field + ['options' => null])->assertUnprocessable()->assertJsonValidationErrors('options');
    $this->postJson('/api/v1/platform/fields', $field + ['options' => [['value' => 'dog', 'label' => 'Dog', 'label_ta' => 'நாய்']]])->assertCreated()->assertJsonPath('data.key', 'animal');
    $industry = ['name' => 'Pet Shop', 'name_ta' => 'செல்லப்பிராணி கடை', 'summary' => '', 'summary_ta' => '', 'icon' => 'paw-print', 'is_active' => true, 'modules' => [['key' => $module, 'on_by_default' => true], ['key' => 'sales', 'on_by_default' => true]], 'document_columns' => ['default' => ['product', 'batch', 'quantity', 'rate', 'amount']], 'widgets' => []];
    $this->postJson('/api/v1/platform/industries', ['document_columns' => ['default' => ['flavour']]] + $industry)->assertUnprocessable();
    $this->postJson('/api/v1/platform/industries', $industry)->assertCreated()->assertJsonPath('data.key', 'pet_shop');

    $this->flushSession()->actingAs(registerBusiness('pet_shop'), 'web');
    $config = $this->getJson('/api/v1/tenant/config')->assertOk()->json('data');
    expect(array_column($config['fields']['product'], 'key'))->toContain('animal');
    expect($config['modules'])->toContain($module, 'batch_expiry');
    expect(array_column($config['document_columns']['tax_invoice'], 'key'))->toBe(['product', 'batch', 'quantity', 'rate', 'amount']);
});

it('refuses modules that need each other', function () {
    ($this->asAdmin)();
    $id = DB::table('modules')->where('key', 'batch_expiry')->value('id');
    $this->putJson("/api/v1/platform/modules/$id", ['name' => 'Batch', 'name_ta' => 'x', 'description' => '', 'description_ta' => '', 'group' => 'industry', 'requires_gstin' => false, 'is_active' => true, 'capabilities' => [], 'needs' => ['medicine']])->assertUnprocessable()->assertJsonValidationErrors('needs');
});

it('opens support access only with permission, read-only, for an hour, and logs it on both sides', function () {
    ($this->asAdmin)();
    $body = ['business_id' => $this->tenant->id, 'reason' => 'Owner asked about invoice columns'];
    $this->postJson('/api/v1/platform/support-sessions', $body)->assertForbidden()->assertJsonPath('code', 'support_access_off');
    $this->tenant->update(['support_access_enabled' => true]);
    $this->postJson('/api/v1/platform/support-sessions', ['reason' => 'x'] + $body)->assertUnprocessable();
    $id = $this->postJson('/api/v1/platform/support-sessions', $body)->assertCreated()->json('data.id');
    $view = "/api/v1/platform/support-sessions/$id";
    foreach (['business', 'modules', 'fields', 'invoice', 'staff', 'roles', 'activity'] as $part) {
        $this->getJson("$view/$part")->assertOk();
    }
    $this->getJson("$view/business")->assertJsonPath('data.public_code', $this->tenant->public_code);
    $this->patchJson("$view/business", ['business_name' => 'x'])->assertStatus(405);

    $other = PlatformAdmin::create(['name' => 'B', 'email' => 'b@platform.test', 'password' => 'Platform12345']);
    $this->flushSession()->actingAs($other, 'platform')->getJson("$view/business")->assertNotFound();
    $this->flushSession();
    ($this->asAdmin)();

    $this->tenant->update(['support_access_enabled' => false]);
    $this->getJson("$view/business")->assertForbidden();
    $this->tenant->update(['support_access_enabled' => true]);
    $this->travel(61)->minutes();
    $this->getJson("$view/business")->assertForbidden()->assertJsonPath('code', 'support_session_ended');

    expect(PlatformAuditLog::where('action', 'support.started')->sole()->after['reason'])->toBe($body['reason']);
    asTenant($this->tenant, fn () => expect(AuditLog::where('action', 'support.started')->sole()->actor_name)->toBe('Platform support'));
});

it('lists business actions without their details', function () {
    $this->actingAs($this->owner)->patchJson('/api/v1/settings/business', ['business_name' => 'Private Detail'])->assertOk();
    $this->flushSession();
    ($this->asAdmin)();
    $this->getJson('/api/v1/platform/audit?source=business')->assertOk()->assertJsonPath('data.0.action', 'settings.business_updated')->assertJsonMissingPath('data.0.after')->assertJsonMissingPath('data.0.actor_name');
});

it('creates and resets administrators from the command line', function () {
    putenv('PLATFORM_ADMIN_PASSWORD=short');
    $this->artisan('platform:create-admin', ['email' => 'new@platform.test'])->assertFailed();
    putenv('PLATFORM_ADMIN_PASSWORD=LongEnough12345');
    $this->artisan('platform:create-admin', ['email' => 'new@platform.test'])->assertSuccessful();
    $this->artisan('platform:create-admin', ['email' => 'new@platform.test'])->assertFailed();
    $this->artisan('platform:create-admin', ['email' => 'new@platform.test', '--reset' => true])->assertSuccessful();
    putenv('PLATFORM_ADMIN_PASSWORD');
});

it('keeps the pattern of a field that is saved in the console', function () {
    ($this->asAdmin)();
    $field = FieldDefinition::where('key', 'hsn_sac')->sole();
    $pattern = $field->rules['regex'];
    $this->putJson("/api/v1/platform/fields/$field->id", [
        'label' => 'HSN code', 'label_ta' => $field->label_ta, 'unit' => null, 'is_required' => $field->is_required,
        'is_searchable' => true, 'show_in_list' => true, 'options' => null, 'rules' => null,
    ])->assertSuccessful();
    expect($field->fresh()->label)->toBe('HSN code')->and($field->fresh()->rules['regex'])->toBe($pattern);
});

it('puts what the console adds after what is already there', function () {
    ($this->asAdmin)();
    $this->postJson('/api/v1/platform/fields', [
        'module' => 'barcode', 'entity' => 'product', 'type' => 'text', 'label' => 'Shelf', 'label_ta' => 'அலமாரி', 'unit' => null,
        'is_required' => false, 'is_searchable' => false, 'show_in_list' => false, 'options' => null, 'rules' => null,
    ])->assertCreated();
    $this->postJson('/api/v1/platform/industries', [
        'name' => 'Pet Shop', 'name_ta' => 'செல்லப்பிராணி கடை', 'summary' => '', 'summary_ta' => '', 'icon' => 'store', 'is_active' => true,
        'modules' => [['key' => 'products', 'on_by_default' => true], ['key' => 'sales', 'on_by_default' => true]], 'document_columns' => ['default' => ['product', 'amount']], 'widgets' => [],
    ])->assertCreated();

    expect(collect($this->getJson('/api/v1/industries')->json('data'))->last()['key'])->toBe('pet_shop');
    $this->flushSession()->actingAs($this->owner, 'web');
    $fields = collect($this->getJson('/api/v1/tenant/config')->assertOk()->json('data.fields.product'))->pluck('key');
    expect($fields->first())->toBe('name')->and($fields->last())->toBe('shelf');
});
