<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('states', function (Blueprint $table) {
            // Not the same as being a union territory: those with their own legislature charge SGST.
            $table->boolean('uses_utgst')->default(false)->after('is_union_territory');
        });
        DB::table('states')->whereIn('gst_code', ['04', '26', '31', '35', '38'])->update(['uses_utgst' => true]);

        Schema::table('customers', function (Blueprint $table) {
            // Empty means no limit, which is not the same as 0.
            $table->decimal('credit_limit', 14, 2)->nullable()->after('pin_code');
        });
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('credit_limit'));
        Schema::table('states', fn (Blueprint $table) => $table->dropColumn('uses_utgst'));
    }
};
