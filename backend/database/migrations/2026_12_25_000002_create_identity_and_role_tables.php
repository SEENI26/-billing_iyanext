<?php

use App\Modules\Tenancy\Database\TenantTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            TenantTable::columns($table);
            $table->string('name');
            // Unique across the platform: they are what a person signs in with.
            $table->string('email')->nullable()->unique();
            $table->string('mobile', 10)->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->enum('language', ['en', 'ta'])->default('en');
            $table->boolean('is_active')->default(true);
            $table->boolean('must_change_password')->default(false);
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            TenantTable::columns($table);
            $table->string('key', 60);
            $table->string('name', 100);
            $table->string('name_ta', 100)->nullable();
            $table->boolean('is_owner')->default(false);
            $table->json('permissions');
            $table->timestamps();
            $table->unique(['tenant_id', 'key']);
        });

        Schema::create('user_roles', function (Blueprint $table) {
            TenantTable::columns($table);
            TenantTable::references($table, 'user_id', 'users', cascade: true);
            TenantTable::references($table, 'role_id', 'roles');
            $table->unique(['tenant_id', 'user_id', 'role_id']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        foreach (['sessions', 'password_reset_tokens', 'user_roles', 'roles', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
