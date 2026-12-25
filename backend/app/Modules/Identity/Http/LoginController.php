<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\BusinessChoice;
use App\Modules\Identity\IdentityLookup;
use App\Modules\Identity\LoginRecorder;
use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class LoginController
{
    private const MAX_ATTEMPTS = 5;

    public function __construct(private IdentityLookup $identity, private LoginRecorder $logins, private BusinessChoice $choice, private TenantContext $context) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['login' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'max:255'], 'remember' => ['boolean']]);

        $user = $this->identity->byLogin($data['login']);
        // The account is limited whichever way its login was typed; an unknown
        // login is limited by what was typed.
        $key = 'login:'.($user ? "user:{$user->id}" : 'unknown:'.sha1(mb_strtolower(trim($data['login'])))).':'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            if ($user) {
                $this->recordEverywhere($user, 'locked', $request);
            }
            throw new TooManyRequestsHttpException(RateLimiter::availableIn($key));
        }

        // Hash even when there is no such person, so timing does not reveal it.
        $valid = Hash::check($data['password'], $user?->password ?? '$2y$12$abcdefghijklmnopqrstuuW2kq0jHq6r5yXkS0sJ0eQXcQ1m1m1m2');

        $businesses = $user && $valid ? $this->identity->businessesOf($user) : collect();
        if ($businesses->isEmpty()) {
            RateLimiter::hit($key);
            if ($user) {
                $this->recordEverywhere($user, 'failed', $request);
            }
            throw ValidationException::withMessages(['login' => __('The sign-in details are not correct.')]);
        }

        RateLimiter::clear($key);
        app()->setLocale($user->language);
        $this->choice->mustHaveOneOpen($businesses);
        Auth::guard('web')->login($user, $data['remember'] ?? false);
        $request->session()->regenerate();
        // A choice made by whoever used this browser before does not count.
        $this->choice->forget($request->session());
        $business = $this->choice->among($businesses, $request->session());
        if ($business) {
            $this->logins->record($user, $business, 'success', $request);
        }

        return new JsonResponse(['data' => UserPayload::for($user, $businesses, $business)]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return new JsonResponse(null, 204);
    }

    public function me(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => UserPayload::for($request->user(), $this->identity->businessesOf($request->user()), $this->context->get())]);
    }

    /** An attempt on the person's account concerns every business they work in. */
    private function recordEverywhere(User $user, string $outcome, Request $request): void
    {
        foreach ($this->identity->businessesOf($user) as $business) {
            $this->logins->record($user, $business, $outcome, $request);
        }
    }

    /** A person's own language, which is not a staff-management change. */
    public function updateMe(Request $request): JsonResponse
    {
        $request->user()->update($request->validate(['language' => ['required', Rule::in(['en', 'ta'])]]));

        return $this->me($request);
    }
}
