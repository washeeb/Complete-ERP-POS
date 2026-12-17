<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Licence server: SyncLytics SMS and WhatsApp credit (owner 2026-12-13, an option beside the client's own provider
// account). Credit is bought as bundles on a paid invoice and recorded in SES Licensing (synced, add-only); each
// relayed send is kept here and charged against it. A licence gets a relay token through its check-in answer.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_message_credits', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('license_id')->index();
            $t->string('channel', 10); // sms | whatsapp
            $t->integer('units'); // + bought or given, - taken back
            $t->uuid('invoice_id')->nullable()->index();
            $t->string('note', 255)->nullable();
            $t->string('recorded_by', 255);
            $t->unsignedBigInteger('version')->default(1); // the sync version (Syncable)
            $t->timestamps();
        });
        Schema::create('vendor_message_sends', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('license_id')->index();
            $t->string('channel', 10);
            $t->unsignedInteger('messages');
            $t->unsignedInteger('sent');
            $t->unsignedInteger('units'); // charged: SMS parts or WhatsApp messages that went
            $t->string('error', 255)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['license_id', 'created_at']);
        });
        Schema::table('vendor_licenses', function (Blueprint $t) {
            $t->text('message_token')->nullable(); // encrypted; handed to the installation in its signed check-in answer
            $t->string('message_sender', 11)->nullable(); // an SMS sender name SyncLytics' provider approved for this client
        });
    }

    public function down(): void
    {
        Schema::table('vendor_licenses', fn (Blueprint $t) => $t->dropColumn(['message_token', 'message_sender']));
        Schema::dropIfExists('vendor_message_sends');
        Schema::dropIfExists('vendor_message_credits');
    }
};
