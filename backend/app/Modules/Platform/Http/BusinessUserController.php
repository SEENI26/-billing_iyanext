<?php

namespace App\Modules\Platform\Http;

use App\Modules\Access\Models\Role;
use App\Modules\Access\StaffService;
use App\Modules\Identity\InvitationService;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\PersonDetails;
use App\Modules\Platform\PlatformAudit;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Support\ApiProblem;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;

/** The people of one business, for the platform's staff. They never see or choose a password, nor a link. */
class BusinessUserController
{
    public function __construct(private TenantContext $context, private StaffService $staff, private InvitationService $invitations, private PlatformAudit $audit) {}

    public function index(Tenant $business): JsonResponse
    {
        return $this->context->run($business, fn () => new JsonResponse(['data' => [
            'users' => User::with(['roles', 'membership'])->orderBy('name')->get()->sortByDesc('is_active')->values()->map($this->payload(...)),
            'invitations' => Invitation::waiting()->orderByDesc('id')->get()->map->payload(),
            'roles' => Role::orderBy('id')->get(['id', 'name', 'is_owner']),
        ]]));
    }

    public function invite(Request $request, Tenant $business): JsonResponse
    {
        $data = PersonDetails::validateInvited($request->all(), ['role_id' => ['required', 'integer', $this->ownRole($business)]]);

        return $this->context->run($business, function () use ($business, $data) {
            // Before it is activated, only its owner is prepared.
            if (! $business->activated_at) {
                throw new ApiProblem('business_not_active', __('People can be invited once the business has been activated.'));
            }
            $role = Role::findOrFail($data['role_id']);
            $invitation = $this->logged($business, 'staff.invited', ['name' => $data['name'], 'role' => $role->name], fn () => $this->invitations->invite($role, $data));

            return new JsonResponse(['data' => $invitation->payload(), 'email_sent' => $this->invitations->send($invitation)], 201);
        });
    }

    public function resend(Tenant $business, int $invitation): JsonResponse
    {
        return $this->context->run($business, function () use ($business, $invitation) {
            $invitation = Invitation::findOrFail($invitation);
            if (! $business->activated_at) {
                throw new ApiProblem('business_not_active', __('People can be invited once the business has been activated.'));
            }
            $sent = $this->logged($business, 'staff.invitation_resent', ['name' => $invitation->name], fn () => $this->invitations->send($invitation));

            return new JsonResponse(['data' => $invitation->payload(), 'email_sent' => $sent]);
        });
    }

    public function revoke(Tenant $business, int $invitation): JsonResponse
    {
        $this->context->run($business, function () use ($business, $invitation) {
            $invitation = Invitation::findOrFail($invitation);
            $this->logged($business, 'staff.invitation_revoked', ['name' => $invitation->name], fn () => $this->invitations->revoke($invitation));
        });

        return new JsonResponse(null, 204);
    }

    public function update(Request $request, Tenant $business, int $user): JsonResponse
    {
        $data = $request->validate(['role_id' => ['sometimes', 'integer', $this->ownRole($business)], 'is_active' => ['sometimes', 'boolean']]);

        return $this->context->run($business, function () use ($business, $data, $user) {
            $user = User::with(['roles', 'membership'])->findOrFail($user);
            $after = ['name' => $user->name] + (isset($data['role_id']) ? ['role' => Role::find($data['role_id'])->name] : []) + array_intersect_key($data, ['is_active' => 1]);
            $user = $this->logged($business, 'staff.updated', $after, fn () => $this->staff->update(null, $user, $data));

            return new JsonResponse(['data' => $this->payload($user->load(['roles', 'membership']))]);
        });
    }

    public function endSessions(Tenant $business, int $user): JsonResponse
    {
        $this->context->run($business, function () use ($business, $user) {
            $user = User::findOrFail($user);
            $this->logged($business, 'staff.sessions_ended', ['name' => $user->name], fn () => $this->staff->endSessions(null, $user));
        });

        return new JsonResponse(null, 204);
    }

    /** Sends the person a link with which they choose a new password themselves. */
    public function passwordLink(Tenant $business, int $user): JsonResponse
    {
        $this->context->run($business, function () use ($business, $user) {
            $user = User::findOrFail($user);
            if (! $user->email) {
                throw new ApiProblem('no_email', __('This person has no email. Their manager can give them a temporary password.'));
            }
            if (Password::sendResetLink(['email' => $user->email]) === Password::RESET_THROTTLED) {
                throw new ApiProblem('link_just_sent', __('A link was sent a moment ago. Please wait a minute.'), 429);
            }
            $this->audit->record('staff.password_link_sent', $user, [], ['name' => $user->name], $business);
        });

        return new JsonResponse(null, 204);
    }

    /** The business's own log is written by the service that makes the change. */
    private function logged(Tenant $business, string $action, array $after, Closure $change): mixed
    {
        $result = $change();
        $this->audit->record($action, $business, [], $after, $business);

        return $result;
    }

    private function ownRole(Tenant $business): object
    {
        return Rule::exists('roles', 'id')->where('tenant_id', $business->id);
    }

    private function payload(User $user): array
    {
        return $user->only(['id', ...PersonDetails::FIELDS, 'is_active']) + [
            'last_login_at' => $user->membership?->last_login_at,
            'role' => $user->roles->first()?->only(['id', 'name', 'is_owner']),
        ];
    }
}
