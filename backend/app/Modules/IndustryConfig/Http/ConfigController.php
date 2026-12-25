<?php

namespace App\Modules\IndustryConfig\Http;

use App\Modules\Access\PermissionChecker;
use App\Modules\IndustryConfig\Catalogue;
use App\Modules\IndustryConfig\ConfigResolver;
use App\Modules\IndustryConfig\Models\Industry;
use App\Modules\IndustryConfig\Models\State;
use App\Modules\Platform\PlatformSettings;
use App\Modules\Subscription\SubscriptionService;
use App\Modules\Tenancy\BusinessAccess;
use App\Modules\Tenancy\TenantContext;
use App\Support\Today;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ConfigController
{
    public function show(Request $request, ConfigResolver $resolver, PermissionChecker $checker, TenantContext $context, BusinessAccess $access, SubscriptionService $subscriptions, PlatformSettings $settings): JsonResponse
    {
        $tenant = $context->get();
        $last = $subscriptions->current($tenant)?->lastDay();
        $left = $last ? (int) Carbon::parse(Today::date())->diffInDays($last) : null;

        return new JsonResponse(['data' => $resolver->for($tenant)->forPermissions($checker->for($request->user())) + [
            'business' => [
                'name' => $tenant->business_name, 'code' => $tenant->business_code, 'has_logo' => $tenant->logo_path !== null,
                'currency' => $tenant->currency, 'timezone' => $tenant->timezone, 'today' => Today::date(),
                'status' => $access->state($tenant), 'ends_on' => $last, 'ends_soon' => $left !== null && $left <= $settings->get('expiry_warning_days'),
            ],
        ]]);
    }

    /** What the sign-in and sign-up pages say before anyone has signed in. */
    public function about(PlatformSettings $settings): JsonResponse
    {
        return new JsonResponse(['data' => array_intersect_key($settings->all(), array_flip(['sign_up_open', 'support_email', 'support_phone']))]);
    }

    /** Shown on the public sign-up form. */
    public function industries(Catalogue $catalogue): JsonResponse
    {
        $modules = $catalogue->modules();
        $industries = Industry::with(['modules', 'documentLayouts'])->where('is_active', true)->orderBy('sort_order')->get();

        return new JsonResponse(['data' => $industries->map(fn (Industry $i) => $i->only(['key', 'name', 'name_ta', 'summary', 'summary_ta', 'icon']) + [
            'modules' => $i->modules->where('pivot.on_by_default', true)->filter(fn ($m) => $modules[$m->key]['is_active'] ?? false)->map->only(['key', 'name', 'name_ta'])->values(),
            // So the form can show what this industry's bill looks like.
            'columns' => $this->defaultColumns($i, $modules),
        ])]);
    }

    private function defaultColumns(Industry $industry, array $modules): array
    {
        $on = $industry->modules->where('pivot.on_by_default', true)->pluck('key')->all();
        $usable = array_filter($modules, fn ($m) => $m['is_active'] && ($m['is_core'] || in_array($m['key'], $on, true)));
        $columns = array_column(array_merge(...array_values(array_column($usable, 'columns'))), null, 'key');
        $keys = $industry->documentLayouts->firstWhere('document_type', 'default')?->columns ?? [];

        return array_values(array_filter(array_map(fn ($key) => $columns[$key] ?? null, $keys)));
    }

    public function states(): JsonResponse
    {
        return new JsonResponse(['data' => State::orderBy('name')->get(['id', 'gst_code', 'name', 'name_ta'])]);
    }
}
