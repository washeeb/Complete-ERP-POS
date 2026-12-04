<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Why a counted quantity is short or over (owner 2026-12-03): a reason from a fixed list and an optional note on each
 * stock count line, with who gave it. A line with a difference cannot be posted without a reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_count_lines', function (Blueprint $t) {
            $t->string('reason', 20)->nullable(); // StockCountLine::REASONS
            $t->string('reason_note', 500)->nullable();
            $t->string('reason_by_name')->nullable();
            $t->timestamp('reason_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('stock_count_lines', fn (Blueprint $t) => $t->dropColumn(['reason', 'reason_note', 'reason_by_name', 'reason_at']));
    }
};
