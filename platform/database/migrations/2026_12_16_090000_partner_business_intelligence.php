<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Partner Business Intelligence (brief §15): firms that could become partners, where they were found, how they were checked,
 * prospecting lists, search history and proposal drafts that wait for approval. Nothing here sends a message by itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospects', function (Blueprint $t) {
            $t->id();
            $t->string('name', 190);
            $t->string('name_key', 190)->index();
            $t->string('category', 32)->index();
            $t->char('country', 2)->default('RO')->index();
            $t->string('county', 64)->nullable()->index();
            $t->string('city', 96)->nullable();
            $t->string('address', 255)->nullable();
            $t->string('website', 255)->nullable();
            $t->string('domain', 128)->nullable()->index();
            $t->string('phone', 40)->nullable();          // the firm's public business line, never a person's
            $t->string('email', 160)->nullable();         // a role mailbox only (office@, contact@ ...)
            $t->string('cui', 16)->nullable()->index();
            $t->string('activity', 190)->nullable();      // field of activity (CAEN or description)
            $t->string('caen', 8)->nullable();
            $t->string('size', 16)->nullable();
            $t->json('project_types')->nullable();
            $t->string('source', 24);                     // google_places | manual | csv | registry | directory | website
            $t->string('source_ref', 190)->nullable();    // Google place ID (may be kept indefinitely under the Places terms)
            $t->string('source_url', 500)->nullable();
            $t->string('source_note', 190)->nullable();   // which directory / list, for manual and CSV entries
            $t->boolean('google_content')->default(false); // name/address/phone/site still as returned by Google, not confirmed by a person
            $t->timestamp('google_expires_at')->nullable();
            $t->string('business_status', 32)->nullable(); // Google: OPERATIONAL / CLOSED_TEMPORARILY / CLOSED_PERMANENTLY
            $t->string('registry_status', 16)->nullable(); // ANAF: active / inactive / not_found
            $t->timestamp('verified_at')->nullable();
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('verified_source', 190)->nullable();
            $t->unsignedTinyInteger('score')->nullable()->index();
            $t->string('relevance', 8)->nullable()->index();
            $t->json('score_reasons')->nullable();
            $t->text('reason')->nullable();               // why the team thinks it could be a partner
            $t->string('status', 16)->default('new')->index();
            $t->string('rejected_reason', 190)->nullable();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['source', 'source_ref']);
        });

        // Google place IDs of firms the team turned down, so a later search does not bring them back (IDs only).
        Schema::create('prospect_exclusions', function (Blueprint $t) {
            $t->id();
            $t->string('place_id', 190)->unique();
            $t->string('reason', 190)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('prospect_lists', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->text('description')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('prospect_list_items', function (Blueprint $t) {
            $t->foreignId('prospect_list_id')->constrained()->cascadeOnDelete();
            $t->foreignId('prospect_id')->constrained()->cascadeOnDelete();
            $t->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->primary(['prospect_list_id', 'prospect_id']);
        });

        // Verification history: found, confirmed, registry and website checks, scored, imported, proposal steps.
        Schema::create('prospect_checks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('prospect_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 24)->index();
            $t->string('result', 12)->default('info'); // ok | warning | error | info
            $t->string('summary', 500);
            $t->json('data')->nullable();
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('prospect_searches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('provider', 24);
            $t->string('query', 255);
            $t->json('params');
            $t->unsignedSmallInteger('requests')->default(0);
            $t->unsignedSmallInteger('found')->default(0);
            $t->unsignedSmallInteger('added')->default(0);
            $t->unsignedSmallInteger('known')->default(0);     // already among the prospects
            $t->unsignedSmallInteger('in_crm')->default(0);    // already a company in the CRM
            $t->unsignedSmallInteger('excluded')->default(0);  // turned down earlier, or closed for good
            $t->boolean('ok')->default(true);
            $t->string('error', 300)->nullable();
            $t->timestamp('created_at')->nullable()->index();
        });

        Schema::create('prospect_proposals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('prospect_id')->constrained()->cascadeOnDelete();
            $t->string('locale', 5)->default('ro');
            $t->string('subject', 190);
            $t->text('body');
            $t->string('status', 16)->default('draft')->index(); // draft | pending | approved | rejected | sent
            $t->boolean('ai_assisted')->default(false);
            $t->json('flags')->nullable();
            $t->string('review_note', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
        });

        Schema::table('lead_tasks', function (Blueprint $t) {
            $t->foreignId('prospect_id')->nullable()->after('crm_project_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lead_tasks', fn (Blueprint $t) => $t->dropConstrainedForeignId('prospect_id'));
        Schema::dropIfExists('prospect_proposals');
        Schema::dropIfExists('prospect_searches');
        Schema::dropIfExists('prospect_checks');
        Schema::dropIfExists('prospect_list_items');
        Schema::dropIfExists('prospect_lists');
        Schema::dropIfExists('prospect_exclusions');
        Schema::dropIfExists('prospects');
    }
};
