<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Straight-day staff (owner 2026-12-18): a person's own standard hours a day (empty = the payroll rules'), and whether
// time beyond them is paid, for someone whose salary already covers a long day. Everyone stays as they were.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            $t->unsignedSmallInteger('standard_day_hours')->nullable();
            $t->boolean('overtime_paid')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn(['standard_day_hours', 'overtime_paid']));
    }
};
