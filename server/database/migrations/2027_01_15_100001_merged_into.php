<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A record merged into another (a duplicate product, supplier, customer or category) points at the one it was merged
 * into. Its history stays on it (posted documents never change); lookups and its page lead to the kept record.
 */
return new class extends Migration
{
    private const TABLES = ['products', 'suppliers', 'customers', 'categories'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->foreignUuid('merged_into_id')->nullable()->constrained($table)->nullOnDelete();
                $t->index('merged_into_id');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropConstrainedForeignId('merged_into_id'));
        }
    }
};
