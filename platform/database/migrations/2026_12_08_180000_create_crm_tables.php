<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM: requests from the Contact and "Solicită ofertă" forms, their attachments and the team's activity on them.
 * GDPR: the IP is stored only as a keyed hash; the consent text shown to the visitor is stored with the request.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $t) {
            $t->id();
            $t->string('type', 16)->index();                  // contact | quote
            $t->string('status', 24)->default('new')->index(); // new | contacted | qualified | offer_sent | won | lost | spam
            $t->string('locale', 8)->default('ro');
            $t->string('name');
            $t->string('email')->index();
            $t->string('phone', 40)->nullable();
            $t->string('company')->nullable();
            $t->string('preferred_contact', 16)->nullable(); // phone | whatsapp | email
            $t->string('subject', 64)->nullable();            // contact form
            $t->text('message')->nullable();                  // contact message / project description
            $t->json('products')->nullable();                 // quote: product families (keys)
            $t->json('services')->nullable();                 // quote: services (keys)
            $t->string('project_type', 32)->nullable();
            $t->unsignedInteger('openings')->nullable();
            $t->string('city')->nullable();
            $t->string('county')->nullable();
            $t->string('source_page', 500)->nullable();
            $t->string('referrer', 500)->nullable();
            $t->json('utm')->nullable();
            $t->char('ip_hash', 64)->nullable()->index();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('consent_at')->nullable();
            $t->text('consent_text')->nullable();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->decimal('estimated_value', 12, 2)->nullable(); // filled in by the team, never by the visitor
            $t->timestamp('first_contacted_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['status', 'created_at']);
        });

        Schema::create('lead_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->string('disk', 32)->default('private');
            $t->string('path');
            $t->string('original_name');
            $t->string('mime', 120);
            $t->unsignedBigInteger('size');
            $t->timestamps();
        });

        Schema::create('lead_activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 24);                            // note | status | call | email | system
            $t->text('body')->nullable();
            $t->json('meta')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_activities');
        Schema::dropIfExists('lead_files');
        Schema::dropIfExists('leads');
    }
};
