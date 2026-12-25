<?php

namespace App\Modules\Tenancy;

use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/** A background job runs for the business that queued it, whatever the worker did before. */
class QueueContext
{
    /** @var list<?Tenant> */
    private static array $previous = [];

    public static function register(): void
    {
        Queue::createPayloadUsing(function () {
            $context = app(TenantContext::class);

            return $context->isSet() ? ['tenant_id' => $context->id()] : [];
        });

        Event::listen(JobProcessing::class, function (JobProcessing $event) {
            $context = app(TenantContext::class);
            self::$previous[] = $context->isSet() ? $context->get() : null;
            $id = $event->job->payload()['tenant_id'] ?? null;
            $id ? $context->set(Tenant::findOrFail($id)) : $context->clear();
        });

        Event::listen([JobProcessed::class, JobExceptionOccurred::class], function () {
            $context = app(TenantContext::class);
            $before = array_pop(self::$previous);
            $before ? $context->set($before) : $context->clear();
        });
    }
}
