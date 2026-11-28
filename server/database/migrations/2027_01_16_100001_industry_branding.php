<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each industry's own brand (owner 2026-11-28): an optional trading name, colour, menu colour, receipt-logo choice and
 * logos. Empty = the company's. The legal name and TIN on receipts and invoices stay the company's (or its legal
 * entity's), as the law asks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('industries', function (Blueprint $t) {
            $t->string('trading_name', 120)->nullable();
            $t->char('brand_color', 7)->nullable();
            $t->char('brand_menu_color', 7)->nullable();
            $t->boolean('brand_receipt_logo')->nullable(); // null = as the company
        });
        Schema::table('brand_assets', function (Blueprint $t) {
            $t->foreignUuid('industry_id')->nullable()->constrained('industries')->cascadeOnDelete();
            $t->index('industry_id');
            $t->dropUnique(['tenant_id', 'kind']);
        });
        // One of each kind for the company, and one of each per industry.
        DB::statement("CREATE UNIQUE INDEX brand_assets_kind_per_industry ON brand_assets (tenant_id, kind, COALESCE(industry_id, '00000000-0000-0000-0000-000000000000'::uuid))");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS brand_assets_kind_per_industry');
        DB::table('brand_assets')->whereNotNull('industry_id')->delete();
        Schema::table('brand_assets', function (Blueprint $t) {
            $t->dropConstrainedForeignId('industry_id');
            $t->unique(['tenant_id', 'kind']);
        });
        Schema::table('industries', fn (Blueprint $t) => $t->dropColumn(['trading_name', 'brand_color', 'brand_menu_color', 'brand_receipt_logo']));
    }
};
