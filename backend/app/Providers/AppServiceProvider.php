<?php

namespace App\Providers;

use App\Modules\Identity\UnscopedUserProvider;
use App\Modules\Tenancy\QueueContext;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        QueueContext::register();

        Auth::provider('tenant-users', fn ($app, array $config) => new UnscopedUserProvider($app['hash'], $config['model']));

        Password::defaults(fn () => app()->isProduction() ? Password::min(8)->letters()->numbers()->uncompromised() : Password::min(8)->letters()->numbers());

        ResetPassword::createUrlUsing(fn ($user, string $token) => config('app.tenant_app_url').'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->email]));
    }
}
