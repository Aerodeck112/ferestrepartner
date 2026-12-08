<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM slice 3 (brief §13): contacts and companies as their own records (several requests per person), execution
 * projects after a signed contract, B2B opportunities (architects, builders, developers, distributors), one log of
 * communications across all of them, and tasks/appointments that can belong to any of them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('name_key')->index();                 // normalised name (no SRL/SA, case, punctuation) for matching
            $t->string('kind', 24)->default('company');      // company | builder | architect | developer | distributor | international | public | other
            $t->string('cui', 20)->nullable()->unique();     // tax id (CUI / VAT)
            $t->string('reg_com', 40)->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('website')->nullable();
            $t->string('address')->nullable();
            $t->string('city')->nullable();
            $t->string('county')->nullable();
            $t->string('country', 8)->nullable();
            $t->json('tags')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('contacts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('position')->nullable();
            $t->string('email')->nullable()->index();
            $t->string('phone', 40)->nullable();
            $t->string('phone_key', 20)->nullable()->index(); // digits only, national form, for matching
            $t->string('client_type', 24)->nullable();
            $t->string('city')->nullable();
            $t->string('county')->nullable();
            $t->string('country', 8)->nullable();
            $t->string('locale', 8)->default('ro');
            $t->string('preferred_contact', 16)->nullable();
            $t->timestamp('marketing_consent_at')->nullable();
            $t->text('marketing_consent_text')->nullable();
            $t->json('tags')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::table('leads', function (Blueprint $t) {
            $t->foreignId('contact_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $t->foreignId('company_id')->nullable()->after('contact_id')->constrained()->nullOnDelete();
        });

        Schema::create('opportunities', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 24)->default('project');      // project | framework | tender | partnership | reseller | other
            $t->string('stage', 24)->default('identified')->index();
            $t->decimal('value', 14, 2)->nullable();          // estimated by the team (lei)
            $t->unsignedTinyInteger('probability')->nullable();
            $t->date('expected_close_on')->nullable();
            $t->string('next_step')->nullable();
            $t->string('lost_reason', 24)->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('crm_projects', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 20)->nullable()->unique(); // PR-2026-0007
            $t->string('name');
            $t->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('opportunity_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 24)->default('planning')->index();
            $t->string('address')->nullable();
            $t->string('city')->nullable();
            $t->string('county')->nullable();
            $t->string('country', 8)->nullable();
            $t->decimal('value', 14, 2)->nullable();
            $t->date('starts_on')->nullable();
            $t->date('installation_on')->nullable();
            $t->date('completed_on')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('communications', function (Blueprint $t) {
            $t->id();
            $t->string('channel', 16);                         // call | email | whatsapp | meeting | visit | sms | other
            $t->string('direction', 8)->default('out');        // out | in
            $t->timestamp('occurred_at')->index();
            $t->string('subject')->nullable();
            $t->text('summary')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('contact_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('opportunity_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('crm_project_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::table('lead_tasks', function (Blueprint $t) {
            $t->foreignId('contact_id')->nullable()->after('lead_id')->constrained()->cascadeOnDelete();
            $t->foreignId('company_id')->nullable()->after('contact_id')->constrained()->nullOnDelete();
            $t->foreignId('opportunity_id')->nullable()->after('company_id')->constrained()->nullOnDelete();
            $t->foreignId('crm_project_id')->nullable()->after('opportunity_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lead_tasks', function (Blueprint $t) {
            $t->dropConstrainedForeignId('crm_project_id');
            $t->dropConstrainedForeignId('opportunity_id');
            $t->dropConstrainedForeignId('company_id');
            $t->dropConstrainedForeignId('contact_id');
        });
        Schema::dropIfExists('communications');
        Schema::dropIfExists('crm_projects');
        Schema::dropIfExists('opportunities');
        Schema::table('leads', function (Blueprint $t) {
            $t->dropConstrainedForeignId('company_id');
            $t->dropConstrainedForeignId('contact_id');
        });
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('companies');
    }
};
