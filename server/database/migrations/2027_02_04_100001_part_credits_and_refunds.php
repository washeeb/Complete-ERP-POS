<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Credit notes for part of an invoice (a later price cut such as a volume rebate) or for no invoice at all (credit
 * on the account, outside VAT), credit kept for the customer's next invoices, and paying account credit back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('credit_notes', function (Blueprint $t) {
            $t->uuid('invoice_id')->nullable()->change();
            $t->string('kind', 12)->default('credit'); // credit | rebate
            $t->boolean('held')->default(false); // only for the customer's next invoices, not their older debts
        });

        Schema::create('customer_refunds', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->string('number', 40);
            $t->foreignUuid('customer_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('branch_id')->constrained()->restrictOnDelete();
            $t->string('method', 20); // cash | momo | bank | cheque
            $t->string('provider', 20)->nullable();
            $t->string('reference', 80)->nullable();
            $t->char('currency_code', 3);
            $t->bigInteger('amount_minor');
            $t->date('paid_on');
            $t->string('paid_by_name');
            $t->string('note')->nullable();
            $t->string('origin_node', 40);
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['tenant_id', 'number']);
            $t->index('customer_id');
            $t->index('branch_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_refunds');
        Schema::table('credit_notes', function (Blueprint $t) {
            $t->dropColumn(['kind', 'held']);
        });
    }
};
