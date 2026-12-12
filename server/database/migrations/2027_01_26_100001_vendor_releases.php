<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Licence server: the versions SyncLytics has released per product, published from the SES Licensing app; a check-in
// answer names the newest (ZionEX Zoe's "update available" notice, owner 2026-12-12). Plans now say which product
// they are for (a ZionEX Zoe plan carries Zoe's paid extras); existing plans are ZionEX ones.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_releases', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('product', 20);
            $t->string('number', 20); // 1.2.0
            $t->date('released_on');
            $t->text('notes')->nullable();
            $t->boolean('is_published')->default(false);
            $t->unsignedBigInteger('version')->default(1); // the sync version (Syncable)
            $t->timestamps();
            $t->unique(['product', 'number']);
            $t->index(['product', 'is_published']);
        });
        Schema::table('vendor_plans', fn (Blueprint $t) => $t->string('product', 20)->default('zionex'));
    }

    public function down(): void
    {
        Schema::table('vendor_plans', fn (Blueprint $t) => $t->dropColumn('product'));
        Schema::dropIfExists('vendor_releases');
    }
};
