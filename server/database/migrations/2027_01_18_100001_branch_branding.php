<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each branch's own brand (owner 2026-11-29), over its industry's and the company's: an optional trading name,
 * colour, menu colour, receipt-logo choice and images. Empty = its industry's, then the company's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $t) {
            $t->string('trading_name', 120)->nullable();
            $t->char('brand_color', 7)->nullable();
            $t->char('brand_menu_color', 7)->nullable();
            $t->boolean('brand_receipt_logo')->nullable(); // null = as its industry, then the company
        });
        Schema::table('brand_assets', function (Blueprint $t) {
            $t->foreignUuid('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $t->index('branch_id');
        });
        // One of each kind for the company, per industry, and per branch.
        DB::statement('DROP INDEX IF EXISTS brand_assets_kind_per_industry');
        DB::statement("CREATE UNIQUE INDEX brand_assets_kind_per_level ON brand_assets (tenant_id, kind, COALESCE(industry_id, '00000000-0000-0000-0000-000000000000'::uuid), COALESCE(branch_id, '00000000-0000-0000-0000-000000000000'::uuid))");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS brand_assets_kind_per_level');
        DB::table('brand_assets')->whereNotNull('branch_id')->delete();
        Schema::table('brand_assets', fn (Blueprint $t) => $t->dropConstrainedForeignId('branch_id'));
        DB::statement("CREATE UNIQUE INDEX brand_assets_kind_per_industry ON brand_assets (tenant_id, kind, COALESCE(industry_id, '00000000-0000-0000-0000-000000000000'::uuid))");
        Schema::table('branches', fn (Blueprint $t) => $t->dropColumn(['trading_name', 'brand_color', 'brand_menu_color', 'brand_receipt_logo']));
    }
};
