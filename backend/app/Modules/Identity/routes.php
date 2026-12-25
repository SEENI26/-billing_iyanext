<?php

use App\Modules\Identity\Http\BusinessChoiceController;
use App\Modules\Identity\Http\InvitationController;
use App\Modules\Identity\Http\LoginController;
use App\Modules\Identity\Http\PasswordController;
use App\Modules\Identity\Http\RegisterController;
use App\Modules\Identity\Http\SessionController;
use App\Modules\Identity\Http\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::post('register', RegisterController::class)->middleware('throttle:10,1,register')->name('register');

Route::prefix('auth')->group(function () {
    Route::post('login', [LoginController::class, 'login'])->middleware('throttle:30,1,login')->name('auth.login');
    Route::post('forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:6,1,forgot')->name('auth.forgot-password');
    Route::post('reset-password', [PasswordController::class, 'reset'])->middleware('throttle:6,1,reset')->name('auth.reset-password');
    Route::get('verify-email/{id}/{hash}', [VerifyEmailController::class, 'verify'])->middleware(['signed', 'throttle:6,1,verify'])->name('verification.verify');
    Route::post('invitations/check', [InvitationController::class, 'check'])->middleware('throttle:30,1,invitation-check')->name('auth.invitations.check');
    Route::post('invitations/accept', [InvitationController::class, 'accept'])->middleware('throttle:10,1,invitation-accept')->name('auth.invitations.accept');
    // Works for a suspended business too, so nobody is stuck signed in.
    Route::post('logout', [LoginController::class, 'logout'])->middleware('auth:web')->name('auth.logout');

    // Before a business is chosen, so these know only the person.
    Route::middleware('auth:web')->group(function () {
        Route::get('businesses', [BusinessChoiceController::class, 'index'])->name('auth.businesses.index');
        Route::post('businesses/select', [BusinessChoiceController::class, 'select'])->middleware('throttle:30,1,choose')->name('auth.businesses.select');
    });

    Route::middleware('tenant')->group(function () {
        Route::get('me', [LoginController::class, 'me'])->name('auth.me');
        Route::patch('me', [LoginController::class, 'updateMe'])->name('auth.me.update');
        Route::post('change-password', [PasswordController::class, 'change'])->middleware('throttle:6,1,change')->name('auth.change-password');
        Route::post('resend-verification', [VerifyEmailController::class, 'resend'])->middleware('throttle:3,1,resend')->name('auth.resend-verification');
        Route::get('sessions', [SessionController::class, 'index'])->name('auth.sessions.index');
        Route::delete('sessions/{session}', [SessionController::class, 'destroy'])->name('auth.sessions.destroy');
    });
});
