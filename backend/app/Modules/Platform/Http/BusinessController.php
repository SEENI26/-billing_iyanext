<?php

namespace App\Modules\Platform\Http;

use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\IndustryConfig\Catalogue;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Module;
use App\Modules\IndustryConfig\Models\State;
use App\Modules\IndustryConfig\Models\TenantModule;
use App\Modules\IndustryConfig\TenantConfigurator;
use App\Modules\Platform\BusinessQuery;
use App\Modules\Platform\PlatformAudit;
use App\Modules\Platform\PlatformSettings;
use App\Modules\Subscription\SubscriptionService;
use App\Modules\Tenancy\BusinessAccess;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantScope;
use App\Modules\Tenancy\TenantStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BusinessController
{
    private const LISTED = ['id', 'public_code', 'business_code', 'business_name', 'owner_name', 'mobile', 'email', 'district', 'status', 'created_via', 'created_at'];

    public function __construct(private PlatformAudit $audit, private TenantConfigurator $configurator, private TenantContext $context, private SubscriptionService $subscriptions, private BusinessAccess $access) {}

    public function overview(PlatformSettings $settings): JsonResponse
    {
        $since = now()->subDays(29)->startOfDay();
        $byDay = Tenant::where('created_at', '>=', $since)->selectRaw('date(created_at) as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $byIndustry = Tenant::whereNotNull('industry_id')->selectRaw('industry_id, count(*) as total')->groupBy('industry_id')->pluck('total', 'industry_id');
        $ending = $settings->get('expiry_warning_days');

        return new JsonResponse(['data' => [
            'states' => array_map(fn (string $state) => ['state' => $state, 'total' => BusinessQuery::inState(BusinessQuery::base(), $state)->count()], BusinessAccess::STATES),
            'total' => Tenant::count(),
            'ending_soon' => ['days' => $ending, 'total' => BusinessQuery::endingWithin(BusinessQuery::base(), $ending)->count()],
            'sign_ups' => array_map(fn ($i) => ['date' => $d = $since->copy()->addDays($i)->toDateString(), 'total' => $byDay[$d] ?? 0], range(0, 29)),
            'industries' => Industry::whereIn('id', $byIndustry->keys())->get()->map(fn ($i) => $i->only(['key', 'name']) + ['total' => $byIndustry[$i->id]])->sortByDesc('total')->values(),
        ]]);
    }

    public function index(Request $request, PlatformSettings $settings): JsonResponse
    {
        $f = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:100'], 'state' => ['sometimes', Rule::in([...BusinessAccess::STATES, 'ending_soon'])],
            'industry_id' => ['sometimes', 'integer'], 'plan_id' => ['sometimes', 'integer'],
        ]);
        $like = '%'.addcslashes($f['q'] ?? '', '%_\\').'%';
        $page = BusinessQuery::base()
            ->when($f['q'] ?? null, fn ($q) => $q->where(function ($q) use ($like) {
                foreach (['business_name', 'business_code', 'public_code', 'owner_name', 'mobile', 'email', 'gstin'] as $column) {
                    $q->orWhereLike("tenants.$column", $like);
                }
            }))
            ->when($f['state'] ?? null, fn ($q, $state) => $state === 'ending_soon' ? BusinessQuery::endingWithin($q, $settings->get('expiry_warning_days')) : BusinessQuery::inState($q, $state))
            ->when($f['industry_id'] ?? null, fn ($q, $v) => $q->where('tenants.industry_id', $v))
            ->when($f['plan_id'] ?? null, fn ($q, $v) => $q->where('s.plan_id', $v))
            ->latest('tenants.id')->paginate(25);

        $ids = $page->pluck('id');
        $count = fn ($query) => $query->whereIn('tenant_id', $ids)->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id');
        $users = $count(Membership::withoutGlobalScope(TenantScope::class)->where('status', 'active'));
        $modules = $count(TenantModule::withoutGlobalScope(TenantScope::class)->where('enabled', true));
        $core = Module::where('is_core', true)->where('is_active', true)->count();
        $industries = Industry::pluck('name', 'id');

        return new JsonResponse([
            'data' => $page->getCollection()->map(fn (Tenant $t) => $t->only(self::LISTED) + [
                'state' => $this->access->state($t), 'industry' => $industries[$t->industry_id] ?? null, 'plan' => $t->plan_name,
                'ends_on' => $t->ends_on ?? $t->trial_ends_on, 'users_count' => $users[$t->id] ?? 0, 'modules_count' => $core + ($modules[$t->id] ?? 0),
            ]),
            'meta' => ['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Tenant $business, Catalogue $catalogue, ConfigResolver $resolver): JsonResponse
    {
        $offered = $this->context->run($business, fn () => TenantModule::all()->keyBy('module_id'));
        $on = $resolver->for($business)->modules;

        return new JsonResponse(['data' => $business->only([...self::LISTED, 'address', 'pin_code', 'gst_status', 'gstin', 'suspended_at', 'suspension_reason', 'support_access_enabled']) + [
            'state' => State::find($business->state_id)->name,
            'industry' => Industry::find($business->industry_id)->only(['id', 'name']),
            'plan' => $this->subscriptions->current($business)?->plan->only(['id', 'name']),
            'users_count' => $this->context->run($business, fn () => User::count()),
            'modules' => array_values(array_map(fn ($m) => array_intersect_key($m, array_flip(['key', 'name', 'description', 'group', 'needs', 'is_core', 'is_active', 'is_built', 'requires_gstin'])) + [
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

        $this->audit->onBusiness($business, 'business.trial_extended', ['ends_on' => $until], fn () => $this->subscriptions->set($business, ['ends_on' => $until]));

        return new JsonResponse(null, 204);
    }

    public function plan(Request $request, Tenant $business): JsonResponse
    {
        $id = $request->validate(['plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)]])['plan_id'];

        $this->audit->onBusiness($business, 'business.plan_changed', ['plan_id' => $id], fn () => $this->subscriptions->set($business, ['plan_id' => $id]));

        return new JsonResponse(null, 204);
    }

    public function modules(Request $request, Tenant $business): JsonResponse
    {
        $keys = $request->validate(['modules' => ['present', 'array', 'list'], 'modules.*' => ['string', 'max:60', 'distinct']])['modules'];
        // The configurator writes the business's own log.
        $change = $this->context->run($business, fn () => $this->configurator->assign($keys));
        $this->audit->record('business.modules_changed', $business, ['removed' => $change['removed']], ['added' => $change['added']], $business);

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
