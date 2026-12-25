<?php

namespace App\Modules\Platform\Http;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Symfony\Component\HttpFoundation\Cookie;

/** The usual CSRF check, with a separate token cookie for the console so the two apps do not overwrite each other's. */
class ValidateCsrf extends ValidateCsrfToken
{
    protected function newCookie($request, $config)
    {
        $cookie = parent::newCookie($request, $config);

        return SelectSession::isPlatform($request)
            ? new Cookie('XSRF-PLATFORM', $cookie->getValue(), $cookie->getExpiresTime(), $cookie->getPath(), $cookie->getDomain(), $cookie->isSecure(), false, false, $cookie->getSameSite(), $cookie->isPartitioned())
            : $cookie;
    }
}
