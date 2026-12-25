<?php

namespace App\Modules\Access\Http;

use App\Modules\Access\StaffService;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\PersonDetails;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class StaffController
{
    public function __construct(private StaffService $staff, private TenantContext $context) {}

    public function index(): JsonResponse
    {
        return new JsonResponse(['data' => User::with(['roles', 'membership'])->orderBy('name')->get()->sortByDesc('is_active')->values()->map($this->payload(...))]);
    }

    public function store(Request $request): JsonResponse
    {
        $rules = PersonDetails::rules();
        $data = PersonDetails::validate($request->all(), [
            'email' => ['required_without_all:mobile,login_id', ...$rules['email']],
            'password' => ['required', Password::defaults()],
            'role_id' => ['required', 'integer', $this->ownRole()],
        ] + $rules);

        return new JsonResponse(['data' => $this->payload($this->staff->add($request->user(), $data))], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = PersonDetails::validate($request->all(), [
            'role_id' => ['sometimes', 'integer', $this->ownRole()],
            'is_active' => ['sometimes', 'boolean'],
        ] + array_map(fn ($rules) => ['sometimes', ...$rules], PersonDetails::rules()), $user->id);
        if (! array_filter(array_intersect_key($data, array_flip(PersonDetails::UNIQUE)) + $user->only(PersonDetails::UNIQUE))) {
            throw ValidationException::withMessages(['email' => __('Keep an email, a mobile number or a login ID to sign in with.')]);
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

    private function ownRole(): object
    {
        return Rule::exists('roles', 'id')->where('tenant_id', $this->context->id());
    }

    private function payload(User $user): array
    {
        return $user->only(['id', ...PersonDetails::FIELDS, 'is_active']) + [
            'last_login_at' => $user->membership?->last_login_at,
            'role' => $user->roles->first()?->only(['id', 'name', 'name_ta', 'is_owner']),
        ];
    }
}
