<?php

use App\Domain\Messaging\Templates;
use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retail & Wholesale part 4 (2026-12-19): the trade portal, a paid add-on. People of a trade customer, added by staff,
 * sign in with a code sent to their phone or e-mail; orders they place say so; a mobile money payment they make is
 * kept with its customer and the payment it became.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_portal_contacts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('customer_id')->index()->constrained()->restrictOnDelete();
            $t->string('name', 120);
            $t->string('phone', 20)->nullable();
            $t->string('email', 160)->nullable();
            $t->timestampTz('last_signed_in_at')->nullable();
            $t->string('added_by_name', 120)->nullable();
            $t->timestampTz('archived_at')->nullable();
            $t->foreignUuid('archived_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $t->string('archive_reason')->nullable();
            $t->string('origin_node', 40)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        });

        Schema::table('trade_accounts', function (Blueprint $t) {
            // Where portal orders are supplied from (null: head office's first warehouse that sells).
            $t->foreignUuid('portal_warehouse_id')->nullable()->index()->constrained('warehouses')->nullOnDelete();
        });

        Schema::table('customer_orders', function (Blueprint $t) {
            $t->string('source', 12)->nullable(); // null: entered by staff | portal: placed by the customer
        });

        Schema::table('momo_charges', function (Blueprint $t) {
            $t->uuid('device_id')->nullable()->change(); // a customer paying from the portal has no till
            $t->foreignUuid('customer_id')->nullable()->index()->constrained()->restrictOnDelete();
            $t->json('invoice_ids')->nullable(); // the invoices the customer chose to settle
            $t->foreignUuid('customer_payment_id')->nullable()->index()->constrained()->restrictOnDelete();
        });

        foreach (Tenant::all() as $tenant) {
            Templates::seed($tenant);
        }
    }

    public function down(): void
    {
        Schema::table('momo_charges', function (Blueprint $t) {
            $t->dropConstrainedForeignId('customer_payment_id');
            $t->dropColumn('invoice_ids');
            $t->dropConstrainedForeignId('customer_id');
        });
        Schema::table('customer_orders', fn (Blueprint $t) => $t->dropColumn('source'));
        Schema::table('trade_accounts', fn (Blueprint $t) => $t->dropConstrainedForeignId('portal_warehouse_id'));
        Schema::dropIfExists('trade_portal_contacts');
    }
};
