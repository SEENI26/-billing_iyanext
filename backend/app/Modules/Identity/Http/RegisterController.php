<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\IdentityLookup;
use App\Modules\Identity\LoginRecorder;
use App\Modules\Identity\RegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class RegisterController
{
    public function __invoke(RegisterRequest $request, RegistrationService $service, LoginRecorder $logins, IdentityLookup $identity): JsonResponse
    {
        $owner = $service->register($request->validated());
        // A mail problem must not lose a finished registration.
        rescue(fn () => $owner->sendEmailVerificationNotification());

        Auth::guard('web')->login($owner);
        $request->session()->regenerate();
        $logins->record($owner, $identity->businessesOf($owner)->first(), 'success', $request);

        return new JsonResponse(['data' => UserPayload::for($owner)], 201);
    }
}
