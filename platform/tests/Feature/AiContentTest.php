<?php

namespace Tests\Feature;

use App\Filament\Pages\Translations;
use App\Filament\Resources\AiSuggestions\AiSuggestionResource;
use App\Filament\Resources\AiSuggestions\Pages\ListAiSuggestions;
use App\Filament\Resources\AiSuggestions\Pages\ViewAiSuggestion;
use App\Filament\Resources\GeoPages\Pages\EditGeoPage;
use App\Filament\Resources\SitePages\Pages\EditSitePage;
use App\Models\AiSuggestion;
use App\Models\AiUsage;
use App\Models\GeoCounty;
use App\Models\GeoPage;
use App\Models\GeoService;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\Setting;
use App\Models\TranslationTerm;
use App\Models\User;
use App\Services\Ai\ContentWriter;
use App\Support\Locales;
use App\Support\Translations as Tr;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\GeoSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\ProjectCategorySeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TranslationTermSeeder;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Phase 12, slice 3: AI-assisted translation, local page drafts and descriptions for Google, always applied by a person. */
class AiContentTest extends TestCase
{
    use RefreshDatabase;

    protected const API = 'https://api.anthropic.com/v1/messages';

    protected User $editor;

    protected Page $about;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class, ProjectCategorySeeder::class, TranslationTermSeeder::class]);
        Locales::flush();
        Http::preventStrayRequests();
        $home = Page::create(['template' => 'home', 'status' => 'published', 'is_indexable' => true]);
        $home->saveTranslation('ro', ['title' => 'Acasă', 'slug' => '', 'path' => '', 'blocks' => []]);
        $this->about = Page::create(['template' => 'default', 'status' => 'published', 'is_indexable' => true, 'in_sitemap' => true]);
        $this->about->saveTranslation('ro', ['title' => 'Ferestre cu glaf', 'slug' => 'ferestre-cu-glaf', 'path' => 'ferestre-cu-glaf',
            'meta_description' => null, 'blocks' => [
                ['type' => 'heading', 'level' => 2, 'text' => 'Montaj și glaf'],
                ['type' => 'paragraph', 'text' => 'Montăm ferestre din PVC și aluminiu, cu glaf interior, din 2003.'],
                ['type' => 'image', 'media_id' => 7, 'alt' => 'Fereastră montată'],
            ]]);
        $this->editor = User::factory()->create(['is_active' => true, 'name' => 'Elena Editor']);
        $this->editor->assignRole('editor');
        $this->actingAs($this->editor);
    }

    /** The page's own translation in $locale (translation() falls back to Romanian). */
    protected function tr(string $locale): ?PageTranslation
    {
        return PageTranslation::where('page_id', $this->about->id)->where('locale', $locale)->first();
    }

    protected function configureAi(): void
    {
        Setting::put('ai', 'key_anthropic', 'sk-ant-test', encrypt: true);
    }

    /** A Messages API answer whose text is $json (array → JSON). */
    protected function claude(array|string $json, string $stop = 'end_turn'): PromiseInterface
    {
        return Http::response(['id' => 'm', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5', 'stop_reason' => $stop,
            'usage' => ['input_tokens' => 1200, 'output_tokens' => 400],
            'content' => [['type' => 'text', 'text' => is_array($json) ? "```json\n".json_encode($json, JSON_UNESCAPED_UNICODE)."\n```" : $json]]]);
    }

    public function test_without_a_provider_there_are_no_ai_buttons_and_queued_work_fails_honestly(): void
    {
        $this->assertFalse(ContentWriter::available());
        Livewire::test(EditSitePage::class, ['record' => $this->about->id])->assertActionHidden('ai_translate');
        Livewire::test(Translations::class)->assertTableBulkActionHidden('ai_translate');

        $s = AiSuggestion::create(['kind' => 'translation', 'subject_type' => $this->about->getMorphClass(), 'subject_id' => $this->about->id, 'locale' => 'en']);
        app(ContentWriter::class)->generate($s);
        $this->assertSame('failed', $s->status);
        $this->assertStringContainsString('nu este configurat', $s->error);
        Http::assertNothingSent();
    }

    public function test_translation_uses_the_glossary_flags_problems_and_reaches_the_site_only_when_applied(): void
    {
        $this->configureAi();
        TranslationTerm::where('term', 'glaf')->update(['status' => 'approved']);
        Tr::flushTerms();
        $answer = ['title' => 'Windows with sills', 'blocks.0.text' => 'Installation and sills',
            'blocks.1.text' => 'We install PVC and aluminium windows, with a 10-year warranty, since 2003.', 'blocks.2.alt' => 'Installed window'];
        Http::fakeSequence(self::API)->pushResponse($this->claude($answer))
            ->pushResponse($this->claude(['blocks.1.text' => 'We install PVC and aluminium windows with interior sills, since 2003.'] + $answer));

        Livewire::test(Translations::class)
            ->callTableBulkAction('ai_translate', [$this->about->id], ['locale' => 'en', 'scope' => 'needed'])
            ->assertNotified();

        $s = AiSuggestion::sole();
        $this->assertSame('pending', $s->status);
        $this->assertSame('Windows with sills', $s->proposed['title']);
        Http::assertSent(function (HttpRequest $r) {
            $system = $r['system'][0]['text'];

            return str_contains($system, 'into English') && str_contains($system, 'glaf → interior window sill / window sill / window board [required]')
                && str_contains($system, 'montaj → installation / fitting [preferred]')
                && str_contains(json_encode($r['messages'], JSON_UNESCAPED_UNICODE), 'Montăm ferestre din PVC');
        });
        $flags = implode(' | ', $s->flags);
        $this->assertStringContainsString('10-year', $flags);                 // a figure that is not in the Romanian text
        $this->assertStringContainsString('„glaf” → „interior window sill', $flags); // "sills" is not the approved equivalent
        $this->assertSame('translation', AiUsage::sole()->feature);
        $this->assertSame(['10-year'], $s->figures);

        // nothing is on the site yet
        $this->assertNull($this->tr('en'));

        // an invented value cannot be applied, even when the reviewer ticks the box: the translation is generated again
        Livewire::test(ViewAiSuggestion::class, ['record' => $s->id])
            ->callAction('apply', ['status' => 'draft', 'checked' => true])
            ->assertNotified('Textul conține încă valori care nu apar în sursă: 10-year. Generează traducerea din nou sau tradu manual.');
        $this->assertNull($this->tr('en'));
        Livewire::test(ViewAiSuggestion::class, ['record' => $s->id])->callAction('again')->assertRedirect();
        $s = AiSuggestion::sole();
        $this->assertSame('pending', $s->status);
        $this->assertNull($s->figures);

        // the reviewer must confirm what is still flagged (the glossary term); applying as draft creates the page in English, not public
        Livewire::test(ViewAiSuggestion::class, ['record' => $s->id])
            ->callAction('apply', ['status' => 'draft', 'checked' => false])->assertHasActionErrors(['checked']);
        Livewire::test(ViewAiSuggestion::class, ['record' => $s->id])
            ->callAction('apply', ['status' => 'draft', 'checked' => true])->assertHasNoActionErrors();
        $en = $this->tr('en');
        $this->assertSame('draft', $en->status);
        $this->assertSame('Windows with sills', $en->title);
        $this->assertSame('Installed window', $en->blocks[2]['alt']);
        $this->assertSame(7, $en->blocks[2]['media_id']); // links and images are kept from the Romanian page
        $this->assertSame('applied', $s->fresh()->status);
        $this->assertSame($this->editor->id, $s->fresh()->reviewed_by);
    }

    public function test_a_translation_is_not_applied_after_the_romanian_text_changed_and_partial_answers_cannot_create_a_page(): void
    {
        $this->configureAi();
        Http::fake([self::API => $this->claude(['title' => 'Windows with sills', 'blocks.0.text' => 'Installation'])]);
        $s = ContentWriter::queue('translation', $this->about, 'hu');
        $s->refresh();
        $this->assertSame('pending', $s->status);
        $this->assertStringContainsString('texte nu au fost traduse', implode(' ', $s->flags));
        Livewire::test(ViewAiSuggestion::class, ['record' => $s->id])->callAction('apply', ['status' => 'review', 'checked' => true]);
        $this->assertNull($this->tr('hu'));
        $this->assertSame('pending', $s->fresh()->status);

        $full = ContentWriter::queue('translation', $this->about, 'fr');
        $this->assertSame('pending', $full->fresh()->status);
        $this->about->saveTranslation('ro', ['title' => 'Ferestre cu glaf interior'] + $this->about->translation('ro')->only(['slug', 'path', 'blocks']));
        $this->assertTrue(ContentWriter::stale($full->fresh()));
        Livewire::test(ViewAiSuggestion::class, ['record' => $full->id])->callAction('apply', ['status' => 'review', 'checked' => true])
            ->assertNotified('Textul în română s-a schimbat după generare. Generează traducerea din nou.');
        $this->assertNull($this->tr('fr'));
    }

    public function test_cut_off_or_malformed_answers_fail_with_a_clear_message_and_can_be_regenerated(): void
    {
        $this->configureAi();
        Http::fakeSequence(self::API)->pushResponse($this->claude('{"title": "Windows', 'max_tokens'))->pushResponse($this->claude('Sorry, I cannot.'));
        $s = ContentWriter::queue('translation', $this->about, 'en')->refresh();
        $this->assertSame('failed', $s->status);
        $this->assertStringContainsString('întrerupt', $s->error);
        $t = ContentWriter::queue('translation', $this->about, 'en')->refresh();
        $this->assertSame('failed', $t->status);
        $this->assertStringContainsString('forma așteptată', $t->error);
        $this->assertSame(1, AiSuggestion::count()); // the older open suggestion was replaced
    }

    public function test_meta_description_for_a_translation_keeps_it_outdated_and_needs_a_person(): void
    {
        $this->configureAi();
        $this->about->saveTranslation('en', ['title' => 'Windows', 'slug' => 'windows', 'path' => 'windows', 'status' => 'review', 'blocks' => [
            ['type' => 'paragraph', 'text' => 'We install PVC and aluminium windows with interior window sills, measured and fitted by our own team.'],
        ]]);
        $this->about->saveTranslation('ro', ['title' => 'Ferestre cu glaf nou'] + $this->about->translation('ro')->only(['slug', 'path', 'blocks']));
        $this->assertSame('outdated', Tr::state($this->about->fresh('translations'), 'en'));

        Http::fake([self::API => $this->claude(['meta_description' => 'PVC and aluminium windows with interior sills, measured and fitted by our own team in Romania. Delivery in 5 days.'])]);
        Livewire::test(EditSitePage::class, ['record' => $this->about->id])
            ->callAction('ai_meta', ['locale' => 'en'])->assertNotified('Cererea a fost trimisă asistentului AI');
        $s = AiSuggestion::sole();
        $this->assertSame('meta', $s->kind);
        $this->assertStringContainsString('5 days', implode(' ', $s->flags));

        Livewire::test(ViewAiSuggestion::class, ['record' => $s->id])
            ->assertActionVisible('apply')
            ->callAction('apply', ['meta_description' => 'PVC and aluminium windows with interior sills, measured and fitted by our own team.', 'checked' => true])
            ->assertHasNoActionErrors();
        $page = $this->about->fresh('translations');
        $this->assertSame('PVC and aluminium windows with interior sills, measured and fitted by our own team.', $page->translation('en')->meta_description);
        $this->assertSame('outdated', Tr::state($page, 'en')); // a new description does not mark the translation up to date
        Http::assertSent(fn (HttpRequest $r) => str_contains($r['system'][0]['text'], 'meta description') && str_contains(json_encode($r['messages']), 'interior window sills'));
    }

    public function test_local_page_draft_uses_real_data_and_the_editor_chooses_what_goes_in(): void
    {
        $this->configureAi();
        $this->seed(GeoSeeder::class);
        $mures = GeoCounty::where('code', 'MS')->first();
        $reghin = $mures->localities()->where('slug', 'reghin')->first();
        $service = GeoService::all()->first(fn ($s) => $s->slug('ro') === 'ferestre-termopan');
        $page = GeoPage::create(['geo_county_id' => $mures->id, 'geo_locality_id' => $reghin->id, 'geo_service_id' => $service->id, 'status' => 'draft', 'is_indexable' => true]);
        $page->saveTranslation('ro', ['title' => 'Ferestre termopan în Reghin', 'intro' => null, 'faq' => [['q' => 'Veniți la măsurători?', 'a' => 'Da, după programare.']]]);
        $project = Project::create(['status' => 'published', 'county' => 'Mureș', 'locality' => 'Reghin', 'year' => 2022, 'published_at' => now()]);
        $project->saveTranslation('ro', ['title' => 'Casă unifamilială Reghin', 'slug' => 'casa-reghin', 'summary' => 'Ferestre PVC și ușă de intrare din aluminiu.']);

        Http::fake([self::API => $this->claude([
            'intro' => 'Pentru casele și blocurile din Reghin montăm ferestre termopan din PVC și aluminiu.',
            'sections' => [['heading' => 'Lucrări în Reghin', 'text' => 'O casă unifamilială din Reghin are ferestre PVC și ușă de intrare din aluminiu.']],
            'travel_info' => '',
            'faq' => [['q' => 'Cât costă o fereastră?', 'a' => 'În jur de 900 lei, montajul în 3 zile.']],
            'meta_title' => 'Ferestre termopan în Reghin',
            'meta_description' => 'Ferestre termopan din PVC și aluminiu pentru case și apartamente din Reghin, cu măsurători și montaj.',
            'editor_notes' => ['Adăugați detalii despre programarea deplasărilor în Reghin.'],
        ])]);

        Livewire::test(EditGeoPage::class, ['record' => $page->id])->callAction('ai_draft', ['locale' => 'ro'])->assertNotified();
        $s = AiSuggestion::sole();
        $this->assertSame('pending', $s->status);
        Http::assertSent(function (HttpRequest $r) {
            $all = $r['system'][0]['text'].json_encode($r['messages'], JSON_UNESCAPED_UNICODE);

            return str_contains($all, 'Never invent prices') && str_contains($all, 'Casă unifamilială Reghin')
                && str_contains($all, 'Place: Reghin') && str_contains($all, 'editor_notes');
        });
        $flags = implode(' | ', $s->flags);
        $this->assertStringContainsString('900 lei', $flags);
        $this->assertStringContainsString('3 zile', $flags);
        $this->assertStringContainsString('deplasare și montaj trebuie scrise de echipă', $flags);

        $html = (string) AiSuggestionResource::comparison($s);
        $this->assertStringContainsString('Ce trebuie să completeze editorul', $html);

        // the invented price cannot go in, even with the box ticked
        Livewire::test(ViewAiSuggestion::class, ['record' => $s->id])
            ->callAction('apply', ['use' => ['faq'], 'faq' => $s->proposed['faq'], 'checked' => true])
            ->assertNotified('Textul conține încă valori care nu apar în sursă: 900 lei, 3 zile. Șterge-le sau corectează-le, apoi aplică.');
        $this->assertSame('pending', $s->fresh()->status);

        // the editor keeps the introduction and the section, drops the invented price answer and writes travel info
        Livewire::test(ViewAiSuggestion::class, ['record' => $s->id])
            ->callAction('apply', [
                'use' => ['intro', 'sections', 'travel_info', 'meta'],
                'intro' => $s->proposed['intro'], 'sections' => $s->proposed['sections'],
                'travel_info' => 'Echipa vine din Târgu Mureș, după programarea măsurătorilor.',
                'faq' => [], 'meta_title' => 'Ferestre termopan în Reghin', 'meta_description' => $s->proposed['meta_description'], 'checked' => true,
            ])->assertHasNoActionErrors()->assertNotified();
        $t = $page->fresh()->translation('ro');
        $this->assertStringStartsWith('Pentru casele', $t->intro);
        $this->assertSame('Echipa vine din Târgu Mureș, după programarea măsurătorilor.', $t->travel_info);
        $this->assertSame([['q' => 'Veniți la măsurători?', 'a' => 'Da, după programare.']], $t->faq); // not touched
        $this->assertSame('heading', $t->blocks[0]['type']);
        $this->assertSame('draft', $page->fresh()->status);                    // publishing stays a separate decision
        $this->assertFalse($page->fresh()->isIndexable('ro'));                  // and the quality rules still apply
    }

    public function test_suggestions_follow_permissions(): void
    {
        $this->configureAi();
        Http::fake([self::API => $this->claude(['meta_description' => 'Ferestre din PVC și aluminiu cu glaf interior, montate de echipa proprie din 2003.'])]);
        $s = ContentWriter::queue('meta', $this->about, 'ro')->refresh();
        $translation = AiSuggestion::create(['kind' => 'translation', 'subject_type' => $this->about->getMorphClass(), 'subject_id' => $this->about->id,
            'locale' => 'en', 'status' => 'pending', 'proposed' => ['title' => 'Windows']]);

        $this->get(AiSuggestionResource::getUrl('index'))->assertOk()->assertSee('Ferestre cu glaf');
        Livewire::test(ListAiSuggestions::class)->assertCanSeeTableRecords([$s, $translation]);

        $sales = User::factory()->create(['is_active' => true]);
        $sales->assignRole('sales');
        $this->actingAs($sales)->get(AiSuggestionResource::getUrl('index'))->assertForbidden();

        $marketing = User::factory()->create(['is_active' => true]);
        $marketing->assignRole('marketing'); // SEO and content, not translations
        $this->actingAs($marketing);
        Livewire::test(ListAiSuggestions::class)->assertCanSeeTableRecords([$s])->assertCanNotSeeTableRecords([$translation]);
        $this->get(AiSuggestionResource::getUrl('view', ['record' => $translation]))->assertNotFound();

        // applying the Romanian description is a normal edit of the Romanian page
        Livewire::test(ViewAiSuggestion::class, ['record' => $s->id])->callAction('apply', ['meta_description' => $s->proposed['meta_description']]);
        $this->assertSame($s->proposed['meta_description'], $this->tr('ro')->meta_description);
        Livewire::test(ViewAiSuggestion::class, ['record' => $s->id])->assertActionHidden('apply');
    }
}
