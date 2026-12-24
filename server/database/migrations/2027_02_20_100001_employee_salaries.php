<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Basic salary by the month it starts, so a rise is entered once and the history stays. Replaces the one figure on the employee. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_salaries', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('employee_id')->constrained()->restrictOnDelete();
            $t->date('starts_on'); // the first day of a month
            $t->bigInteger('amount_minor'); // basic, per month
            $t->string('reason')->nullable();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('created_by_name')->nullable();
            $t->string('origin_node', 20)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['employee_id', 'starts_on']);
            $t->index('tenant_id');
            $t->index('created_by');
        });
        foreach (DB::table('employees')->orderBy('id')->lazy() as $e) {
            DB::table('employee_salaries')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $e->tenant_id, 'employee_id' => $e->id, 'starts_on' => substr($e->hire_date, 0, 7).'-01',
                'amount_minor' => $e->basic_salary_minor, 'reason' => 'Salary when the history began ('.now()->format('F Y').')', 'origin_node' => (string) config('erp.node.id'),
                'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn('basic_salary_minor'));
    }

    public function down(): void
    {
        Schema::table('employees', fn (Blueprint $t) => $t->bigInteger('basic_salary_minor')->default(0));
        DB::statement('UPDATE employees SET basic_salary_minor = COALESCE((SELECT s.amount_minor FROM employee_salaries s WHERE s.employee_id = employees.id
            ORDER BY (s.starts_on <= CURRENT_DATE) DESC, CASE WHEN s.starts_on <= CURRENT_DATE THEN s.starts_on END DESC, s.starts_on LIMIT 1), 0)');
        Schema::dropIfExists('employee_salaries');
    }
};
