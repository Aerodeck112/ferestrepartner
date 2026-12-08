<?php

namespace Tests\Feature;

use App\Filament\Pages\Translations;
use App\Filament\Pages\UiTexts;
use App\Filament\Resources\Languages\Pages\ManageLanguages;
use App\Filament\Resources\TranslationTerms\Pages\ManageTranslationTerms;
use App\Models\Language;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\Redirect;
use App\Models\TranslationTerm;
use App\Models\UiTranslation;
use App\Models\User;
use App\Services\PageSaver;
use App\Services\TranslationTransfer;
use App\Support\Locales;
use App\Support\Translations as Tr;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\ProjectCategorySeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TranslationTermSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class TranslationManagerTest extends TestCase
{
    use RefreshDatabase;

    protected User $editor;

    protected Page $about;

    protected function prepareUrlForRequest($uri)
    {
        $uri = (string) $uri;

        return str_starts_with($uri, 'http') ? $uri : rtrim(url('/'), '/').'/'.ltrim($uri, '/');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class, ProjectCategorySeeder::class, TranslationTermSeeder::class]);
        Locales::flush();
        $this->editor = User::factory()->create(['is_active' => true]);
        $this->editor->assignRole('editor');

        $home = Page::create(['template' => 'home', 'status' => 'published', 'is_indexable' => true]);
        $home->saveTranslation('ro', ['title' => 'Acasă', 'slug' => '', 'path' => '', 'blocks' => []]);
        $home->saveTranslation('en', ['title' => 'Home', 'slug' => '', 'path' => '', 'blocks' => []]);
        $this->about = Page::create(['template' => 'default', 'status' => 'published', 'is_indexable' => true, 'in_sitemap' => true]);
        $this->about->saveTranslation('ro', ['title' => 'Despre noi', 'slug' => 'about-us', 'path' => 'about-us', 'blocks' => [
            ['type' => 'heading', 'level' => 2, 'text' => 'Uși culisante Salamander'],
            ['type' => 'paragraph', 'text' => 'Montăm uși culisante și ferestre din 2003.'],
            ['type' => 'list', 'items' => ['Măsurători', 'Montaj']],
        ]]);
        $this->about->saveTranslation('en', ['title' => 'About us', 'slug' => 'about-us', 'path' => 'about-us', 'blocks' => [
            ['type' => 'heading', 'level' => 2, 'text' => 'Salamander sliding doors'],
            ['type' => 'paragraph', 'text' => 'We have been installing sliding doors and windows since 2003.'],
            ['type' => 'list', 'items' => ['Measurements', 'Installation']],
        ]]);
    }

    public function test_new_translations_start_in_review_and_draft_ones_are_not_public(): void
    {
        $en = $this->about->translations()->where('locale', 'en')->first();
        $this->assertSame('review', $en->status);
        $this->assertSame('approved', $this->about->translations()->where('locale', 'ro')->value('status'));
        $this->assertNotNull($en->source_hash);
        $this->get('/en/about-us/')->assertOk();
        $this->get('/about-us/')->assertSee('hreflang="en"', false)->assertSee('hreflang="x-default"', false)
            ->assertSee('id="fp-lang-suggest" data-current="ro"', false)->assertSee('This page is also available in English.');

        $en->update(['status' => 'draft']);
        $this->get('/en/about-us/')->assertNotFound();
        $this->get('/about-us/')->assertDontSee('rel="alternate" hreflang="en"', false)->assertDontSee('/en/about-us/', false)
            ->assertDontSee('fp-lang-suggest', false);
        $this->assertStringNotContainsString('/en/about-us/', $this->get('/sitemap.xml')->getContent());
        $this->actingAs($this->editor)->get('/en/about-us/')->assertOk()->assertSee('noindex', false); // preview for the team
    }

    public function test_changes_of_the_romanian_text_mark_translations_outdated_until_synced_or_approved(): void
    {
        $page = fn () => Page::with('translations')->find($this->about->id);
        $this->assertSame('review', Tr::state($page(), 'en'));
        $this->assertSame('missing', Tr::state($page(), 'hu'));

        $ro = $this->about->translations()->where('locale', 'ro')->first();
        $ro->update(['title' => 'Despre Ferestre Partner']);
        $this->assertSame('outdated', Tr::state($page(), 'en'));
        $this->assertSame(1, Translations::filterState(Page::query(), 'en', 'outdated')->count());
        $this->assertNotContains($this->about->id, Translations::filterState(Page::query(), 'en', 'review')->pluck('id')->all());

        // only the slug changed: still outdated; the content was rewritten: up to date
        $en = $this->about->translations()->where('locale', 'en')->first();
        $en->update(['slug' => 'about-us']);
        $this->assertSame('outdated', Tr::state($page(), 'en'));
        $en->update(['title' => 'About Ferestre Partner']);
        $this->assertSame('review', Tr::state($page(), 'en'));

        // page editor: "checked against the current Romanian text"
        $ro->update(['title' => 'Despre noi']);
        $saver = app(PageSaver::class);
        $data = $saver->fill($page());
        $data['tr']['en']['mark_synced'] = true;
        $data['tr']['en']['status'] = 'approved';
        $saver->save($page(), $data);
        $this->assertSame('approved', Tr::state($page(), 'en'));
        $this->assertNotNull($this->about->translations()->where('locale', 'en')->value('reviewed_at'));
    }

    public function test_manager_screen_bulk_approves_and_hides_translations(): void
    {
        $this->actingAs($this->editor)->get(Translations::getUrl())->assertOk()->assertSee('Magyar')->assertSee('Despre noi');
        $this->get('/admin/traduceri/dictionar')->assertOk()->assertSee('Aluprof');
        $this->get(UiTexts::getUrl())->assertOk();
        $this->get('/admin/limbi')->assertForbidden(); // languages: settings permission

        Livewire::test(Translations::class)
            ->callTableBulkAction('status_approved', [$this->about->id], ['locales' => ['en']])
            ->assertHasNoTableBulkActionErrors();
        $this->assertSame('approved', $this->about->translations()->where('locale', 'en')->value('status'));
        $this->assertSame($this->editor->id, $this->about->translations()->where('locale', 'en')->value('reviewed_by'));

        Livewire::test(Translations::class)
            ->filterTable('state', ['locale' => 'hu', 'state' => 'missing'])
            ->assertCanSeeTableRecords([$this->about])
            ->filterTable('state', ['locale' => 'en', 'state' => 'missing'])
            ->assertCanNotSeeTableRecords([$this->about]);

        Livewire::test(Translations::class)->callTableBulkAction('status_draft', [$this->about->id], ['locales' => ['en']]);
        $this->get('/en/about-us/')->assertOk(); // logged-in editor still previews it
        auth()->logout();
        $this->get('/en/about-us/')->assertNotFound();
    }

    public function test_localized_addresses_follow_the_title_with_301_for_the_subtree(): void
    {
        $child = Page::create(['template' => 'default', 'status' => 'published', 'parent_id' => $this->about->id]);
        $child->saveTranslation('ro', ['title' => 'Echipa', 'slug' => 'echipa', 'path' => 'about-us/echipa', 'blocks' => []]);
        $child->saveTranslation('en', ['title' => 'Our team', 'slug' => 'echipa', 'path' => 'about-us/echipa', 'blocks' => []]);
        $this->about->translations()->where('locale', 'en')->update(['title' => 'Who we are']);

        $this->actingAs($this->editor);
        Livewire::test(Translations::class)
            ->callTableBulkAction('slugs', [$this->about->id, $child->id], ['locale' => 'en'])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSame('who-we-are', $this->about->translations()->where('locale', 'en')->value('path'));
        $this->assertSame('who-we-are/our-team', $child->translations()->where('locale', 'en')->value('path'));
        $this->assertSame('about-us', $this->about->translations()->where('locale', 'ro')->value('path')); // Romanian URLs stay
        $this->assertSame('/en/who-we-are/', Redirect::where('source', '/en/about-us/')->value('target'));
        $this->assertSame('/en/who-we-are/our-team/', Redirect::where('source', '/en/about-us/echipa/')->value('target'));
        $this->assertSame(0, Redirect::where('target', '/en/who-we-are/echipa/')->count()); // no chains
        auth()->logout();
        $this->assertStringEndsWith('/en/who-we-are/', $this->get('/en/about-us/')->assertStatus(301)->headers->get('Location'));
        $this->get('/about-us/')->assertSee('href="http://localhost/en/who-we-are/"', false);
    }

    public function test_excel_round_trip_creates_complete_translations_only(): void
    {
        $transfer = app(TranslationTransfer::class);
        $rows = $transfer->rows('hu', [$this->about->id]);
        $keys = array_column($rows, 1);
        $this->assertSame(['title', 'blocks.0.text', 'blocks.1.text', 'blocks.2.items.0', 'blocks.2.items.1'], $keys);

        $hu = ['title' => 'Rólunk', 'blocks.0.text' => 'Salamander tolóajtók', 'blocks.1.text' => '2003 óta szerelünk tolóajtókat és ablakokat.',
            'blocks.2.items.0' => 'Felmérés', 'blocks.2.items.1' => 'Beépítés'];
        $file = $this->xlsx($rows, array_diff_key($hu, ['blocks.2.items.1' => 1])); // one text missing
        $r = $transfer->import($file, 'hu');
        $this->assertSame(0, $r['created']);
        $this->assertCount(1, $r['skipped']);
        $this->assertFalse($this->about->translations()->where('locale', 'hu')->exists());

        $r = $transfer->import($this->xlsx($rows, $hu), 'hu');
        $this->assertSame(1, $r['created']);
        $t = $this->about->translations()->where('locale', 'hu')->first();
        $this->assertSame('review', $t->status);
        $this->assertSame('rolunk', $t->path); // address from the translated title
        $this->assertSame('Beépítés', $t->blocks[2]['items'][1]);
        $this->assertSame(2, $t->blocks[0]['level']);

        // a translation with another structure keeps its blocks; title and SEO texts are imported
        $this->about->translations()->where('locale', 'en')->first()->update(['blocks' => [['type' => 'paragraph', 'text' => 'Short English text.']]]);
        $enRows = $transfer->rows('en', [$this->about->id]);
        $this->assertSame('-', end($enRows)[1]);
        $r = $transfer->import($this->xlsx($enRows, ['title' => 'About Ferestre Partner']), 'en');
        $this->assertSame(1, $r['updated']);
        $en = $this->about->translations()->where('locale', 'en')->first();
        $this->assertSame('About Ferestre Partner', $en->title);
        $this->assertCount(1, $en->blocks);
    }

    public function test_dictionary_flags_missing_approved_terms(): void
    {
        $ro = $this->about->translations()->where('locale', 'ro')->first();
        $en = $this->about->translations()->where('locale', 'en')->first();
        $this->assertSame([], Tr::terminologyIssues($ro, $en)); // "uși culisante" is only proposed

        TranslationTerm::where('term', 'uși culisante')->update(['status' => 'approved']);
        Tr::flushTerms();
        $this->assertSame([], Tr::terminologyIssues($ro, $en)); // "sliding doors" present

        $en->update(['blocks' => [['type' => 'paragraph', 'text' => 'We install patio doors since 2003.']]]);
        $issues = collect(Tr::terminologyIssues($ro, $en))->pluck('term')->all();
        $this->assertContains('uși culisante', $issues);
        $this->assertContains('Salamander', $issues); // brands must stay as they are
        $this->assertNotEmpty(collect(Tr::termsIn('Feronerie MACO', 'hu'))->firstWhere('term', 'feronerie'));
    }

    public function test_interface_texts_are_overridden_from_the_admin_and_survive_files(): void
    {
        $this->assertSame('Accept all', __('site.consent_accept', [], 'en'));
        $this->actingAs($this->editor);
        $row = UiTexts::class;
        Livewire::test($row)
            ->filterTable('locale', 'en')
            ->callTableAction('edit', 'site:consent_accept', ['value' => 'Accept cookies'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('Accept cookies', __('site.consent_accept', [], 'en'));

        // placeholders must be kept
        Livewire::test($row)->filterTable('locale', 'en')->callTableAction('edit', 'forms:errors.required', ['value' => 'Required field']);
        $this->assertFalse(UiTranslation::where('key', 'errors.required')->exists());

        // a language without files (Spanish) can be completed in the admin
        UiTranslation::create(['locale' => 'es', 'group' => 'site', 'key' => 'consent_accept', 'value' => 'Aceptar todo']);
        $this->assertSame('Aceptar todo', __('site.consent_accept', [], 'es'));
        UiTranslation::where('locale', 'en')->first()->delete();
        $this->assertSame('Accept all', __('site.consent_accept', [], 'en'));
    }

    public function test_languages_are_activated_only_with_a_translated_home_page(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin)->get('/admin/limbi')->assertOk()->assertSee('Deutsch');
        $es = Language::where('code', 'es')->first();

        Livewire::test(ManageLanguages::class)->callTableAction('activate', $es);
        $this->assertFalse($es->fresh()->is_active);
        $this->get('/es/')->assertNotFound();

        $home = Page::where('template', 'home')->first();
        $home->saveTranslation('es', ['title' => 'Inicio', 'slug' => '', 'path' => '', 'blocks' => []]);
        Livewire::test(ManageLanguages::class)->callTableAction('activate', $es);
        $this->assertTrue($es->fresh()->is_active);
        $this->get('/es/')->assertOk()->assertSee('lang="es-ES"', false);
        $this->get('/')->assertSee('hreflang="es-ES"', false);

        // a new language is created inactive; its prefix cannot shadow a Romanian page
        Livewire::test(ManageLanguages::class)
            ->callAction('create', ['code' => 'pl', 'native_name' => 'Polski', 'name' => 'Polish', 'hreflang' => 'pl-PL', 'url_prefix' => 'about-us'])
            ->assertHasActionErrors(['url_prefix']);
        Livewire::test(ManageLanguages::class)
            ->callAction('create', ['code' => 'pl', 'native_name' => 'Polski', 'name' => 'Polish', 'hreflang' => 'pl-PL', 'url_prefix' => 'pl'])
            ->assertHasNoActionErrors();
        $this->assertFalse(Language::where('code', 'pl')->value('is_active'));

        // re-running the seeders (update) keeps what the admin changed
        $this->seed(LanguageSeeder::class);
        $this->assertTrue($es->fresh()->is_active);
    }

    public function test_untranslated_project_points_search_engines_to_the_original(): void
    {
        $p = Project::create(['status' => 'published', 'project_category_id' => ProjectCategory::where('key', 'comercial')->value('id')]);
        $p->saveTranslation('ro', ['title' => 'Hotel Agora', 'slug' => 'hotel-agora']);
        $this->get('/en/portfolio/hotel-agora/')->assertOk()
            ->assertSee('rel="canonical" href="http://localhost/portofoliu/hotel-agora/"', false)
            ->assertSee('<h1 lang="ro">', false)
            ->assertSee('This project is described in Romanian only.')
            ->assertDontSee('rel="alternate" hreflang="en"', false);
    }

    public function test_dictionary_screen_creates_terms(): void
    {
        $this->actingAs($this->editor);
        Livewire::test(ManageTranslationTerms::class)
            ->callAction('create', ['term' => 'ușă de intrare', 'status' => 'proposed', 'translations' => ['en' => 'entrance door', 'hu' => 'bejárati ajtó']])
            ->assertHasNoActionErrors();
        $this->assertSame('bejárati ajtó', TranslationTerm::where('term', 'ușă de intrare')->first()->translations['hu']);
    }

    /** Fills the "new translation" column of exported rows and writes an .xlsx. */
    protected function xlsx(array $rows, array $values): string
    {
        $file = tempnam(sys_get_temp_dir(), 'tt').'.xlsx';
        $w = new Writer;
        $w->openToFile($file);
        $w->addRow(Row::fromValues(TranslationTransfer::HEAD));
        foreach ($rows as $r) {
            $r[5] = $values[$r[1]] ?? '';
            $w->addRow(Row::fromValues($r));
        }
        $w->close();

        return $file;
    }
}
