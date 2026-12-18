<?php

use App\Domain\Finance\ChartTemplate;
use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Logistics (owner 2026-12-18), part 1: delivery zones, deliveries (one address each) and runs (a rider's trip with
// several deliveries). Cash taken at the door sits in "Cash with delivery riders" until the rider hands it in.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_zones', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('branch_id')->index()->constrained()->restrictOnDelete();
            $t->string('name', 80);
            $t->jsonb('areas')->default('[]'); // names of places in it, matched against the address
            $t->unsignedInteger('minutes')->nullable(); // usual time from the branch to the door
            $t->boolean('is_active')->default(true);
            $t->timestampTz('archived_at')->nullable();
            $t->foreignUuid('archived_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $t->string('archive_reason')->nullable();
            $t->string('origin_node', 20)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX delivery_zones_name ON delivery_zones (branch_id, lower(name))');

        Schema::create('delivery_runs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('branch_id')->constrained()->restrictOnDelete();
            $t->string('number', 40);
            $t->foreignUuid('rider_id')->index()->constrained('users')->restrictOnDelete();
            $t->string('rider_name');
            $t->string('vehicle_no', 30)->nullable();
            $t->string('status', 12); // planned | out | back | closed | cancelled
            $t->timestampTz('started_at')->nullable();
            $t->timestampTz('finished_at')->nullable();
            $t->bigInteger('cash_expected_minor')->default(0);
            $t->bigInteger('cash_counted_minor')->nullable();
            $t->timestampTz('settled_at')->nullable();
            $t->foreignUuid('settled_by')->nullable()->index()->constrained('users')->restrictOnDelete();
            $t->string('settled_by_name')->nullable();
            $t->string('note', 500)->nullable();
            $t->string('created_by_name');
            $t->string('origin_node', 20)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['tenant_id', 'number']);
            $t->index(['branch_id', 'status']);
        });

        Schema::create('delivery_jobs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('branch_id')->constrained()->restrictOnDelete();
            $t->string('number', 40);
            $t->string('source_type', 20); // sales_order | delivery | errand
            $t->uuid('source_id')->nullable()->index();
            $t->string('source_number', 40)->nullable();
            $t->string('contact_name', 120);
            $t->string('contact_phone', 30)->nullable();
            $t->string('address');
            $t->string('landmark')->nullable();
            $t->foreignUuid('zone_id')->nullable()->index()->constrained('delivery_zones')->restrictOnDelete();
            $t->jsonb('items')->default('[]');
            $t->unsignedInteger('packages')->default(1);
            $t->bigInteger('collect_minor')->default(0); // to take at the door
            $t->timestampTz('promised_at')->nullable();
            $t->string('note', 500)->nullable();
            $t->string('status', 12); // waiting | planned | out | delivered | failed | cancelled
            $t->foreignUuid('run_id')->nullable()->constrained('delivery_runs')->restrictOnDelete();
            $t->unsignedInteger('sequence')->nullable();
            $t->unsignedInteger('attempts')->default(0);
            $t->string('code', 6)->nullable(); // the customer's delivery code; gone once used
            $t->unsignedInteger('code_tries')->default(0);
            $t->timestampTz('out_at')->nullable();
            $t->timestampTz('done_at')->nullable();
            $t->string('received_by', 120)->nullable();
            $t->string('photo_path')->nullable();
            $t->string('signature_path')->nullable();
            $t->boolean('code_ok')->default(false);
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->string('paid_method', 12)->nullable(); // cash | momo
            $t->string('paid_reference', 80)->nullable();
            $t->bigInteger('collected_minor')->default(0);
            $t->string('reason')->nullable(); // why it failed or was cancelled
            $t->string('created_by_name');
            $t->string('origin_node', 20)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['tenant_id', 'number']);
            $t->index(['branch_id', 'status']);
            $t->index(['run_id', 'sequence']);
        });
        // One live delivery per document: pressing twice, or two people at once, cannot send the goods twice.
        DB::statement("CREATE UNIQUE INDEX delivery_jobs_one_live ON delivery_jobs (source_type, source_id) WHERE source_id IS NOT NULL AND status <> 'cancelled'");

        foreach (Tenant::all() as $tenant) {
            ChartTemplate::ensure($tenant);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_jobs');
        Schema::dropIfExists('delivery_runs');
        Schema::dropIfExists('delivery_zones');
    }
};
