<?php

/* One person of RaceTest: adds a customer if the subscription has room. Arguments: business, name. Exits with 3 when refused. */

use App\Modules\Parties\Models\Customer;
use App\Modules\Subscription\Limit;
use App\Modules\Subscription\LimitGuard;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use App\Support\ApiProblem;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
(require __DIR__.'/../../bootstrap/app.php')->make(Kernel::class)->bootstrap();

[, $tenant, $name] = $argv;
try {
    app(TenantContext::class)->run(Tenant::findOrFail($tenant), fn () => DB::transaction(function () use ($name) {
        // Reading first fixes what a plain count would see for the rest of the transaction.
        Customer::count();
        usleep(200_000);
        app(LimitGuard::class)->mustAllow(Limit::Customers);
        Customer::create(['name' => $name, 'attributes' => []]);
        usleep(50_000);
    }));
} catch (ApiProblem) {
    exit(3);
}
