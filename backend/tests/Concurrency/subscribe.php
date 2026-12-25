<?php

/* One new business of RaceTest: its first subscription and its first counted record. Argument: name. */

use App\Modules\Parties\Models\Customer;
use App\Modules\Subscription\Limit;
use App\Modules\Subscription\LimitGuard;
use App\Modules\Subscription\SubscriptionService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

[, $like, $name] = $argv;
try {
    DB::transaction(function () use ($like, $name) {
        $tenant = Tenant::findOrFail($like)->replicate(['public_code', 'business_code']);
        $tenant->business_name = $name;
        $tenant->save();
        usleep(100_000);
        app(SubscriptionService::class)->set($tenant, ['plan_id' => 1, 'starts_on' => '2020-01-01', 'limits' => ['customers' => 5]]);
        app(TenantContext::class)->run($tenant, function () use ($name) {
            app(LimitGuard::class)->mustAllow(Limit::Customers);
            usleep(100_000);
            Customer::create(['name' => $name, 'attributes' => []]);
        });
    });
} catch (Throwable $e) {
    echo $e->getMessage();
    exit(1);
}
