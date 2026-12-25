<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\IdentityLookup;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VerifyEmailController
{
    /** Opened from the email, where the person may not be signed in. */
    public function verify(int $id, string $hash, IdentityLookup $identity, TenantContext $context): RedirectResponse
    {
        $user = $identity->byId($id);
        abort_unless($user?->email && hash_equals(sha1($user->email), $hash), 404);

        if (! $user->hasVerifiedEmail()) {
            $context->run(Tenant::findOrFail($user->tenant_id), fn () => $user->markEmailAsVerified());
        }

        return redirect()->away(config('app.tenant_app_url').'/?email_verified=1');
    }

    public function resend(Request $request): JsonResponse
    {
        if ($request->user()->email && ! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return new JsonResponse(null, 204);
    }
}
