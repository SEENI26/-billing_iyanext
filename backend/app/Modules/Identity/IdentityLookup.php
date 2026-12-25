<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\IndianMobile;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantScope;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The only lookups of a person that reach beyond one business. */
class IdentityLookup
{
    public function __construct(private TenantContext $context) {}

    /** By email, mobile number or login ID. The three can never be mistaken for each other. */
    public function byLogin(string $login): ?User
    {
        $login = mb_strtolower(trim($login));
        if (str_contains($login, '@')) {
            return $this->people()->where('email', $login)->first();
        }
        $mobile = IndianMobile::normalise($login);

        return $this->people()->where($mobile ? ['mobile' => $mobile] : ['login_id' => $login])->first();
    }

    public function byId(int $id): ?User
    {
        return $this->people()->find($id);
    }

    public function byEmail(string $email): ?User
    {
        return $this->people()->where('email', mb_strtolower(trim($email)))->first();
    }

    /** Whether someone already signs in with this. */
    public function taken(string $column, string $value, ?int $exceptId = null): bool
    {
        return $this->people()->where($column, $value)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists();
    }

    public function invitation(string $tokenHash): ?Invitation
    {
        return Invitation::query()->withoutGlobalScope(TenantScope::class)->with('tenant')->where('token_hash', $tokenHash)->first();
    }

    /** @return Collection<int, Tenant> the businesses this person works in now, by name */
    public function businessesOf(User $user): Collection
    {
        return Tenant::whereIn('id', $this->memberships($user)->where('status', 'active')->select('tenant_id'))->orderBy('business_name')->orderBy('id')->get();
    }

    /** Someone who works, or worked, in more than the business in context. */
    public function isShared(User $user): bool
    {
        return $this->memberships($user)->where('tenant_id', '!=', $this->context->id())->exists();
    }

    /** Runs a change to the person's own account, which is nobody's business in particular. */
    public function asMember(User $user, Closure $change): mixed
    {
        return $this->context->run(Tenant::findOrFail($this->memberships($user)->orderBy('id')->value('tenant_id')), $change);
    }

    private function people(): Builder
    {
        return User::query()->withoutGlobalScope(MemberScope::class);
    }

    private function memberships(User $user): Builder
    {
        return Membership::query()->withoutGlobalScope(TenantScope::class)->where('user_id', $user->id);
    }
}
