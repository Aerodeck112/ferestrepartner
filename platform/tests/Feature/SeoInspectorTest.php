<?php

namespace Tests\Feature;

use App\Filament\Pages\SeoInspector as SeoInspectorPage;
use App\Jobs\RunSeoInspection;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\SeoAudit;
use App\Models\SeoLinkCheck;
use App\Models\User;
use App\Services\PageSaver;
use App\Services\SeoInspector;
use App\Support\Locales;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\ProjectCategorySeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class SeoInspectorTest extends TestCase
{
    use RefreshDatabase;

    protected Page $home;

    protected function prepareUrlForRequest($uri)
    {
        $uri = (string) $uri;

        return str_starts_with($uri, 'http') ? $uri : rtrim(url('/'), '/').'/'.ltrim($uri, '/');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class, ProjectCategorySeeder::class]);
        Locales::flush();
        Http::preventStrayRequests();
        $this->home = $this->page('', 'Acasă', [['type' => 'paragraph', 'text' => 'Ferestre și uși din PVC și aluminiu.']], 'home');
    }

    protected function page(string $path, string $title, array $blocks = [], string $template = 'default', array $extra = []): Page
    {
        $p = Page::create(['template' => $template, 'status' => 'published', 'is_indexable' => true, 'in_sitemap' => true]);
        $p->saveTranslation('ro', ['title' => $title, 'slug' => basename($path) ?: '', 'path' => $path, 'blocks' => $blocks] + $extra);

        return $p;
    }

    protected function text(int $words, string $seed): string
    {
        mt_srand(crc32($seed));
        $pool = ['profil', 'geam', 'montaj', 'feronerie', 'garnitură', 'pervaz', 'aluminiu', 'izolare', 'culoare', 'deschidere', 'ușă', 'fereastră', 'balcon', 'casă', 'măsurători'];
        $out = [];
        for ($i = 0; $i < $words; $i++) {
            $out[] = $pool[mt_rand(0, count($pool) - 1)];
        }
        mt_srand();

        return implode(' ', $out).'.';
    }

    protected function audit(string $path): SeoAudit
    {
        return SeoAudit::where('url', $this->u($path))->firstOrFail();
    }

    protected function u(string $path): string
    {
        return rtrim(url('/'), '/').$path;
    }

    protected function codes(string $path): array
    {
        return collect($this->audit($path)->issues)->pluck('code')->all();
    }

    public function test_good_page_scores_100_and_problems_are_found_where_they_are(): void
    {
        $this->page('ferestre', 'Ferestre', [
            ['type' => 'paragraph', 'text' => $this->text(220, 'ferestre')],
            ['type' => 'button', 'text' => 'Uși', 'href' => '/usi/'],
        ], extra: ['meta_title' => 'Ferestre PVC și aluminiu — Ferestre Partner Târgu Mureș', 'meta_description' => 'Ferestre din PVC și aluminiu Salamander, Aluprof și Reynaers, cu măsurători și montaj făcute de echipa Ferestre Partner.']);
        $this->page('usi', 'Uși', [
            ['type' => 'paragraph', 'text' => $this->text(220, 'usi')],
            ['type' => 'button', 'text' => 'Ferestre', 'href' => '/ferestre/'],
            ['type' => 'button', 'text' => 'Pagina veche', 'href' => '/pagina-care-nu-exista/'],
        ], extra: ['meta_title' => 'Uși de intrare și culisante — Ferestre Partner', 'meta_description' => 'Uși de intrare din aluminiu și PVC, uși culisante și pivotante: alegem împreună sistemul potrivit și le montăm noi.']);
        $this->page('orfana', 'Pagină fără linkuri', [['type' => 'paragraph', 'text' => $this->text(200, 'orfana')]]);

        $summary = app(SeoInspector::class)->run(external: false);
        $this->assertSame(5 + count(Locales::activeCodes()), $summary['pages']); // + the "Carieră" page (created by its migration) and the service-area page in each language

        $good = $this->audit('/ferestre/');
        $this->assertSame([], collect($good->issues)->whereIn('level', ['critical', 'warning'])->all(), json_encode($good->issues, JSON_UNESCAPED_UNICODE));
        $this->assertSame(2, $good->inbound);   // from /usi/ and from the product icons on the home page

        $usi = $this->audit('/usi/');
        $broken = collect($usi->issues)->firstWhere('code', 'links_broken');
        $this->assertSame('critical', $broken['level']);
        $this->assertStringContainsString('/pagina-care-nu-exista/', $broken['detail'][0]);
        $this->assertStringContainsString('404', $broken['detail'][0]);
        $this->assertLessThanOrEqual(75, $usi->score);

        $this->assertContains('orphan', $this->codes('/orfana/'));
        $this->assertNotContains('orphan', $this->codes('/'));
        $this->assertTrue(config('app.noindex'), 'staging setting restored after the run');
    }

    public function test_old_links_are_rewritten_and_gone_pages_reported_without_counting_as_visits(): void
    {
        Redirect::create(['source' => '/vechi/', 'target' => '/ferestre/', 'code' => 301, 'is_active' => true]);
        Redirect::create(['source' => '/sters/', 'target' => null, 'code' => 410, 'is_active' => true]);
        $this->page('ferestre', 'Ferestre', [
            ['type' => 'button', 'text' => 'Vechi', 'href' => 'https://www.ferestrepartner.ro/vechi/'],
            ['type' => 'button', 'text' => 'Șters', 'href' => '/sters/'],
        ]);
        app(SeoInspector::class)->run(external: false);

        // a content link to an old address is written straight to its new address, so no visit goes through the redirect
        $this->get('/ferestre/')->assertSee('href="/ferestre/"', false)->assertDontSee('/vechi/');
        $issues = collect($this->audit('/ferestre/')->issues)->keyBy('code');
        $this->assertArrayNotHasKey('links_redirect', $issues->all());
        $this->assertStringContainsString('410', $issues['links_broken']['detail'][0]);
        $this->assertSame(0, (int) Redirect::sum('hits'));
    }

    public function test_duplicate_titles_and_copied_text_are_flagged(): void
    {
        $same = $this->text(200, 'same');
        $this->page('a', 'Pagina A', [['type' => 'paragraph', 'text' => $same]], extra: ['meta_title' => 'Ferestre termopan — Ferestre Partner']);
        $this->page('b', 'Pagina B', [['type' => 'paragraph', 'text' => $same]], extra: ['meta_title' => 'Ferestre termopan — Ferestre Partner']);
        app(SeoInspector::class)->run(external: false);

        $this->assertContains('title_duplicate', $this->codes('/a/'));
        $this->assertContains('duplicate_content', $this->codes('/b/'));
        $dup = collect($this->audit('/a/')->issues)->firstWhere('code', 'title_duplicate');
        $this->assertSame([$this->u('/b/')], $dup['detail']);
    }

    public function test_hreflang_and_canonical_are_checked_between_languages(): void
    {
        $p = $this->page('ferestre', 'Ferestre', [['type' => 'paragraph', 'text' => $this->text(200, 'ro')]]);
        $p->saveTranslation('en', ['title' => 'Windows', 'slug' => 'windows', 'path' => 'windows', 'blocks' => [['type' => 'paragraph', 'text' => $this->text(200, 'en')]]]);
        app(SeoInspector::class)->run(external: false);
        $this->assertNotContains('hreflang', $this->codes('/ferestre/'));
        $this->assertNotContains('canonical', $this->codes('/en/windows/'));
        $this->assertSame(2, SeoAudit::where('subject_id', $p->id)->count());
    }

    public function test_the_page_reader_checks_title_headings_alt_texts_and_structured_data(): void
    {
        $r = app(SeoInspector::class)->read('<html><head><title>X</title><script type="application/ld+json">{bad</script></head><body>
            <h1>Unu</h1><main><h1>Doi</h1><h2>Sub</h2><h4>Salt</h4>
            <img src="/media/a.webp" width="10" height="10"><img src="/media/b.webp" alt="1752137055665blob (1)"><img src="/media/c.webp" alt="" aria-hidden="true">
            <img src="/media/d.webp" alt="Ușă de intrare din aluminiu antracit" width="1" height="1"></main></body></html>');
        $byCode = collect($r['issues'])->keyBy('code');
        $this->assertSame('notice', $byCode['title_length']['level']);
        $this->assertSame('warning', $byCode['description_missing']['level']);
        $this->assertSame('warning', $byCode['h1']['level']);
        $this->assertStringContainsString('H4', $byCode['headings']['detail'][0]);
        $this->assertSame(['a.webp'], $byCode['images_alt']['detail']);
        $this->assertStringContainsString('b.webp', $byCode['images_alt_filename']['detail'][0]);
        $this->assertSame(['b.webp'], $byCode['images_size']['detail']);
        $this->assertSame('critical', $byCode['structured_data']['level']);

        $this->assertTrue(SeoInspector::looksLikeFilename('IMG_2034.jpg'));
        $this->assertTrue(SeoInspector::looksLikeFilename('whatsapp-image-2024-09-23'));
        $this->assertFalse(SeoInspector::looksLikeFilename('Ușă culisantă Salamander evolutionDrive'));
    }

    public function test_external_links_are_checked_and_cached_for_seven_days(): void
    {
        Http::fake(['mort.example/*' => Http::response('', 404), 'viu.example/*' => Http::response('', 200), 'blocat.example/*' => Http::response('', 403)]);
        $this->page('linkuri', 'Linkuri', [
            ['type' => 'paragraph', 'text' => $this->text(200, 'ext')],
            ['type' => 'button', 'text' => 'Mort', 'href' => 'https://mort.example/pagina'],
            ['type' => 'button', 'text' => 'Viu', 'href' => 'https://viu.example/pagina'],
            ['type' => 'button', 'text' => 'Blocat', 'href' => 'https://blocat.example/pagina'],
        ]);
        app(SeoInspector::class)->run(external: true);
        $broken = collect($this->audit('/linkuri/')->issues)->firstWhere('code', 'links_broken');
        $this->assertCount(1, $broken['detail']);
        $this->assertStringContainsString('mort.example', $broken['detail'][0]);
        $this->assertSame([404, 200, 200], collect(['mort', 'viu', 'blocat'])->map(fn ($h) => SeoLinkCheck::where('url', "https://$h.example/pagina")->value('status'))->all());

        $sent = count(Http::recorded());
        app(SeoInspector::class)->run(external: true);
        $this->assertCount($sent, Http::recorded(), 'cached results are reused');
    }

    public function test_pages_that_are_no_longer_public_leave_the_report(): void
    {
        $p = $this->page('temporara', 'Temporară', [['type' => 'paragraph', 'text' => 'Text.']]);
        app(SeoInspector::class)->run(external: false);
        $this->assertTrue(SeoAudit::where('url', $this->u('/temporara/'))->exists());
        $p->update(['status' => 'draft']);
        app(SeoInspector::class)->run(external: false);
        $this->assertFalse(SeoAudit::where('url', $this->u('/temporara/'))->exists());
        $this->artisan('fp:seo-inspect', ['--no-external' => true])->assertSuccessful();
    }

    public function test_system_page_links_never_point_to_a_draft_translation(): void
    {
        $cfg = $this->page('configurator', 'Configurator', [], 'configurator');
        $cfg->saveTranslation('en', ['title' => 'Configurator', 'slug' => 'configurator', 'path' => 'configurator', 'blocks' => [], 'status' => 'draft']);
        $quote = $this->page('solicita-oferta', 'Solicită ofertă', [], 'quote');
        $quote->saveTranslation('en', ['title' => 'Request a quote', 'slug' => 'request-a-quote', 'path' => 'request-a-quote', 'blocks' => []]);
        $this->home->saveTranslation('en', ['title' => 'Home', 'slug' => '', 'path' => '', 'blocks' => []]);
        Cache::flush();

        $this->get($this->u('/en/request-a-quote/'))->assertOk()->assertSee('href="'.$this->u('/configurator/').'"', false)->assertDontSee($this->u('/en/configurator/'), false);
        app(SeoInspector::class)->run(external: false);
        $this->assertNotContains('links_broken', $this->codes('/en/request-a-quote/'));
    }

    public function test_templates_keep_headings_in_order_and_describe_pages_from_their_own_text(): void
    {
        config(['app.noindex' => false]);
        $child = $this->page('ferestre/aluprof', 'Aluprof MB86', [['type' => 'paragraph', 'text' => 'Sistem de ferestre din aluminiu.']]);
        $parent = $this->page('ferestre', 'Ferestre din aluminiu', [
            ['type' => 'heading', 'level' => 1, 'text' => 'Titlu importat ca H1'],
            ['type' => 'heading', 'level' => 4, 'text' => 'Beneficii'],
            ['type' => 'paragraph', 'text' => 'Aluprof MB77HS Citește mai mult'],
        ], extra: ['meta_description' => 'Aluprof MB77HS Citește mai mult Reynaers MasterPatio Citește mai mult']);
        $child->update(['parent_id' => $parent->id]);

        $html = $this->get('/ferestre/')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('<h2>Titlu importat ca H1</h2>', $html);
        $this->assertStringContainsString('<h3>Beneficii</h3>', $html); // no jump from H2 to H4
        preg_match('/<meta name="description" content="([^"]*)"/', $html, $m);
        $this->assertStringNotContainsString('Citește mai mult', $m[1]);
        $this->assertStringContainsString('Ferestre din aluminiu: Titlu importat ca H1, Beneficii', html_entity_decode($m[1]));
        $this->assertGreaterThanOrEqual(SeoInspector::DESC_MIN, mb_strlen(html_entity_decode($m[1])));
        $this->assertStringContainsString('/zone-deservite/"', $html); // footer link to the service areas
    }

    public function test_empty_pages_are_hidden_with_a_temporary_redirect_until_published_again(): void
    {
        $this->page('tamplarie-aluminiu/usi-culisante-din-aluminiu', 'Uși culisante din aluminiu', [['type' => 'paragraph', 'text' => 'Text.']]);
        $empty = $this->page('usi-culisante-de-aluminiu/cortizo-4200', 'Cortizo 4200', []);
        $this->artisan('fp:hide-empty-pages')->assertSuccessful();
        $this->assertSame('draft', $empty->fresh()->status);
        $this->get('/usi-culisante-de-aluminiu/cortizo-4200/')->assertStatus(302)->assertRedirect($this->u('/tamplarie-aluminiu/usi-culisante-din-aluminiu/'));

        $editor = User::factory()->create(['is_active' => true]);
        $editor->assignRole('editor');
        $this->actingAs($editor);
        app(PageSaver::class)->save($empty->fresh(), ['status' => 'published', 'tr' => ['ro' => ['title' => 'Cortizo 4200', 'slug' => 'cortizo-4200', 'blocks' => [['type' => 'paragraph', 'data' => ['text' => 'Text scris.']]]]]]);
        $this->assertSame(0, Redirect::where('code', 302)->count());
        $path = $empty->fresh()->translation('ro')->path;
        $this->get('/'.$path.'/')->assertOk();
        if ($path !== 'usi-culisante-de-aluminiu/cortizo-4200') {
            $this->get('/usi-culisante-de-aluminiu/cortizo-4200/')->assertStatus(301)->assertRedirect($this->u('/'.$path.'/'));
        }
    }

    public function test_suggestions_and_deliberate_noindex_do_not_lower_the_score(): void
    {
        $p = $this->page('scurta', 'Pagină scurtă', [['type' => 'paragraph', 'text' => 'Câteva cuvinte despre ferestre și uși din aluminiu, cu montaj.']],
            extra: ['meta_title' => 'Pagină scurtă despre ferestre — Ferestre Partner', 'meta_description' => 'Ferestre și uși din aluminiu cu montaj făcut de echipa Ferestre Partner din Târgu Mureș, pentru case și blocuri.']);
        $this->page('legaturi', 'Legături', [['type' => 'button', 'text' => 'Scurtă', 'href' => '/scurta/']]);
        app(SeoInspector::class)->run(external: false);
        $a = $this->audit('/scurta/');
        $this->assertSame('info', collect($a->issues)->firstWhere('code', 'thin_content')['level']);
        $this->assertSame(100, $a->score, json_encode($a->issues, JSON_UNESCAPED_UNICODE));
    }

    public function test_admin_screen_shows_results_details_and_starts_an_analysis(): void
    {
        Queue::fake();
        $this->page('usi', 'Uși', [['type' => 'button', 'text' => 'Rupt', 'href' => '/nu-exista/']]);
        app(SeoInspector::class)->run(external: false);
        $editor = User::factory()->create(['is_active' => true]);
        $editor->assignRole('editor');
        $audit = $this->audit('/usi/');

        $this->actingAs($editor)->get('/admin/seo-inspector')->assertOk()->assertSee('Scor intern mediu')->assertSee('Lighthouse');
        Livewire::test(SeoInspectorPage::class)
            ->assertCanSeeTableRecords([$audit])
            ->filterTable('issue', 'links_broken')->assertCanSeeTableRecords([$audit])->assertCanNotSeeTableRecords([$this->audit('/zone-deservite/')])
            ->mountTableAction('details', $audit->getKey())->assertHasNoErrors();
        Livewire::test(SeoInspectorPage::class)->callAction('run');
        $detail = view('filament.pages.seo-inspector-detail', ['audit' => $audit])->render();
        $this->assertStringContainsString('/nu-exista/', $detail);
        $this->assertStringContainsString('Linkuri defecte', $detail);
        Queue::assertPushed(RunSeoInspection::class);
        $this->assertStringContainsString('/admin/pagini/', SeoInspectorPage::editUrl($audit));

        $sales = User::factory()->create(['is_active' => true]);
        $sales->assignRole('sales');
        $this->actingAs($sales)->get('/admin/seo-inspector')->assertForbidden();
    }
}
