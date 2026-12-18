<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The prescription behind an online order for prescription-only medicines (owner decision 2026-12-18): what the customer
 * sent, and what the pharmacist read from it before accepting the order. Pharmacists may now see online orders.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_prescriptions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('branch_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('sales_order_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignUuid('customer_id')->nullable()->index()->constrained()->nullOnDelete(); // the patient, once accepted
            $t->string('status', 20)->default('waiting');
            $t->jsonb('files'); // [{path, mime, name}] on the private disk
            $t->string('prescriber_name')->nullable();
            $t->string('prescriber_reg_no', 60)->nullable();
            $t->string('facility')->nullable();
            $t->string('reference', 60)->nullable();
            $t->date('issued_on')->nullable();
            $t->string('pharmacist_name')->nullable();
            $t->uuid('pharmacist_id')->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->jsonb('warnings')->nullable();
            $t->timestamps();
        });
        // No foreign key: prescriptions are copied to branch servers, which do not hold online orders.
        Schema::table('prescriptions', fn (Blueprint $t) => $t->uuid('sales_order_id')->nullable()->index());

        foreach (DB::table('roles')->whereIn('key', ['pharmacist', 'superintendent_pharmacist'])->pluck('id') as $role) {
            if (DB::table('permissions')->where('key', 'orders.view')->exists()) {
                DB::table('permission_role')->insertOrIgnore(['role_id' => $role, 'permission_key' => 'orders.view']);
            }
        }
    }

    public function down(): void
    {
        Schema::table('prescriptions', fn (Blueprint $t) => $t->dropColumn('sales_order_id'));
        Schema::dropIfExists('online_prescriptions');
    }
};
