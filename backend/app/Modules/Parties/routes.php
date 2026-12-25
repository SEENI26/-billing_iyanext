<?php

use App\Modules\Parties\Http\PartyController;
use Illuminate\Support\Facades\Route;

foreach (['customer' => 'customers', 'supplier' => 'suppliers'] as $entity => $kind) {
    Route::middleware('tenant')->prefix($kind)->name("$kind.")->group(function () use ($entity, $kind) {
        $route = fn (string $method, string $path, string $action, string $permission) => Route::$method($path, [PartyController::class, $action])
            ->defaults('entity', $entity)->whereNumber('id')->middleware("permission:$kind.$permission")->name($action);

        $route('get', '', 'index', 'view');
        $route('post', '', 'store', 'create');
        $route('get', '{id}', 'show', 'view');
        $route('put', '{id}', 'update', 'edit');
        $route('patch', '{id}/active', 'active', 'edit');
        $route('delete', '{id}', 'destroy', 'delete');
    });
}
