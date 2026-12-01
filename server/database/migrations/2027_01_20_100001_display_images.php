<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The customer screen's pictures (owner 2026-11-29): promotion slides shown between sales, and the branch's mobile
 * money merchant QR code shown when the customer pays by mobile money. For one branch, or every branch (branch empty).
 * Cleaned and resized on upload; kept in the database (base64) like the brand images, so branch servers get them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('display_images', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->foreignUuid('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $t->string('kind', 12); // slide, momo_qr
            $t->string('caption', 160)->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('mime', 40);
            $t->text('data'); // base64
            $t->unsignedInteger('width')->default(0);
            $t->unsignedInteger('height')->default(0);
            $t->unsignedInteger('bytes')->default(0);
            $t->string('sha256', 64);
            $t->string('origin_node', 40);
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->index('tenant_id');
            $t->index('branch_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('display_images');
    }
};
