<?php

use App\Modules\Access\Models\Role;
use App\Modules\Access\PermissionChecker;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Models\Session;
use App\Modules\Identity\Models\User;
use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\Tenancy\Models\Tenant;
use Database\Seeders\CatalogueSeeder;

beforeEach(function () {
    $this->seed(CatalogueSeeder::class);
    $this->owner = registerBusiness('grocery');
    $this->tenant = Tenant::find($this->owner->tenant_id);
    $this->role = fn (string $key) => asTenant($this->tenant, fn () => Role::where('key', $key)->sole());
    $this->hire = function (string $role, array $o = []) {
        $user = makeUser($this->tenant, $o);
        asTenant($this->tenant, fn () => $user->roles()->attach(($this->role)($role)));

        return $user;
    };
    $this->can = fn (User $u, string $key) => asTenant($this->tenant, fn () => app(PermissionChecker::class)->allows($u, $key));
});

it('starts every business with the eight roles', fn () => expect(asTenant($this->tenant, fn () => Role::orderBy('id')->pluck('key')->all()))
    ->toBe(['owner', 'administrator', 'manager', 'cashier', 'billing_operator', 'inventory_manager', 'accountant', 'salesperson']));

it('lets a cashier bill, and not see purchase prices, delete products or open financial reports', function () {
    $cashier = ($this->hire)('cashier');
    expect(($this->can)($cashier, 'sales.create'))->toBeTrue()->and(($this->can)($cashier, 'counter_pos.create'))->toBeTrue();
    foreach (['products.see_purchase_price', 'products.delete', 'products.edit', 'reports.view', 'reports.financial', 'settings.edit'] as $key) {
        expect(($this->can)($cashier, $key))->toBeFalse();
    }
    $this->actingAs($cashier);
    $config = $this->getJson('/api/v1/tenant/config')->assertOk()->json('data');
    expect(array_column($config['fields']['product'], 'key'))->toContain('selling_price')->not->toContain('purchase_price');
    expect(array_column($config['menu'], 'screen'))->toContain('sales')->not->toContain('reports', 'settings.business');
    $this->getJson('/api/v1/staff')->assertForbidden();
    $this->patchJson('/api/v1/settings/business', ['business_name' => 'x'])->assertForbidden();
});

it('lists permissions only for modules that are on', function () {
    $this->actingAs($this->owner);
    expect(array_column($this->getJson('/api/v1/permissions')->json('data'), 'key'))->toContain('sales', 'counter_pos')->not->toContain('project_quotes', 'installation');
});

it('adds staff who must choose their own password', function () {
    $this->actingAs($this->owner);
    $body = ['name' => 'Ravi', 'mobile' => '+91 91234 56780', 'password' => 'Temp1234', 'role_id' => ($this->role)('cashier')->id];
    $id = $this->postJson('/api/v1/staff', $body)->assertCreated()->assertJsonPath('data.mobile', '9123456780')->json('data.id');
    $this->postJson('/api/v1/staff', $body)->assertUnprocessable()->assertJsonValidationErrors('mobile');
    asTenant($this->tenant, function () use ($id) {
        expect(User::find($id)->must_change_password)->toBeTrue();
        expect(json_encode(AuditLog::all()))->not->toContain('Temp1234', '$2y$');
    });
});

it('never leaves a business without an active owner', function () {
    $second = ($this->hire)('owner');
    $this->actingAs($this->owner);
    $this->patchJson("/api/v1/staff/{$this->owner->id}", ['is_active' => false])->assertUnprocessable()->assertJsonPath('code', 'cannot_deactivate_self');
    $this->patchJson("/api/v1/staff/{$second->id}", ['is_active' => false])->assertOk();
    $this->patchJson("/api/v1/staff/{$this->owner->id}", ['role_id' => ($this->role)('manager')->id])->assertUnprocessable()->assertJsonPath('code', 'last_owner');
});

it('fixes the Owner role and protects roles in use', function () {
    $this->actingAs($this->owner);
    $owner = ($this->role)('owner')->id;
    $this->putJson("/api/v1/roles/$owner", ['name' => 'x', 'permissions' => []])->assertUnprocessable()->assertJsonPath('code', 'owner_role_is_fixed');
    $this->deleteJson("/api/v1/roles/$owner")->assertUnprocessable();
    ($this->hire)('cashier');
    $this->deleteJson('/api/v1/roles/'.($this->role)('cashier')->id)->assertUnprocessable()->assertJsonPath('code', 'role_in_use');
    $this->deleteJson('/api/v1/roles/'.($this->role)('salesperson')->id)->assertNoContent();
});

it('stops staff handing out more than they hold', function () {
    asTenant($this->tenant, fn () => ($this->role)('cashier')->update(['permissions' => ['users.view', 'users.create', 'users.edit', 'sales.view']]));
    $this->actingAs(($this->hire)('cashier'));
    $this->postJson('/api/v1/roles', ['name' => 'Sneaky', 'permissions' => ['reports.financial']])->assertForbidden();
    $this->putJson('/api/v1/roles/'.($this->role)('administrator')->id, ['name' => 'Weak', 'permissions' => []])->assertForbidden();
    $new = ['name' => 'Friend', 'email' => 'f@x.test', 'password' => 'Temp1234'];
    $this->postJson('/api/v1/staff', $new + ['role_id' => ($this->role)('administrator')->id])->assertForbidden();
    $this->patchJson("/api/v1/staff/{$this->owner->id}", ['name' => 'Hacked'])->assertForbidden();
    $this->postJson("/api/v1/staff/{$this->owner->id}/reset-password", ['password' => 'Hacked123'])->assertForbidden();
    $this->deleteJson("/api/v1/staff/{$this->owner->id}/sessions")->assertForbidden();
    $this->postJson('/api/v1/staff', $new + ['role_id' => ($this->role)('cashier')->id])->assertCreated();
});

it('keeps a role\'s permissions for modules that are off', function () {
    $this->actingAs($this->owner);
    $manager = ($this->role)('manager')->id;
    $this->putJson("/api/v1/roles/$manager", ['name' => 'Manager', 'permissions' => ['sales.view']])->assertOk()->assertJsonPath('data.permissions', ['sales.view']);
    expect(($this->role)('manager')->permissions)->toContain('project_quotes.create')->not->toContain('sales.create');
});

it('ends sessions on deactivation and honours the plan\'s user limit', function () {
    $cashier = ($this->hire)('cashier');
    Session::create(['id' => 'c', 'user_id' => $cashier->id, 'payload' => '', 'last_activity' => time()]);
    $this->actingAs($this->owner);
    $this->patchJson("/api/v1/staff/{$cashier->id}", ['is_active' => false])->assertOk();
    expect(Session::count())->toBe(0);

    Plan::query()->update(['user_limit' => 1]);
    $this->patchJson("/api/v1/staff/{$cashier->id}", ['is_active' => true])->assertUnprocessable()->assertJsonPath('code', 'user_limit_reached');
    $this->postJson('/api/v1/staff', ['name' => 'X', 'email' => 'x@x.test', 'password' => 'Temp1234', 'role_id' => ($this->role)('cashier')->id])->assertUnprocessable();
});

it('keeps the activity log unchangeable and readable by the owner', function () {
    $this->actingAs($this->owner);
    $this->putJson('/api/v1/settings/modules/counter_pos', ['enabled' => false])->assertNoContent();
    $this->getJson('/api/v1/activity')->assertOk()->assertJsonPath('data.0.action', 'module.disabled')->assertJsonPath('data.0.actor_name', 'Kavitha');
    $this->getJson('/api/v1/login-history')->assertOk();
    asTenant($this->tenant, function () {
        $entry = AuditLog::first();
        expect(fn () => $entry->update(['action' => 'x']))->toThrow(LogicException::class)->and(fn () => $entry->delete())->toThrow(LogicException::class);
    });
});
