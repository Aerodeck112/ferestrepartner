<?php

namespace Tests\Feature;

use App\Filament\Resources\GeoCounties\Pages\EditGeoCounty;
use App\Filament\Resources\GeoCounties\Pages\ListGeoCounties;
use App\Filament\Resources\GeoPages\Pages\CreateGeoPage;
use App\Filament\Resources\GeoPages\Pages\EditGeoPage;
use App\Filament\Resources\GeoPages\Pages\ListGeoPages;
use App\Filament\Resources\GeoServices\Pages\ManageGeoServices;
use App\Models\GeoCounty;
use App\Models\GeoLocality;
use App\Models\GeoPage;
use App\Models\GeoService;
use App\Models\Lead;
use App\Models\Page;
use App\Models\User;
use App\Services\GeoPageSaver;
use App\Services\PageSaver;
use App\Support\GeoSeo;
use App\Support\Locales;
use App\Support\Seo;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\GeoSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\ProjectCategorySeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class GeoSeoTest extends TestCase
{
    use RefreshDatabase;

    protected User $editor;

    protected GeoCounty $mures;

    protected GeoLocality $reghin;

    protected GeoService $windows;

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
        $home = Page::create(['template' => 'home', 'status' => 'published', 'is_indexable' => true]);
        $home->saveTranslation('ro', ['title' => 'Acasă', 'slug' => '', 'path' => '', 'blocks' => []]);
        $product = Page::create(['template' => 'default', 'status' => 'published', 'is_indexable' => true, 'in_sitemap' => true]);
        $product->saveTranslation('ro', ['title' => 'Ferestre PVC', 'slug' => 'ferestre', 'path' => 'tamplarie-din-pvc/ferestre', 'blocks' => []]);
        $this->seed(GeoSeeder::class);

        $this->editor = User::factory()->create(['is_active' => true]);
        $this->editor->assignRole('editor');
        $this->mures = GeoCounty::where('code', 'MS')->first();
        $this->reghin = $this->mures->localities()->where('slug', 'reghin')->first();
        $this->windows = GeoService::all()->first(fn ($s) => $s->slug('ro') === 'ferestre-termopan');
    }

    /** A text written for one place: distinct sentences, so it is not a copy of another page. */
    protected function prose(string $seed, int $sentences = 40): string
    {
        $words = ['montaj', 'profil', 'geam', 'termoizolant', 'feronerie', 'măsurători', 'deplasare', 'garanție', 'renovare', 'casă',
            'bloc', 'balcon', 'izolare', 'fonică', 'aluminiu', 'culisant', 'pervaz', 'glaf', 'spumă', 'bandă', 'vapori', 'iarnă',
            'vară', 'echipă', 'program', 'acces', 'șantier', 'demontare', 'reciclare', 'finisaj', 'tencuială', 'vopsea'];
        mt_srand(crc32($seed));
        $out = [];
        for ($i = 0; $i < $sentences; $i++) {
            $s = [];
            for ($j = 0; $j < 9; $j++) {
                $s[] = $words[mt_rand(0, count($words) - 1)];
            }
            $out[] = ucfirst(implode(' ', $s)).'.';
        }
        mt_srand();

        return implode(' ', $out);
    }

    protected function complete(string $seed, string $title = 'Ferestre PVC în Reghin'): array
    {
        return [
            'title' => $title,
            'intro' => 'Montăm ferestre în zonă. '.$this->prose($seed.'-intro', 6),
            'blocks' => [['type' => 'paragraph', 'text' => $this->prose($seed)]],
            'travel_info' => 'Echipa vine din Târgu Mureș; programarea se face după măsurători.',
            'faq' => [
                ['q' => 'Cât durează montajul?', 'a' => 'Depinde de numărul de ferestre; vă spunem după măsurători.'],
                ['q' => 'Veniți și pentru o singură fereastră?', 'a' => 'Da, după confirmarea programului cu echipa.'],
            ],
            'meta_title' => null,
            'meta_description' => 'Ferestre PVC montate de Ferestre Partner în zonă.',
        ];
    }

    protected function geoPage(array $base, array $ro): GeoPage
    {
        $p = GeoPage::create($base + ['geo_county_id' => $this->mures->id, 'status' => 'published', 'is_indexable' => true]);
        $p->saveTranslation('ro', $ro);

        return $p->refresh();
    }

    public function test_seeder_has_real_counties_localities_and_linked_services(): void
    {
        $this->assertSame(42, GeoCounty::count());
        $this->assertSame(14, GeoLocality::count());
        $this->assertSame(13, GeoService::count());
        $this->assertSame('local', $this->mures->coverage);
        $this->assertSame(41, GeoCounty::where('coverage', 'on_request')->count());
        $this->assertNotNull($this->windows->page_id);
        $this->seed(GeoSeeder::class); // idempotent: never duplicates nor overwrites admin changes
        $this->assertSame(42, GeoCounty::count());
    }

    public function test_hub_shows_the_map_of_romania_with_coverage(): void
    {
        $this->get('/zone-deservite/')->assertOk()
            ->assertSee('data-geo-map', false)
            ->assertSee('Mureș')->assertSee('Harghita')
            ->assertSee('rel="alternate" hreflang="en"', false);
        $this->get('/en/service-areas/')->assertOk()->assertSee('data-geo-map', false);
    }

    public function test_local_page_is_hidden_while_draft_and_previewable_by_editors(): void
    {
        $p = $this->geoPage(['geo_locality_id' => $this->reghin->id, 'geo_service_id' => $this->windows->id, 'status' => 'draft'], $this->complete('a'));
        $this->assertSame('zone-deservite/mures/reghin/ferestre-termopan', $p->path('ro'));
        $this->get('/zone-deservite/mures/reghin/ferestre-termopan/')->assertNotFound();
        $this->actingAs($this->editor)->get('/zone-deservite/mures/reghin/ferestre-termopan/')->assertOk()->assertSee('Ferestre PVC în Reghin');
    }

    public function test_complete_page_is_indexed_with_service_and_faq_schema(): void
    {
        config(['app.noindex' => false]);
        $p = $this->geoPage(['geo_locality_id' => $this->reghin->id, 'geo_service_id' => $this->windows->id], $this->complete('b'));
        $this->assertSame([], $p->qualityIssues('ro'));
        $res = $this->get('/zone-deservite/mures/reghin/ferestre-termopan/')->assertOk()
            ->assertDontSee('noindex', false)
            ->assertSee('"@type":"Service"', false)
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee('"name":"Reghin"', false)
            ->assertSee('judet=Mure', false); // quote link carries the area
        $this->assertStringNotContainsString('"aggregateRating"', $res->getContent());

        $this->get('/sitemap.xml')->assertOk()->assertSee('/zone-deservite/mures/reghin/ferestre-termopan/', false)->assertSee('/zone-deservite/', false);
    }

    public function test_thin_page_is_published_as_noindex_and_left_out_of_the_sitemap(): void
    {
        config(['app.noindex' => false]);
        $p = $this->geoPage(['geo_locality_id' => $this->reghin->id], ['title' => 'Reghin', 'intro' => 'Lucrăm și în Reghin.']);
        $issues = $p->qualityIssues('ro');
        $this->assertNotEmpty($issues);
        $this->assertStringContainsString('prea scurt', $issues[0]);
        $this->assertFalse($p->isIndexable('ro'));
        $this->get('/zone-deservite/mures/reghin/')->assertOk()->assertSee('noindex', false);
        $this->get('/sitemap.xml')->assertDontSee('/zone-deservite/mures/reghin/', false);
    }

    public function test_a_copy_with_the_town_name_changed_is_flagged(): void
    {
        $text = $this->complete('same');
        $this->geoPage(['geo_locality_id' => $this->reghin->id], $text);
        $other = $this->mures->localities()->where('slug', '!=', 'reghin')->where('slug', '!=', 'targu-mures')->first();
        $copy = $text;
        $copy['title'] = 'Ferestre PVC în '.$other->name;
        $copy['intro'] = str_replace('zonă', $other->name, $text['intro']);
        $p2 = $this->geoPage(['geo_locality_id' => $other->id], $copy);
        $issues = implode(' ', $p2->qualityIssues('ro'));
        $this->assertStringContainsString('seamănă', $issues);
        $this->assertFalse($p2->isIndexable('ro'));

        $p3 = $this->geoPage(['geo_locality_id' => $this->mures->localities()->where('slug', 'sighisoara')->value('id')], $this->complete('different', 'Ferestre în Sighișoara'));
        $this->assertSame([], $p3->qualityIssues('ro'));
    }

    public function test_county_and_locality_urls_resolve_and_unknown_ones_404(): void
    {
        $this->geoPage([], $this->complete('county', 'Ferestre în județul Mureș'));
        $this->get('/zone-deservite/mures/')->assertOk()->assertSee('Ferestre în județul Mureș');
        $this->get('/zone-deservite/mures/nicaieri/')->assertNotFound();
        $this->get('/zone-deservite/atlantida/')->assertNotFound();
        $this->get('/zone-deservite/mures/reghin/')->assertNotFound(); // no page written for Reghin
    }

    public function test_quote_form_is_prefilled_from_the_local_page_link(): void
    {
        $quote = Page::create(['template' => 'quote', 'status' => 'published', 'is_indexable' => true]);
        $quote->saveTranslation('ro', ['title' => 'Cerere ofertă', 'slug' => 'cerere-oferta', 'path' => 'cerere-oferta', 'blocks' => []]);
        $this->get('/cerere-oferta/?judet=Mure%C8%99&localitate=Reghin')->assertOk()
            ->assertSee('value="Reghin"', false)->assertSee('value="Mureș"', false);
    }

    public function test_faq_block_in_content_pages_adds_faqpage_schema(): void
    {
        $saver = app(PageSaver::class);
        $blocks = $saver->fromBuilder([['type' => 'faq', 'data' => ['items' => [['q' => 'Ce garanție aveți?', 'a' => 'Cea din contract.'], ['q' => '', 'a' => 'gol']]]]]);
        $this->assertSame([['type' => 'faq', 'items' => [['q' => 'Ce garanție aveți?', 'a' => 'Cea din contract.']]]], $blocks);
        $p = Page::create(['template' => 'default', 'status' => 'published', 'is_indexable' => true]);
        $p->saveTranslation('ro', ['title' => 'Întrebări', 'slug' => 'intrebari', 'path' => 'intrebari', 'blocks' => $blocks]);
        $this->get('/intrebari/')->assertOk()->assertSee('"@type":"FAQPage"', false)->assertSee('Ce garanție aveți?');
    }

    public function test_organization_lists_only_counties_with_confirmed_coverage(): void
    {
        $json = json_encode(Seo::organization(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('Mureș', $json);
        $this->assertStringNotContainsString('Harghita', $json);
        GeoCounty::where('code', 'HR')->update(['coverage' => 'regular']);
        $this->assertStringContainsString('Harghita', json_encode(Seo::organization(), JSON_UNESCAPED_UNICODE));
    }

    public function test_llms_txt_lists_published_pages_and_is_off_on_staging(): void
    {
        $this->get('/llms.txt')->assertNotFound(); // APP_NOINDEX (staging)
        config(['app.noindex' => false]);
        $this->geoPage(['geo_locality_id' => $this->reghin->id, 'geo_service_id' => $this->windows->id], $this->complete('llms'));
        $res = $this->get('/llms.txt')->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertStringStartsWith('text/markdown', $res->headers->get('Content-Type'));
        $res->assertSee('# ', false)->assertSee('Ferestre PVC')->assertSee('/zone-deservite/mures/reghin/ferestre-termopan/', false)->assertSee('sitemap.xml', false);
    }

    public function test_distance_is_measured_from_the_showroom_and_hidden_nearby(): void
    {
        $this->assertNull(GeoSeo::distanceKm($this->mures->lat, $this->mures->lng));
        $cj = GeoCounty::where('code', 'CJ')->first();
        $km = GeoSeo::distanceKm($cj->lat, $cj->lng);
        $this->assertGreaterThan(60, $km);
        $this->assertLessThan(120, $km);
        $this->assertSame(0, $km % 10);
    }

    public function test_admin_creates_local_pages_and_rejects_duplicates(): void
    {
        $this->actingAs($this->editor);
        $data = ['geo_county_id' => $this->mures->id, 'geo_locality_id' => $this->reghin->id, 'geo_service_id' => $this->windows->id,
            'status' => 'draft', 'is_indexable' => true, 'tr' => ['ro' => $this->complete('admin') + ['blocks' => []]]];
        $data['tr']['ro']['blocks'] = [['type' => 'paragraph', 'data' => ['text' => $this->prose('admin')]]];

        Livewire::test(CreateGeoPage::class)->fillForm($data)->call('create')->assertHasNoFormErrors();
        $page = GeoPage::first();
        $this->assertSame('Ferestre PVC în Reghin', $page->translation('ro')->title);
        $this->assertCount(2, $page->translation('ro')->faq);

        try {
            app(GeoPageSaver::class)->save(new GeoPage, $data);
            $this->fail('Duplicate local page accepted');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Există deja', implode(' ', $e->validator->errors()->all()));
        }

        Livewire::test(EditGeoPage::class, ['record' => $page->id])->assertOk()
            ->fillForm(['status' => 'published'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('published', $page->fresh()->status);
        Livewire::test(ListGeoPages::class)->assertOk()->assertCanSeeTableRecords([$page]);
    }

    public function test_admin_manages_coverage_localities_and_services_with_crm_demand(): void
    {
        foreach ([['Mureș', 'new'], ['Mures', 'new'], ['Mureș', 'spam']] as $i => [$county, $status]) {
            Lead::create(['type' => 'contact', 'name' => 'Client '.$i, 'email' => "c$i@example.com", 'message' => 'x', 'county' => $county, 'status' => $status]);
        }
        $this->assertSame(2, GeoSeo::demand()['mures']);

        $this->actingAs($this->editor);
        Livewire::test(ListGeoCounties::class)->assertOk()->searchTable('Mure')->assertCanSeeTableRecords([$this->mures]);
        Livewire::test(ListGeoCounties::class)->callTableBulkAction('coverage', [GeoCounty::where('code', 'HR')->first()->id], ['coverage' => 'regular']);
        $this->assertSame('regular', GeoCounty::where('code', 'HR')->value('coverage'));
        Livewire::test(EditGeoCounty::class, ['record' => $this->mures->id])->assertOk()
            ->fillForm(['notes' => 'Echipă proprie.'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Echipă proprie.', $this->mures->fresh()->notes);

        Livewire::test(ManageGeoServices::class)->assertOk()
            ->callAction('create', ['names' => ['ro' => 'Plase insecte'], 'slugs' => ['ro' => 'Plase Insecte!'], 'is_active' => true])
            ->assertHasActionErrors(['slugs.ro']);
    }

    public function test_users_without_seo_rights_cannot_open_the_geo_manager(): void
    {
        $sales = User::factory()->create(['is_active' => true]);
        $sales->assignRole('sales');
        $this->actingAs($sales)->get('/admin/zone-deservite')->assertForbidden();
        $this->actingAs($sales)->get('/admin/pagini-locale')->assertForbidden();
    }
}
