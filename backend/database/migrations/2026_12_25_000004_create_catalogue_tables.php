<?php

use App\Modules\Tenancy\Database\TenantTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FIELD_TYPES = ['text', 'number', 'decimal', 'date', 'boolean', 'select', 'multiselect'];

    public function up(): void
    {
        $labels = function (Blueprint $table) {
            $table->string('label');
            $table->string('label_ta');
        };

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->json('value');
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('capabilities', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->string('description');
        });

        Schema::create('modules', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('name');
            $table->string('name_ta');
            $table->string('description', 500)->default('');
            $table->string('description_ta', 500)->default('');
            $table->string('group', 40);
            $table->boolean('is_core')->default(false);
            $table->boolean('requires_gstin')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('module_capabilities', function (Blueprint $table) {
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->string('capability_key', 60);
            $table->foreign('capability_key')->references('key')->on('capabilities');
            $table->primary(['module_id', 'capability_key']);
        });

        Schema::create('module_dependencies', function (Blueprint $table) {
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->foreignId('depends_on_id')->constrained('modules');
            $table->primary(['module_id', 'depends_on_id']);
        });

        Schema::create('module_permissions', function (Blueprint $table) use ($labels) {
            $table->id();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->string('action', 60);
            $labels($table);
            $table->boolean('is_special')->default(false);
            $table->unique(['module_id', 'action']);
        });

        Schema::create('menu_entries', function (Blueprint $table) use ($labels) {
            $table->id();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->string('screen', 60)->unique();
            $labels($table);
            $table->string('group', 40);
            $table->string('icon', 40)->default('circle');
            $table->string('permission', 120)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
        });

        Schema::create('module_columns', function (Blueprint $table) use ($labels) {
            $table->id();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->string('key', 60)->unique();
            $labels($table);
            $table->boolean('is_numeric')->default(false);
        });

        Schema::create('module_widgets', function (Blueprint $table) use ($labels) {
            $table->id();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->string('key', 60)->unique();
            $labels($table);
            $table->string('permission', 120)->nullable();
        });

        Schema::create('field_definitions', function (Blueprint $table) use ($labels) {
            $table->id();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->string('entity', 30);
            $table->string('key', 60);
            $labels($table);
            $table->enum('type', self::FIELD_TYPES);
            $table->json('options')->nullable();
            $table->json('rules')->nullable();
            $table->string('unit', 20)->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->boolean('is_searchable')->default(false);
            $table->boolean('show_in_list')->default(false);
            // column: a real column on the entity; attribute: kept in its JSON attributes
            $table->enum('storage', ['column', 'attribute'])->default('attribute');
            $table->string('permission', 120)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['entity', 'key']);
        });

        Schema::create('industry_modules', function (Blueprint $table) {
            $table->foreignId('industry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->boolean('on_by_default')->default(true);
            $table->primary(['industry_id', 'module_id']);
        });

        Schema::create('industry_document_layouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('industry_id')->constrained()->cascadeOnDelete();
            $table->string('document_type', 40)->default('default');
            $table->json('columns');
            $table->unique(['industry_id', 'document_type']);
        });

        Schema::create('industry_dashboard_layouts', function (Blueprint $table) {
            $table->foreignId('industry_id')->primary()->constrained()->cascadeOnDelete();
            $table->json('widgets');
        });

        Schema::create('plan_modules', function (Blueprint $table) {
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->primary(['plan_id', 'module_id']);
        });

        Schema::create('tenant_modules', function (Blueprint $table) {
            TenantTable::columns($table);
            $table->foreignId('module_id')->constrained();
            $table->boolean('enabled');
            $table->enum('set_by', ['industry', 'owner', 'platform']);
            $table->timestamps();
            $table->unique(['tenant_id', 'module_id']);
        });

        Schema::create('tenant_field_overrides', function (Blueprint $table) {
            TenantTable::columns($table);
            $table->foreignId('field_definition_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_hidden')->default(false);
            $table->boolean('is_required')->nullable();
            $table->string('label')->nullable();
            $table->string('label_ta')->nullable();
            $table->unsignedSmallInteger('sort_order')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'field_definition_id']);
        });

        Schema::create('tenant_custom_fields', function (Blueprint $table) use ($labels) {
            TenantTable::columns($table);
            $table->string('entity', 30);
            $table->string('key', 60);
            $labels($table);
            $table->enum('type', self::FIELD_TYPES);
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_hidden')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(900);
            $table->timestamps();
            $table->unique(['tenant_id', 'entity', 'key']);
        });

        Schema::create('tenant_settings', function (Blueprint $table) {
            TenantTable::columns($table);
            $table->string('group', 60);
            $table->json('value');
            $table->timestamps();
            $table->unique(['tenant_id', 'group']);
        });
    }

    public function down(): void
    {
        foreach (['tenant_settings', 'tenant_custom_fields', 'tenant_field_overrides', 'tenant_modules', 'plan_modules', 'industry_dashboard_layouts', 'industry_document_layouts', 'industry_modules', 'field_definitions', 'module_widgets', 'module_columns', 'menu_entries', 'module_permissions', 'module_dependencies', 'module_capabilities', 'modules', 'capabilities', 'platform_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
