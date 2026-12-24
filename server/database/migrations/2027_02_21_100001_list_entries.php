<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a company adds to the lists the system comes with (reasons, sources, categories…), and which of the system's own
 * entries it hides. An entry is never deleted: old records keep pointing at its code.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('list_entries', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $t->string('list', 30); // OwnLists::LISTS
            $t->string('code', 30); // kept on the records that use it; never changes
            $t->string('name', 60);
            $t->json('flags')->nullable(); // how it behaves, e.g. needs a photo
            $t->boolean('is_active')->default(true);
            $t->string('origin_node', 20)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->unique(['tenant_id', 'list', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('list_entries');
    }
};
