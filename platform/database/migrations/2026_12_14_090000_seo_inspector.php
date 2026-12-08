<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // one row per public URL, replaced at every analysis (brief §18 SEO Inspector)
        Schema::create('seo_audits', function (Blueprint $t) {
            $t->id();
            $t->string('url', 700);
            $t->char('url_hash', 40)->unique();
            $t->string('locale', 8)->index();
            $t->string('subject_type', 32)->nullable();   // page | project | geo_page | system
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('label')->nullable();
            $t->unsignedSmallInteger('status')->nullable(); // HTTP status of the page
            $t->unsignedTinyInteger('score')->default(0)->index();
            $t->unsignedSmallInteger('critical')->default(0);
            $t->unsignedSmallInteger('warnings')->default(0);
            $t->unsignedSmallInteger('notices')->default(0);
            $t->string('title', 500)->nullable();
            $t->text('description')->nullable();
            $t->boolean('indexable')->default(true);
            $t->unsignedInteger('words')->default(0);
            $t->unsignedSmallInteger('inbound')->default(0);  // internal links pointing here
            $t->json('issues')->nullable();                   // [{code, level, message, detail[]}]
            $t->timestamp('checked_at')->nullable();
            $t->timestamps();
            $t->index(['subject_type', 'subject_id']);
        });

        // external link results, reused for 7 days so the analysis stays fast and polite
        Schema::create('seo_link_checks', function (Blueprint $t) {
            $t->id();
            $t->string('url', 1000);
            $t->char('url_hash', 40)->unique();
            $t->unsignedSmallInteger('status')->nullable(); // null = network error
            $t->string('error')->nullable();
            $t->timestamp('checked_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_link_checks');
        Schema::dropIfExists('seo_audits');
    }
};
