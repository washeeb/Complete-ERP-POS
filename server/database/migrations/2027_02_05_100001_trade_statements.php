<?php

use App\Domain\Messaging\Templates;
use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Retail & Wholesale: when each trade customer last got their statement (the monthly run sends each month once); the statement wording. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trade_accounts', function (Blueprint $t) {
            $t->date('statement_sent_for')->nullable(); // the first day of the month last sent
            $t->timestampTz('statement_sent_at')->nullable();
        });

        foreach (Tenant::all() as $tenant) {
            Templates::seed($tenant);
        }
    }

    public function down(): void
    {
        Schema::table('trade_accounts', fn (Blueprint $t) => $t->dropColumn(['statement_sent_for', 'statement_sent_at']));
    }
};
