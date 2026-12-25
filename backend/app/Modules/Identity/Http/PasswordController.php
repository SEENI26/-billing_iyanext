<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\IdentityLookup;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\SessionManager;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class PasswordController
{
    public function __construct(private SessionManager $sessions, private IdentityLookup $identity) {}

    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        Password::sendResetLink(['email' => mb_strtolower($data['email'])]);

        // Same answer whether or not the address is known.
        return new JsonResponse(['message' => __('If that email is registered, a reset link is on its way.')]);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string'], 'email' => ['required', 'email'], 'password' => ['required', 'confirmed', PasswordRule::defaults()]]);
        $data['email'] = mb_strtolower($data['email']);

        $status = Password::reset($data + ['password_confirmation' => $request->input('password_confirmation')], function (User $user, string $password) {
            $this->identity->asMember($user, fn () => $this->store($user, $password));
            $this->sessions->endAll($user);
        });

        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['email' => __('This reset link is not valid any more. Please ask for a new one.')]);
        }

        return new JsonResponse(['message' => __('Your password has been changed. Please sign in.')]);
    }

    public function change(Request $request, TenantContext $context): JsonResponse
    {
        $data = $request->validate(['current_password' => ['required', 'current_password:web'], 'password' => ['required', 'confirmed', 'different:current_password', PasswordRule::defaults()]]);
        $this->store($request->user(), $data['password']);
        $this->sessions->endAll($request->user(), exceptId: $request->session()->getId());

        return new JsonResponse(['data' => UserPayload::for($request->user(), $this->identity->businessesOf($request->user()), $context->get())]);
    }

    private function store(User $user, string $password): void
    {
        $user->forceFill(['password' => $password, 'must_change_password' => false, 'remember_token' => Str::random(60)])->save();
    }
}
