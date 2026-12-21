<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clock-in devices (HR part 3; paid add-on "clock_devices", owner 2026-12-20): face, fingerprint and card terminals —
 * Hikvision (ISAPI: the terminal posts each scan, or a server in the same building asks it), ZKTeco and lookalikes
 * (the ADMS / push protocol) — and a file of scans from any brand. Each scan is kept as it came (only the person's
 * number on the device and the time; never a fingerprint or a face), then turned into a clock-in or clock-out.
 *
 * Clock events now belong to the employee, so staff without a sign-in can clock in on a device: employee_id is added
 * and filled for every event so far (its sign-in's employee), and user_id may be empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            $t->string('clock_no', 32)->nullable(); // their number on the clock-in devices (the same on every device)
        });
        DB::statement('CREATE UNIQUE INDEX employees_tenant_clock_no_unique ON employees (tenant_id, clock_no) WHERE clock_no IS NOT NULL');

        Schema::table('attendance_events', function (Blueprint $t) {
            $t->foreignUuid('employee_id')->nullable()->constrained()->restrictOnDelete();
            $t->index(['employee_id', 'occurred_at']);
        });
        DB::statement('ALTER TABLE attendance_events ALTER COLUMN user_id DROP NOT NULL');
        // One-time fill of the new column; the table is otherwise append-only.
        DB::statement('ALTER TABLE attendance_events DISABLE TRIGGER attendance_events_append_only');
        DB::statement('UPDATE attendance_events a SET employee_id = e.id FROM employees e WHERE e.user_id = a.user_id AND a.employee_id IS NULL');
        DB::statement('ALTER TABLE attendance_events ENABLE TRIGGER attendance_events_append_only');

        Schema::create('clock_devices', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('branch_id')->constrained()->restrictOnDelete();
            $t->string('name', 80);
            $t->string('brand', 12);                      // hikvision | zkteco
            $t->string('connection', 8)->default('push'); // push (the device sends) | fetch (this server asks it) | both
            $t->string('serial_no', 64)->nullable();      // ZKTeco: how the device names itself (SN)
            $t->string('token', 40);                      // the secret in the address a Hikvision device posts to
            $t->string('host', 255)->nullable();          // fetch: the device's address in the building
            $t->unsignedInteger('port')->nullable();
            $t->string('username', 64)->nullable();
            $t->text('secret')->nullable();               // fetch: the device's password (encrypted)
            $t->string('allowed_ip', 64)->nullable();     // only take scans from this address (optional)
            $t->string('time_zone', 40)->nullable();      // when the device's clock is not the company's
            $t->string('kind_from', 8)->default('device'); // device (the in / out pressed, else the order) | order
            $t->string('status', 8)->default('waiting');  // waiting (not heard from yet) | ok | quiet | error | off
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('last_scan_at')->nullable();
            $t->string('last_error', 500)->nullable();
            $t->timestamp('fetched_until')->nullable();   // fetch: scans up to here are in
            $t->jsonb('info')->nullable();                // model, firmware, what the device said about itself
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->foreignUuid('archived_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $t->string('archive_reason')->nullable();
            $t->string('created_by_name');
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique('token');
            $t->unique('serial_no');
            $t->index(['tenant_id', 'is_active']);
            $t->index('branch_id');
        });

        Schema::create('clock_scans', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('device_id')->nullable()->constrained('clock_devices')->restrictOnDelete(); // empty: from a file
            $t->foreignUuid('branch_id')->constrained()->restrictOnDelete();
            $t->string('source', 10);                     // hikvision | zkteco | file
            $t->string('clock_no', 32);
            $t->string('name_on_device', 80)->nullable();
            $t->timestamp('occurred_at');
            $t->string('state', 12)->nullable();          // what the device said: in, out, break_out, break_in, ot_in, ot_out
            $t->string('verify', 12)->nullable();         // face, finger, card, pin, palm…
            $t->string('code', 24)->nullable();           // the device's own event code (Hikvision major/minor, ZKTeco status)
            $t->string('dedupe', 120);                    // the same scan sent twice is kept once
            $t->string('status', 8);                      // counted | unknown (no employee has the number) | repeat | ahead (device clock fast)
            $t->foreignUuid('employee_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignUuid('attendance_event_id')->nullable()->constrained('attendance_events')->restrictOnDelete();
            $t->string('file_name', 120)->nullable();
            $t->timestamp('received_at');
            $t->unique(['tenant_id', 'dedupe']);
            $t->index(['tenant_id', 'status', 'clock_no']);
            $t->index(['device_id', 'occurred_at']);
            $t->index('branch_id');
            $t->index('employee_id');
            $t->index('attendance_event_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clock_scans');
        Schema::dropIfExists('clock_devices');
        // Clock events of staff without a sign-in stay; user_id stays optional so none is lost.
        Schema::table('attendance_events', function (Blueprint $t) {
            $t->dropConstrainedForeignId('employee_id');
        });
        DB::statement('DROP INDEX IF EXISTS employees_tenant_clock_no_unique');
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn('clock_no'));
    }
};
