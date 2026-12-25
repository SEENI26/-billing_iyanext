<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\RegistrationService;
use Illuminate\Http\JsonResponse;

class RegisterController
{
    public function __invoke(RegisterRequest $request, RegistrationService $service): JsonResponse
    {
        $service->request($request->validated());

        return new JsonResponse(['message' => __('We have your request. We will email you when your business is ready.')], 202);
    }
}
