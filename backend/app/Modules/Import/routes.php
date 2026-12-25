<?php

use App\Modules\Import\Http\ImportController;
use App\Modules\Import\RowImporter;
use Illuminate\Support\Facades\Route;

// The permission depends on what is imported, so the controller checks it.
Route::middleware('tenant')->prefix('imports')->name('imports.')->whereNumber('import')->group(function () {
    Route::get('sample/{kind}', [ImportController::class, 'sample'])->whereIn('kind', array_keys(RowImporter::KINDS))->name('sample');
    Route::post('', [ImportController::class, 'store'])->name('store');
    Route::get('{import}', [ImportController::class, 'show'])->name('show');
    Route::post('{import}/confirm', [ImportController::class, 'confirm'])->name('confirm');
    Route::get('{import}/skipped', [ImportController::class, 'skipped'])->name('skipped');
});
