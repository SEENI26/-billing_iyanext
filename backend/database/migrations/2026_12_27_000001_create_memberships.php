<?php

use App\Modules\Tenancy\Database\TenantTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A person may work in several businesses, so people no longer belong to one. */
return new class extends Migration
{
    /** Columns that name a person => [column, may be empty, goes with the person]. */
    private const PEOPLE = [
        'user_roles' => [['user_id', false, true]],
        'login_events' => [['user_id', false, true]],
        'stock_movements' => [['user_id', true, false]],
        'stock_adjustments' => [['created_by', false, false], ['decided_by', true, false]],
        'import_runs' => [['user_id', false, false]],
    ];

    public function up(): void
    {
        Schema::create('tenant_user_memberships', function (Blueprint $table) {
            TenantTable::columns($table);
            $table->foreignId('user_id')->constrained('users');
            $table->enum('status', ['active', 'inactive'])->default('active');
            // Kept here, not on the person: one business must not see when they worked in another.
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id']);
        });
        DB::statement("insert into tenant_user_memberships (tenant_id, user_id, status, last_login_at, created_at, updated_at)
            select tenant_id, id, if(is_active, 'active', 'inactive'), last_login_at, created_at, updated_at from users");

        foreach (self::PEOPLE as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($name, $columns) {
                foreach ($columns as [$column]) {
                    $table->dropForeign("{$name}_{$column}_tenant_foreign");
                }
            });
            Schema::table($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as [$column, , $cascade]) {
                    TenantTable::linkToMember($table, $column, $cascade);
                }
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_tenant_id_id_unique');
            $table->dropColumn(['tenant_id', 'is_active', 'last_login_at']);
            $table->string('login_id', 32)->nullable()->unique()->after('name');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('People may be in several businesses by now, so this cannot be undone. Restore a backup instead.');
    }
};
