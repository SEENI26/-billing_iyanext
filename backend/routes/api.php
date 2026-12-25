<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('health', function () {
    DB::select('select 1');

    return ['status' => 'ok', 'database' => 'ok'];
})->name('health');

foreach (glob(app_path('Modules/*/routes.php')) as $routes) {
    require $routes;
}
