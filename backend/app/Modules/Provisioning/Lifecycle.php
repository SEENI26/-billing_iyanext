<?php

namespace App\Modules\Provisioning;

use App\Modules\Access\Models\Role;
use App\Modules\Identity\IdentityLookup;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\SessionManager;
use App\Modules\IndustryConfig\TenantConfigurator;
use App\Modules\Subscription\SubscriptionService;
use App\Modules\Tenancy\BusinessAccess;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantStatus;
use App\Support\ApiProblem;
use App\Support\Today;
use Closure;
use Illuminate\Support\Facades\DB;

/** Moves a business from draft to pending to active, and to suspended or archived. Nothing here deletes a record. */
class Lifecycle
{
    public function __construct(private TenantContext $context, private TenantConfigurator $configurator, private SubscriptionService $subscriptions, private RoleSetup $roles, private IdentityLookup $identity, private BusinessAccess $access, private SessionManager $sessions) {}

    /**
     * What each step of the set-up still needs, or null when it is done.
     *
     * @return array<string, ?string>
     */
    public function checklist(Tenant $tenant): array
    {
        return $this->context->run($tenant, function () use ($tenant) {
            $subscription = $this->subscriptions->current($tenant);
            $last = $subscription?->lastDay();

            return [
                'industry' => $tenant->industry_id ? null : __('Choose an industry.'),
                'modules' => $this->problemWithModules(),
                'owner' => Invitation::waiting()->where('is_owner', true)->exists() ? null : __('Add the owner.'),
                'subscription' => match (true) {
                    ! $subscription => __('Choose a plan.'),
                    $last !== null && $last < Today::date() => __('The subscription has already ended. Choose a later date.'),
                    default => null,
                },
            ];
        });
    }

    public function submit(Tenant $tenant): void
    {
        $this->move($tenant, [TenantStatus::Draft], function () use ($tenant) {
            $this->mustBeComplete($tenant);
            $tenant->update(['status' => TenantStatus::Pending]);
        });
    }

    /**
     * Opens a business for the first time, or opens a suspended one again.
     * Returns the owner's invitation to send, once this is saved, the first time.
     */
    public function activate(Tenant $tenant): ?Invitation
    {
        return $this->move($tenant, [TenantStatus::Pending, TenantStatus::Suspended], function () use ($tenant) {
            $first = $tenant->activated_at === null;
            if ($first) {
                $this->mustBeComplete($tenant);
                if (Role::doesntExist()) {
                    $this->roles->create();
                }
                $this->subscriptions->start($tenant);
            }
            $tenant->update(['status' => TenantStatus::Active, 'activated_at' => $tenant->activated_at ?? now(), 'suspended_at' => null, 'suspension_reason' => null]);
            $this->configurator->changed();

            return $first ? Invitation::waiting()->where('is_owner', true)->latest('id')->first() : null;
        });
    }

    public function suspend(Tenant $tenant, string $reason): void
    {
        $this->move($tenant, [TenantStatus::Active], function () use ($tenant, $reason) {
            $tenant->update(['status' => TenantStatus::Suspended, 'suspended_at' => now(), 'suspension_reason' => $reason]);
            $this->shutOut();
        });
    }

    public function archive(Tenant $tenant): void
    {
        $this->move($tenant, [TenantStatus::Draft, TenantStatus::Pending, TenantStatus::Active, TenantStatus::Suspended], function () use ($tenant) {
            $tenant->update(['status' => TenantStatus::Archived, 'archived_at' => now()]);
            $this->shutOut();
        });
    }

    /** Back from the archive, but not yet open. */
    public function restore(Tenant $tenant): void
    {
        $this->move($tenant, [TenantStatus::Archived], fn () => $tenant->update($tenant->activated_at
            ? ['status' => TenantStatus::Suspended, 'archived_at' => null, 'suspended_at' => $tenant->suspended_at ?? now(), 'suspension_reason' => $tenant->suspension_reason ?? __('Restored from the archive.')]
            : ['status' => TenantStatus::Draft, 'archived_at' => null]));
    }

    private function mustBeComplete(Tenant $tenant): void
    {
        $missing = array_filter($this->checklist($tenant));
        if ($missing !== []) {
            throw new ApiProblem('setup_incomplete', implode(' ', $missing), 422, array_map(fn ($message) => [$message], $missing));
        }
    }

    private function problemWithModules(): ?string
    {
        try {
            $this->configurator->mustBeValid();
        } catch (ApiProblem $e) {
            return $e->getMessage();
        }

        return null;
    }

    /** Ends the sign-ins of people who have no other business to work in. The others lose only this one. */
    private function shutOut(): void
    {
        foreach (User::active()->get() as $person) {
            if (! $this->identity->businessesOf($person)->contains(fn (Tenant $t) => $this->access->problem($t) === null)) {
                $person->forceFill(['remember_token' => null])->save();
                $this->sessions->endAll($person);
            }
        }
    }

    /** One change at a time, and only from a status it makes sense from. */
    private function move(Tenant $tenant, array $from, Closure $change): mixed
    {
        return $this->context->run($tenant, fn () => DB::transaction(function () use ($tenant, $from, $change) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->first();
            $tenant->refresh();
            if (! in_array($tenant->status, $from, true)) {
                throw new ApiProblem('wrong_status', __('This cannot be done to a business that is :status.', ['status' => $tenant->status->value]), 409);
            }

            return $change();
        }));
    }
}
