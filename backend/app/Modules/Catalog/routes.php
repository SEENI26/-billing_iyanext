<?php

use App\Modules\Catalog\Http\ProductController;
use App\Modules\Catalog\Http\ProductImageController;
use App\Modules\Catalog\Http\ProductListController;
use App\Modules\Catalog\ProductLists;
use Illuminate\Support\Facades\Route;

Route::middleware('tenant')->group(function () {
    Route::prefix('products')->name('products.')->whereNumber('product')->group(function () {
        Route::middleware('permission:products.view')->group(function () {
            Route::get('', [ProductController::class, 'index'])->name('index');
            Route::get('search', [ProductController::class, 'search'])->name('search');
            Route::get('{product}', [ProductController::class, 'show'])->name('show');
            Route::get('{product}/image', [ProductImageController::class, 'show'])->name('image.show');
        });
        Route::post('', [ProductController::class, 'store'])->middleware('permission:products.create')->name('store');
        Route::middleware('permission:products.edit')->group(function () {
            Route::put('{product}', [ProductController::class, 'update'])->name('update');
            Route::patch('{product}/active', [ProductController::class, 'active'])->name('active');
            Route::put('{product}/suppliers', [ProductController::class, 'suppliers'])->middleware('permission:suppliers.view')->name('suppliers');
            Route::post('{product}/image', [ProductImageController::class, 'store'])->name('image.store');
            Route::delete('{product}/image', [ProductImageController::class, 'destroy'])->name('image.destroy');
        });
        Route::delete('{product}', [ProductController::class, 'destroy'])->middleware('permission:products.delete')->name('destroy');
    });

    Route::prefix('product-lists')->name('product-lists.')->whereNumber('id')->whereIn('kind', array_keys(ProductLists::KINDS))->group(function () {
        Route::get('', [ProductListController::class, 'index'])->middleware('permission:products.view')->name('index');
        Route::patch('{kind}/{id}', [ProductListController::class, 'update'])->middleware('permission:products.edit')->name('update');
        Route::delete('{kind}/{id}', [ProductListController::class, 'destroy'])->middleware('permission:products.delete')->name('destroy');
    });
});
