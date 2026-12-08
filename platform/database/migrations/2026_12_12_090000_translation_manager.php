<?php

use App\Support\Translations;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Translation Manager (brief §16): per-translation review state, sync with the Romanian source (content_hash of each
 * translation + the source hash a translation was last written against), technical dictionary and admin overrides
 * for interface texts. Additive only: no translation, lead or page is removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('page_translations', function (Blueprint $t) {
            $t->char('content_hash', 40)->nullable()->after('status');
            $t->char('source_hash', 40)->nullable()->after('content_hash');
            $t->foreignId('reviewed_by')->nullable()->after('source_hash')->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable()->after('reviewed_by');
        });

        Schema::create('translation_terms', function (Blueprint $t) {
            $t->id();
            $t->string('term', 160);                 // Romanian term as used on the site
            $t->json('translations')->nullable();    // {en: "...", hu: "...", ...}
            $t->boolean('do_not_translate')->default(false); // brands, system names
            $t->string('status', 16)->default('proposed');   // proposed | approved
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique('term');
        });

        Schema::create('ui_translations', function (Blueprint $t) {
            $t->id();
            $t->string('locale', 8);
            $t->string('group', 40);
            $t->string('key', 191);
            $t->text('value');
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['locale', 'group', 'key']);
        });

        // existing translations: own hash, and "written against" the current Romanian text (they came from WordPress together)
        $default = DB::table('languages')->where('is_default', true)->value('code') ?? 'ro';
        $hashes = [];
        DB::table('page_translations')->orderBy('id')->each(function ($row) use (&$hashes) {
            $h = Translations::hashOf((array) $row);
            $hashes[$row->page_id][$row->locale] = $h;
            DB::table('page_translations')->where('id', $row->id)->update(['content_hash' => $h]);
        });
        foreach ($hashes as $pageId => $byLocale) {
            DB::table('page_translations')->where('page_id', $pageId)->where('locale', '!=', $default)
                ->update(['source_hash' => $byLocale[$default] ?? null]);
            DB::table('page_translations')->where('page_id', $pageId)->where('locale', $default)->update(['status' => 'approved']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ui_translations');
        Schema::dropIfExists('translation_terms');
        Schema::table('page_translations', function (Blueprint $t) {
            $t->dropConstrainedForeignId('reviewed_by');
            $t->dropColumn(['content_hash', 'source_hash', 'reviewed_at']);
        });
    }
};
