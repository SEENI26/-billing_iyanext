<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Request;

/** Before sign-in the app says which language it is showing. After sign-in the person's own choice wins. */
class GuestLanguage
{
    public function handle(Request $request, Closure $next): mixed
    {
        app()->setLocale($request->getPreferredLanguage(['en', 'ta']) ?? 'en');

        return $next($request);
    }
}
