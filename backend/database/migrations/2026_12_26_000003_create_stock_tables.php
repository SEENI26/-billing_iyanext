<?php

use App\Modules\Tenancy\Database\TenantTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One per business for now. Phase 3 adds more without changing the ledger.
        Schema::create('locations', function (Blueprint $table) {
            TenantTable::columns($table);
            $table->string('name', 100);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            TenantTable::columns($table);
            TenantTable::references($table, 'location_id', 'locations');
            TenantTable::references($table, 'product_id', 'products');
            $table->decimal('quantity', 14, 3)->default(0);
            $table->decimal('average_cost', 18, 6)->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'location_id', 'product_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            TenantTable::columns($table);
            TenantTable::references($table, 'location_id', 'locations');
            TenantTable::references($table, 'product_id', 'products');
            $table->string('kind', 20);
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 18, 6);
            $table->decimal('balance_after', 14, 3);
            $table->decimal('average_after', 18, 6);
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            TenantTable::references($table, 'reverses_id', 'stock_movements', nullable: true);
            TenantTable::references($table, 'user_id', 'users', nullable: true);
            $table->date('happened_on');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['tenant_id', 'reverses_id']);
            $table->index(['tenant_id', 'product_id', 'id']);
            $table->index(['tenant_id', 'source_type', 'source_id']);
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            TenantTable::columns($table);
            $table->string('reason', 20);
            $table->string('note', 500)->nullable();
            $table->date('adjusted_on');
            $table->enum('status', ['waiting', 'applied', 'rejected']);
            TenantTable::references($table, 'created_by', 'users');
            TenantTable::references($table, 'decided_by', 'users', nullable: true);
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            // Made by the screen once per form, so pressing Save twice saves once.
            $table->uuid('client_key');
            $table->timestamps();
            $table->unique(['tenant_id', 'client_key']);
            $table->index(['tenant_id', 'status', 'id']);
        });

        Schema::create('stock_adjustment_lines', function (Blueprint $table) {
            TenantTable::columns($table);
            TenantTable::references($table, 'stock_adjustment_id', 'stock_adjustments', cascade: true);
            TenantTable::references($table, 'product_id', 'products');
            $table->decimal('change', 14, 3);
            $table->decimal('counted', 14, 3)->nullable();
            $table->decimal('system_quantity', 14, 3);
        });
    }

    public function down(): void
    {
        foreach (['stock_adjustment_lines', 'stock_adjustments', 'stock_movements', 'stock_balances', 'locations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
