<?php

use App\Modules\Stock\Http\AdjustmentController;
use App\Modules\Stock\Http\StockController;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->group(function () {
    Route::prefix('stock')->name('stock.')->whereNumber(['product', 'adjustment'])->group(function () {
        Route::middleware('permission:stock.view')->group(function () {
            Route::get('', [StockController::class, 'index'])->name('index');
            Route::get('{product}/movements', [StockController::class, 'movements'])->name('movements');
            Route::get('adjustments', [AdjustmentController::class, 'index'])->name('adjustments.index');
        });
        Route::post('adjustments', [AdjustmentController::class, 'store'])->middleware('permission:stock.create')->name('adjustments.store');
        Route::middleware('permission:stock.approve')->group(function () {
            Route::post('adjustments/{adjustment}/approve', [AdjustmentController::class, 'approve'])->name('adjustments.approve');
            Route::post('adjustments/{adjustment}/reject', [AdjustmentController::class, 'reject'])->name('adjustments.reject');
        });
    });
    Route::get('settings/stock', [StockController::class, 'settings'])->middleware('permission:settings.view')->name('settings.stock.show');
    Route::put('settings/stock', [StockController::class, 'updateSettings'])->middleware('permission:settings.edit')->name('settings.stock.update');
});
