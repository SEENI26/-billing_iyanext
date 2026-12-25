<?php

use App\Modules\Access\Http\RequirePermission;
use App\Modules\Catalog\Console\RebuildSearchCommand;
use App\Modules\Identity\Http\EnsurePasswordChanged;
use App\Modules\IndustryConfig\Http\RequireCapability;
use App\Modules\Platform\Console\BackupDatabaseCommand;
use App\Modules\Platform\Console\PlatformAdminCommand;
use App\Modules\Platform\Http\EnsureAdminReady;
use App\Modules\Platform\Http\SelectSession;
use App\Modules\Stock\Console\StockCheckCommand;
use App\Modules\Tenancy\Http\EnsureTenantActive;
use App\Modules\Tenancy\Http\ResolveTenant;
use App\Support\ApiExceptionRenderer;
use App\Support\GuestLanguage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([PlatformAdminCommand::class, BackupDatabaseCommand::class, RebuildSearchCommand::class, StockCheckCommand::class])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([SelectSession::class, GuestLanguage::class]);
        $middleware->statefulApi();
        $middleware->redirectGuestsTo(fn () => null);

        // Every business route: signed in, business known, business allowed in.
        $middleware->group('tenant', ['auth:web', ResolveTenant::class, EnsureTenantActive::class, EnsurePasswordChanged::class]);

        $middleware->alias(['permission' => RequirePermission::class, 'capability' => RequireCapability::class]);

        // The business must be known before records in the URL are looked up.
        foreach ([EnsureAdminReady::class, ResolveTenant::class, EnsureTenantActive::class, EnsurePasswordChanged::class] as $step) {
            $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: $step);
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->render(fn (Throwable $e, Request $request) => $request->is('api/*') ? ApiExceptionRenderer::render($e) : null);
    })->create();
