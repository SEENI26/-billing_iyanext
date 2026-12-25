<?php

namespace App\Modules\Catalog\Console;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\ProductService;
use App\Modules\Parties\PartyService;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Console\Command;

class RebuildSearchCommand extends Command
{
    protected $signature = 'search:rebuild';

    protected $description = 'Rebuild what search looks through, after changing which fields are searchable';

    public function handle(TenantContext $context, ProductService $products, PartyService $parties): int
    {
        foreach (Tenant::query()->lazyById(100) as $tenant) {
            $context->run($tenant, function () use ($products, $parties) {
                $products->refreshSearch(Product::query());
                $parties->refreshSearch();
            });
        }

        return self::SUCCESS;
    }
}
