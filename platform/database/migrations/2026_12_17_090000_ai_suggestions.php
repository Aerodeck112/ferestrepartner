<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI-assisted content (brief §16 „Traducere asistată AI”, §21 „generare asistată AI, cu aprobare editorială”):
 * the AI never writes to the site. Every result is stored here as a suggestion that a person reads, edits and applies
 * (or rejects); applying writes into the page through the same rules as a manual edit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_suggestions', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 20);                 // translation | geo_draft | meta
            $t->morphs('subject');                  // Page | GeoPage
            $t->string('locale', 8);
            $t->string('status', 12)->default('queued'); // queued | pending | applied | rejected | failed
            $t->json('proposed')->nullable();
            $t->json('current')->nullable();        // the texts at generation time, shown next to the proposal
            $t->json('flags')->nullable();
            $t->json('figures')->nullable();        // values not found in the sources: the text cannot be applied while they remain
            $t->string('error', 300)->nullable();
            $t->string('source_hash', 40)->nullable(); // Romanian content hash at generation time (translations)
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_suggestions');
    }
};
