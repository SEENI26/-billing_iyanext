<?php

use App\Modules\Platform\Http\AdminAuthController;
use App\Modules\Platform\Http\BusinessController;
use App\Modules\Platform\Http\CatalogueController;
use App\Modules\Platform\Http\EnsureAdminReady;
use App\Modules\Platform\Http\PlatformAuditController;
use App\Modules\Platform\Http\SupportSessionController;
use Illuminate\Support\Facades\Route;

Route::prefix('platform')->name('platform.')->group(function () {
    Route::get('csrf', [AdminAuthController::class, 'csrf'])->name('csrf');
    Route::post('auth/login', [AdminAuthController::class, 'login'])->middleware('throttle:20,1,platform-login')->name('login');

    Route::middleware(['auth:platform', EnsureAdminReady::class.':signed-in'])->group(function () {
        Route::get('auth/me', [AdminAuthController::class, 'me'])->name('me');
        Route::post('auth/logout', [AdminAuthController::class, 'logout'])->name('logout');
        Route::post('auth/totp', [AdminAuthController::class, 'beginTotp'])->name('totp.begin');
        Route::post('auth/totp/confirm', [AdminAuthController::class, 'confirmTotp'])->middleware('throttle:10,1,platform-totp')->name('totp.confirm');
    });

    Route::middleware(['auth:platform', EnsureAdminReady::class])->group(function () {
        Route::get('overview', [BusinessController::class, 'overview'])->name('overview');
        Route::get('businesses', [BusinessController::class, 'index'])->name('businesses.index');
        Route::get('businesses/{business}', [BusinessController::class, 'show'])->name('businesses.show');
        Route::post('businesses/{business}/activate', [BusinessController::class, 'activate'])->name('businesses.activate');
        Route::post('businesses/{business}/suspend', [BusinessController::class, 'suspend'])->name('businesses.suspend');
        Route::post('businesses/{business}/extend-trial', [BusinessController::class, 'extendTrial'])->name('businesses.extend-trial');
        Route::put('businesses/{business}/plan', [BusinessController::class, 'plan'])->name('businesses.plan');
        Route::put('businesses/{business}/modules/{module}', [BusinessController::class, 'module'])->name('businesses.module');

        Route::get('plans', [CatalogueController::class, 'plans'])->name('plans.index');
        Route::post('plans', [CatalogueController::class, 'savePlan'])->name('plans.store');
        Route::put('plans/{plan}', [CatalogueController::class, 'savePlan'])->name('plans.update');
        Route::get('industries', [CatalogueController::class, 'industries'])->name('industries.index');
        Route::post('industries', [CatalogueController::class, 'saveIndustry'])->name('industries.store');
        Route::put('industries/{industry}', [CatalogueController::class, 'saveIndustry'])->name('industries.update');
        Route::post('industries/{industry}/apply', [CatalogueController::class, 'applyIndustry'])->name('industries.apply');
        Route::get('modules', [CatalogueController::class, 'modules'])->name('modules.index');
        Route::post('modules', [CatalogueController::class, 'saveModule'])->name('modules.store');
        Route::put('modules/{module}', [CatalogueController::class, 'saveModule'])->name('modules.update');
        Route::post('fields', [CatalogueController::class, 'storeField'])->name('fields.store');
        Route::put('fields/{field}', [CatalogueController::class, 'updateField'])->name('fields.update');

        Route::get('audit', [PlatformAuditController::class, 'index'])->name('audit.index');
        Route::get('support-sessions', [SupportSessionController::class, 'index'])->name('support.index');
        Route::post('support-sessions', [SupportSessionController::class, 'store'])->name('support.store');
        Route::get('support-sessions/{session}/{view}', [SupportSessionController::class, 'view'])->whereIn('view', array_keys(SupportSessionController::VIEWS))->name('support.view');
        Route::delete('support-sessions/{session}', [SupportSessionController::class, 'destroy'])->name('support.destroy');
    });
});
