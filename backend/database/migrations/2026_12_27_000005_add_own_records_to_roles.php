<?php

use App\Modules\Tenancy\Database\TenantTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A role may be limited to the customers and suppliers its holder added. Existing businesses also get the two newer starting roles. */
return new class extends Migration
{
    private const NEW_ROLES = [
        'installation_manager' => ['Installation Manager', 'நிறுவல் மேலாளர்', ['products.view', 'stock.view', 'customers.view', 'customers.create', 'customers.edit', 'project_quotes.view', 'sales_orders.view', 'site_survey.*', 'solar_system_builder.*', 'installation.*', 'warranty.*', 'service_management.*', 'amc.*', 'service_repairs.*']],
        'technician' => ['Technician', 'தொழில்நுட்பப் பணியாளர்', ['products.view', 'site_survey.view', 'site_survey.create', 'site_survey.edit', 'installation.view', 'installation.edit', 'warranty.view', 'service_management.view', 'service_management.edit', 'amc.view', 'service_repairs.view', 'service_repairs.edit']],
    ];

    public function up(): void
    {
        Schema::table('roles', fn (Blueprint $table) => $table->enum('data_access', ['all', 'own'])->default('all')->after('permissions'));

        foreach (['customers', 'suppliers'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                // Empty for what was there before: nobody's own.
                TenantTable::referencesMember($table, 'created_by', nullable: true);
            });
        }

        foreach (self::NEW_ROLES as $key => [$name, $nameTa, $permissions]) {
            DB::insert('insert into roles (tenant_id, `key`, name, name_ta, permissions, is_owner, created_at, updated_at)
                select r.tenant_id, ?, ?, ?, ?, 0, now(), now() from roles r
                where r.is_owner = 1 and not exists (select 1 from roles x where x.tenant_id = r.tenant_id and x.`key` = ?)',
                [$key, $name, $nameTa, json_encode($permissions), $key]);
        }
    }

    public function down(): void
    {
        foreach (['customers', 'suppliers'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropForeign("{$name}_created_by_tenant_foreign");
                $table->dropColumn('created_by');
            });
        }
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn('data_access'));
    }
};
