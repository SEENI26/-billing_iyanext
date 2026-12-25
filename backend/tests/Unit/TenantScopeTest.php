<?php

use App\Modules\Access\Models\Role;
use App\Modules\Tenancy\CrossTenantWrite;
use App\Modules\Tenancy\MissingTenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->a = makeTenant();
    $this->b = makeTenant();
    $this->roleB = asTenant($this->b, fn () => Role::create(['key' => 'x', 'name' => 'X', 'permissions' => []]));
});

it('refuses to query with no business in context', fn () => Role::query()->get())->throws(MissingTenantContext::class);

it('fills the business on create', fn () => expect($this->roleB->tenant_id)->toBe($this->b->id));

it('cannot see another business\'s record', function () {
    asTenant($this->a, function () {
        expect(Role::find($this->roleB->id))->toBeNull()->and(Role::count())->toBe(0);
    });
});

it('refuses to create a record for another business', function () {
    asTenant($this->a, function () {
        $role = new Role(['key' => 'y', 'name' => 'Y', 'permissions' => []]);
        $role->tenant_id = $this->b->id;
        $role->save();
    });
})->throws(CrossTenantWrite::class);

it('refuses to save another business\'s loaded record', function () {
    asTenant($this->a, fn () => $this->roleB->update(['name' => 'Stolen']));
})->throws(CrossTenantWrite::class);

it('refuses to delete another business\'s loaded record', function () {
    asTenant($this->a, fn () => $this->roleB->delete());
})->throws(CrossTenantWrite::class);

it('refuses to move a record to another business', function () {
    asTenant($this->b, function () {
        $this->roleB->tenant_id = $this->a->id;
        $this->roleB->save();
    });
})->throws(CrossTenantWrite::class);

it('has MySQL itself refuse a link to another business\'s record', function () {
    $user = DB::table('users')->insertGetId(['tenant_id' => $this->a->id, 'name' => 'A', 'password' => 'x']);

    expect(fn () => DB::table('user_roles')->insert(['tenant_id' => $this->a->id, 'user_id' => $user, 'role_id' => $this->roleB->id]))
        ->toThrow(fn (QueryException $e) => expect($e->errorInfo[1])->toBe(1452));
});
