<?php

use App\Domain\Finance\ChartTemplate;
use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Supplier invoices as they are printed (owner request 2026-12-19): whether VAT was charged at all, discounts and free
 * goods, the printed totals they must agree with, the early-payment discount, and corrections after posting. See
 * App\Domain\Purchasing\SupplierInvoiceMaths and App\Domain\Payables\PurchaseCorrections.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $t) {
            $t->string('invoice_tax_mode', 10)->nullable(); // none, added, included: how their last invoice showed VAT
            $t->unsignedInteger('early_discount_bp')->nullable(); // 200 = 2 % off when paid early
            $t->unsignedSmallInteger('early_discount_days')->nullable(); // … within this many days of the invoice
        });
        Schema::table('direct_purchases', function (Blueprint $t) {
            $t->string('tax_mode', 10)->default('added');
            $t->string('discount', 20)->nullable(); // as typed: "65.44" or "5%"
            $t->bigInteger('discount_minor')->default(0);
            $t->bigInteger('charges_minor')->default(0); // delivery and other charges on the invoice
            $t->bigInteger('printed_tax_minor')->nullable();
            $t->string('mismatch_reason')->nullable(); // why an approver let it through
        });
        Schema::table('direct_purchase_lines', function (Blueprint $t) {
            $t->decimal('free_qty', 18, 3)->default(0);
            $t->string('discount', 20)->nullable();
            $t->bigInteger('discount_minor')->default(0);
        });
        Schema::table('supplier_bills', function (Blueprint $t) {
            $t->string('tax_mode', 10)->default('added');
            $t->string('discount', 20)->nullable();
            $t->bigInteger('discount_minor')->default(0);
            $t->bigInteger('charges_minor')->default(0);
            $t->bigInteger('printed_total_minor')->nullable();
            $t->bigInteger('printed_tax_minor')->nullable();
            $t->foreignUuid('corrects_bill_id')->nullable()->constrained('supplier_bills')->restrictOnDelete();
            $t->index('corrects_bill_id');
        });
        Schema::table('supplier_bill_lines', function (Blueprint $t) {
            $t->bigInteger('price_minor')->nullable(); // per unit as printed (with or without tax, as the bill says)
            $t->decimal('free_qty', 18, 3)->default(0); // of qty, what came free
            $t->string('discount', 20)->nullable();
            $t->bigInteger('discount_minor')->default(0);
            $t->foreignUuid('tax_group_id')->nullable()->constrained('tax_groups')->nullOnDelete();
            $t->bigInteger('cost_change_minor')->default(0); // moves the stock's cost (a discount, free goods, a correction)
            $t->index('tax_group_id');
        });
        Schema::table('supplier_payments', function (Blueprint $t) {
            $t->bigInteger('discount_minor')->default(0); // taken for paying early
            $t->foreignUuid('corrects_payment_id')->nullable()->constrained('supplier_payments')->restrictOnDelete();
            $t->index('corrects_payment_id');
        });
        Schema::table('landed_costs', function (Blueprint $t) {
            $t->string('purpose', 10)->default('freight'); // freight; bill: a discount or correction on a supplier's bill
            $t->uuid('supplier_bill_id')->nullable(); // no foreign key: branches get landed costs, not bills
        });
        Schema::create('purchase_corrections', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('branch_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('supplier_bill_id')->constrained()->restrictOnDelete(); // the bill put right
            $t->foreignUuid('direct_purchase_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignUuid('correction_bill_id')->nullable()->constrained('supplier_bills')->restrictOnDelete();
            $t->foreignUuid('correction_payment_id')->nullable()->constrained('supplier_payments')->restrictOnDelete();
            $t->bigInteger('net_change_minor');
            $t->bigInteger('tax_change_minor');
            $t->bigInteger('total_change_minor');
            $t->bigInteger('paid_change_minor');
            $t->jsonb('before');
            $t->jsonb('after');
            $t->string('reason');
            $t->string('mismatch_reason')->nullable();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('created_by_name');
            $t->string('origin_node', 40)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            foreach (['tenant_id', 'branch_id', 'supplier_bill_id', 'direct_purchase_id', 'correction_bill_id', 'correction_payment_id', 'created_by'] as $c) {
                $t->index($c);
            }
        });

        DB::statement("UPDATE direct_purchases SET tax_mode = CASE WHEN prices_include_tax THEN 'included' ELSE 'added' END");
        DB::statement('UPDATE supplier_bill_lines SET price_minor = unit_cost_minor');
        // Bills made by direct purchases show the invoice's own prices, so a correction starts from what was typed.
        DB::statement('UPDATE supplier_bills b SET tax_mode = d.tax_mode, printed_total_minor = d.printed_total_minor FROM direct_purchases d WHERE d.supplier_bill_id = b.id');
        DB::statement('UPDATE supplier_bill_lines l SET price_minor = p.unit_price_minor, tax_group_id = p.tax_group_id
            FROM direct_purchases d JOIN direct_purchase_lines p ON p.direct_purchase_id = d.id WHERE d.supplier_bill_id = l.supplier_bill_id AND p.line_no = l.line_no');

        foreach (Tenant::all() as $tenant) {
            ChartTemplate::ensure($tenant); // "Discounts received from suppliers"
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_corrections');
        Schema::table('landed_costs', fn (Blueprint $t) => $t->dropColumn(['purpose', 'supplier_bill_id']));
        Schema::table('supplier_payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('corrects_payment_id');
            $t->dropColumn('discount_minor');
        });
        Schema::table('supplier_bill_lines', function (Blueprint $t) {
            $t->dropConstrainedForeignId('tax_group_id');
            $t->dropColumn(['price_minor', 'free_qty', 'discount', 'discount_minor', 'cost_change_minor']);
        });
        Schema::table('supplier_bills', function (Blueprint $t) {
            $t->dropConstrainedForeignId('corrects_bill_id');
            $t->dropColumn(['tax_mode', 'discount', 'discount_minor', 'charges_minor', 'printed_total_minor', 'printed_tax_minor']);
        });
        Schema::table('direct_purchase_lines', fn (Blueprint $t) => $t->dropColumn(['free_qty', 'discount', 'discount_minor']));
        Schema::table('direct_purchases', fn (Blueprint $t) => $t->dropColumn(['tax_mode', 'discount', 'discount_minor', 'charges_minor', 'printed_tax_minor', 'mismatch_reason']));
        Schema::table('suppliers', fn (Blueprint $t) => $t->dropColumn(['invoice_tax_mode', 'early_discount_bp', 'early_discount_days']));
    }
};
