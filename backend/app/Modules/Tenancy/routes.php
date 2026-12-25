<?php

use App\Modules\IndustryConfig\Http\FieldSettingsController;
use App\Modules\IndustryConfig\Http\InvoiceSettingsController;
use App\Modules\IndustryConfig\Http\ModuleSettingsController;
use App\Modules\Tenancy\Http\BusinessImageController;
use App\Modules\Tenancy\Http\BusinessSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->prefix('settings')->name('settings.')->group(function () {
    // Every signed-in person sees the logo in the app's header.
    Route::get('images/{kind}', [BusinessImageController::class, 'show'])->whereIn('kind', ['logo', 'signature'])->name('images.show');

    Route::middleware('permission:settings.view')->group(function () {
        Route::get('business', [BusinessSettingsController::class, 'show'])->name('business.show');
        Route::get('modules', [ModuleSettingsController::class, 'index'])->name('modules.index');
        Route::get('fields', [FieldSettingsController::class, 'index'])->name('fields.index');
        Route::get('invoice', [InvoiceSettingsController::class, 'show'])->name('invoice.show');
    });

    Route::middleware('permission:settings.edit')->group(function () {
        Route::patch('business', [BusinessSettingsController::class, 'update'])->name('business.update');
        Route::post('images/{kind}', [BusinessImageController::class, 'store'])->whereIn('kind', ['logo', 'signature'])->name('images.store');
        Route::delete('images/{kind}', [BusinessImageController::class, 'destroy'])->whereIn('kind', ['logo', 'signature'])->name('images.destroy');
        Route::put('modules/{module}', [ModuleSettingsController::class, 'update'])->name('modules.update');
        Route::patch('fields/{field}', [FieldSettingsController::class, 'update'])->whereNumber('field')->name('fields.update');
        Route::post('custom-fields', [FieldSettingsController::class, 'storeCustom'])->name('custom-fields.store');
        Route::patch('custom-fields/{customField}', [FieldSettingsController::class, 'updateCustom'])->whereNumber('customField')->name('custom-fields.update');
        Route::put('invoice', [InvoiceSettingsController::class, 'update'])->name('invoice.update');
    });
});
