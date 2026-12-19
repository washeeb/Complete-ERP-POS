<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retail & Wholesale part 2 (2026-12-18): pick lists that gather several orders and walk the store bin by bin, the
 * cartons and pallets they are packed in, and back-orders. An order line now also records what was let go undelivered
 * ("close the rest"), so it is no longer waiting for it; a trade account says whether the customer takes back-orders.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pick_lists', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->string('number', 40);
            $t->foreignUuid('branch_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('warehouse_id')->index()->constrained()->restrictOnDelete();
            $t->string('status', 12); // picking → packing → done | cancelled
            $t->foreignUuid('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $t->string('created_by_name');
            $t->string('picked_by_name')->nullable();
            $t->timestampTz('picked_at')->nullable();
            $t->string('done_by_name')->nullable();
            $t->timestampTz('done_at')->nullable();
            $t->jsonb('packages')->default('[]'); // [{"no": 1, "kind": "carton", "order_id": "…", "weight": "12.5", "lines": {"<order line id>": "2"}}]
            $t->jsonb('deliveries')->default('[]'); // the delivery note numbers it made
            $t->string('note')->nullable();
            $t->string('cancel_reason')->nullable();
            $t->string('origin_node', 40)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['tenant_id', 'number']);
        });

        Schema::create('pick_list_lines', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('pick_list_id')->index()->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('line_no');
            $t->foreignUuid('customer_order_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('customer_order_line_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('product_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('product_uom_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('bin_id')->nullable()->index()->constrained()->restrictOnDelete(); // null: the store does not use bins
            $t->string('sku', 40);
            $t->string('name', 160);
            $t->string('uom_code', 10);
            $t->decimal('factor', 18, 6);
            $t->decimal('qty', 18, 3); // to pick, in the order line's unit
            $t->decimal('picked_qty', 18, 3)->nullable(); // what was found; null until picking is done
        });

        Schema::table('customer_order_lines', function (Blueprint $t) {
            $t->decimal('closed_qty', 18, 3)->default(0); // let go undelivered: no longer owed to the customer
        });

        Schema::table('trade_accounts', function (Blueprint $t) {
            $t->boolean('backorders')->default(true); // false: what cannot be delivered now is let go
        });
    }

    public function down(): void
    {
        Schema::table('trade_accounts', fn (Blueprint $t) => $t->dropColumn('backorders'));
        Schema::table('customer_order_lines', fn (Blueprint $t) => $t->dropColumn('closed_qty'));
        Schema::dropIfExists('pick_list_lines');
        Schema::dropIfExists('pick_lists');
    }
};
