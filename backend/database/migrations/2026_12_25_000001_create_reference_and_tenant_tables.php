<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('states', function (Blueprint $table) {
            $table->id();
            $table->char('gst_code', 2)->unique();
            $table->string('name');
            $table->string('name_ta');
            $table->boolean('is_union_territory')->default(false);
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('name');
            $table->unsignedSmallInteger('trial_days')->default(14);
            $table->unsignedInteger('user_limit')->nullable();
            $table->boolean('includes_all_modules')->default(true);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('industries', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('name');
            $table->string('name_ta');
            $table->string('summary')->default('');
            $table->string('summary_ta')->default('');
            $table->string('icon', 40)->default('store');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('public_code', 20)->unique();
            $table->string('business_name');
            $table->string('owner_name');
            $table->string('mobile', 10);
            $table->string('email');
            $table->string('address', 500);
            $table->foreignId('state_id')->constrained('states');
            $table->string('district', 100);
            $table->char('pin_code', 6);
            $table->foreignId('industry_id')->constrained('industries');
            $table->foreignId('plan_id')->constrained('plans');
            $table->enum('gst_status', ['registered', 'composition', 'unregistered']);
            $table->char('gstin', 15)->nullable()->index();
            $table->string('logo_path')->nullable();
            $table->string('signature_path')->nullable();
            $table->unsignedTinyInteger('financial_year_start_month')->default(4);
            $table->enum('language', ['en', 'ta'])->default('en');
            $table->enum('status', ['trial', 'active', 'suspended', 'cancelled'])->default('trial')->index();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason', 500)->nullable();
            $table->boolean('support_access_enabled')->default(false);
            $table->unsignedInteger('config_version')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['tenants', 'industries', 'plans', 'states'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
