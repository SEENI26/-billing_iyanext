<?php

namespace App\Modules\Platform\Http;

use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\IndustryConfig\Catalogue;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\Module;
use App\Modules\IndustryConfig\Models\State;
use App\Modules\IndustryConfig\Models\TenantModule;
use App\Modules\Platform\BusinessQuery;
use App\Modules\Platform\PlatformSettings;
use App\Modules\Provisioning\Lifecycle;
use App\Modules\Subscription\LimitGuard;
use App\Modules\Subscription\Models\Subscription;
use App\Modules\Subscription\SubscriptionService;
use App\Modules\Tenancy\BusinessAccess;
use App\Modules\Tenancy\BusinessProfile;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What the platform's staff see of the businesses. */
class BusinessController
{
    private const LISTED = ['id', 'public_code', 'business_code', 'business_name', 'owner_name', 'mobile', 'email', 'district', 'status', 'created_via', 'created_at'];

    public function __construct(private TenantContext $context, private SubscriptionService $subscriptions, private BusinessAccess $access) {}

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

    public function show(Tenant $business, Catalogue $catalogue, ConfigResolver $resolver, Lifecycle $lifecycle, LimitGuard $limits): JsonResponse
    {
        $subscription = $this->subscriptions->current($business);
        $inside = $this->context->run($business, fn () => [
            'users_count' => User::active()->count(),
            'offered' => TenantModule::all()->keyBy('module_id'),
            'owner' => Invitation::waiting()->where('is_owner', true)->latest('id')->first()?->payload(),
            'usage' => $limits->usage(),
            'periods' => Subscription::with('plan')->latest('id')->get()->map(fn ($s) => ['plan' => $s->plan->name] + $s->only(['starts_on', 'trial_ends_on', 'ends_on', 'is_current', 'created_at'])),
        ]);
        $on = $resolver->for($business)->modules;

        return new JsonResponse(['data' => $business->only([...self::LISTED, ...BusinessProfile::FIELDS, ...BusinessProfile::PLATFORM_FIELDS, 'activated_at', 'suspended_at', 'suspension_reason', 'archived_at', 'support_access_enabled']) + [
            'state' => $this->access->state($business),
            'region' => State::find($business->state_id)->name,
            'has_logo' => $business->logo_path !== null,
            'industry' => Industry::find($business->industry_id)?->only(['id', 'key', 'name']),
            'subscription' => $subscription ? ['plan' => $subscription->plan->only(['id', 'name'])] + $subscription->only(['starts_on', 'trial_days', 'trial_ends_on', 'ends_on']) : null,
            'periods' => $inside['periods'],
            'usage' => $inside['usage'],
            'users_count' => $inside['users_count'],
            'owner' => $inside['owner'],
            // Only while it is being set up.
            'checklist' => $business->activated_at ? null : $lifecycle->checklist($business),
            'modules' => array_values(array_map(fn ($m) => array_intersect_key($m, array_flip(['key', 'name', 'description', 'group', 'needs', 'is_core', 'is_active', 'is_built', 'requires_gstin'])) + [
                'chosen' => $m['is_core'] || (bool) $inside['offered']->get($m['id'])?->enabled, 'offered' => $m['is_core'] || $inside['offered']->has($m['id']), 'working' => in_array($m['key'], $on, true),
            ], $catalogue->modules())),
        ]]);
    }
}
