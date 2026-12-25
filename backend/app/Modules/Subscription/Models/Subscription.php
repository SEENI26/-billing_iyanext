<?php

namespace App\Modules\Subscription\Models;

use App\Modules\IndustryConfig\Models\Plan;
use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What a business has subscribed to, and from when to when. Dates are kept as plain Y-m-d in the business's time zone. */
class Subscription extends Model
{
    use BelongsToTenant;

    protected $fillable = ['plan_id', 'starts_on', 'trial_days', 'trial_ends_on', 'ends_on', 'is_current'];

    protected $attributes = ['trial_days' => 0];

    protected function casts(): array
    {
        return ['is_current' => 'boolean', 'trial_days' => 'integer'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function limits(): HasMany
    {
        return $this->hasMany(SubscriptionLimit::class);
    }

    /** The last day the business may be used, or null when there is no end. */
    public function lastDay(): ?string
    {
        return $this->ends_on ?? $this->trial_ends_on;
    }
}
