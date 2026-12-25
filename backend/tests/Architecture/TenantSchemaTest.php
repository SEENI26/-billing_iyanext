<?php

use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Finder\Finder;

function tenantTables(): array
{
    return array_column(DB::select("select table_name as t from information_schema.columns where table_schema = database() and column_name = 'tenant_id'"), 't');
}

function appModels(): array
{
    $models = [];
    foreach (Finder::create()->files()->in(app_path('Modules'))->path('/Models/')->name('*.php') as $file) {
        $class = 'App\\Modules\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
        if (is_subclass_of($class, Model::class)) {
            $models[(new $class)->getTable()] = $class;
        }
    }

    return $models;
}

function escapesScope(string $code): bool
{
    return (bool) preg_match('/withoutGlobalScope|DB::(table|insert|update|delete|select|statement)\\(|::(insert|insertGetId|upsert|insertOrIgnore)\\(/', $code);
}

function tablesWithoutTenantKey(): array
{
    return array_values(array_filter(tenantTables(), function (string $table) {
        $nullable = DB::scalar("select is_nullable from information_schema.columns where table_schema = database() and table_name = ? and column_name = 'tenant_id'", [$table]);
        $keys = DB::select('select group_concat(column_name order by seq_in_index) as c from information_schema.statistics where table_schema = database() and table_name = ? and non_unique = 0 group by index_name', [$table]);

        return $nullable !== 'NO' || ! in_array('tenant_id,id', array_column($keys, 'c'));
    }));
}

it('gives every business-owned table a required tenant_id and a (tenant_id, id) key', function () {
    expect(tenantTables())->not->toBeEmpty();
    expect(tablesWithoutTenantKey())->toBe([]);
});

it('links business-owned tables only through composite keys', function () {
    $owned = tenantTables();
    $links = DB::select('select table_name as t, constraint_name as k, referenced_table_name as r, group_concat(column_name order by ordinal_position) as c from information_schema.key_column_usage where table_schema = database() and referenced_table_name is not null group by table_name, constraint_name, referenced_table_name');

    foreach ($links as $link) {
        if (in_array($link->t, $owned) && in_array($link->r, $owned)) {
            expect($link->c)->toStartWith('tenant_id,', "$link->t.$link->k is not tenant-safe");
        }
    }
});

it('scopes every model on a business-owned table', function () {
    foreach (array_intersect_key(appModels(), array_flip(tenantTables())) as $table => $class) {
        expect(in_array(BelongsToTenant::class, class_uses_recursive($class)))->toBeTrue("$class is not scoped");
    }
});

it('escapes the scope only where the design allows it', function () {
    $allowed = ['Identity/IdentityLookup.php', 'Identity/UnscopedUserProvider.php'];
    $offenders = [];
    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
        $path = str_replace('Modules/', '', $file->getRelativePathname());
        if (str_starts_with($path, 'Platform/') || in_array($path, $allowed)) {
            continue;
        }
        if (escapesScope($file->getContents())) {
            $offenders[] = $path;
        }
    }
    expect($offenders)->toBe([]);
});

it('would notice a table or a query that breaks the rules', function () {
    // A temporary-named real table: created and dropped here, outside the test transaction.
    DB::statement('create table zz_bad_example (id bigint unsigned primary key, tenant_id bigint unsigned null)');
    try {
        expect(tablesWithoutTenantKey())->toBe(['zz_bad_example']);
    } finally {
        DB::statement('drop table zz_bad_example');
    }
    expect(escapesScope("DB::table('users')->get()"))->toBeTrue()
        ->and(escapesScope('User::withoutGlobalScope(TenantScope::class)'))->toBeTrue()
        ->and(escapesScope('User::insert($rows)'))->toBeTrue()
        ->and(escapesScope('User::where($a)->get()'))->toBeFalse();
});
