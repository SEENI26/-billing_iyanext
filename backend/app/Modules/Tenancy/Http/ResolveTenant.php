<?php

namespace App\Modules\Tenancy\Http;

use App\Modules\Identity\BusinessChoice;
use App\Modules\Identity\IdentityLookup;
use App\Modules\Tenancy\TenantContext;
use App\Support\ApiProblem;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Takes the business from the signed-in person's memberships and their choice among them, and from nothing the browser names. */
class ResolveTenant
{
    public function __construct(private TenantContext $context, private IdentityLookup $identity, private BusinessChoice $choice) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();
        $businesses = $this->identity->businessesOf($user);

        if ($businesses->isEmpty()) {
            Auth::guard('web')->logoutCurrentDevice();
            throw new AuthenticationException;
        }

        app()->setLocale($user->language);
        $business = $this->choice->among($businesses, $request->hasSession() ? $request->session() : null) ?? throw BusinessChoice::required();
        // The page says which business it is showing. It decides nothing, but if another tab has
        // changed the business since, stopping here keeps one's records out of the other.
        if ($request->hasHeader('X-Business') && $request->header('X-Business') !== $business->public_code) {
            throw new ApiProblem('business_changed', __('You have changed to another business. Please open this page again.'), 409);
        }
        $this->context->set($business);
        // Roles and membership belong to the business that was just chosen.
        $user->unsetRelations();

        return $next($request);
    }
}
