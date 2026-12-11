<?php

use App\Domain\Sync\ReviewQueue;
use Illuminate\Database\Migrations\Migration;

/**
 * Owner 2026-12-11: items opened before repeats were grouped become one per situation (one product below zero in one
 * warehouse). The newest stays open with the times added up; the others are closed by the system, saying where they
 * went (audited, as a person resolving them would be). A one-time backfill, so a migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(ReviewQueue::class)->mergeRepeats();
    }

    public function down(): void
    {
        // Merged items stay merged: the audit trail shows what was joined.
    }
};
