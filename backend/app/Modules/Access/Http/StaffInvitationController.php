<?php

namespace App\Modules\Access\Http;

use App\Modules\Access\Models\Role;
use App\Modules\Access\StaffService;
use App\Modules\Identity\InvitationService;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\PersonDetails;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StaffInvitationController
{
    public function __construct(private InvitationService $invitations, private StaffService $staff) {}

    public function index(): JsonResponse
    {
        return new JsonResponse(['data' => Invitation::waiting()->orderByDesc('id')->get()->map->payload()]);
    }

    public function store(Request $request, TenantContext $context): JsonResponse
    {
        $data = PersonDetails::validateInvited($request->all(), ['role_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('tenant_id', $context->id())]]);
        $role = Role::findOrFail($data['role_id']);
        $this->staff->mustBeAbleToGive($request->user(), $role);

        return $this->sent($this->invitations->invite($role, $data), 201);
    }

    public function resend(Request $request, Invitation $invitation): JsonResponse
    {
        $this->mustBeAbleToManage($request, $invitation);

        return $this->sent($invitation);
    }

    public function revoke(Request $request, Invitation $invitation): JsonResponse
    {
        $this->mustBeAbleToManage($request, $invitation);
        $this->invitations->revoke($invitation);

        return new JsonResponse(null, 204);
    }

    private function sent(Invitation $invitation, int $status = 200): JsonResponse
    {
        $sent = $this->invitations->send($invitation);

        return new JsonResponse(['data' => $invitation->payload(), 'email_sent' => $sent], $status);
    }

    private function mustBeAbleToManage(Request $request, Invitation $invitation): void
    {
        if ($role = $invitation->role()) {
            $this->staff->mustBeAbleToGive($request->user(), $role);
        }
    }
}
