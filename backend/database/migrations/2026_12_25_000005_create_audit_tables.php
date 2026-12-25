<?php

use App\Modules\Tenancy\Database\TenantTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $entry = function (Blueprint $table) {
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('action', 80);
            $table->string('entity_type', 60)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at');
        };

        Schema::create('audit_logs', function (Blueprint $table) use ($entry) {
            TenantTable::columns($table);
            $table->enum('actor_type', ['user', 'platform', 'system']);
            $entry($table);
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('platform_audit_logs', function (Blueprint $table) use ($entry) {
            $table->id();
            $entry($table);
            // A plain note of which business it concerned, kept even if that business is removed.
            $table->unsignedBigInteger('about_business_id')->nullable()->index();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_audit_logs');
        Schema::dropIfExists('audit_logs');
    }
};
