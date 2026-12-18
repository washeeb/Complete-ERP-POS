<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Logistics part 4 (2026-12-18): the vehicles that deliver, their papers and fuel, and outside couriers. Servicing stays
 * in the service desk: a vehicle points at its equipment record there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_vehicles', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('branch_id')->index()->constrained()->restrictOnDelete();
            $t->string('reg_no', 30);
            $t->string('name', 80)->nullable(); // "Blue Boxer"
            $t->string('kind', 12)->default('motorbike');
            $t->string('fuel', 10)->default('petrol');
            $t->unsignedInteger('odometer_km')->nullable(); // the highest reading so far
            $t->foreignUuid('asset_id')->nullable()->index()->constrained('maintenance_assets')->nullOnDelete();
            $t->timestampTz('archived_at')->nullable();
            $t->foreignUuid('archived_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $t->string('archive_reason')->nullable();
            $t->string('origin_node', 20)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['tenant_id', 'reg_no']);
        });

        Schema::create('vehicle_papers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('vehicle_id')->index()->constrained('delivery_vehicles')->cascadeOnDelete();
            $t->string('kind', 12);
            $t->string('number', 80)->nullable();
            $t->date('starts_on');
            $t->date('expires_on')->index();
            $t->bigInteger('cost_minor')->default(0); // spread over the days it covers in the cost per km
            $t->string('alerted', 8)->nullable(); // soon | expired: told once each
            $t->string('origin_node', 20)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        });

        Schema::create('fuel_logs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('vehicle_id')->constrained('delivery_vehicles')->restrictOnDelete();
            $t->date('filled_on');
            $t->decimal('litres', 10, 2);
            $t->bigInteger('amount_minor');
            $t->unsignedInteger('odometer_km');
            $t->foreignUuid('expense_claim_id')->nullable()->index()->constrained()->nullOnDelete(); // paid from someone's pocket
            $t->string('note')->nullable();
            $t->string('by_name');
            $t->string('origin_node', 20)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->index(['vehicle_id', 'filled_on']);
        });

        Schema::create('delivery_couriers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('branch_id')->index()->constrained()->restrictOnDelete();
            $t->string('name', 120);
            $t->string('phone', 30)->nullable();
            $t->bigInteger('charge_minor')->default(0); // per delivery
            $t->foreignUuid('supplier_id')->nullable()->index()->constrained()->nullOnDelete(); // who sends the bill
            $t->timestampTz('archived_at')->nullable();
            $t->foreignUuid('archived_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $t->string('archive_reason')->nullable();
            $t->string('origin_node', 20)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        });

        Schema::table('delivery_runs', function (Blueprint $t) {
            $t->foreignUuid('rider_id')->nullable()->change(); // an outside courier has no sign-in
            $t->foreignUuid('courier_id')->nullable()->index()->constrained('delivery_couriers')->restrictOnDelete();
            $t->bigInteger('courier_charge_minor')->default(0);
            $t->foreignUuid('vehicle_id')->nullable()->index()->constrained('delivery_vehicles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('delivery_runs', function (Blueprint $t) {
            $t->dropConstrainedForeignId('courier_id');
            $t->dropConstrainedForeignId('vehicle_id');
            $t->dropColumn('courier_charge_minor');
        });
        foreach (['delivery_couriers', 'fuel_logs', 'vehicle_papers', 'delivery_vehicles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
