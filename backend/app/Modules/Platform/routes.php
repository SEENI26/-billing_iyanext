<?php

use App\Modules\Platform\Http\AdminAuthController;
use App\Modules\Platform\Http\AdminSessionController;
use App\Modules\Platform\Http\BusinessController;
use App\Modules\Platform\Http\BusinessSetupController;
use App\Modules\Platform\Http\BusinessStatusController;
use App\Modules\Platform\Http\BusinessUserController;
use App\Modules\Platform\Http\CatalogueController;
use App\Modules\Platform\Http\EnsureAdminReady;
use App\Modules\Platform\Http\PlatformAuditController;
use App\Modules\Platform\Http\PlatformSettingsController;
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
        Route::post('auth/password', [AdminAuthController::class, 'changePassword'])->middleware('throttle:6,1,platform-password')->name('password');
    });

    Route::middleware(['auth:platform', EnsureAdminReady::class])->group(function () {
        Route::get('overview', [BusinessController::class, 'overview'])->name('overview');
        Route::get('businesses', [BusinessController::class, 'index'])->name('businesses.index');
        Route::get('businesses/{business}', [BusinessController::class, 'show'])->name('businesses.show');
        Route::get('businesses/{business}/logo', [BusinessSetupController::class, 'logo'])->name('businesses.logo.show');

        Route::get('business-options', [BusinessSetupController::class, 'options'])->name('businesses.options');
        Route::post('businesses', [BusinessSetupController::class, 'store'])->name('businesses.store');
        Route::put('businesses/{business}/profile', [BusinessSetupController::class, 'profile'])->name('businesses.profile');
        Route::post('businesses/{business}/logo', [BusinessSetupController::class, 'saveLogo'])->name('businesses.logo.store');
        Route::delete('businesses/{business}/logo', [BusinessSetupController::class, 'removeLogo'])->name('businesses.logo.destroy');
        Route::put('businesses/{business}/industry', [BusinessSetupController::class, 'industry'])->name('businesses.industry');
        Route::put('businesses/{business}/modules', [BusinessSetupController::class, 'modules'])->name('businesses.modules');
        Route::put('businesses/{business}/owner', [BusinessSetupController::class, 'owner'])->name('businesses.owner');
        Route::put('businesses/{business}/subscription', [BusinessSetupController::class, 'subscription'])->name('businesses.subscription');
        Route::post('businesses/{business}/subscription/renew', [BusinessSetupController::class, 'renew'])->name('businesses.subscription.renew');

        Route::post('businesses/{business}/submit', [BusinessStatusController::class, 'submit'])->name('businesses.submit');
        Route::post('businesses/{business}/activate', [BusinessStatusController::class, 'activate'])->name('businesses.activate');
        Route::post('businesses/{business}/suspend', [BusinessStatusController::class, 'suspend'])->name('businesses.suspend');
        Route::post('businesses/{business}/archive', [BusinessStatusController::class, 'archive'])->name('businesses.archive');
        Route::post('businesses/{business}/restore', [BusinessStatusController::class, 'restore'])->name('businesses.restore');

        Route::get('businesses/{business}/users', [BusinessUserController::class, 'index'])->name('businesses.users.index');
        Route::put('businesses/{business}/users/{user}', [BusinessUserController::class, 'update'])->name('businesses.users.update');
        Route::delete('businesses/{business}/users/{user}/sessions', [BusinessUserController::class, 'endSessions'])->name('businesses.users.sessions.destroy');
        Route::post('businesses/{business}/users/{user}/password-link', [BusinessUserController::class, 'passwordLink'])->name('businesses.users.password-link');
        Route::post('businesses/{business}/invitations', [BusinessUserController::class, 'invite'])->name('businesses.invitations.store');
        Route::post('businesses/{business}/invitations/{invitation}/resend', [BusinessUserController::class, 'resend'])->name('businesses.invitations.resend');
        Route::delete('businesses/{business}/invitations/{invitation}', [BusinessUserController::class, 'revoke'])->name('businesses.invitations.destroy');

        Route::get('settings', [PlatformSettingsController::class, 'show'])->name('settings.show');
        Route::put('settings', [PlatformSettingsController::class, 'update'])->name('settings.update');
        Route::get('auth/sessions', [AdminSessionController::class, 'index'])->name('sessions.index');
        Route::delete('auth/sessions/{session}', [AdminSessionController::class, 'destroy'])->name('sessions.destroy');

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
