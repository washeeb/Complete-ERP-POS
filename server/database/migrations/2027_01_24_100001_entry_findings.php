<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Entry checks (owner 2026-12-04: "can the AI scrutinize entries made on the system? short falls, suspicious entries"):
 * what the nightly checks found in till shifts, refunds, discounts, stock and the timing of entries, and who looked at
 * each finding. A finding is a fact about a past entry, so it stays until someone marks it checked or fine (it is
 * never closed by itself, unlike an alert). Node-local, as alerts: recomputed where it runs.
 *
 * users.entry_checks_off: the owner's switch to keep one person out of Check entries although their role allows it
 * (never applies to Owner or Superadmin).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entry_findings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->uuid('branch_id')->nullable()->index();
            $t->string('check', 30); // EntryChecks::CHECKS
            $t->string('area', 12); // cash, refunds, stock, timing
            $t->string('severity', 8); // high, warning, info
            $t->string('subject_type', 30)->nullable(); // shift, sale, stock_adjustment, stock_count, journal_entry, user…
            $t->uuid('subject_id')->nullable()->index();
            $t->uuid('user_id')->nullable()->index(); // the person whose entry it is, when known
            $t->string('user_name', 120)->nullable();
            $t->timestamp('occurred_at');
            $t->string('title');
            $t->text('detail')->nullable();
            $t->bigInteger('amount_minor')->nullable(); // the money at stake, when there is one
            $t->jsonb('data')->default('{}');
            $t->string('fingerprint', 160);
            $t->string('status', 10)->default('open'); // open, checked (looked into, a real problem), fine (nothing wrong)
            $t->string('reviewed_by_name', 120)->nullable();
            $t->string('review_note', 500)->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'fingerprint']);
            $t->index(['tenant_id', 'status', 'occurred_at']);
        });

        Schema::table('users', function (Blueprint $t) {
            $t->boolean('entry_checks_off')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('entry_checks_off'));
        Schema::dropIfExists('entry_findings');
    }
};
