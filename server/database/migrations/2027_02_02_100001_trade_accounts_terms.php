<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retail & Wholesale part 1 (2026-12-18): trade tiers, trade accounts and mixed-carton deals. An order line keeps the
 * price agreed (unit_price_minor, as before) and now also the list price it came from and why it is lower.
 */
return new class extends Migration
{
    public function up(): void
    {
        $archive = function (Blueprint $t): void {
            $t->timestampTz('archived_at')->nullable();
            $t->foreignUuid('archived_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $t->string('archive_reason')->nullable();
            $t->string('origin_node', 40)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        };

        Schema::create('trade_tiers', function (Blueprint $t) use ($archive) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->string('name', 60);
            $t->foreignUuid('price_list_id')->nullable()->index()->constrained()->nullOnDelete(); // for customers with no list of their own
            $t->unsignedInteger('discount_bp')->default(0);
            $t->bigInteger('min_order_minor')->nullable();
            $archive($t);
            $t->unique(['tenant_id', 'name']);
        });

        Schema::create('trade_accounts', function (Blueprint $t) use ($archive) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('customer_id')->unique()->constrained()->restrictOnDelete();
            $t->foreignUuid('tier_id')->nullable()->index()->constrained('trade_tiers')->nullOnDelete();
            $t->foreignUuid('rep_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $t->bigInteger('min_order_minor')->nullable(); // null: the tier's; 0: none
            $t->string('order_note')->nullable(); // "deliver before 10, back gate"
            $archive($t);
        });

        Schema::create('trade_deals', function (Blueprint $t) use ($archive) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->index()->constrained()->restrictOnDelete();
            $t->string('name', 80);
            $t->string('count_in', 8)->default('pack'); // pack: cartons and other packs | base: pieces, whatever the unit
            $t->json('steps'); // [{"from": 10, "bp": 500}]
            $t->json('product_ids')->nullable();
            $t->json('category_ids')->nullable();
            $t->json('tier_ids')->nullable(); // empty: every trade account
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $archive($t);
        });

        Schema::table('customer_order_lines', function (Blueprint $t) {
            $t->bigInteger('list_price_minor')->nullable();
            $t->string('terms_note', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customer_order_lines', fn (Blueprint $t) => $t->dropColumn(['list_price_minor', 'terms_note']));
        Schema::dropIfExists('trade_deals');
        Schema::dropIfExists('trade_accounts');
        Schema::dropIfExists('trade_tiers');
    }
};
