<?php

use App\Domain\Messaging\Templates;
use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Logistics part 3 (2026-12-18): what a delivery costs per zone, the times customers can choose, the customer's own
 * tracking page, and the last place a rider was seen while a run is on the road (one position, no history).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_zones', function (Blueprint $t) {
            $t->bigInteger('fee_minor')->default(0);
            $t->bigInteger('free_over_minor')->nullable(); // goods of this much or more: delivered free
        });

        Schema::create('delivery_slots', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('branch_id')->index()->constrained()->restrictOnDelete();
            $t->jsonb('days'); // 1 Monday … 7 Sunday
            $t->string('starts_at', 5); // local time at the branch, "14:00"
            $t->string('ends_at', 5);
            $t->unsignedInteger('cutoff_minutes')->default(60); // order at least this long before it starts
            $t->unsignedInteger('capacity')->nullable(); // most deliveries in one slot
            $t->boolean('is_active')->default(true);
            $t->string('origin_node', 20)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        });

        Schema::table('delivery_jobs', function (Blueprint $t) {
            $t->timestampTz('slot_start')->nullable();
            $t->timestampTz('slot_end')->nullable();
            $t->string('track_token', 40)->nullable()->unique(); // the customer's link; not guessable
            $t->index(['branch_id', 'slot_start']);
        });

        Schema::table('delivery_runs', function (Blueprint $t) {
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->timestampTz('seen_at')->nullable();
        });

        foreach (Tenant::all() as $tenant) {
            Templates::seed($tenant);
        }
    }

    public function down(): void
    {
        Schema::table('delivery_runs', fn (Blueprint $t) => $t->dropColumn(['lat', 'lng', 'seen_at']));
        Schema::table('delivery_jobs', function (Blueprint $t) {
            $t->dropIndex(['branch_id', 'slot_start']);
            $t->dropColumn(['slot_start', 'slot_end', 'track_token']);
        });
        Schema::dropIfExists('delivery_slots');
        Schema::table('delivery_zones', fn (Blueprint $t) => $t->dropColumn(['fee_minor', 'free_over_minor']));
    }
};
