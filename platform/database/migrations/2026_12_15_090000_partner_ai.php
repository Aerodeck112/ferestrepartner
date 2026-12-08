<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Partner AI (brief §14): usage/cost log, visitor conversations, approved knowledge and the search index. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $t) {
            $t->id();
            $t->uuid('token')->unique();                     // held by the visitor's browser tab (sessionStorage)
            $t->string('locale', 8);
            $t->string('ip_hash', 64)->index();              // HMAC of the IP: rate limits without storing the address
            $t->string('page', 500)->nullable();             // page where the conversation started
            $t->string('status', 16)->default('open')->index(); // open | quote | handoff | closed
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('messages')->default(0);
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->decimal('cost', 10, 5)->default(0);
            $t->boolean('flagged')->default(false)->index(); // a reply was blocked by the safety checks
            $t->json('draft')->nullable();                   // quote data collected by the assistant, until the visitor sends it
            $t->timestamp('last_message_at')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('ai_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ai_conversation_id')->constrained()->cascadeOnDelete();
            $t->string('role', 12);                          // user | assistant | event
            $t->text('content');                             // contact details typed by the visitor are masked before storage
            $t->json('sources')->nullable();                 // knowledge passages given to the model for this answer
            $t->json('actions')->nullable();                 // quote / handoff proposed by the assistant
            $t->json('flags')->nullable();                   // e.g. blocked: price not found in the sources
            $t->timestamps();
        });

        Schema::create('ai_usage', function (Blueprint $t) {
            $t->id();
            $t->string('feature', 24)->index();              // assistant | proposal | test | ...
            $t->string('provider', 16);
            $t->string('model', 80);
            $t->foreignId('ai_conversation_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->unsignedInteger('cache_read_tokens')->default(0);
            $t->unsignedInteger('cache_write_tokens')->default(0);
            $t->decimal('cost', 10, 5)->nullable();          // estimate from the prices in the settings; null = price unknown
            $t->unsignedInteger('latency_ms')->nullable();
            $t->boolean('ok')->default(true);
            $t->string('error', 300)->nullable();
            $t->timestamp('created_at')->nullable()->index();
        });

        Schema::create('ai_knowledge', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 16)->default('faq');          // faq | technical | catalog | policy | other
            $t->string('locale', 8)->default('ro');
            $t->string('title');
            $t->text('body');
            $t->string('url', 500)->nullable();              // public page or document the visitor can be sent to
            $t->boolean('is_active')->default(true);
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
        });

        Schema::create('ai_chunks', function (Blueprint $t) {
            $t->id();
            $t->string('source', 16)->index();               // pages | projects | company | knowledge | areas
            $t->string('ref', 64);                           // e.g. page:12
            $t->string('locale', 8)->index();
            $t->string('title');
            $t->string('url', 500)->nullable();
            $t->text('body');
            $t->text('terms');                               // normalised words (lower case, no diacritics) for the search
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_chunks');
        Schema::dropIfExists('ai_knowledge');
        Schema::dropIfExists('ai_usage');
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
    }
};
