<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Businesses that are already here get the new invoice settings. What they chose themselves stays. */
return new class extends Migration
{
    public function up(): void
    {
        // json_insert adds only what is missing.
        DB::statement("update tenant_settings set value = json_insert(value, '$.upi_id', '', '$.round_total', true, '$.discount_limit', '10') where `group` = 'invoice'");
    }

    public function down(): void
    {
        DB::statement("update tenant_settings set value = json_remove(value, '$.upi_id', '$.round_total', '$.discount_limit') where `group` = 'invoice'");
    }
};
