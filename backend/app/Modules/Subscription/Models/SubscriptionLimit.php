<?php

namespace App\Modules\Subscription\Models;

use App\Modules\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** One number of a subscription. An empty value means no limit. */
class SubscriptionLimit extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = ['subscription_id', 'key', 'value'];
}
