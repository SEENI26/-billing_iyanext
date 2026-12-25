<?php

use App\Modules\Tenancy\Database\TenantTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitations', function (Blueprint $table) {
            TenantTable::columns($table);
            $table->string('name');
            $table->string('email');
            $table->string('mobile', 10)->nullable();
            $table->string('login_id', 32)->nullable();
            $table->string('language', 2)->default('en');
            // An owner is invited before the business has any roles.
            $table->boolean('is_owner')->default(false);
            TenantTable::references($table, 'role_id', 'roles', nullable: true);
            // Only the hash of the link. Empty until it is first sent.
            $table->char('token_hash', 64)->nullable()->unique();
            $table->timestamp('expires_at')->nullable();
            // Empty when the email could not be handed over.
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            TenantTable::referencesMember($table, 'user_id', nullable: true);
            $table->timestamps();
            $table->index(['tenant_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
    }
};
