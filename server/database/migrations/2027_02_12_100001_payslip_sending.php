<?php

use App\Domain\Messaging\Templates;
use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Payslips by e-mail (a PDF locked with the person's payslip password) and a WhatsApp / SMS notice without amounts,
 * sent when HR presses Send. Each send is kept: to whom, which channel, and how it went.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            $t->text('payslip_password')->nullable(); // encrypted; set by the person, never shown
            $t->timestamp('payslip_password_set_at')->nullable();
        });
        Schema::create('payslip_sends', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('payroll_run_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('payslip_id')->index()->constrained()->restrictOnDelete();
            $t->foreignUuid('employee_id')->index()->constrained()->restrictOnDelete();
            $t->string('email_to', 160)->nullable();
            $t->string('email_status', 20); // queued | skipped
            $t->string('email_note', 120)->nullable();
            $t->foreignUuid('email_message_id')->nullable()->index()->constrained('messages')->nullOnDelete();
            $t->string('notice_channel', 12)->nullable();
            $t->string('notice_to', 40)->nullable();
            $t->string('notice_status', 20);
            $t->string('notice_note', 120)->nullable();
            $t->foreignUuid('notice_message_id')->nullable()->index()->constrained('messages')->nullOnDelete();
            $t->string('password_kind', 12)->nullable(); // own | birth
            $t->string('sent_by_name', 120);
            $t->timestamp('created_at');
            $t->index(['tenant_id', 'created_at']);
        });
        foreach (Tenant::all() as $tenant) {
            Templates::seed($tenant); // the payslip wording
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payslip_sends');
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn(['payslip_password', 'payslip_password_set_at']));
    }
};
