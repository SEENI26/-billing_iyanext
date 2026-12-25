<?php

namespace App\Modules\Platform;

use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;

/** Businesses with their current subscription, found by what BusinessAccess would say of them. */
class BusinessQuery
{
    public static function base(): Builder
    {
        return Tenant::query()
            ->leftJoin('subscriptions as s', fn ($join) => $join->on('s.tenant_id', '=', 'tenants.id')->where('s.is_current', true))
            ->leftJoin('plans', 'plans.id', '=', 's.plan_id')
            ->select('tenants.*', 's.plan_id', 'plans.name as plan_name', 's.starts_on', 's.trial_ends_on', 's.ends_on');
    }

    /** The same rules as BusinessAccess::stateOf(), for a list. "Today" is each business's own. */
    public static function inState(Builder $query, string $state): Builder
    {
        if (in_array($state, ['draft', 'pending', 'suspended', 'archived'], true)) {
            return $query->where('tenants.status', $state);
        }

        return $query->where('tenants.status', 'active')->where(fn ($any) => self::eachToday($any, function ($q, string $today) use ($state) {
            if ($state === 'not_started') {
                return $q->where(fn ($q) => $q->whereNull('s.starts_on')->orWhere('s.starts_on', '>', $today));
            }
            $last = 'coalesce(s.ends_on, s.trial_ends_on)';
            $q->where('s.starts_on', '<=', $today);

            return match ($state) {
                'expired' => $q->where('s.ends_on', '<', $today),
                'trial_ended' => $q->whereNull('s.ends_on')->where('s.trial_ends_on', '<', $today),
                'trial' => $q->where('s.trial_ends_on', '>=', $today)->whereRaw("$last >= ?", [$today]),
                'active' => $q->where(fn ($q) => $q->whereNull('s.trial_ends_on')->orWhere('s.trial_ends_on', '<', $today))->where(fn ($q) => $q->where('s.ends_on', '>=', $today)->orWhere(fn ($q) => $q->whereNull('s.ends_on')->whereNull('s.trial_ends_on'))),
            };
        }));
    }

    /** Businesses that may be used now and stop within this many days. */
    public static function endingWithin(Builder $query, int $days): Builder
    {
        return $query->where('tenants.status', 'active')->where(fn ($any) => self::eachToday($any, fn ($q, string $today, string $zone) => $q
            ->whereRaw('coalesce(s.ends_on, s.trial_ends_on) between ? and ?', [$today, now($zone)->addDays($days)->toDateString()])));
    }

    private static function eachToday(Builder $any, \Closure $condition): void
    {
        $zones = Tenant::query()->distinct()->pluck('timezone');
        foreach ($zones as $zone) {
            $any->orWhere(fn ($q) => $condition($q->where('tenants.timezone', $zone), now($zone)->toDateString(), $zone));
        }
        if ($zones->isEmpty()) {
            $any->whereRaw('false');
        }
    }
}
