<?php

use App\Modules\Audit\Http\ActivityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant', 'permission:users.see_activity'])->group(function () {
    Route::get('activity', [ActivityController::class, 'index'])->name('activity.index');
    Route::get('login-history', [ActivityController::class, 'logins'])->name('login-history.index');
});
