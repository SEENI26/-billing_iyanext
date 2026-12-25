<?php

use App\Modules\Tenancy\Database\TenantTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_runs', function (Blueprint $table) {
            TenantTable::columns($table);
            TenantTable::references($table, 'user_id', 'users');
            $table->string('kind', 20);
            $table->enum('status', ['checking', 'ready', 'importing', 'done', 'failed']);
            $table->string('file_path');
            $table->string('file_name');
            $table->json('ignored');
            $table->unsignedInteger('total');
            // Rows dealt with so far, so that a job that was stopped goes on from there.
            $table->unsignedInteger('position')->default(0);
            $table->unsignedInteger('new_count')->default(0);
            $table->unsignedInteger('exists_count')->default(0);
            $table->json('problems');
            $table->timestamps();
            $table->index(['tenant_id', 'user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_runs');
    }
};
