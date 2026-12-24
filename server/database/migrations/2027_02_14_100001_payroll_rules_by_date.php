<?php

use App\Domain\Hr\HrBaseline;
use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tax and SSNIT rules by date: when a set's figures last changed (a draft payroll worked out before that is recalculated
 * before it is approved), and the sets that started in January 2026 (SSNIT maximum) and September 2026 (Act 1178) for
 * companies already installed. They wait to be checked by an accountant, as the first set did.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_profiles', function (Blueprint $t) {
            $t->timestamp('rules_changed_at')->nullable();
        });
        if (config('erp.node.role') !== 'branch') { // kept at head office only
            Tenant::query()->each(fn (Tenant $t) => HrBaseline::ensure($t));
        }
    }

    public function down(): void
    {
        Schema::table('payroll_profiles', fn (Blueprint $t) => $t->dropColumn('rules_changed_at'));
    }
};
