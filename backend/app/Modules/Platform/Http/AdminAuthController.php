<?php

namespace App\Modules\Platform\Http;

use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Platform\PlatformAudit;
use App\Modules\Platform\Totp;
use App\Support\ApiProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class AdminAuthController
{
    public function __construct(private PlatformAudit $audit, private Totp $totp) {}

    /** Hands the console its CSRF cookie. */
    public function csrf(): JsonResponse
    {
        return new JsonResponse(null, 204);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'max:255'], 'code' => ['nullable', 'string', 'max:10']]);
        $email = mb_strtolower(trim($data['email']));
        $key = 'platform-login:'.sha1($email).':'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw new TooManyRequestsHttpException(RateLimiter::availableIn($key));
        }

        $admin = PlatformAdmin::where('email', $email)->first();
        $valid = Hash::check($data['password'], $admin?->password ?? '$2y$12$abcdefghijklmnopqrstuuW2kq0jHq6r5yXkS0sJ0eQXcQ1m1m1m2');
        if (! $admin || ! $valid || ! $admin->is_active) {
            RateLimiter::hit($key);
            if ($admin) {
                $this->audit->record('admin.sign_in_failed', $admin, actor: $admin);
            }
            throw ValidationException::withMessages(['email' => __('The sign-in details are not correct.')]);
        }

        if ($admin->totp_confirmed_at) {
            if (empty($data['code'])) {
                throw new ApiProblem('totp_required', __('Enter the 6-digit code from your authenticator app.'));
            }
            if (! $this->totp->accept($admin, $data['code'])) {
                RateLimiter::hit($key);
                $this->audit->record('admin.sign_in_failed', $admin, actor: $admin);
                throw ValidationException::withMessages(['code' => __('This code is not correct, or has already been used.')]);
            }
        }

        RateLimiter::clear($key);
        Auth::guard('platform')->login($admin);
        $request->session()->regenerate();
        $admin->forceFill(['last_login_at' => now()])->save();
        $this->audit->record('admin.signed_in', $admin);

        return $this->payload($admin);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('platform')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return new JsonResponse(null, 204);
    }

    public function me(Request $request): JsonResponse
    {
        return $this->payload($request->user());
    }

    public function beginTotp(Request $request): JsonResponse
    {
        // Replacing a working authenticator is done on the server, not from a borrowed session.
        if ($request->user()->totp_confirmed_at) {
            throw new ApiProblem('totp_already_set', __('An authenticator app is already set up.'));
        }

        return new JsonResponse(['data' => $this->totp->begin($request->user())]);
    }

    public function confirmTotp(Request $request): JsonResponse
    {
        $admin = $request->user();
        $code = $request->validate(['code' => ['required', 'string', 'max:10']])['code'];
        if (! $this->totp->accept($admin, $code)) {
            throw ValidationException::withMessages(['code' => __('This code is not correct, or has already been used.')]);
        }
        $admin->forceFill(['totp_confirmed_at' => now()])->save();
        $this->audit->record('admin.authenticator_set', $admin);

        return $this->payload($admin);
    }

    /** A new password, from inside the console. Every other place this administrator is signed in is signed out. */
    public function changePassword(Request $request): JsonResponse
    {
        $admin = $request->user();
        $data = $request->validate([
            'current_password' => ['required', 'current_password:platform'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(12)->letters()->numbers()],
        ]);
        $admin->forceFill(['password' => $data['password'], 'remember_token' => null])->save();
        DB::table('platform_sessions')->where('user_id', $admin->id)->where('id', '!=', $request->session()->getId())->delete();
        $this->audit->record('admin.password_changed', $admin);

        return $this->payload($admin);
    }

    private function payload(PlatformAdmin $admin): JsonResponse
    {
        return new JsonResponse(['data' => $admin->only(['id', 'name', 'email']) + [
            'totp_enabled' => $admin->totp_confirmed_at !== null,
            'must_set_totp' => app()->isProduction() && $admin->totp_confirmed_at === null,
        ]]);
    }
}
