<?php

use App\Modules\IndustryConfig\Http\ConfigController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:60,1,lookups')->group(function () {
    Route::get('about', [ConfigController::class, 'about'])->name('about');
    Route::get('industries', [ConfigController::class, 'industries'])->name('industries');
    Route::get('states', [ConfigController::class, 'states'])->name('states');
});

Route::middleware('tenant')->get('tenant/config', [ConfigController::class, 'show'])->name('tenant.config');
