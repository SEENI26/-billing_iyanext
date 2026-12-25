<?php

use App\Modules\Tenancy\Database\TenantTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['customers' => ['billing_address', 'shipping_address'], 'suppliers' => ['address']] as $name => $addresses) {
            Schema::create($name, function (Blueprint $table) use ($addresses) {
                TenantTable::columns($table);
                $table->string('name', 200);
                $table->string('mobile', 10)->nullable();
                $table->string('gstin', 15)->nullable();
                foreach ($addresses as $address) {
                    $table->string($address, 500)->nullable();
                }
                $table->char('state_code', 2)->nullable();
                $table->char('pin_code', 6)->nullable();
                $table->json('attributes');
                $table->string('search_text', 700)->default('');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->index(['tenant_id', 'is_active', 'name']);
                $table->index(['tenant_id', 'mobile']);
                $table->index(['tenant_id', 'gstin']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('customers');
    }
};
