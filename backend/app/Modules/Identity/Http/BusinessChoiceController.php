<?php

namespace App\Modules\Identity\Http;

use App\Modules\Identity\BusinessChoice;
use App\Modules\Identity\IdentityLookup;
use App\Modules\Identity\LoginRecorder;
use App\Modules\Tenancy\BusinessAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** For people who work in more than one business. */
class BusinessChoiceController
{
    public function __construct(private BusinessChoice $choice) {}

    public function index(Request $request): JsonResponse
    {
        app()->setLocale($request->user()->language);

        return new JsonResponse(['data' => $this->choice->listFor($request->user())]);
    }

    public function select(Request $request, IdentityLookup $identity, BusinessAccess $access, LoginRecorder $logins): JsonResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:20']])['code'];
        $user = $request->user();
        app()->setLocale($user->language);
        // Only among their own, so a guessed code tells them nothing.
        $business = $identity->businessesOf($user)->firstWhere('public_code', $code);
        abort_unless($business !== null, 404);
        if ($problem = $access->problem($business)) {
            throw $problem;
        }

        // The same session goes on. A new one would leave the old one signed in, and a late answer to
        // an earlier request could bring it back, with the choice before.
        $this->choice->choose($business, $request->session());
        $logins->record($user, $business, 'success', $request);

        return new JsonResponse(['data' => UserPayload::for($user, $identity->businessesOf($user), $business)]);
    }
}
