<?php

use App\Modules\Access\Http\RoleController;
use App\Modules\Access\Http\StaffController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->group(function () {
    Route::middleware('permission:users.view')->group(function () {
        Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
        Route::get('permissions', [RoleController::class, 'permissions'])->name('permissions.index');
    });
    Route::post('staff', [StaffController::class, 'store'])->middleware('permission:users.create')->name('staff.store');
    Route::post('roles', [RoleController::class, 'store'])->middleware('permission:users.create')->name('roles.store');
    Route::middleware('permission:users.edit')->group(function () {
        Route::patch('staff/{user}', [StaffController::class, 'update'])->whereNumber('user')->name('staff.update');
        Route::post('staff/{user}/reset-password', [StaffController::class, 'resetPassword'])->whereNumber('user')->name('staff.reset-password');
        Route::delete('staff/{user}/sessions', [StaffController::class, 'endSessions'])->whereNumber('user')->name('staff.end-sessions');
        Route::put('roles/{role}', [RoleController::class, 'update'])->whereNumber('role')->name('roles.update');
    });
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])->whereNumber('role')->middleware('permission:users.delete')->name('roles.destroy');
});
