<?php

use App\Modules\Access\Models\Role;
use App\Modules\Audit\Models\LoginEvent;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\TenantStatus;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->a = makeTenant(['business_name' => 'Alpha']);
    $this->b = makeTenant(['business_name' => 'Beta']);
    $this->other = makeTenant(['business_name' => 'Not theirs']);
    $this->person = makeUser($this->a, ['email' => 'p@shop.test']);
    asTenant($this->b, fn () => Membership::create(['user_id' => $this->person->id]));
    $this->login = fn () => $this->postJson('/api/v1/auth/login', ['login' => 'p@shop.test', 'password' => 'Secret123']);
    $this->send = function (string $method, string $url, array $body = []) {
        Auth::forgetGuards();

        return $this->json($method, "/api/v1/auth/$url", $body);
    };
    $this->outcomes = fn ($tenant) => asTenant($tenant, fn () => LoginEvent::pluck('outcome')->all());
});

it('asks which business until one is chosen', function () {
    ($this->login)()->assertOk()->assertJsonPath('data.must_choose_business', true)->assertJsonPath('data.business', null);
    ($this->send)('GET', 'me')->assertConflict()->assertJsonPath('code', 'choose_business');
    expect(($this->send)('GET', 'businesses')->assertOk()->json('data'))->toBe([
        ['code' => $this->a->public_code, 'name' => 'Alpha', 'problem' => null], ['code' => $this->b->public_code, 'name' => 'Beta', 'problem' => null],
    ]);
    ($this->send)('POST', 'businesses/select', ['code' => $this->b->public_code])->assertOk()->assertJsonPath('data.business.business_name', 'Beta')->assertJsonPath('data.can_switch_business', true);
    ($this->send)('GET', 'me')->assertOk()->assertJsonPath('data.business.business_name', 'Beta');
    expect(($this->outcomes)($this->a))->toBe([])->and(($this->outcomes)($this->b))->toBe(['success']);
});

it('does not open a business because the browser names it', function () {
    ($this->login)();
    ($this->send)('POST', 'businesses/select', ['code' => $this->other->public_code])->assertNotFound();
    ($this->send)('POST', 'businesses/select', ['code' => $this->a->public_code])->assertOk();
    foreach (['me?business_id=', 'me?tenant_id='] as $url) {
        ($this->send)('GET', $url.$this->other->id)->assertOk()->assertJsonPath('data.business.business_name', 'Alpha');
    }
    $this->withHeaders(['X-Tenant-Id' => $this->other->id]);
    ($this->send)('GET', 'me')->assertJsonPath('data.business.business_name', 'Alpha');
});

it('uses the roles of the chosen business only', function () {
    Route::middleware(['api', 'tenant'])->get('/api/v1/auth/probe', fn () => request()->user()->roles->pluck('name'));
    foreach ([[$this->a, 'Owner here'], [$this->b, 'Cashier there']] as [$tenant, $name]) {
        asTenant($tenant, fn () => $this->person->roles()->attach(Role::create(['key' => 'k', 'name' => $name, 'permissions' => []])));
    }
    ($this->login)();
    foreach ([[$this->a, 'Owner here'], [$this->b, 'Cashier there']] as [$tenant, $name]) {
        ($this->send)('POST', 'businesses/select', ['code' => $tenant->public_code])->assertOk();
        ($this->send)('GET', 'probe')->assertExactJson([$name]);
    }
});

it('takes effect at once when someone is removed from the business they are in', function () {
    ($this->login)();
    ($this->send)('POST', 'businesses/select', ['code' => $this->a->public_code])->assertOk();
    asTenant($this->a, fn () => $this->person->membership()->update(['status' => 'inactive']));
    ($this->send)('GET', 'me')->assertOk()->assertJsonPath('data.business.business_name', 'Beta');
    asTenant($this->b, fn () => $this->person->membership()->update(['status' => 'inactive']));
    ($this->send)('GET', 'me')->assertUnauthorized();
});

it('goes straight in when only one business is open', function () {
    $this->a->update(['status' => TenantStatus::Suspended]);
    ($this->login)()->assertOk()->assertJsonPath('data.business.business_name', 'Beta');
    ($this->send)('GET', 'me')->assertOk();
    ($this->send)('GET', 'businesses')->assertJsonPath('data.0.problem.code', 'tenant_suspended');
    ($this->send)('POST', 'businesses/select', ['code' => $this->a->public_code])->assertForbidden()->assertJsonPath('code', 'tenant_suspended');
});

it('keeps working in one business when the other is suspended, without signing in again', function () {
    ($this->login)();
    ($this->send)('POST', 'businesses/select', ['code' => $this->a->public_code])->assertOk();
    $this->a->update(['status' => TenantStatus::Suspended]);
    // Told why, rather than moved without a word.
    ($this->send)('GET', 'me')->assertForbidden()->assertJsonPath('code', 'tenant_suspended');
    ($this->send)('POST', 'businesses/select', ['code' => $this->b->public_code])->assertOk();
    ($this->send)('GET', 'me')->assertOk();
});

it('refuses sign-in, with the reason, when no business is open', function () {
    $this->a->update(['status' => TenantStatus::Suspended]);
    $this->b->update(['status' => TenantStatus::Archived]);
    ($this->login)()->assertForbidden()->assertJsonPath('code', 'tenant_suspended');
    ($this->send)('GET', 'businesses')->assertUnauthorized();
    // A wrong password still learns nothing about the business.
    $this->postJson('/api/v1/auth/login', ['login' => 'p@shop.test', 'password' => 'nope'])->assertUnprocessable()->assertJsonMissingPath('data');
});

it('records failed attempts for every business of the person', function () {
    $this->postJson('/api/v1/auth/login', ['login' => 'p@shop.test', 'password' => 'nope']);
    expect(($this->outcomes)($this->a))->toBe(['failed'])->and(($this->outcomes)($this->b))->toBe(['failed']);
});

it('refuses a page still showing the business before, so its records cannot land in the new one', function () {
    ($this->login)();
    ($this->send)('POST', 'businesses/select', ['code' => $this->b->public_code])->assertOk();
    $this->withHeaders(['X-Business' => $this->a->public_code]);
    ($this->send)('GET', 'me')->assertConflict()->assertJsonPath('code', 'business_changed');
    // Naming a business opens nothing, not even one that exists.
    $this->withHeaders(['X-Business' => $this->other->public_code]);
    ($this->send)('GET', 'me')->assertConflict();
    $this->withHeaders(['X-Business' => $this->b->public_code]);
    ($this->send)('GET', 'me')->assertOk()->assertJsonPath('data.business.business_name', 'Beta');
});
