<?php

namespace App\Modules\Platform\Http;

use Closure;
use Illuminate\Http\Request;

/** Gives the platform console its own session cookie and table. Runs before any session starts. */
class SelectSession
{
    private static ?array $business = null;

    public function handle(Request $request, Closure $next): mixed
    {
        self::$business ??= config()->array('session');
        $wanted = self::isPlatform($request)
            ? ['cookie' => self::$business['cookie'].'-platform', 'table' => 'platform_sessions', 'lifetime' => 60, 'same_site' => 'strict'] + self::$business
            : self::$business;

        if (config('session.cookie') !== $wanted['cookie']) {
            config(['session' => $wanted]);
            app('session')->forgetDrivers();
        }

        return $next($request);
    }

    public static function isPlatform(Request $request): bool
    {
        return $request->is('api/v1/platform', 'api/v1/platform/*');
    }
}
