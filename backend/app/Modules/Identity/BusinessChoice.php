<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Models\User;
use App\Modules\Tenancy\BusinessAccess;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\ApiProblem;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Collection;

/** Which of a person's businesses they are working in. The choice is kept in their session and checked again on every request. */
class BusinessChoice
{
    private const KEY = 'business_id';

    public function __construct(private IdentityLookup $identity, private BusinessAccess $access) {}

    /**
     * The business this person works in now. Null when they have to choose one.
     *
     * @param  Collection<int, Tenant>  $businesses  those they are a member of, read afresh
     */
    public function among(Collection $businesses, ?Session $session): ?Tenant
    {
        $chosen = $businesses->firstWhere('id', $session?->get(self::KEY));
        if ($chosen) {
            return $chosen;
        }
        // Left over from a business they are no longer in.
        $session?->forget(self::KEY);
        if ($businesses->count() === 1) {
            return $businesses->first();
        }
        $open = $businesses->filter(fn (Tenant $t) => $this->access->problem($t) === null);

        return $open->count() === 1 ? $open->first() : null;
    }

    public function choose(Tenant $business, Session $session): void
    {
        $session->put(self::KEY, $business->id);
    }

    public function forget(Session $session): void
    {
        $session->forget(self::KEY);
    }

    /** Sign-in is refused, with the reason, when none of the person's businesses is open. */
    public function mustHaveOneOpen(Collection $businesses): void
    {
        $problems = $businesses->map(fn (Tenant $t) => $this->access->problem($t));
        if (! $problems->contains(null)) {
            throw $problems->first();
        }
    }

    /** @return list<array{code: string, name: string, problem: ?array{code: string, message: string}}> */
    public function listFor(User $user): array
    {
        return $this->identity->businessesOf($user)->map(fn (Tenant $t) => [
            'code' => $t->public_code, 'name' => $t->business_name,
            'problem' => ($p = $this->access->problem($t)) ? ['code' => $p->problemCode, 'message' => $p->getMessage()] : null,
        ])->all();
    }

    public static function required(): ApiProblem
    {
        return new ApiProblem('choose_business', __('Choose the business you want to work in.'), 409);
    }
}
