<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Bonuses and 13th month pay, paid with one month's payroll, and GRA's own tax rate for them in every set of rules. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_bonuses', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('employee_id')->constrained()->restrictOnDelete();
            $t->string('name', 60); // on the payslip: Bonus, 13th month…
            $t->unsignedSmallInteger('year'); // the payroll it is paid with
            $t->unsignedTinyInteger('month');
            $t->bigInteger('amount_minor');
            $t->string('how', 120)->nullable(); // how it was worked out, for whoever approves
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete(); // cannot approve the payroll it is in
            $t->string('created_by_name')->nullable();
            $t->string('origin_node', 20)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['employee_id', 'year', 'month', 'name']);
            $t->index(['tenant_id', 'year', 'month']);
            $t->index('created_by');
        });
        Schema::table('payslips', function (Blueprint $t) {
            $t->bigInteger('bonus_minor')->default(0);
            $t->bigInteger('bonus_low_minor')->default(0); // the part taxed at the bonus rate: counts to the year's limit
            $t->bigInteger('bonus_room_minor')->default(0); // that limit: a share of the annual basic salary
        });
        // Nobody was paid a bonus through payroll before, so adding the rate changes no month already worked out.
        DB::statement("UPDATE payroll_profiles SET rules = jsonb_set(rules::jsonb, '{bonus}', '{\"rate_bp\": 500, \"limit_bp\": 1500}') WHERE rules::jsonb->'bonus' IS NULL");
    }

    public function down(): void
    {
        DB::statement("UPDATE payroll_profiles SET rules = rules::jsonb - 'bonus'");
        Schema::table('payslips', fn (Blueprint $t) => $t->dropColumn(['bonus_minor', 'bonus_low_minor', 'bonus_room_minor']));
        Schema::dropIfExists('payroll_bonuses');
    }
};
