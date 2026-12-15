<?php

use App\Models\Page;
use App\Models\PageTranslation;
use App\Services\PageSaver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Careers: applications from the "Carieră" page (kept apart from customer requests; deleted after 12 months),
 * and the page itself, created once with a short, editable text for the installer job.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_applications', function (Blueprint $t) {
            $t->id();
            $t->string('position', 190);
            $t->string('name', 120);
            $t->string('phone', 40);
            $t->string('email', 160)->nullable();
            $t->string('city', 96)->nullable();
            $t->string('experience', 16)->nullable();
            $t->text('message')->nullable();
            $t->string('cv_path', 255)->nullable();
            $t->string('cv_name', 180)->nullable();
            $t->string('status', 16)->default('new')->index();   // new | contacted | interview | hired | rejected
            $t->text('notes')->nullable();
            $t->string('consent_text', 500);
            $t->string('locale', 5)->default('ro');
            $t->string('ip_hash', 64)->nullable();
            $t->timestamps();
        });

        $this->seedPage();
    }

    /** The page, once: never overwrites a "Carieră" page the team already has. */
    public function seedPage(): void
    {
        if (Schema::hasTable('pages') && ! Page::where('template', 'careers')->exists()
            && ! PageTranslation::where('locale', 'ro')->where('path', 'cariera')->exists()) {
            $page = app(PageSaver::class)->save(new Page, ['template' => 'careers', 'status' => 'published', 'is_indexable' => true, 'in_sitemap' => true,
                'published_at' => now(), 'tr' => ['ro' => ['title' => 'Carieră', 'slug' => 'cariera', 'status' => 'published', 'blocks' => [],
                    'meta_title' => 'Angajăm montator tâmplărie PVC și aluminiu — Ferestre Partner Târgu Mureș',
                    'meta_description' => 'Ferestre Partner angajează montator pentru ferestre și uși din PVC și aluminiu, în echipa de montaj din Târgu Mureș. Trimite-ne datele tale și te sunăm.']]]);
            $page->translation('ro')?->update(['blocks' => [
                ['type' => 'heading', 'level' => 2, 'text' => 'Angajăm montator tâmplărie PVC și aluminiu'],
                ['type' => 'paragraph', 'text' => 'Căutăm un coleg pentru echipa noastră de montaj din Târgu Mureș: un om serios, atent la detalii, căruia îi place să vadă lucrul bine făcut.'],
                ['type' => 'heading', 'level' => 3, 'text' => 'Ce vei face'],
                ['type' => 'list', 'items' => [
                    'montaj de ferestre și uși din PVC și aluminiu, la case, blocuri și clădiri comerciale;',
                    'lucru în echipă, împreună cu colegii cu experiență;',
                    'lucrări curate, finisate cu grijă, la clienții noștri.',
                ]],
                ['type' => 'paragraph', 'text' => 'Programul, salariul și celelalte detalii le discutăm la telefon sau la interviu. Completează formularul și te sunăm noi.'],
            ]]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_applications');
    }
};
