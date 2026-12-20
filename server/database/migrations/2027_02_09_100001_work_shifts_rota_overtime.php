<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Working hours (owner 2026-12-20): work shifts (also over midnight), fixed weeks for a person or a department, a rota per
 * branch, public holidays, overtime that a manager approves before payroll pays it, and lateness and absence.
 *
 * Months whose payroll was already approved paid their overtime without this approval: those days are settled
 * (attendance_rules.rules.overtime_from), so nobody can approve and pay them a second time.
 */
return new class extends Migration
{
    public function up(): void
    {
        $base = function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
        };
        $end = function (Blueprint $t, bool $archive = false) {
            if ($archive) {
                $t->timestamp('archived_at')->nullable();
                $t->foreignUuid('archived_by')->nullable()->index()->constrained('users')->nullOnDelete();
                $t->string('archive_reason')->nullable();
            }
            $t->string('origin_node', 20)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        };

        Schema::create('work_shifts', function (Blueprint $t) use ($base, $end) {
            $base($t);
            $t->string('name', 60);
            $t->string('colour', 12)->default('brand');
            $t->jsonb('versions'); // [{from: date|null, starts_at, ends_at, break_minutes}]: new times count from a date, the past keeps its own
            $end($t, true);
            $t->unique(['tenant_id', 'name']);
        });
        Schema::create('work_patterns', function (Blueprint $t) use ($base, $end) {
            $base($t);
            $t->string('name', 60);
            $t->jsonb('versions'); // [{from: date|null, days: {1..7: work_shift_id|null}}]
            $end($t, true);
            $t->unique(['tenant_id', 'name']);
        });
        // Who works which fixed week, from a date on. The person's own comes before their department's; a person's line
        // without a week means "as the department again".
        Schema::create('work_pattern_assignments', function (Blueprint $t) use ($base, $end) {
            $base($t);
            $t->foreignUuid('work_pattern_id')->nullable()->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('employee_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignUuid('department_id')->nullable()->constrained()->restrictOnDelete();
            $t->date('starts_on');
            $end($t);
            $t->index('tenant_id');
            $t->unique(['employee_id', 'starts_on']);
            $t->unique(['department_id', 'starts_on']);
        });
        Schema::create('rota_entries', function (Blueprint $t) use ($base, $end) {
            $base($t);
            $t->foreignUuid('employee_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('branch_id')->constrained()->restrictOnDelete();
            $t->date('work_date');
            $t->foreignUuid('work_shift_id')->nullable()->index()->constrained()->restrictOnDelete(); // null = day off
            $t->timestamp('published_at')->nullable(); // staff see it, and lateness counts, from then
            $end($t);
            $t->index('tenant_id');
            $t->unique(['employee_id', 'work_date']);
            $t->index(['branch_id', 'work_date']);
        });
        // Changes to the holiday calendar (Ghana's fixed dates are known by themselves): an added day such as Eid, another
        // name, or a day this company works as usual.
        Schema::create('public_holidays', function (Blueprint $t) use ($base, $end) {
            $base($t);
            $t->date('holiday_date');
            $t->string('name', 80);
            $t->boolean('is_holiday')->default(true);
            $end($t);
            $t->unique(['tenant_id', 'holiday_date']);
        });
        Schema::create('attendance_rules', function (Blueprint $t) use ($base, $end) {
            $base($t);
            $t->jsonb('rules');
            $end($t);
            $t->unique('tenant_id');
        });
        Schema::create('overtime_approvals', function (Blueprint $t) use ($base, $end) {
            $base($t);
            $t->foreignUuid('employee_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('branch_id')->index()->constrained()->restrictOnDelete();
            $t->date('work_date');
            $t->string('kind', 8); // normal, rest, holiday
            $t->unsignedInteger('worked_centi'); // the overtime worked when it was decided, in hundredths of an hour
            $t->unsignedInteger('approved_centi');
            $t->string('status', 10); // approved, refused
            $t->string('note')->nullable();
            $t->uuid('decided_by')->nullable();
            $t->string('decided_by_name');
            $t->timestamp('decided_at');
            $t->foreignUuid('payroll_run_id')->nullable()->index()->constrained()->restrictOnDelete(); // the approved payroll that paid it
            $end($t);
            $t->index('tenant_id');
            $t->unique(['employee_id', 'work_date']);
        });
        Schema::create('attendance_deductions', function (Blueprint $t) use ($base, $end) {
            $base($t);
            $t->foreignUuid('payroll_run_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('employee_id')->index()->constrained()->restrictOnDelete();
            $t->string('kind', 8); // late, absent
            $t->string('decision', 10); // accepted, removed
            $t->unsignedInteger('minutes'); // what it was when decided; more than this asks again
            $t->string('decided_by_name');
            $end($t);
            $t->index('tenant_id');
            $t->unique(['payroll_run_id', 'employee_id', 'kind']);
        });
        Schema::table('payslips', fn (Blueprint $t) => $t->jsonb('attendance')->nullable()); // the overtime paid, what still waits, lateness and absence

        foreach (DB::table('payroll_runs')->whereIn('status', ['approved', 'paid'])->groupBy('tenant_id')->selectRaw('tenant_id, MAX(period_end) AS last')->get() as $r) {
            DB::table('attendance_rules')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $r->tenant_id, 'created_at' => now(), 'updated_at' => now(),
                'rules' => json_encode(['overtime_from' => date('Y-m-d', strtotime($r->last.' +1 day'))])]);
        }
    }

    public function down(): void
    {
        Schema::table('payslips', fn (Blueprint $t) => $t->dropColumn('attendance'));
        foreach (['attendance_deductions', 'overtime_approvals', 'attendance_rules', 'public_holidays', 'rota_entries', 'work_pattern_assignments', 'work_patterns', 'work_shifts'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
