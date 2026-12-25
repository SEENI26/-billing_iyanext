<?php

namespace App\Modules\Tenancy\Database;

use Illuminate\Database\Schema\Blueprint;

/** The only way a business-owned table is defined. See spec section 5.1. */
class TenantTable
{
    public static function columns(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('tenant_id')->constrained('tenants');
        $table->unique(['tenant_id', 'id'], $table->getTable().'_tenant_id_id_unique');
    }

    /**
     * References another business-owned table on (tenant_id, id), so MySQL
     * itself refuses a row pointing at another business's record.
     */
    public static function references(Blueprint $table, string $column, string $on, bool $nullable = false, bool $cascade = false): void
    {
        $table->unsignedBigInteger($column)->nullable($nullable);
        $foreign = $table->foreign(['tenant_id', $column], "{$table->getTable()}_{$column}_tenant_foreign")
            ->references(['tenant_id', 'id'])->on($on);

        $cascade ? $foreign->cascadeOnDelete() : $foreign->restrictOnDelete();
    }

    /** Names a person. MySQL refuses anyone who is not in the same business. */
    public static function referencesMember(Blueprint $table, string $column, bool $nullable = false, bool $cascade = false): void
    {
        $table->unsignedBigInteger($column)->nullable($nullable);
        self::linkToMember($table, $column, $cascade);
    }

    public static function linkToMember(Blueprint $table, string $column, bool $cascade = false): void
    {
        $foreign = $table->foreign(['tenant_id', $column], "{$table->getTable()}_{$column}_tenant_foreign")
            ->references(['tenant_id', 'user_id'])->on('tenant_user_memberships');
        $cascade ? $foreign->cascadeOnDelete() : $foreign->restrictOnDelete();
    }
}
