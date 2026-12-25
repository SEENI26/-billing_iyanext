<?php

namespace App\Modules\Identity;

use App\Modules\Access\Models\Role;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\Invitation;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Modules\Platform\PlatformSettings;
use App\Modules\Subscription\Limit;
use App\Modules\Subscription\LimitGuard;
use App\Modules\Tenancy\BusinessAccess;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Modules\Tenancy\TenantStatus;
use App\Support\ApiProblem;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** People join a business through a link sent to their own email, so nobody else ever knows their password. */
class InvitationService
{
    public function __construct(private TenantContext $context, private IdentityLookup $identity, private LimitGuard $limits, private AuditLogger $audit, private PlatformSettings $settings, private BusinessAccess $access, private SessionManager $sessions) {}

    /** The owner to invite when the business is activated. */
    public function prepareOwner(array $data): Invitation
    {
        return $this->locked(function () use ($data) {
            $owner = Invitation::waiting()->where('is_owner', true)->whereNull('token_hash')->first() ?? new Invitation(['is_owner' => true]);
            $owner->fill(array_intersect_key($data, array_flip(PersonDetails::FIELDS)))->save();

            return $owner;
        });
    }

    /** Not sent yet: call send() once this is saved. */
    public function invite(Role $role, array $data): Invitation
    {
        return $this->locked(function () use ($role, $data) {
            $person = $this->identity->byEmail($data['email']);
            if ($person && Membership::where('user_id', $person->id)->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['email' => __('This person already works here.')]);
            }
            // The newest invitation to an address is the only one that works.
            Invitation::waiting()->where('email', $data['email'])->update(['revoked_at' => now()]);
            $this->limits->mustAllow(Limit::Users);
            $invitation = Invitation::create(array_intersect_key($data, array_flip(PersonDetails::FIELDS)) + ['role_id' => $role->id, 'is_owner' => $role->is_owner]);
            $this->audit->record('staff.invited', $invitation, [], ['name' => $invitation->name, 'email' => $invitation->email, 'role' => $role->name]);

            return $invitation;
        });
    }

    /** Sends a new link, which ends the one before. False when the email could not be handed over. */
    public function send(Invitation $invitation): bool
    {
        $token = $this->issue($invitation);
        try {
            Notification::route('mail', $invitation->email)->notify((new InvitationMail($invitation, $this->context->get(), $token))->locale($invitation->language));
        } catch (Throwable $e) {
            report($e);

            return false;
        }
        $invitation->forceFill(['sent_at' => now()])->save();

        return true;
    }

    /** Makes a new link and returns its secret, which is not kept anywhere. */
    public function issue(Invitation $invitation): string
    {
        return $this->locked(function () use ($invitation) {
            $invitation->refresh();
            if ($invitation->accepted_at || $invitation->revoked_at) {
                throw new ApiProblem('invitation_closed', __('This invitation has been used or cancelled.'));
            }
            if (! Invitation::open()->whereKey($invitation->id)->exists()) {
                $this->limits->mustAllow(Limit::Users);
            }
            $token = Str::random(64);
            $invitation->forceFill(['token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours($this->settings->get('invitation_hours')), 'sent_at' => null])->save();

            return $token;
        });
    }

    public function revoke(Invitation $invitation): void
    {
        $this->locked(function () use ($invitation) {
            $invitation->refresh();
            if (! $invitation->accepted_at && ! $invitation->revoked_at) {
                $invitation->forceFill(['revoked_at' => now()])->save();
                $this->audit->record('staff.invitation_revoked', $invitation, ['name' => $invitation->name, 'email' => $invitation->email]);
            }
        });
    }

    /**
     * What the link's holder is told before they accept.
     *
     * @return array{business: string, name: string, email: string, role: ?array, has_account: bool, language: string}
     */
    public function preview(string $token): array
    {
        $invitation = $this->usable($token);

        return $this->context->run($invitation->tenant, fn () => [
            'business' => $invitation->tenant->business_name, 'name' => $invitation->name, 'email' => $invitation->email,
            'role' => $invitation->role()?->only(['name', 'name_ta']), 'language' => $invitation->language,
            'has_account' => $this->ownAccount($invitation->email) !== null,
        ]);
    }

    /** @return array{User, Tenant} */
    public function accept(string $token, string $password): array
    {
        $business = $this->usable($token)->tenant;
        $join = fn () => $this->context->run($business, fn () => $this->locked(fn () => $this->join($this->usable($token), $password)));
        try {
            return [$join(), $business];
        } catch (UniqueConstraintViolationException) {
            // The same person was joining another business at this moment; now they have an account.
            return [$join(), $business];
        }
    }

    private function join(Invitation $invitation, string $password): User
    {
        $person = $this->ownAccount($invitation->email);
        if ($person && ! Hash::check($password, $person->password)) {
            throw ValidationException::withMessages(['password' => __('This is not the password of your account.')]);
        }
        $role = $invitation->role() ?? throw self::invalid();

        $invitation->forceFill(['accepted_at' => now()])->save();
        $this->limits->mustAllow(Limit::Users);

        $known = $person ?? $this->identity->byEmail($invitation->email);
        $user = $known ? $this->admit($known) : User::create($this->detailsFor($invitation) + ['password' => $password]);
        if (! $person) {
            // The link reached them, so the email is theirs. If someone else had made
            // an account with it, that person's password and sign-ins end here.
            $user->forceFill(['password' => $password, 'must_change_password' => false, 'email_verified_at' => now(), 'remember_token' => null])->save();
            $this->sessions->endAll($user);
        }
        $user->roles()->sync([$role->id]);
        $user->unsetRelations();
        $invitation->forceFill(['user_id' => $user->id])->save();
        $this->audit->record('staff.joined', $user, [], ['name' => $user->name, 'role' => $role->name]);

        return $user;
    }

    /** Someone who has shown that this email is theirs, and so signs in with a password only they know. */
    private function ownAccount(string $email): ?User
    {
        $person = $this->identity->byEmail($email);

        return $person?->hasVerifiedEmail() ? $person : null;
    }

    private function admit(User $user): User
    {
        Membership::updateOrCreate(['user_id' => $user->id], ['status' => 'active']);

        return $user->unsetRelations();
    }

    /** A mobile number or login ID that someone else has taken since is left out; the person can still use their email. */
    private function detailsFor(Invitation $invitation): array
    {
        $details = $invitation->only(PersonDetails::FIELDS);
        foreach (['mobile', 'login_id'] as $key) {
            if ($details[$key] !== null && $this->identity->taken($key, $details[$key])) {
                $details[$key] = null;
            }
        }

        return $details;
    }

    private function usable(string $token): Invitation
    {
        $invitation = $this->identity->invitation(hash('sha256', $token)) ?? throw self::invalid();
        match ($invitation->state()) {
            'accepted' => throw new ApiProblem('invitation_used', __('This invitation has already been used. Please sign in.')),
            'expired' => throw new ApiProblem('invitation_expired', __('This invitation has run out. Ask for a new one.')),
            'revoked' => throw self::invalid(),
            default => null,
        };
        if ($invitation->tenant->status !== TenantStatus::Active) {
            throw $this->access->problem($invitation->tenant);
        }

        return $invitation;
    }

    private static function invalid(): ApiProblem
    {
        return new ApiProblem('invitation_invalid', __('This invitation is not valid any more. Ask for a new one.'));
    }

    /** One change to a business's people at a time, so a link cannot be used twice. */
    private function locked(Closure $work): mixed
    {
        return DB::transaction(function () use ($work) {
            Tenant::whereKey($this->context->id())->lockForUpdate()->first();

            return $work();
        });
    }
}
