<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Retail & Wholesale volume rebates: schemes (steps on what a trade customer buys in a month, quarter or year) and the rebates they earn. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_rebate_schemes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->string('name', 80);
            $t->string('period', 8)->default('quarter'); // month | quarter | year
            $t->json('steps'); // [{"from": 5000000, "bp": 100}] from = bought before tax, in minor units
            $t->json('product_ids')->nullable();
            $t->json('category_ids')->nullable();
            $t->json('tier_ids')->nullable(); // empty: every trade account
            $t->string('vat', 8)->default('lower'); // lower: part-credits on the invoices (GRA) | outside: credit on the account, no tax
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->timestampTz('archived_at')->nullable();
            $t->foreignUuid('archived_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $t->string('archive_reason')->nullable();
            $t->string('origin_node', 40)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['tenant_id', 'name']);
        });

        Schema::create('trade_rebates', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->string('number', 40)->nullable(); // given when issued
            $t->foreignUuid('scheme_id')->index()->constrained('trade_rebate_schemes')->restrictOnDelete();
            $t->foreignUuid('customer_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('branch_id')->index()->constrained()->restrictOnDelete();
            $t->date('period_start');
            $t->date('period_end');
            $t->bigInteger('base_minor'); // bought in the period, before tax
            $t->unsignedInteger('rate_bp');
            $t->bigInteger('amount_minor'); // the rebate before tax
            $t->bigInteger('tax_minor')->default(0);
            $t->bigInteger('total_minor')->default(0);
            $t->char('currency_code', 3);
            $t->string('vat', 8);
            $t->string('status', 12)->default('proposed'); // proposed | issued | cancelled
            $t->string('payout', 8)->nullable(); // credit | payout | goods
            $t->json('invoices'); // [{"id", "number", "base"}] what it was worked out on
            $t->json('credit_note_ids')->nullable();
            $t->foreignUuid('refund_id')->nullable()->index()->constrained('customer_refunds')->restrictOnDelete();
            $t->timestampTz('worked_out_at');
            $t->string('issued_by_name')->nullable();
            $t->timestampTz('issued_at')->nullable();
            $t->string('cancel_reason')->nullable();
            $t->string('origin_node', 40)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['tenant_id', 'number']);
            $t->unique(['scheme_id', 'customer_id', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_rebates');
        Schema::dropIfExists('trade_rebate_schemes');
    }
};
