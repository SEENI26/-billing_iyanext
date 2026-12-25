<?php

namespace App\Modules\Platform\Http;

use App\Modules\Access\Http\RoleController;
use App\Modules\Access\Http\StaffController;
use App\Modules\Audit\Http\ActivityController;
use App\Modules\IndustryConfig\Http\FieldSettingsController;
use App\Modules\IndustryConfig\Http\InvoiceSettingsController;
use App\Modules\IndustryConfig\Http\ModuleSettingsController;
use App\Modules\Platform\Models\SupportSession;
use App\Modules\Platform\PlatformAudit;
use App\Modules\Tenancy\Http\BusinessSettingsController;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Support\ApiProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Looking into one business, with its owner's permission. There is no way to change anything. */
class SupportSessionController
{
    private const MINUTES = 60;

    /** Only actions that read. */
    public const VIEWS = [
        'business' => [BusinessSettingsController::class, 'show'],
        'modules' => [ModuleSettingsController::class, 'index'],
        'fields' => [FieldSettingsController::class, 'index'],
        'invoice' => [InvoiceSettingsController::class, 'show'],
        'staff' => [StaffController::class, 'index'],
        'roles' => [RoleController::class, 'index'],
        'activity' => [ActivityController::class, 'index'],
    ];

    public function __construct(private PlatformAudit $audit, private TenantContext $context) {}

    public function index(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => SupportSession::with('business')->where('platform_admin_id', $request->user()->id)->latest('id')->limit(50)->get()->map($this->payload(...))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['business_id' => ['required', 'integer', 'exists:tenants,id'], 'reason' => ['required', 'string', 'min:10', 'max:500']]);
        $tenant = Tenant::findOrFail($data['business_id']);
        $this->mustBeAllowed($tenant);

        $this->audit->onBusiness($tenant, 'support.started', ['reason' => $data['reason']], function () use ($data, $request, &$session) {
            $session = SupportSession::create($data + ['platform_admin_id' => $request->user()->id, 'expires_at' => now()->addMinutes(self::MINUTES)]);
        });

        return new JsonResponse(['data' => $this->payload($session)], 201);
    }

    public function view(Request $request, SupportSession $session, string $view): JsonResponse
    {
        abort_unless($session->platform_admin_id === $request->user()->id, 404);
        if (! $session->isOpen()) {
            throw new ApiProblem('support_session_ended', __('This support session has ended.'), 403);
        }
        // The owner can switch access off at any moment.
        $this->mustBeAllowed($session->business);

        return $this->context->run($session->business, fn () => app()->call([app(self::VIEWS[$view][0]), self::VIEWS[$view][1]]));
    }

    public function destroy(Request $request, SupportSession $session): JsonResponse
    {
        abort_unless($session->platform_admin_id === $request->user()->id, 404);
        if ($session->ended_at === null) {
            $this->audit->onBusiness($session->business, 'support.ended', [], fn () => $session->update(['ended_at' => now()]));
        }

        return new JsonResponse(null, 204);
    }

    private function mustBeAllowed(Tenant $tenant): void
    {
        if (! $tenant->support_access_enabled) {
            throw new ApiProblem('support_access_off', __('The owner of this business has not allowed support access.'), 403);
        }
    }

    private function payload(SupportSession $session): array
    {
        return $session->only(['id', 'reason', 'expires_at', 'ended_at', 'created_at']) + ['is_open' => $session->isOpen(), 'business' => $session->business->only(['id', 'business_name']), 'views' => array_keys(self::VIEWS)];
    }
}
