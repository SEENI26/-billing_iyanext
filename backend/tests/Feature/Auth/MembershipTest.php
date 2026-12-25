<?php

use App\Modules\Access\Models\Role;
use App\Modules\Identity\IdentityLookup;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Session;
use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\CrossTenantWrite;
use App\Modules\Tenancy\MissingTenantContext;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->a = makeTenant(['business_name' => 'Alpha']);
    $this->b = makeTenant(['business_name' => 'Beta']);
    $this->person = makeUser($this->a, ['email' => 'p@shop.test', 'login_id' => 'ravi.k']);
    $this->join = fn ($tenant, $user) => asTenant($tenant, fn () => Membership::create(['user_id' => $user->id]));
});

it('refuses to list people with no business in context', fn () => User::query()->get())->throws(MissingTenantContext::class);

it('shows a person only to the businesses they are in', function () {
    asTenant($this->b, fn () => expect(User::find($this->person->id))->toBeNull()->and(User::count())->toBe(0));
    ($this->join)($this->b, $this->person);
    asTenant($this->b, fn () => expect(User::find($this->person->id)->name)->toBe('Person'));
});

it('refuses to save or delete a person from a business they are not in', function () {
    expect(fn () => asTenant($this->b, fn () => $this->person->update(['name' => 'Stolen'])))->toThrow(CrossTenantWrite::class);
    expect(fn () => asTenant($this->b, fn () => $this->person->delete()))->toThrow(CrossTenantWrite::class);
});

it('has MySQL itself refuse a record that names someone from elsewhere', function () {
    $role = asTenant($this->b, fn () => Role::create(['key' => 'x', 'name' => 'X', 'permissions' => []]));
    foreach ([
        ['user_roles', ['role_id' => $role->id, 'user_id' => $this->person->id]],
        ['login_events', ['user_id' => $this->person->id, 'outcome' => 'success']],
    ] as [$table, $row]) {
        expect(fn () => DB::table($table)->insert($row + ['tenant_id' => $this->b->id]))
            ->toThrow(fn (QueryException $e) => expect($e->errorInfo[1])->toBe(1452));
    }
});

it('keeps roles apart between two businesses of one person', function () {
    ($this->join)($this->b, $this->person);
    foreach ([[$this->a, 'In A'], [$this->b, 'In B']] as [$tenant, $name]) {
        asTenant($tenant, fn () => $this->person->roles()->attach(Role::create(['key' => 'k', 'name' => $name, 'permissions' => []])));
    }
    expect(asTenant($this->a, fn () => $this->person->roles()->pluck('name')->all()))->toBe(['In A']);
    expect(asTenant($this->b, fn () => $this->person->roles()->pluck('name')->all()))->toBe(['In B']);
});

it('lists the businesses a person works in now', function () {
    ($this->join)($this->b, $this->person);
    $names = fn () => app(IdentityLookup::class)->businessesOf($this->person)->pluck('business_name')->all();
    expect($names())->toBe(['Alpha', 'Beta']);
    asTenant($this->a, fn () => $this->person->membership->update(['status' => 'inactive']));
    expect($names())->toBe(['Beta']);
});

it('signs in by login ID', function (string $typed) {
    $this->postJson('/api/v1/auth/login', ['login' => $typed, 'password' => 'Secret123'])->assertOk()->assertJsonPath('data.id', $this->person->id);
})->with(['ravi.k', ' Ravi.K ']);

it('lets one business stop a person without touching their account elsewhere', function () {
    $this->seed(CatalogueSeeder::class);
    $owner = registerBusiness('grocery');
    $tenant = tenantOf($owner);
    ($this->join)($tenant, $this->person);
    Session::create(['id' => 's', 'user_id' => $this->person->id, 'payload' => '', 'last_activity' => time()]);
    $this->actingAs($owner);

    foreach ([['PATCH', '', ['name' => 'Other']], ['PATCH', '', ['email' => 'mine@x.test']], ['POST', '/reset-password', ['password' => 'Hacked123']], ['DELETE', '/sessions', []]] as [$method, $path, $body]) {
        $this->json($method, "/api/v1/staff/{$this->person->id}$path", $body)->assertUnprocessable()->assertJsonPath('code', 'person_is_shared');
    }
    $this->patchJson("/api/v1/staff/{$this->person->id}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    expect(Session::count())->toBe(1)->and(app(IdentityLookup::class)->businessesOf($this->person)->pluck('id')->all())->toBe([$this->a->id]);
});

it('adds staff with only a login ID', function () {
    $this->seed(CatalogueSeeder::class);
    $this->actingAs($owner = registerBusiness('grocery'));
    $role = asTenant(tenantOf($owner), fn () => Role::where('key', 'cashier')->value('id'));
    $body = fn (string $id) => ['name' => 'Mani', 'login_id' => $id, 'password' => 'Temp1234', 'role_id' => $role];
    $this->postJson('/api/v1/staff', $body('Mani_1'))->assertCreated()->assertJsonPath('data.login_id', 'mani_1');
    foreach (['mani_1', '9876543210', 'a@b', 'ab'] as $bad) {
        $this->postJson('/api/v1/staff', $body($bad))->assertUnprocessable()->assertJsonValidationErrors('login_id');
    }
});
