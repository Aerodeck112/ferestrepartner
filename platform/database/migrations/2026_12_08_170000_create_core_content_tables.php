<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Kalnoy\Nestedset\NestedSet;

/**
 * Core content model: languages, settings, media library, pages, unlimited category tree, redirects.
 * Every translatable entity uses a sibling *_translations table (one row per locale, own slug + SEO).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('languages', function (Blueprint $t) {
            $t->id();
            $t->string('code', 8)->unique();           // ro, en, hu, fr, es, it, bg, de
            $t->string('name');                       // English name
            $t->string('native_name');
            $t->string('hreflang', 16);               // ro-RO, en, hu-HU ...
            $t->string('url_prefix', 16)->nullable(); // null for the default language (no prefix)
            $t->boolean('is_default')->default(false);
            $t->boolean('is_active')->default(false);  // visible on the public site
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('group', 64)->index();
            $t->string('key', 128);
            $t->json('value')->nullable();
            $t->boolean('is_encrypted')->default(false);
            $t->timestamps();
            $t->unique(['group', 'key']);
        });

        Schema::create('media', function (Blueprint $t) {
            $t->id();
            $t->string('disk', 32)->default('media');
            $t->string('path');                        // relative to disk root, original file
            $t->string('folder')->nullable()->index();
            $t->string('original_name')->nullable();
            $t->string('mime', 100);
            $t->unsignedBigInteger('size')->default(0);
            $t->unsignedInteger('width')->nullable();
            $t->unsignedInteger('height')->nullable();
            $t->char('sha256', 64)->nullable()->index();
            $t->json('alt')->nullable();               // {"ro": "...", "en": "..."}
            $t->json('caption')->nullable();
            $t->json('variants')->nullable();          // {"webp": {"480": "path", ...}, "avif": {...}}
            $t->string('legacy_url', 1024)->nullable();
            $t->unsignedBigInteger('legacy_wp_id')->nullable()->index();
            $t->string('rights', 64)->default('own');  // own | third-party-confirmed | third-party-pending
            $t->timestamps();
            $t->unique(['disk', 'path']);
        });

        Schema::create('pages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('pages')->nullOnDelete();
            $t->string('template', 64)->default('default'); // default | home | contact | quote | legal | category ...
            $t->string('status', 16)->default('draft');     // draft | published | scheduled | archived
            $t->timestamp('published_at')->nullable();
            $t->boolean('is_indexable')->default(true);
            $t->boolean('in_sitemap')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->foreignId('hero_media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->unsignedBigInteger('legacy_wp_id')->nullable()->index();
            $t->string('legacy_path')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('page_translations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('page_id')->constrained()->cascadeOnDelete();
            $t->string('locale', 8)->index();
            $t->string('title');
            $t->string('slug');
            $t->string('path', 512);                    // full public path without locale prefix, e.g. tamplarie-din-pvc/ferestre
            $t->text('excerpt')->nullable();
            $t->json('blocks')->nullable();             // ordered content blocks (page builder)
            $t->string('meta_title')->nullable();
            $t->string('meta_description', 320)->nullable();
            $t->foreignId('og_media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->string('status', 16)->default('draft'); // translation workflow: draft | review | approved
            $t->timestamps();
            $t->unique(['page_id', 'locale']);
            $t->unique(['locale', 'path']);
        });

        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            NestedSet::columns($t);                     // _lft, _rgt, parent_id -> unlimited depth
            $t->string('status', 16)->default('published');
            $t->boolean('is_indexable')->default(true);
            $t->boolean('show_in_menu')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->foreignId('image_media_id')->nullable()->constrained('media')->nullOnDelete();
            $t->foreignId('page_id')->nullable()->constrained('pages')->nullOnDelete(); // landing content
            $t->timestamps();
        });

        Schema::create('category_translations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->constrained()->cascadeOnDelete();
            $t->string('locale', 8)->index();
            $t->string('name');
            $t->string('menu_label')->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
            $t->unique(['category_id', 'locale']);
        });

        Schema::create('redirects', function (Blueprint $t) {
            $t->id();
            $t->string('source', 1024);
            $t->char('source_hash', 40)->unique();      // sha1(source) for fast lookup
            $t->string('target', 1024)->nullable();     // null for 410
            $t->unsignedSmallInteger('code')->default(301); // 301 | 302 | 410
            $t->string('reason')->nullable();
            $t->unsignedInteger('hits')->default(0);
            $t->timestamp('last_hit_at')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['redirects', 'category_translations', 'categories', 'page_translations', 'pages', 'media', 'settings', 'languages'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
