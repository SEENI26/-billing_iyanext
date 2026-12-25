<?php

namespace App\Modules\Access;

use App\Modules\Access\Models\Role;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\IdentityLookup;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\PersonDetails;
use App\Modules\Identity\SessionManager;
use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Support\ApiProblem;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The people of one business. Without an actor, a platform administrator is acting, who may do all of it. */
class StaffService
{
    public function __construct(private TenantContext $context, private PermissionChecker $checker, private AuditLogger $audit, private SessionManager $sessions, private IdentityLookup $identity) {}

    public function add(?User $actor, array $data): User
    {
        return $this->transaction(function () use ($actor, $data) {
            $role = Role::findOrFail($data['role_id']);
            $this->mustBeAbleToGive($actor, $role);
            $this->mustHaveRoom();

            $user = User::create($data + ['must_change_password' => true]);
            $user->roles()->attach($role);
            $this->audit->record('staff.added', $user, [], ['name' => $user->name, 'role' => $role->name]);

            return $user;
        });
    }

    public function update(?User $actor, User $user, array $data): User
    {
        return $this->transaction(function () use ($actor, $user, $data) {
            $user->unsetRelations();
            $this->mustBeAbleToManage($actor, $user);
            $role = isset($data['role_id']) ? Role::findOrFail($data['role_id']) : null;
            $oldRole = $user->roles->first();
            $leaving = ($data['is_active'] ?? true) === false;

            if ($leaving && $actor?->is($user)) {
                throw new ApiProblem('cannot_deactivate_self', __('You cannot deactivate your own sign-in.'));
            }
            if ($user->isOwner() && ($leaving || ($role && ! $role->is_owner)) && $this->activeOwners() <= 1) {
                throw new ApiProblem('last_owner', __('A business must always have at least one active owner.'));
            }
            if (($data['is_active'] ?? false) && ! $user->is_active) {
                $this->mustHaveRoom();
            }

            $before = $user->only([...PersonDetails::FIELDS, 'is_active']);
            $user->fill(array_intersect_key($data, array_flip(PersonDetails::FIELDS)));
            if ($user->isDirty()) {
                $this->mustNotBeShared($user);
                $user->save();
            }
            if (isset($data['is_active'])) {
                $user->membership->update(['status' => $data['is_active'] ? 'active' : 'inactive']);
            }
            $this->audit->difference('staff.updated', $user, $before, $user->only(array_keys($before)));

            if ($role && ! $role->is($oldRole)) {
                $this->mustBeAbleToGive($actor, $role);
                $user->roles()->sync([$role->id]);
                $user->unsetRelation('roles');
                $this->audit->record('staff.role_changed', $user, ['role' => $oldRole?->name], ['role' => $role->name]);
            }
            // Someone who also works elsewhere stays signed in there; here the next request finds no membership.
            if ($leaving && ! $this->identity->isShared($user)) {
                $this->endAccess($user);
            }

            return $user;
        });
    }

    public function resetPassword(?User $actor, User $user, string $password): void
    {
        $this->mustBeAbleToManage($actor, $user);
        $this->mustNotBeShared($user);
        $user->forceFill(['password' => $password, 'must_change_password' => true])->save();
        $this->endAccess($user);
        $this->audit->record('staff.password_reset', $user);
    }

    public function endSessions(?User $actor, User $user): void
    {
        $this->mustBeAbleToManage($actor, $user);
        $this->mustNotBeShared($user);
        $this->endAccess($user);
        $this->audit->record('staff.sessions_ended', $user);
    }

    /** Nobody can give a role that holds more than they do. */
    public function mustBeAbleToGive(?User $actor, Role $role): void
    {
        if (! $actor) {
            return;
        }
        $extra = array_diff(array_intersect($this->checker->available(), $this->checker->expand($role->permissions)), $this->checker->for($actor));

        if (($role->is_owner && ! $actor->isOwner()) || $extra !== []) {
            throw new AuthorizationException;
        }
    }

    private function endAccess(User $user): void
    {
        $user->forceFill(['remember_token' => null])->save();
        $this->sessions->endAll($user);
    }

    private function transaction(Closure $work): User
    {
        try {
            return DB::transaction(function () use ($work) {
                // One staff change at a time per business, so two owners cannot remove each other.
                Tenant::whereKey($this->context->id())->lockForUpdate()->first();

                return $work();
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages([PersonDetails::refused($e->getMessage()) => __('Someone already signs in with this.')]);
        }
    }

    private function mustBeAbleToManage(?User $actor, User $user): void
    {
        foreach ($user->roles as $role) {
            $this->mustBeAbleToGive($actor, $role);
        }
    }

    /** One business must not change how a person signs in to another. */
    private function mustNotBeShared(User $user): void
    {
        if ($this->identity->isShared($user)) {
            throw new ApiProblem('person_is_shared', __('This person also works in another business, so only they can change their name and sign-in details.'));
        }
    }

    private function mustHaveRoom(): void
    {
        $limit = Plan::findOrFail($this->context->get()->plan_id)->user_limit;

        if ($limit !== null && User::active()->count() >= $limit) {
            throw new ApiProblem('user_limit_reached', __('Your plan allows :limit active users.', ['limit' => $limit]));
        }
    }

    private function activeOwners(): int
    {
        return User::active()->whereHas('roles', fn ($q) => $q->where('is_owner', true))->count();
    }
}
