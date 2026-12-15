<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Automatic prospecting (brief §15): the firm's e-mail found on its own site, the suggestion e-mail sent to the office
 * every few days, proposals approved from that e-mail and sent by the platform, and firms that must not be written to again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospects', function (Blueprint $t) {
            $t->string('email_source_url', 500)->nullable()->after('email'); // the page of the firm's own site where the address is published
            $t->timestamp('email_checked_at')->nullable()->after('email_source_url');
        });

        Schema::table('prospect_exclusions', function (Blueprint $t) {
            $t->string('place_id', 190)->nullable()->change();
            $t->string('domain', 128)->nullable()->index()->after('place_id');
            $t->string('email', 160)->nullable()->index()->after('domain');
        });

        Schema::create('prospect_digests', function (Blueprint $t) {
            $t->id();
            $t->string('county', 64);
            $t->json('categories')->nullable();
            $t->unsignedSmallInteger('requests')->default(0);   // calls to Google Places
            $t->unsignedSmallInteger('added')->default(0);      // new firms
            $t->unsignedSmallInteger('sites_checked')->default(0);
            $t->unsignedSmallInteger('emails_found')->default(0);
            $t->json('proposal_ids')->nullable();
            $t->string('recipients', 500)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->string('error', 500)->nullable();
            $t->timestamps();
        });

        Schema::table('prospect_proposals', function (Blueprint $t) {
            $t->foreignId('digest_id')->nullable()->after('prospect_id')->constrained('prospect_digests')->nullOnDelete();
            $t->string('to_email', 160)->nullable()->after('body');
            $t->string('approved_via', 16)->nullable()->after('approved_at');   // panel | email
            $t->string('approved_email', 160)->nullable()->after('approved_via');
            $t->string('send_error', 500)->nullable()->after('sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('prospect_proposals', function (Blueprint $t) {
            $t->dropConstrainedForeignId('digest_id');
            $t->dropColumn(['to_email', 'approved_via', 'approved_email', 'send_error']);
        });
        Schema::dropIfExists('prospect_digests');
        Schema::table('prospect_exclusions', fn (Blueprint $t) => $t->dropColumn(['domain', 'email']));
        Schema::table('prospects', fn (Blueprint $t) => $t->dropColumn(['email_source_url', 'email_checked_at']));
    }
};
