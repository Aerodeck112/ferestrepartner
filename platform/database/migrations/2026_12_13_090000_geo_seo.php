<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Geographic SEO Manager (brief §20–21): counties, localities, services and local landing pages
 * (/zone-deservite/{judet}/[{localitate}/][{serviciu}/]). A local page is indexable only when it passes the
 * editorial quality checks; nothing is generated automatically for every place name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('geo_counties', function (Blueprint $t) {
            $t->id();
            $t->string('code', 4)->unique();        // ISO 3166-2:RO without prefix: MS, CJ, B
            $t->string('name', 80);
            $t->string('slug', 80)->unique();
            $t->string('region', 40);               // development region
            $t->string('seat', 80);                 // county seat (reședință)
            $t->decimal('lat', 9, 6)->nullable();   // county seat, approximate
            $t->decimal('lng', 9, 6)->nullable();
            $t->string('coverage', 16)->default('on_request'); // local | regular | on_request | none
            $t->text('notes')->nullable();          // internal (travel, team, partners)
            $t->timestamps();
        });

        Schema::create('geo_localities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('geo_county_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('slug', 120);
            $t->string('type', 16)->default('comuna'); // municipiu | oras | comuna | sat
            $t->decimal('lat', 9, 6)->nullable();
            $t->decimal('lng', 9, 6)->nullable();
            $t->boolean('is_served')->default(true);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
            $t->unique(['geo_county_id', 'slug']);
        });

        Schema::create('geo_services', function (Blueprint $t) {
            $t->id();
            $t->json('names');                       // {ro: "Tâmplărie PVC", hu: "..."}
            $t->json('slugs');                       // {ro: "tamplarie-pvc", hu: "..."}
            $t->foreignId('page_id')->nullable()->constrained('pages')->nullOnDelete(); // product page to link
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('geo_pages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('geo_county_id')->constrained()->cascadeOnDelete();
            $t->foreignId('geo_locality_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('geo_service_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 16)->default('draft');    // draft | published
            $t->boolean('is_indexable')->default(true);    // wish of the editor; effective only when the checks pass
            $t->foreignId('hero_media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['geo_county_id', 'geo_locality_id', 'geo_service_id'], 'geo_pages_combo');
        });

        Schema::create('geo_page_translations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('geo_page_id')->constrained()->cascadeOnDelete();
            $t->string('locale', 8);
            $t->string('title', 160);
            $t->text('intro')->nullable();
            $t->longText('blocks')->nullable();     // same blocks as the content pages
            $t->text('travel_info')->nullable();    // deplasare și montaj în zonă
            $t->json('faq')->nullable();            // [{q, a}]
            $t->string('meta_title', 255)->nullable();
            $t->string('meta_description', 320)->nullable();
            $t->timestamps();
            $t->unique(['geo_page_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geo_page_translations');
        Schema::dropIfExists('geo_pages');
        Schema::dropIfExists('geo_services');
        Schema::dropIfExists('geo_localities');
        Schema::dropIfExists('geo_counties');
    }
};
