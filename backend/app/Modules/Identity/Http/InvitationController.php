<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\BusinessChoice;
use App\Modules\Identity\IdentityLookup;
use App\Modules\Identity\InvitationService;
use App\Modules\Identity\LoginRecorder;
use App\Modules\Tenancy\BusinessAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

/** For whoever holds the link. The link's secret is in the body, never in an address that a server would log. */
class InvitationController
{
    public function __construct(private InvitationService $invitations) {}

    public function check(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->invitations->preview($this->token($request))]);
    }

    public function accept(Request $request, BusinessAccess $access, BusinessChoice $choice, LoginRecorder $logins, IdentityLookup $identity): JsonResponse
    {
        $token = $this->token($request);
        $new = ! $this->invitations->preview($token)['has_account'];
        $password = $request->validate(['password' => $new ? ['required', 'confirmed', Password::defaults()] : ['required', 'string', 'max:255']])['password'];
        [$user, $business] = $this->invitations->accept($token, $password);

        // They have joined, but the subscription may start later.
        if ($access->problem($business)) {
            return new JsonResponse(['data' => null, 'signed_in' => false]);
        }
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $choice->choose($business, $request->session());
        $logins->record($user, $business, 'success', $request);

        return new JsonResponse(['data' => UserPayload::for($user, $identity->businessesOf($user), $business), 'signed_in' => true]);
    }

    private function token(Request $request): string
    {
        return $request->validate(['token' => ['required', 'string', 'max:100']])['token'];
    }
}
