<?php

use App\Modules\Tenancy\Database\TenantTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A business's dates and limits move out of the business record, and its status says only what a person decided. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('storage_limit_mb')->nullable()->after('user_limit');
            $table->unsignedInteger('product_limit')->nullable()->after('storage_limit_mb');
            $table->unsignedInteger('customer_limit')->nullable()->after('product_limit');
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            TenantTable::columns($table);
            $table->foreignId('plan_id')->constrained('plans');
            // Empty until the business is activated.
            $table->date('starts_on')->nullable();
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->date('trial_ends_on')->nullable();
            $table->date('ends_on')->nullable();
            // True or empty, never false, so that the unique key allows one current row and any number of old ones.
            $table->boolean('is_current')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'is_current']);
        });
        Schema::create('subscription_limits', function (Blueprint $table) {
            TenantTable::columns($table);
            TenantTable::references($table, 'subscription_id', 'subscriptions', cascade: true);
            $table->string('key', 20);
            $table->unsignedInteger('value')->nullable();
            $table->unique(['tenant_id', 'subscription_id', 'key']);
        });

        // The old trial end is a moment in UTC; the new one is a day in India, where every business so far is.
        DB::statement("insert into subscriptions (tenant_id, plan_id, starts_on, trial_days, trial_ends_on, is_current, created_at, updated_at)
            select t.id, t.plan_id, date(convert_tz(t.created_at, '+00:00', '+05:30')), if(t.status = 'trial' and t.trial_ends_at is not null, p.trial_days, 0),
                if(t.status = 'trial', date(convert_tz(t.trial_ends_at, '+00:00', '+05:30')), null), 1, now(), now()
            from tenants t join plans p on p.id = t.plan_id");
        DB::statement("insert into subscription_limits (tenant_id, subscription_id, `key`, value)
            select s.tenant_id, s.id, k.`key`, if(k.`key` = 'users', p.user_limit, null) from subscriptions s join plans p on p.id = s.plan_id
            join (select 'users' as `key` union select 'storage_mb' union select 'products' union select 'customers') k");

        Schema::table('tenants', function (Blueprint $table) {
            $table->string('business_code', 20)->nullable()->after('public_code');
            $table->string('timezone', 64)->default('Asia/Kolkata')->after('language');
            $table->char('currency', 3)->default('INR')->after('timezone');
            $table->enum('created_via', ['sign_up', 'platform'])->default('sign_up')->after('status');
            $table->timestamp('activated_at')->nullable()->after('created_via');
            $table->timestamp('archived_at')->nullable()->after('suspension_reason');
            $table->unsignedBigInteger('industry_id')->nullable()->change();
            $table->dropForeign(['plan_id']);
        });
        DB::statement("alter table tenants modify status enum('trial','cancelled','draft','pending','active','suspended','archived') not null default 'draft'");
        DB::statement("update tenants set business_code = public_code, activated_at = created_at, archived_at = if(status = 'cancelled', now(), null),
            status = case status when 'trial' then 'active' when 'cancelled' then 'archived' else status end");
        DB::statement("alter table tenants modify status enum('draft','pending','active','suspended','archived') not null default 'draft'");
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['plan_id', 'trial_ends_at']);
            $table->string('business_code', 20)->nullable(false)->unique()->change();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Subscriptions hold dates the old tables cannot, so this cannot be undone. Restore a backup instead.');
    }
};
