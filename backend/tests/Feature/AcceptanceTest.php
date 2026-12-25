<?php

use App\Modules\Access\Models\Role;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Audit\Models\PlatformAuditLog;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\IndustryConfig\Models\State;
use App\Modules\Parties\Models\Customer;
use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

/** The acceptance checks of the brief, one test each, in its order. Everything goes through the API, as the two apps do. */
beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->admin = PlatformAdmin::create(['name' => 'Asha', 'email' => 'asha@platform.test', 'password' => 'Platform12345']);

    // Whoever used this browser last is gone.
    $this->fresh = function () {
        Auth::guard('web')->logout();
        Auth::guard('platform')->logout();
        $this->flushSession();
        Auth::forgetGuards();
    };
    $this->console = function (string $method, string $path, array $body = []) {
        ($this->fresh)();

        return $this->actingAs($this->admin, 'platform')->json($method, "/api/v1/platform/$path", $body);
    };
    $this->profile = fn (array $change = []) => $change + [
        'business_name' => 'Suriya Solar', 'business_code' => 'suriya-1', 'owner_name' => 'Kavitha', 'mobile' => '9876543210', 'email' => 'kavitha@suriya.test',
        'address' => '12 West Masi Street', 'state_id' => State::where('gst_code', '33')->value('id'), 'district' => 'Madurai', 'pin_code' => '625001',
        'gst_status' => 'registered', 'gstin' => '33AAPFU0939F1Z2', 'financial_year_start_month' => 4, 'language' => 'en', 'timezone' => 'Asia/Kolkata', 'currency' => 'INR',
    ];
    $this->create = function (array $profile = [], string $industry = 'solar') {
        $id = ($this->console)('POST', 'businesses', ($this->profile)($profile))->assertCreated()->json('data.id');
        ($this->console)('PUT', "businesses/$id/industry", ['industry_id' => Industry::where('key', $industry)->value('id')])->assertNoContent();

        return $id;
    };
    $this->chosen = fn (int $id) => collect(($this->console)('GET', "businesses/$id")->assertOk()->json('data.modules'))->where('chosen', true)->where('is_core', false)->pluck('key')->values()->all();
    $this->without = fn (int $id, string ...$keys) => ($this->console)('PUT', "businesses/$id/modules", ['modules' => array_values(array_diff(($this->chosen)($id), $keys))]);
    $this->giveOwner = fn (int $id, string $email = 'kavitha@suriya.test') => ($this->console)('PUT', "businesses/$id/owner", ['name' => 'Kavitha', 'email' => $email, 'login_id' => strtok($email, '@'), 'language' => 'en']);
    $this->subscribe = fn (int $id, array $data = []) => ($this->console)('PUT', "businesses/$id/subscription", $data + ['plan_id' => Plan::where('is_default', true)->value('id'), 'ends_on' => now()->addYear()->toDateString()]);
    $this->activate = function (int $id) {
        ($this->console)('POST', "businesses/$id/submit")->assertNoContent();

        return ($this->console)('POST', "businesses/$id/activate");
    };
    /** Suppliers, and what cannot work without them. */
    $this->buying = ['suppliers', 'purchases', 'payments', 'accounts', 'customer_credit'];
    /** The one-time link in the last email. */
    $this->link = fn () => preg_match('~/invitation#(\w+)~', (string) app('mailer')->getSymfonyTransport()->messages()->last()?->getOriginalMessage()->getHtmlBody(), $found) ? $found[1] : null;
    $this->accept = function () {
        ($this->fresh)();

        return $this->postJson('/api/v1/auth/invitations/accept', ['token' => ($this->link)(), 'password' => 'Mine12345', 'password_confirmation' => 'Mine12345']);
    };
    $this->signIn = function (string $login, string $password = 'Mine12345') {
        ($this->fresh)();

        return $this->postJson('/api/v1/auth/login', ['login' => $login, 'password' => $password]);
    };
    /** A business that is open, with its owner signed in. */
    $this->open = function (array $profile = [], string $email = 'kavitha@suriya.test') {
        $id = ($this->create)($profile);
        ($this->giveOwner)($id, $email)->assertOk();
        ($this->subscribe)($id)->assertNoContent();
        ($this->activate)($id)->assertOk()->assertJsonPath('data.email_sent', true);
        ($this->accept)()->assertOk();

        return $id;
    };
});

it('1. lets a Super Admin create a Solar Retail business', function () {
    $id = ($this->create)();
    ($this->console)('GET', "businesses/$id")->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.industry.name', 'Solar Retail')->assertJsonPath('data.business_code', 'SURIYA-1')->assertJsonPath('data.created_via', 'platform');
    ($this->console)('POST', 'businesses', ($this->profile)())->assertUnprocessable()->assertJsonValidationErrors('business_code');
});

it('2. suggests the solar modules by itself', function () {
    $id = ($this->create)();
    expect(($this->chosen)($id))->toContain('serial_numbers', 'solar_system_builder', 'site_survey', 'installation', 'warranty', 'service_management', 'amc')
        ->not->toContain('counter_pos', 'weighed_sale', 'medicine');
});

it('3. lets the Super Admin remove an optional module', function () {
    $id = ($this->create)();
    ($this->without)($id, 'amc')->assertNoContent();
    expect(($this->chosen)($id))->not->toContain('amc')->toContain('service_management');
    // The template is untouched: the next solar business still gets it.
    expect(($this->chosen)(($this->create)(['business_code' => 'NEXT-1'])))->toContain('amc');
});

it('4. lets the Super Admin create the owner account, whose password nobody else ever knows', function () {
    $id = ($this->create)();
    ($this->giveOwner)($id)->assertOk()->assertJsonPath('data.state', 'prepared')->assertJsonMissingPath('data.token_hash');
    ($this->subscribe)($id);
    $answer = ($this->activate)($id)->assertOk();
    $link = ($this->link)();
    expect($link)->not->toBeNull()->and($answer->getContent())->not->toContain($link)
        ->and(DB::table('invitations')->value('token_hash'))->toBe(hash('sha256', $link));
    ($this->accept)()->assertOk()->assertJsonPath('data.login_id', 'kavitha');
    expect(DB::table('users')->value('password'))->toStartWith('$2y$');
});

it('5. keeps the business shut before activation', function () {
    $id = ($this->create)();
    ($this->giveOwner)($id);
    Mail::getSymfonyTransport()->flush();
    ($this->subscribe)($id);
    ($this->console)('POST', "businesses/$id/activate")->assertStatus(409)->assertJsonPath('code', 'wrong_status');
    ($this->console)('POST', "businesses/$id/submit")->assertNoContent();
    ($this->signIn)('kavitha@suriya.test')->assertUnprocessable();
    expect(($this->link)())->toBeNull();
    // Nor would someone who already has a sign-in get in.
    $tenant = Tenant::find($id);
    $person = makeUser($tenant);
    ($this->fresh)();
    $this->actingAs($person, 'web')->getJson('/api/v1/tenant/config')->assertForbidden()->assertJsonPath('code', 'business_not_active');
    ($this->signIn)($person->email, 'Secret123')->assertForbidden()->assertJsonPath('code', 'business_not_active');
});

it('6. lets the owner sign in once it is activated', function () {
    ($this->open)();
    ($this->signIn)('kavitha@suriya.test')->assertOk()->assertJsonPath('data.business.business_name', 'Suriya Solar');
    $this->getJson('/api/v1/tenant/config')->assertOk()->assertJsonPath('data.business.code', 'SURIYA-1');
});

it('7. shows the owner only the modules that were assigned', function () {
    $id = ($this->open)();
    ($this->without)($id, ...$this->buying)->assertNoContent();
    ($this->signIn)('kavitha');
    $config = $this->getJson('/api/v1/tenant/config')->assertOk()->json('data');
    expect($config['modules'])->toContain('customers', 'warranty')->not->toContain('suppliers', 'purchases', 'counter_pos', 'medicine');
    expect(collect($config['menu'])->pluck('screen'))->toContain('customers')->not->toContain('suppliers');
});

it('8. shuts the API of a module that is taken away', function () {
    $id = ($this->open)();
    $this->getJson('/api/v1/suppliers')->assertOk();
    ($this->without)($id, ...$this->buying)->assertNoContent();
    ($this->signIn)('kavitha');
    $this->getJson('/api/v1/suppliers')->assertForbidden();
    $this->postJson('/api/v1/suppliers', ['name' => 'Sun Traders'])->assertForbidden();
    // The owner cannot give it back.
    $this->putJson('/api/v1/settings/modules', ['modules' => ['suppliers']])->assertStatus(405);
});

it('9. keeps a cashier out of the owner\'s settings', function () {
    $id = ($this->open)();
    $role = asTenant(Tenant::find($id), fn () => Role::where('key', 'cashier')->value('id'));
    $this->postJson('/api/v1/invitations', ['name' => 'Ravi', 'email' => 'ravi@suriya.test', 'role_id' => $role])->assertCreated();
    ($this->accept)()->assertOk();
    $this->getJson('/api/v1/customers')->assertOk();
    foreach ([['GET', 'settings/business'], ['PATCH', 'settings/business'], ['GET', 'staff'], ['POST', 'staff'], ['POST', 'invitations'], ['GET', 'activity']] as [$method, $url]) {
        expect($this->json($method, "/api/v1/$url")->status())->toBe(403, "$method $url");
    }
});

it('10. shuts out the users of a suspended business', function () {
    $id = ($this->open)();
    $owner = Auth::guard('web')->user();
    ($this->console)('POST', "businesses/$id/suspend", ['reason' => 'Unpaid for three months'])->assertNoContent();
    ($this->signIn)('kavitha')->assertForbidden()->assertJsonPath('code', 'tenant_suspended');
    ($this->fresh)();
    $this->actingAs($owner, 'web')->getJson('/api/v1/customers')->assertForbidden()->assertJsonPath('code', 'tenant_suspended');
    ($this->console)('POST', "businesses/$id/activate")->assertOk()->assertJsonPath('data.email_sent', null);
    ($this->signIn)('kavitha')->assertOk();
});

it('11. enforces the subscription\'s limits and its last day', function () {
    $id = ($this->open)();
    ($this->subscribe)($id, ['limits' => ['customers' => 1, 'users' => 1]])->assertNoContent();
    ($this->signIn)('kavitha');
    $this->postJson('/api/v1/customers', ['name' => 'Ravi'])->assertCreated();
    $this->postJson('/api/v1/customers', ['name' => 'Mala'])->assertUnprocessable()->assertJsonPath('code', 'customer_limit_reached');
    $role = asTenant(Tenant::find($id), fn () => Role::where('key', 'cashier')->value('id'));
    $this->postJson('/api/v1/invitations', ['name' => 'Ravi', 'email' => 'ravi@suriya.test', 'role_id' => $role])->assertUnprocessable()->assertJsonPath('code', 'user_limit_reached');

    $owner = Auth::guard('web')->user();
    $this->travel(2)->years();
    ($this->signIn)('kavitha')->assertForbidden()->assertJsonPath('code', 'subscription_expired');
    ($this->fresh)();
    $this->actingAs($owner, 'web')->getJson('/api/v1/customers')->assertForbidden()->assertJsonPath('code', 'subscription_expired');
    ($this->console)('POST', "businesses/$id/subscription/renew", ['ends_on' => now()->addYear()->toDateString()])->assertNoContent();
    ($this->signIn)('kavitha')->assertOk();
    // The limits came along.
    $this->postJson('/api/v1/customers', ['name' => 'Mala'])->assertUnprocessable()->assertJsonPath('code', 'customer_limit_reached');
});

it('12. gives nobody access to another business', function () {
    ($this->open)();
    $theirs = $this->postJson('/api/v1/customers', ['name' => 'Private Person'])->assertCreated()->json('data.id');
    $first = Tenant::first();
    ($this->open)(['business_code' => 'OTHER-1', 'business_name' => 'Other Solar'], 'mala@other.test');

    $this->getJson("/api/v1/customers/$theirs")->assertNotFound();
    $this->putJson("/api/v1/customers/$theirs", ['name' => 'Mine now'])->assertNotFound();
    $this->getJson('/api/v1/customers')->assertOk()->assertJsonMissing(['name' => 'Private Person']);
    // Naming the other business changes nothing.
    $this->postJson('/api/v1/auth/businesses/select', ['code' => $first->public_code])->assertNotFound();
    $this->getJson("/api/v1/customers?tenant_id=$first->id", ['X-Tenant-Id' => $first->id])->assertOk()->assertJsonMissing(['name' => 'Private Person']);
    $this->getJson("/api/v1/platform/businesses/$first->id")->assertUnauthorized();
});

it('13. deletes nothing when modules change', function () {
    $id = ($this->open)();
    $customer = $this->postJson('/api/v1/customers', ['name' => 'Ravi', 'opening_balance' => '250.00'])->assertCreated()->json('data');
    $before = ($this->chosen)($id);
    ($this->console)('PUT', "businesses/$id/modules", ['modules' => []])->assertNoContent();
    expect(asTenant(Tenant::find($id), fn () => Customer::count()))->toBe(1);
    ($this->signIn)('kavitha');
    $this->getJson("/api/v1/customers/{$customer['id']}")->assertForbidden();
    ($this->console)('PUT', "businesses/$id/modules", ['modules' => $before])->assertNoContent();
    ($this->signIn)('kavitha');
    $this->getJson("/api/v1/customers/{$customer['id']}")->assertOk()->assertJsonPath('data.values.name', 'Ravi');
});

it('14. records every change an administrator makes', function () {
    $id = ($this->open)();
    ($this->console)('PUT', "businesses/$id/profile", ['district' => 'Theni'])->assertNoContent();
    ($this->without)($id, 'amc');
    ($this->subscribe)($id, ['ends_on' => now()->addYears(2)->toDateString()]);
    ($this->console)('POST', "businesses/$id/suspend", ['reason' => 'Asked by the owner']);
    ($this->console)('POST', "businesses/$id/activate");
    ($this->console)('POST', "businesses/$id/archive")->assertNoContent();
    ($this->console)('POST', "businesses/$id/restore")->assertNoContent();

    $log = PlatformAuditLog::where('about_business_id', $id)->orderBy('id')->get();
    expect($log->pluck('action')->all())->toBe([
        'business.created', 'business.industry_changed', 'business.owner_chosen', 'business.subscription_changed', 'business.submitted', 'business.activated',
        'business.profile_changed', 'business.modules_changed', 'business.subscription_changed', 'business.suspended', 'business.activated', 'business.archived', 'business.restored',
    ])->and($log->pluck('actor_name')->unique()->all())->toBe(['Asha']);
    $change = $log->firstWhere('action', 'business.profile_changed');
    expect($change->before)->toBe(['district' => 'Madurai'])->and($change->after)->toBe(['district' => 'Theni'])
        ->and($log->firstWhere('action', 'business.modules_changed')->before)->toBe(['removed' => ['amc']]);
    // The business sees them too, without the administrator's name.
    asTenant(Tenant::find($id), fn () => expect(AuditLog::where('action', 'business.suspended')->sole()->actor_name)->toBe('Platform support'));
    ($this->console)('GET', "audit?business_id=$id")->assertOk()->assertJsonPath('meta.total', 13);
});
