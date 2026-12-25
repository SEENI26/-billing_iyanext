<?php

namespace App\Modules\Platform\Http;

use App\Modules\Identity\InvitationService;
use App\Modules\Platform\PlatformAudit;
use App\Modules\Provisioning\Lifecycle;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusinessStatusController
{
    public function __construct(private Lifecycle $lifecycle, private PlatformAudit $audit) {}

    public function submit(Tenant $business): JsonResponse
    {
        $this->audit->onBusiness($business, 'business.submitted', ['status' => 'pending'], fn () => $this->lifecycle->submit($business));

        return new JsonResponse(null, 204);
    }

    /** email_sent is null when nobody had to be invited, and false when the email could not be handed over. */
    public function activate(Tenant $business, InvitationService $invitations, TenantContext $context): JsonResponse
    {
        $invitation = $this->audit->onBusiness($business, 'business.activated', ['status' => 'active'], fn () => $this->lifecycle->activate($business));

        // After it is saved: a mail problem must not undo the activation, and no link may go out for one that failed.
        return new JsonResponse(['data' => ['email_sent' => $invitation ? $context->run($business, fn () => $invitations->send($invitation)) : null]]);
    }

    public function suspend(Request $request, Tenant $business): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
        $this->audit->onBusiness($business, 'business.suspended', ['status' => 'suspended', 'suspension_reason' => $reason], fn () => $this->lifecycle->suspend($business, $reason));

        return new JsonResponse(null, 204);
    }

    public function archive(Tenant $business): JsonResponse
    {
        $this->audit->onBusiness($business, 'business.archived', ['status' => 'archived'], fn () => $this->lifecycle->archive($business));

        return new JsonResponse(null, 204);
    }

    public function restore(Tenant $business): JsonResponse
    {
        $this->audit->onBusiness($business, 'business.restored', ['status' => $business->activated_at ? 'suspended' : 'draft'], fn () => $this->lifecycle->restore($business));

        return new JsonResponse(null, 204);
    }
}
