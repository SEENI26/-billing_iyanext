<?php

namespace App\Modules\Platform\Http;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\IndustryConfig\Catalogue;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\IndustryConfig\Models\State;
use App\Modules\IndustryConfig\Models\TenantModule;
use App\Modules\IndustryConfig\TenantConfigurator;
use App\Modules\Platform\PlatformAudit;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantScope;
use App\Modules\Tenancy\TenantStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class BusinessController
{
    private const LISTED = ['id', 'public_code', 'business_name', 'owner_name', 'mobile', 'email', 'district', 'status', 'trial_ends_at', 'created_at'];

    public function __construct(private PlatformAudit $audit, private TenantConfigurator $configurator, private TenantContext $context) {}

    public function overview(): JsonResponse
    {
        $since = now()->subDays(29)->startOfDay();
        $byDay = Tenant::where('created_at', '>=', $since)->selectRaw('date(created_at) as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $byIndustry = Tenant::selectRaw('industry_id, count(*) as total')->groupBy('industry_id')->pluck('total', 'industry_id');
        $statuses = Tenant::toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return new JsonResponse(['data' => [
            'statuses' => array_map(fn (TenantStatus $s) => ['status' => $s->value, 'total' => $statuses[$s->value] ?? 0], TenantStatus::cases()),
            'total' => $statuses->sum(),
            'trials_ending_soon' => Tenant::where('status', TenantStatus::Trial)->whereBetween('trial_ends_at', [now(), now()->addDays(7)])->count(),
            'sign_ups' => array_map(fn ($i) => ['date' => $d = $since->copy()->addDays($i)->toDateString(), 'total' => $byDay[$d] ?? 0], range(0, 29)),
            'industries' => Industry::whereIn('id', $byIndustry->keys())->get()->map(fn ($i) => $i->only(['key', 'name']) + ['total' => $byIndustry[$i->id]])->sortByDesc('total')->values(),
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:100'], 'status' => ['sometimes', Rule::enum(TenantStatus::class)], 'industry_id' => ['sometimes', 'integer'], 'plan_id' => ['sometimes', 'integer']]);
        $like = '%'.addcslashes($f['q'] ?? '', '%_\\').'%';
        $page = Tenant::query()
            ->when($f['q'] ?? null, fn ($q) => $q->where(fn ($q) => $q->whereLike('business_name', $like)->orWhereLike('owner_name', $like)->orWhereLike('mobile', $like)->orWhereLike('email', $like)->orWhereLike('public_code', $like)))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['industry_id'] ?? null, fn ($q, $v) => $q->where('industry_id', $v))
            ->when($f['plan_id'] ?? null, fn ($q, $v) => $q->where('plan_id', $v))
            ->latest('id')->paginate(25);

        $users = Membership::withoutGlobalScope(TenantScope::class)->whereIn('tenant_id', $page->pluck('id'))->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id');
        $industries = Industry::pluck('name', 'id');
        $plans = Plan::pluck('name', 'id');

        return new JsonResponse([
            'data' => $page->getCollection()->map(fn (Tenant $t) => $t->only(self::LISTED) + ['industry' => $industries[$t->industry_id], 'plan' => $plans[$t->plan_id], 'users_count' => $users[$t->id] ?? 0]),
            'meta' => ['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Tenant $business, Catalogue $catalogue, ConfigResolver $resolver): JsonResponse
    {
        $offered = $this->context->run($business, fn () => TenantModule::all()->keyBy('module_id'));
        $on = $resolver->for($business)->modules;

        return new JsonResponse(['data' => $business->only([...self::LISTED, 'address', 'pin_code', 'gst_status', 'gstin', 'plan_id', 'suspended_at', 'suspension_reason', 'support_access_enabled']) + [
            'state' => State::find($business->state_id)->name,
            'industry' => Industry::find($business->industry_id)->only(['id', 'name']),
            'plan' => Plan::find($business->plan_id)->only(['id', 'name', 'user_limit']),
            'users_count' => $this->context->run($business, fn () => User::count()),
            'modules' => array_values(array_map(fn ($m) => array_intersect_key($m, array_flip(['key', 'name', 'group', 'is_core', 'is_active'])) + [
                'chosen' => $m['is_core'] || (bool) $offered->get($m['id'])?->enabled, 'offered' => $m['is_core'] || $offered->has($m['id']), 'working' => in_array($m['key'], $on, true),
            ], $catalogue->modules())),
        ]]);
    }

    public function activate(Tenant $business): JsonResponse
    {
        return $this->change($business, 'business.activated', ['status' => TenantStatus::Active->value, 'suspended_at' => null, 'suspension_reason' => null]);
    }

    public function suspend(Request $request, Tenant $business): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];

        return $this->change($business, 'business.suspended', ['status' => TenantStatus::Suspended->value, 'suspended_at' => now()->toDateTimeString(), 'suspension_reason' => $reason]);
    }

    public function extendTrial(Request $request, Tenant $business): JsonResponse
    {
        $until = $request->validate(['until' => ['required', 'date_format:Y-m-d', 'after:today', 'before:+1 year']])['until'];

        return $this->change($business, 'business.trial_extended', ['status' => TenantStatus::Trial->value, 'trial_ends_at' => Carbon::parse($until)->endOfDay()->toDateTimeString(), 'suspended_at' => null, 'suspension_reason' => null]);
    }

    public function plan(Request $request, Tenant $business): JsonResponse
    {
        $id = $request->validate(['plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)]])['plan_id'];

        return $this->change($business, 'business.plan_changed', ['plan_id' => $id]);
    }

    public function module(Request $request, Tenant $business, string $module): JsonResponse
    {
        $on = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        // The configurator writes the business's own log.
        $this->context->run($business, fn () => $this->configurator->setModule($module, $on, 'platform'));
        $this->audit->record($on ? 'module.enabled' : 'module.disabled', $business, [], ['module' => $module], $business);

        return new JsonResponse(null, 204);
    }

    private function change(Tenant $business, string $action, array $values): JsonResponse
    {
        $this->audit->onBusiness($business, $action, $values, function () use ($business, $values) {
            $business->update($values);
            $this->configurator->changed();
        });

        return new JsonResponse(null, 204);
    }
}
