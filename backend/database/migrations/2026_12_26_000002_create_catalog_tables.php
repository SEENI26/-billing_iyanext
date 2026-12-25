<?php

use App\Modules\Tenancy\Database\TenantTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            TenantTable::columns($table);
            TenantTable::references($table, 'parent_id', 'product_categories', nullable: true);
            $table->string('name', 100);
            // A unique key ignores rows with an empty parent, so the top level gets a 0 of its own.
            $table->unsignedBigInteger('parent_key')->storedAs('coalesce(parent_id, 0)');
            $table->timestamps();
            $table->unique(['tenant_id', 'parent_key', 'name']);
        });

        Schema::create('brands', function (Blueprint $table) {
            TenantTable::columns($table);
            $table->string('name', 100);
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('units', function (Blueprint $table) {
            TenantTable::columns($table);
            $table->string('name', 30);
            $table->string('gst_code', 3)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('products', function (Blueprint $table) {
            TenantTable::columns($table);
            $table->string('name', 200);
            $table->string('code', 60)->nullable();
            $table->string('barcode', 60)->nullable();
            TenantTable::references($table, 'category_id', 'product_categories', nullable: true);
            TenantTable::references($table, 'subcategory_id', 'product_categories', nullable: true);
            TenantTable::references($table, 'brand_id', 'brands', nullable: true);
            TenantTable::references($table, 'unit_id', 'units');
            $table->boolean('is_service')->default(false);
            $table->string('hsn_sac', 8)->nullable();
            // Empty means "not set", which is not the same as 0%.
            $table->decimal('gst_rate', 5, 2)->nullable();
            $table->decimal('purchase_price', 14, 4)->nullable();
            $table->decimal('selling_price', 14, 4);
            $table->decimal('mrp', 14, 4)->nullable();
            $table->decimal('min_stock', 14, 3)->nullable();
            $table->decimal('max_stock', 14, 3)->nullable();
            $table->string('image_path')->nullable();
            $table->json('attributes');
            $table->string('search_text', 1000)->default('');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
            // Not unique: one barcode is often on the shelf at two MRPs.
            $table->index(['tenant_id', 'barcode']);
            $table->index(['tenant_id', 'is_active', 'name']);
        });

        Schema::create('product_suppliers', function (Blueprint $table) {
            TenantTable::columns($table);
            TenantTable::references($table, 'product_id', 'products', cascade: true);
            TenantTable::references($table, 'supplier_id', 'suppliers');
            $table->string('supplier_code', 60)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'product_id', 'supplier_id']);
        });
    }

    public function down(): void
    {
        foreach (['product_suppliers', 'products', 'units', 'brands', 'product_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
