<?php

namespace App\Modules\Identity\Models;

use App\Modules\Access\Models\Role;
use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Asks a person to work in a business. What they fill in themselves is only their password. */
class Invitation extends Model
{
    use BelongsToTenant;

    protected $fillable = ['name', 'email', 'mobile', 'login_id', 'language', 'is_owner', 'role_id'];

    protected $hidden = ['token_hash'];

    protected $attributes = ['is_owner' => false, 'language' => 'en'];

    protected function casts(): array
    {
        return ['is_owner' => 'boolean', 'expires_at' => 'datetime', 'sent_at' => 'datetime', 'accepted_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** Neither accepted nor withdrawn, though its link may have run out. */
    public function scopeWaiting(Builder $query): void
    {
        $query->whereNull('accepted_at')->whereNull('revoked_at');
    }

    /** With a link that works now, so it holds a place among the users. */
    public function scopeOpen(Builder $query): void
    {
        $query->waiting()->whereNotNull('token_hash')->where('expires_at', '>', now());
    }

    public function state(): string
    {
        return match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->revoked_at !== null => 'revoked',
            $this->token_hash === null => 'prepared',
            $this->expires_at->isPast() => 'expired',
            $this->sent_at === null => 'not_sent',
            default => 'sent',
        };
    }

    /** The role the person will get. */
    public function role(): ?Role
    {
        return $this->is_owner ? Role::where('is_owner', true)->first() : Role::find($this->role_id);
    }

    public function payload(): array
    {
        return $this->only(['id', 'name', 'email', 'mobile', 'login_id', 'language', 'is_owner', 'expires_at', 'sent_at'])
            + ['state' => $this->state(), 'role' => $this->role()?->only(['id', 'name', 'name_ta', 'is_owner'])];
    }
}
