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
        $businesses = $identity->businessesOf($owner);
        $logins->record($owner, $businesses->first(), 'success', $request);

        return new JsonResponse(['data' => UserPayload::for($owner, $businesses, $businesses->first())], 201);
    }
}
