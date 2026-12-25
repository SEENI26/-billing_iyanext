<?php

namespace App\Modules\Tenancy;

use App\Modules\Platform\PlatformSettings;
use App\Modules\Subscription\Models\Subscription;
use App\Modules\Subscription\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\ApiProblem;
use Illuminate\Support\Carbon;

/** The only judge of whether a business may be used now. Sign-in, every request and queued work all ask it. */
class BusinessAccess
{
    /** Worked out, not stored: they come true on the day without anything having to run. */
    public const STATES = ['draft', 'pending', 'trial', 'active', 'not_started', 'trial_ended', 'expired', 'suspended', 'archived'];

    public const OPEN = ['trial', 'active'];

    public function __construct(private SubscriptionService $subscriptions, private PlatformSettings $settings) {}

    public function state(Tenant $tenant): string
    {
        return $tenant->status === TenantStatus::Active
            ? self::stateOf($this->subscriptions->current($tenant), $tenant->timezone)
            : $tenant->status->value;
    }

    /** The state of an active business with this subscription. */
    public static function stateOf(?Subscription $subscription, string $timezone): string
    {
        $today = now($timezone)->toDateString();

        return match (true) {
            ! $subscription?->starts_on || $subscription->starts_on > $today => 'not_started',
            $subscription->lastDay() !== null && $subscription->lastDay() < $today => $subscription->ends_on ? 'expired' : 'trial_ended',
            $subscription->trial_ends_on !== null && $subscription->trial_ends_on >= $today => 'trial',
            default => 'active',
        };
    }

    /** Why this business may not be used, or null when it may. */
    public function problem(Tenant $tenant): ?ApiProblem
    {
        [$code, $message] = match ($this->state($tenant)) {
            'trial', 'active' => [null, ''],
            'draft', 'pending' => ['business_not_active', __('This business is not active yet. We will email you when it is ready.')],
            'suspended' => ['tenant_suspended', __('This business account is not active. Please contact support.')],
            'archived' => ['business_archived', __('This business account is closed. Please contact support.')],
            'not_started' => ['subscription_not_started', $this->notStarted($tenant)],
            'trial_ended' => ['trial_ended', __('Your trial has ended. Your data is safe. Please contact us to continue.')],
            'expired' => ['subscription_expired', __('Your subscription has ended. Your data is safe. Please contact us to renew it.')],
        };

        return $code ? new ApiProblem($code, trim("$message {$this->contact()}"), 403) : null;
    }

    private function notStarted(Tenant $tenant): string
    {
        $day = $this->subscriptions->current($tenant)?->starts_on;

        return $day ? __('Your subscription starts on :date.', ['date' => Carbon::parse($day)->format('d-m-Y')]) : __('This business has no subscription yet. Please contact support.');
    }

    private function contact(): string
    {
        return implode(', ', array_filter([$this->settings->get('support_phone'), $this->settings->get('support_email')]));
    }
}
