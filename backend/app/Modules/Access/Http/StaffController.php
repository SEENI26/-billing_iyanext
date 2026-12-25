<?php

namespace App\Modules\Access\Http;

use App\Modules\Access\StaffService;
use App\Modules\Identity\IdentityLookup;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\IndianMobile;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class StaffController
{
    public function __construct(private StaffService $staff, private TenantContext $context, private IdentityLookup $identity) {}

    public function index(): JsonResponse
    {
        return new JsonResponse(['data' => User::with('roles')->orderByDesc('is_active')->orderBy('name')->get()->map($this->payload(...))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'required_without:mobile', 'email', 'max:255'],
            'mobile' => ['nullable', 'required_without:email', 'regex:/^[6-9]\d{9}$/'],
            'password' => ['required', Password::defaults()],
            'role_id' => ['required', 'integer', $this->ownRole()],
            'language' => ['sometimes', Rule::in(['en', 'ta'])],
        ]);

        return new JsonResponse(['data' => $this->payload($this->staff->add($request->user(), $data))], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $this->validated($request, $user, [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'mobile' => ['sometimes', 'nullable', 'regex:/^[6-9]\d{9}$/'],
            'role_id' => ['sometimes', 'integer', $this->ownRole()],
            'language' => ['sometimes', Rule::in(['en', 'ta'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $signIn = $data + $user->only(['email', 'mobile']);
        if (! $signIn['email'] && ! $signIn['mobile']) {
            throw ValidationException::withMessages(['email' => __('Keep an email or a mobile number to sign in with.')]);
        }

        return new JsonResponse(['data' => $this->payload($this->staff->update($request->user(), $user, $data))]);
    }

    public function resetPassword(Request $request, User $user): JsonResponse
    {
        $this->staff->resetPassword($request->user(), $user, $request->validate(['password' => ['required', Password::defaults()]])['password']);

        return new JsonResponse(null, 204);
    }

    public function endSessions(Request $request, User $user): JsonResponse
    {
        $this->staff->endSessions($request->user(), $user);

        return new JsonResponse(null, 204);
    }

    private function validated(Request $request, ?User $user, array $rules): array
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email'))) ?: null]);
        }
        if (is_string($request->input('mobile'))) {
            $request->merge(['mobile' => IndianMobile::normalise($request->input('mobile')) ?? $request->input('mobile') ?: null]);
        }
        $data = $request->validate($rules, ['mobile.regex' => __('Enter a 10-digit Indian mobile number.')]);

        $taken = array_filter([
            'email' => isset($data['email']) && $data['email'] !== $user?->email && $this->identity->emailTaken($data['email']),
            'mobile' => isset($data['mobile']) && $data['mobile'] !== $user?->mobile && $this->identity->mobileTaken($data['mobile']),
        ]);
        if ($taken) {
            throw ValidationException::withMessages(array_map(fn () => __('Someone already signs in with this.'), $taken));
        }

        return $data;
    }

    private function ownRole(): object
    {
        return Rule::exists('roles', 'id')->where('tenant_id', $this->context->id());
    }

    private function payload(User $user): array
    {
        return $user->only(['id', 'name', 'email', 'mobile', 'language', 'is_active', 'last_login_at']) + [
            'role' => $user->roles->first()?->only(['id', 'name', 'name_ta', 'is_owner']),
        ];
    }
}
