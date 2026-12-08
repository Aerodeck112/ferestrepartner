<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Portfolio ("Lucrări efectuate"): projects uploaded by the client from the admin panel.
 * Shown on /portfolio-grid/ as "window" cards (name on the left sash, category on the right sash)
 * and on their own indexable page /portofoliu/{slug}/.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_categories', function (Blueprint $t) {
            $t->id();
            $t->string('key', 64)->unique();          // rezidential | comercial | industrial | ...
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('project_category_translations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_category_id')->constrained()->cascadeOnDelete();
            $t->string('locale', 8)->index();
            $t->string('name');
            $t->timestamps();
            $t->unique(['project_category_id', 'locale'], 'pct_cat_locale_unique');
        });

        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_category_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 16)->default('draft');   // draft | published
            $t->timestamp('published_at')->nullable();
            $t->boolean('is_featured')->default(false);   // homepage selection
            $t->boolean('needs_review')->default(false);  // imported with a working title -> client must check
            $t->string('locality')->nullable();
            $t->string('county')->nullable();
            $t->char('country', 2)->default('RO');
            $t->unsignedSmallInteger('year')->nullable();
            $t->decimal('lat', 10, 7)->nullable();         // approximate only; never a private address
            $t->decimal('lng', 10, 7)->nullable();
            $t->boolean('show_on_map')->default(false);
            $t->foreignId('cover_media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->unsignedInteger('sort')->default(0);
            $t->string('legacy_source')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('project_translations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('locale', 8)->index();
            $t->string('title');
            $t->string('slug');
            $t->text('summary')->nullable();
            $t->longText('description')->nullable();
            $t->string('building_type')->nullable();      // casă, hotel, hală ...
            $t->text('systems_used')->nullable();
            $t->text('services')->nullable();
            $t->string('meta_title')->nullable();
            $t->string('meta_description', 320)->nullable();
            $t->timestamps();
            $t->unique(['project_id', 'locale']);
            $t->unique(['locale', 'slug']);
        });

        Schema::create('project_media', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
            $t->unique(['project_id', 'media_id']);
        });
    }

    public function down(): void
    {
        foreach (['project_media', 'project_translations', 'projects', 'project_category_translations', 'project_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
