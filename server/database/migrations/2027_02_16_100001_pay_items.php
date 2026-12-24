<?php

use App\Domain\Finance\ChartTemplate;
use App\Domain\Hr\PayItems;
use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Allowances and deductions a company makes itself, and who gets them from which month. The transport and meal
 * allowances that were two fields on the employee become the first two (no first month: they were paid all along).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->string('code', 20); // names it on payslips and in exports; never changes
            $t->string('name', 60);
            $t->string('kind', 10); // allowance, deduction
            $t->string('basis', 10); // amount, percent (of basic)
            $t->bigInteger('default_minor')->nullable(); // filled in when it is given to someone
            $t->unsignedInteger('default_bp')->nullable();
            $t->boolean('taxable')->default(true); // allowances only
            $t->boolean('follows_leave')->default(false); // smaller with unpaid leave
            $t->foreignUuid('account_id')->nullable()->constrained()->restrictOnDelete(); // deductions: where the money is owed; empty = the standard account
            $t->timestamp('archived_at')->nullable();
            $t->foreignUuid('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('archive_reason', 255)->nullable();
            $t->string('origin_node', 20)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['tenant_id', 'code']);
            $t->index('account_id');
            $t->index('archived_by');
        });
        Schema::create('employee_pay_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('employee_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('pay_item_id')->constrained()->restrictOnDelete();
            $t->bigInteger('amount_minor')->nullable();
            $t->unsignedInteger('percent_bp')->nullable();
            $t->date('starts_on')->nullable(); // first day of the first month; null = always had it
            $t->date('ends_on')->nullable(); // last day of the last month
            $t->string('origin_node', 20)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->index('tenant_id');
            $t->index('employee_id');
            $t->index('pay_item_id');
        });

        foreach (Tenant::all() as $tenant) {
            if (config('erp.node.role') !== 'branch') { // payroll is kept at head office
                PayItems::ensure($tenant);
                ChartTemplate::ensure($tenant); // the account other deductions are owed on
            }
            $items = DB::table('pay_items')->where('tenant_id', $tenant->id)->pluck('id', 'code');
            foreach ($items->isEmpty() ? [] : ['TRANSPORT' => 'transport_allowance_minor', 'MEAL' => 'meal_allowance_minor'] as $code => $column) {
                DB::table('employees')->where('tenant_id', $tenant->id)->where($column, '>', 0)->select('id', $column)->orderBy('id')->chunk(500, function ($people) use ($tenant, $items, $code, $column) {
                    DB::table('employee_pay_items')->insert($people->map(fn ($e) => ['id' => (string) Str::uuid7(), 'tenant_id' => $tenant->id, 'employee_id' => $e->id, 'pay_item_id' => $items[$code],
                        'amount_minor' => $e->{$column}, 'origin_node' => (string) config('erp.node.id'), 'version' => 1, 'created_at' => now(), 'updated_at' => now()])->all());
                });
            }
        }
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn(['transport_allowance_minor', 'meal_allowance_minor']));
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            $t->bigInteger('transport_allowance_minor')->default(0);
            $t->bigInteger('meal_allowance_minor')->default(0);
        });
        foreach (['TRANSPORT' => 'transport_allowance_minor', 'MEAL' => 'meal_allowance_minor'] as $code => $column) {
            DB::statement("UPDATE employees SET {$column} = r.amount_minor FROM employee_pay_items r JOIN pay_items i ON i.id = r.pay_item_id
                WHERE r.employee_id = employees.id AND i.code = ? AND r.amount_minor IS NOT NULL AND (r.ends_on IS NULL OR r.ends_on >= CURRENT_DATE)", [$code]);
        }
        Schema::dropIfExists('employee_pay_items');
        Schema::dropIfExists('pay_items');
    }
};
