<?php

namespace Tests\Feature;

use App\Console\Commands\ProspectsPrune;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ProspectMap;
use App\Filament\Resources\ProspectProposals\Pages\ViewProspectProposal;
use App\Filament\Resources\Prospects\Pages\ListProspects;
use App\Filament\Resources\Prospects\Pages\ViewProspect;
use App\Filament\Resources\Prospects\ProspectResource;
use App\Filament\Widgets\BusinessOverview;
use App\Models\AiConversation;
use App\Models\AiUsage;
use App\Models\Communication;
use App\Models\Company;
use App\Models\Lead;
use App\Models\LeadTask;
use App\Models\Opportunity;
use App\Models\Prospect;
use App\Models\ProspectExclusion;
use App\Models\ProspectList;
use App\Models\ProspectSearch;
use App\Models\Setting;
use App\Models\User;
use App\Services\Prospecting\Anaf;
use App\Services\Prospecting\CrmImport;
use App\Services\Prospecting\CsvImport;
use App\Services\Prospecting\PlacesSearch;
use App\Services\Prospecting\ProposalWriter;
use App\Services\Prospecting\WebsiteCheck;
use App\Support\BiReport;
use App\Support\ProspectExport;
use App\Support\Prospecting;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\GeoSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class PartnerBusinessIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    protected const PLACES = 'https://places.googleapis.com/v1/places:searchText';

    protected const ANAF = 'https://webservicesp.anaf.ro/api/PlatitorTvaRest/v9/tva';

    protected User $admin;

    protected function prepareUrlForRequest($uri)
    {
        $uri = (string) $uri;

        return str_starts_with($uri, 'http') ? $uri : rtrim(url('/'), '/').'/'.ltrim($uri, '/');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class, GeoSeeder::class]);
        Http::preventStrayRequests();
        $this->admin = User::factory()->create(['is_active' => true, 'name' => 'Ana Admin']);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        WebsiteCheck::$resolver = null;
        parent::tearDown();
    }

    protected function place(string $id, string $name, array $extra = []): array
    {
        return array_replace_recursive([
            'id' => $id, 'displayName' => ['text' => $name, 'languageCode' => 'ro'],
            'formattedAddress' => 'Str. Exemplu 1, Târgu Mureș 540000, România',
            'addressComponents' => [
                ['longText' => 'Târgu Mureș', 'shortText' => 'Târgu Mureș', 'types' => ['locality', 'political']],
                ['longText' => 'Județul Mureș', 'shortText' => 'MS', 'types' => ['administrative_area_level_1', 'political']],
                ['longText' => 'România', 'shortText' => 'RO', 'types' => ['country', 'political']],
            ],
            'businessStatus' => 'OPERATIONAL', 'googleMapsUri' => 'https://maps.google.com/?cid='.$id,
            'primaryTypeDisplayName' => ['text' => 'Dezvoltator imobiliar'],
        ], $extra);
    }

    protected function googleProspect(array $extra = []): Prospect
    {
        return Prospect::create($extra + ['name' => 'Rezidențial Nord SRL', 'category' => 'developer', 'county' => 'Mureș', 'city' => 'Târgu Mureș',
            'website' => 'https://rezidentialnord.ro', 'phone' => '0265 000 111', 'source' => 'google_places', 'source_ref' => 'place-A',
            'google_content' => true, 'google_expires_at' => now()->addDays(30)]);
    }

    public function test_places_search_adds_new_firms_skips_known_ones_and_scores_them(): void
    {
        Setting::put('ai', 'key_places', 'places-key-123', encrypt: true);
        Company::create(['name' => 'Constructii Deja SRL', 'website' => 'https://www.dejaincrm.ro']);
        Http::fake([self::PLACES => Http::response(['places' => [
            $this->place('place-A', 'Rezidențial Nord SRL', ['websiteUri' => 'https://www.rezidentialnord.ro/', 'nationalPhoneNumber' => '0265 000 111']),
            $this->place('place-B', 'Constructii Deja', ['websiteUri' => 'https://dejaincrm.ro']),
            $this->place('place-C', 'Firma Închisă', ['businessStatus' => 'CLOSED_PERMANENTLY']),
        ]])]);

        $search = app(PlacesSearch::class)->run(['category' => 'developer', 'country' => 'RO', 'county' => 'Mureș', 'city' => 'Târgu Mureș', 'radius' => 20, 'max' => 20]);

        Http::assertSent(function (HttpRequest $r) {
            return $r->hasHeader('X-Goog-Api-Key', 'places-key-123')
                && str_contains($r->header('X-Goog-FieldMask')[0], 'places.websiteUri')
                && ! str_contains($r->header('X-Goog-FieldMask')[0], 'location')
                && $r['textQuery'] === 'dezvoltator imobiliar în Târgu Mureș, județul Mureș, România'
                && $r['languageCode'] === 'ro'
                && $r['locationBias']['circle']['radius'] === 20000
                && abs($r['locationBias']['circle']['center']['latitude'] - 46.5425) < 0.001;
        });
        $this->assertTrue($search->ok);
        $this->assertSame([3, 1, 0, 1, 1], [$search->found, $search->added, $search->known, $search->in_crm, $search->excluded]);

        $p = Prospect::sole();
        $this->assertSame('Mureș', $p->county);
        $this->assertSame('rezidentialnord.ro', $p->domain);
        $this->assertTrue($p->google_content);
        $this->assertEqualsWithDelta(now()->addDays(30)->getTimestamp(), $p->google_expires_at->getTimestamp(), 5);
        $this->assertStringContainsString('zona deservită direct', collect($p->score_reasons)->pluck('text')->implode(' '));
        $this->assertSame(30 + 25 + 8 + 5, $p->score); // developer + local county + own site + public phone
        $this->assertSame('high', $p->relevance);
        $this->assertSame('found', $p->checks()->sole()->kind);

        // the same search again: nothing new; a firm turned down is not brought back
        app(PlacesSearch::class)->run(['category' => 'developer', 'country' => 'RO', 'county' => 'Mureș', 'max' => 20]);
        $this->assertSame(1, ProspectSearch::latest('id')->first()->known);
        ProspectResource::setStatus($p, 'rejected', 'Lucrează doar cu un furnizor');
        $this->assertTrue(ProspectExclusion::where('place_id', 'place-A')->exists());
        $p->delete();
        $s = app(PlacesSearch::class)->run(['category' => 'developer', 'country' => 'RO', 'max' => 20]);
        $this->assertSame([0, 2], [$s->added, $s->excluded]);
    }

    public function test_search_errors_are_logged_without_the_key_and_without_key_the_search_is_off(): void
    {
        $this->assertFalse(PlacesSearch::available());
        Livewire::test(ListProspects::class)->assertActionHidden('search')->assertActionVisible('setup');

        Setting::put('ai', 'key_places', 'secret-places-key', encrypt: true);
        Http::fake([self::PLACES => Http::response(['error' => ['message' => 'API key secret-places-key not valid']], 400)]);
        $s = app(PlacesSearch::class)->run(['category' => 'builder', 'country' => 'DE', 'city' => 'München', 'max' => 20]);
        $this->assertFalse($s->ok);
        $this->assertStringNotContainsString('secret-places-key', $s->error);
        Http::assertSent(fn (HttpRequest $r) => $r['textQuery'] === 'construction company in München, Germany' && ! isset($r['locationBias']) && $r['regionCode'] === 'de');

        Livewire::test(ListProspects::class)->assertActionVisible('search')->assertActionHidden('setup');
    }

    public function test_manual_add_keeps_only_role_mailboxes_and_refuses_duplicates(): void
    {
        $base = ['name' => 'Arhitectura Plus', 'category' => 'architect', 'country' => 'RO', 'county' => 'Cluj', 'city' => 'Cluj-Napoca',
            'source' => 'website', 'website' => 'arhitecturaplus.ro', 'size' => 'small', 'project_types' => ['houses', 'offices']];
        Livewire::test(ListProspects::class)->callAction('create', $base + ['email' => 'ion.popescu@arhitecturaplus.ro'])
            ->assertHasActionErrors(['email']);
        Livewire::test(ListProspects::class)->callAction('create', $base + ['email' => 'office@arhitecturaplus.ro'])->assertHasNoActionErrors();
        $p = Prospect::sole();
        $this->assertSame('https://arhitecturaplus.ro', $p->website);
        $this->assertSame(24 + 12 + 10 + 8 + 8 + 5, $p->score); // architect, Romania outside the served area, small, two project types, site, e-mail
        $this->assertSame('added', $p->checks()->sole()->kind);

        Livewire::test(ListProspects::class)->callAction('create', $base + ['name' => 'ARHITECTURA PLUS S.R.L.', 'website' => null]);
        $this->assertSame(1, Prospect::count());

        $this->assertTrue(Prospecting::isRoleEmail('vanzari@firma.ro'));
        $this->assertTrue(Prospecting::isRoleEmail('Office2@firma.ro'));
        $this->assertFalse(Prospecting::isRoleEmail('maria.ionescu@firma.ro'));
        $this->assertNull(Prospecting::domainOf('https://www.facebook.com/firma'));
    }

    public function test_csv_import_names_the_source_skips_duplicates_and_drops_personal_emails(): void
    {
        Company::create(['name' => 'Deja Client SRL', 'city' => 'Sibiu']);
        $list = ProspectList::create(['name' => 'Târg 2026']);
        $csv = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($csv, "\xEF\xBB\xBFDenumire;Categorie;Judet;Localitate;Site;Email;Dimensiune\n"
            ."Hotel Panoramic;Companie din domeniul hotelier;Brașov;Brașov;hotelpanoramic.ro;rezervari@hotelpanoramic.ro;Medie\n"
            ."Deja Client;;Sibiu;Sibiu;;;\n"
            ."Distribuție Vest;distributor;Timiș;Timișoara;;andrei.pop@gmail.com;\n"
            .";;;;;;\n");

        $r = (new CsvImport)->import($csv, ['category' => 'builder', 'country' => 'RO', 'source' => 'directory', 'source_note' => 'Catalog Târg 2026', 'list_id' => $list->id]);
        unlink($csv);

        $this->assertSame(['added' => 2, 'duplicates' => 0, 'in_crm' => 1, 'invalid' => 0, 'emails_dropped' => 1], array_diff_key($r, ['errors' => 1]));
        $hotel = Prospect::where('name', 'Hotel Panoramic')->sole();
        $this->assertSame(['hospitality', 'medium', 'rezervari@hotelpanoramic.ro', 'Catalog Târg 2026'], [$hotel->category, $hotel->size, $hotel->email, $hotel->source_note]);
        $this->assertNull(Prospect::where('name', 'Distribuție Vest')->sole()->email);
        $this->assertSame(2, $list->prospects()->count());
    }

    public function test_registry_and_website_checks_record_the_history(): void
    {
        $p = Prospect::create(['name' => 'Constructorul SRL', 'category' => 'builder', 'cui' => 'RO 12345678', 'website' => 'constructorul.ro', 'county' => 'Mureș']);
        $this->assertSame('12345678', $p->cui);
        Http::fake([
            self::ANAF => Http::response(['found' => [[
                'date_generale' => ['cui' => 12345678, 'denumire' => 'CONSTRUCTORUL SRL', 'adresa' => 'JUD. MUREŞ, MUN. TÂRGU MUREŞ, STR. X, NR.1', 'cod_CAEN' => '4120', 'nrRegCom' => 'J26/1/2010'],
                'stare_inactiv' => ['statusInactivi' => false, 'dataRadiere' => ''],
                'adresa_sediu_social' => ['sdenumire_Localitate' => 'Mun. Târgu Mureş', 'sdenumire_Judet' => 'MUREŞ'],
            ]], 'notFound' => []]),
            'https://constructorul.ro*' => Http::response('<html><head><title>Constructorul &amp; Fiii — Case la cheie</title></head></html>'),
        ]);

        $r = app(Anaf::class)->check($p);
        $this->assertTrue($r['found']);
        $this->assertSame('Mureș', $r['data']['county']);
        $p->refresh();
        $this->assertSame(['active', '4120', 'CAEN 4120'], [$p->registry_status, $p->caen, $p->activity]);
        Http::assertSent(fn (HttpRequest $req) => $req->url() === self::ANAF && $req[0]['cui'] === 12345678);

        WebsiteCheck::$resolver = fn () => ['10.0.0.8'];
        $this->assertFalse(app(WebsiteCheck::class)->check($p)['ok']);
        $this->assertStringContainsString('nu este una publică', $p->checks()->first()->summary);
        WebsiteCheck::$resolver = fn () => ['93.184.216.34'];
        $w = app(WebsiteCheck::class)->check($p);
        $this->assertTrue($w['ok']);
        $this->assertSame('Constructorul & Fiii — Case la cheie', $w['title']);
        $this->assertNull(WebsiteCheck::resolvePublic('http://169.254.169.254/latest'));
        $this->assertNull(WebsiteCheck::resolvePublic('https://constructorul.ro:8443/'));
        $this->assertSame(['registry', 'website', 'website'], $p->checks()->reorder('id')->pluck('kind')->all());

        // an inactive firm scores zero, with the reason
        $p->forceFill(['registry_status' => 'inactive'])->save();
        $this->assertSame(0, $p->score);
    }

    public function test_import_to_crm_needs_confirmed_data_and_creates_company_opportunity_and_follow_up(): void
    {
        $p = $this->googleProspect(['email' => 'office@rezidentialnord.ro', 'reason' => 'Construiește blocuri în Târgu Mureș.']);

        Livewire::test(ViewProspect::class, ['record' => $p->getRouteKey()])
            ->callAction('import', ['opportunity' => true, 'opportunity_title' => 'Colaborare', 'follow_up_at' => null, 'confirmed' => false])
            ->assertHasActionErrors(['confirmed']);
        $this->assertNull($p->fresh()->company_id);

        Livewire::test(ViewProspect::class, ['record' => $p->getRouteKey()])
            ->callAction('import', ['opportunity' => true, 'opportunity_title' => 'Colaborare — Rezidențial Nord', 'value' => 250000,
                'follow_up_at' => now()->addDay()->setTime(10, 0)->toDateTimeString(), 'confirmed' => true, 'assigned_to' => $this->admin->id])
            ->assertHasNoActionErrors();

        $p->refresh();
        $company = Company::sole();
        $this->assertSame(['imported', $company->id, false], [$p->status, $p->company_id, $p->google_content]);
        $this->assertNotNull($p->verified_at);
        $this->assertSame(['developer', 'https://rezidentialnord.ro', 'office@rezidentialnord.ro'], [$company->kind, $company->website, $company->email]);
        $this->assertContains('Prospectare B2B', $company->tags);
        $opp = Opportunity::sole();
        $this->assertSame(['identified', 'project', $company->id, '250000.00'], [$opp->stage, $opp->kind, $opp->company_id, $opp->value]);
        $task = LeadTask::sole();
        $this->assertSame([$p->id, $company->id, 'follow_up'], [$task->prospect_id, $task->company_id, $task->type]);
        $this->assertSame(['confirmed', 'crm'], $p->checks()->reorder('id')->pluck('kind')->all());

        // a second prospect of the same firm (same domain) is linked, not duplicated
        $twin = Prospect::create(['name' => 'Rezidential Nord Development', 'category' => 'residential', 'website' => 'http://rezidentialnord.ro/contact']);
        $this->assertSame($company->id, app(CrmImport::class)->import($twin)['company']->id);
        $this->assertSame(1, Company::count());
    }

    public function test_proposals_are_drafted_flagged_approved_by_an_administrator_and_only_marked_as_sent(): void
    {
        $p = Prospect::create(['name' => 'Hotel Central', 'category' => 'hospitality', 'county' => 'Mureș', 'email' => 'office@hotelcentral.ro', 'company_id' => Company::create(['name' => 'Hotel Central'])->id]);

        // without AI: a plain template with no claims beyond the company settings
        $draft = app(ProposalWriter::class)->draft($p, 'ro', '', true);
        $this->assertFalse($draft->ai_assisted);
        $this->assertStringContainsString('[completați de ce, pe scurt]', $draft->body);
        $this->assertSame([], $draft->flags);

        // with AI: the draft keeps the model's text, figures not found in our content are flagged for the approver
        Setting::put('ai', 'key_anthropic', 'sk-ant-test', encrypt: true);
        Http::fake(['https://api.anthropic.com/v1/messages' => Http::response(['id' => 'm', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 900, 'output_tokens' => 300],
            'content' => [['type' => 'text', 'text' => "SUBJECT: Colaborare pentru renovarea hotelului\n\nBună ziua,\nOferim garanție 15 ani și cele mai mici prețuri.\n\n[Nume, funcție]"]]])]);
        $ai = app(ProposalWriter::class)->draft($p, 'ro', 'renovare camere', true);
        $this->assertTrue($ai->ai_assisted);
        $this->assertSame('Colaborare pentru renovarea hotelului', $ai->subject);
        $this->assertCount(2, $ai->flags);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r['system'][0]['text'] ?? json_encode($r['system']), 'Never invent prices')
            && str_contains(json_encode($r['messages']), 'renovare camere'));
        $this->assertSame('proposal', AiUsage::sole()->feature);

        // the sales team cannot approve; the administrator must tick the flagged figures
        $sales = User::factory()->create(['is_active' => true]);
        $sales->assignRole('sales');
        $this->actingAs($sales);
        Livewire::test(ViewProspectProposal::class, ['record' => $ai->getRouteKey()])->assertActionHidden('approve')->callAction('submit');
        $this->assertSame('pending', $ai->fresh()->status);
        $this->assertSame(1, $this->admin->notifications()->count());

        $this->actingAs($this->admin);
        Livewire::test(ViewProspectProposal::class, ['record' => $ai->getRouteKey()])->callAction('approve', ['checked' => false])->assertHasActionErrors(['checked']);
        Livewire::test(ViewProspectProposal::class, ['record' => $ai->getRouteKey()])->callAction('approve', ['checked' => true])->assertHasNoActionErrors();
        $ai->refresh();
        $this->assertSame(['approved', $this->admin->id], [$ai->status, $ai->approved_by]);

        // editing an approved text sends it back to draft
        $ai->update(['body' => 'Text nou.']);
        $this->assertSame(['draft', null], [$ai->status, $ai->approved_by]);
        $ai->forceFill(['status' => 'approved', 'approved_by' => $this->admin->id, 'approved_at' => now()])->save();

        $this->actingAs($sales);
        // the picker shows Romanian time: "now" there must be accepted, a time more than 5 minutes ahead must not
        Livewire::test(ViewProspectProposal::class, ['record' => $ai->getRouteKey()])
            ->callAction('sent', ['at' => now('Europe/Bucharest')->addMinutes(20)->format('Y-m-d H:i:s')])->assertHasActionErrors(['at']);
        $this->assertSame('approved', $ai->fresh()->status);
        $local = now('Europe/Bucharest')->startOfMinute();
        Livewire::test(ViewProspectProposal::class, ['record' => $ai->getRouteKey()])
            ->assertActionVisible('mail')->callAction('sent', ['at' => $local->format('Y-m-d H:i:s')])->assertHasNoActionErrors();
        $this->assertSame('sent', $ai->fresh()->status);
        $this->assertTrue($ai->fresh()->sent_at->equalTo($local));
        $this->assertSame(['email', $p->company_id], [Communication::sole()->channel, Communication::sole()->company_id]);
        $this->assertTrue($sales->cannot('update', $ai->fresh()));
    }

    public function test_google_data_expires_export_hides_it_and_the_map_uses_our_coordinates(): void
    {
        $expired = $this->googleProspect(['source_ref' => 'old-1', 'google_expires_at' => now()->subDay()]);
        $rejected = $this->googleProspect(['name' => 'Respinsă SRL', 'website' => 'respinsa.ro', 'source_ref' => 'old-2', 'google_expires_at' => now()->subDay(),
            'status' => 'rejected', 'rejected_reason' => 'Nu lucrează cu aluminiu']);
        $confirmed = $this->googleProspect(['name' => 'Confirmată SRL', 'website' => 'confirmata.ro', 'source_ref' => 'old-3', 'google_expires_at' => now()->subDay()]);
        $confirmed->confirm('site-ul oficial al firmei');
        $fresh = $this->googleProspect(['name' => 'Proaspătă SRL', 'website' => 'proaspata.ro', 'source_ref' => 'new-1', 'county' => 'Cluj']);
        Prospect::create(['name' => 'Bau GmbH', 'category' => 'builder', 'country' => 'AT', 'county' => 'Wien']);

        $this->artisan(ProspectsPrune::class)->assertSuccessful();
        $this->assertModelMissing($expired);
        $this->assertModelMissing($rejected);
        $this->assertSame('Nu lucrează cu aluminiu', ProspectExclusion::where('place_id', 'old-2')->value('reason'));
        $this->assertModelExists($confirmed);
        $this->assertModelExists($fresh);

        $row = ProspectExport::row($fresh->load('lists'));
        $this->assertStringContainsString('date Google neconfirmate', $row[0]);
        $this->assertNull($row[6]); // site
        $this->assertSame('Confirmată SRL', ProspectExport::row($confirmed->fresh()->load('lists'))[0]);
        $this->get(ProspectResource::getUrl('index'))->assertOk();
        $this->assertSame(200, Livewire::test(ListProspects::class)->callAction('export')->effects['download'] ? 200 : 0);

        $points = collect(Livewire::test(ProspectMap::class)->instance()->points())->keyBy('label');
        $this->assertSame(['jud. Mureș', 'jud. Cluj', 'Austria'], $points->keys()->all());
        $this->assertEqualsWithDelta(Prospecting::counties()['Mureș']['lat'], $points['jud. Mureș']['lat'], 0.0001);
        $this->assertSame(48.2082, $points['Austria']['lat']);
        $this->get(ProspectMap::getUrl())->assertOk()->assertSee('fp-prospect-map', false)->assertSee('reședința de județ');
    }

    public function test_prospect_screens_and_permissions(): void
    {
        $p = $this->googleProspect();
        $p->log('found', 'Găsită în Google Places.');
        $this->get(ProspectResource::getUrl('index'))->assertOk()->assertSee('Rezidențial Nord SRL')->assertSee('neconfirmată');
        $this->get(ProspectResource::getUrl('view', ['record' => $p]))->assertOk()
            ->assertSee('De unde vine scorul')->assertSee('se șterg automat')->assertSee('Istoric verificări');
        $this->get('/admin/prospectare/liste')->assertOk();
        $this->get('/admin/prospectare/propuneri')->assertOk();
        $this->get('/admin/prospectare/cautari')->assertOk();

        $sales = User::factory()->create(['is_active' => true]);
        $sales->assignRole('sales');
        $this->actingAs($sales)->get(ProspectResource::getUrl('index'))->assertOk();
        $this->assertTrue($sales->can('prospecting.manage'));
        $this->assertFalse($sales->can('prospecting.approve'));

        $editor = User::factory()->create(['is_active' => true]);
        $editor->assignRole('editor');
        $this->actingAs($editor)->get(ProspectResource::getUrl('index'))->assertForbidden();
        $this->get(ProspectMap::getUrl())->assertForbidden();
    }

    public function test_dashboard_separates_real_figures_from_estimates_and_exports(): void
    {
        $lead = fn (string $status, array $extra = []) => Lead::create($extra + ['type' => 'quote', 'status' => 'new', 'name' => 'Client', 'email' => 'c@example.test',
            'phone' => '0744000000', 'locale' => 'ro', 'county' => 'Mureș', 'products' => ['pvc_windows'], 'consent_at' => now()]);
        $lead('new');
        $offer = $lead('new', ['utm' => ['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'ferestre-2026']]);
        $offer->setStatus('qualifying');
        $offer->setStatus('offer_sent');
        $offer->setStatus('lost', null, null, 'price');      // reached the offer stage, then lost
        $won = $lead('new', ['estimated_value' => 42000, 'country' => 'HU', 'county' => null]);
        $won->setStatus('contract');
        $lead('new', ['status' => 'spam']);
        AiConversation::create(['token' => 't1', 'locale' => 'ro', 'ip_hash' => 'x', 'last_message_at' => now(), 'lead_id' => $won->id, 'status' => 'quote']);
        $this->googleProspect();

        $r = BiReport::forPeriod('30');
        $l = $r->leads();
        $this->assertSame([3, 1, 2, 2, 1, 1], [$l['total'][1], $l['new'][1], $l['qualified'][1], $l['offers'][1], $l['won'][1], $l['lost'][1]]);
        $this->assertSame('estimate', $l['won_value'][2]);
        $this->assertSame('real', $l['won'][2]);
        $this->assertSame('ferestre-2026', $r->campaigns()[0]['label']);
        $this->assertSame(['România', 'Ungaria'], array_column($r->countries(), 'label'));
        $this->assertSame([1, 1], [$r->ai()['conversations'][1], $r->ai()['leads'][1]]);
        $this->assertSame(1, $r->b2b()['found'][1]);
        $states = collect($r->integrations())->pluck('state', 'label');
        $this->assertSame('off', $states['E-mail (SMTP)']);
        $this->assertSame('bad', $states['Sarcini programate (cron)']);
        $this->assertSame('off', $states['Google Places (prospectare)']);
        $this->assertSame('off', $r->backups()['state']);

        $this->get('/admin')->assertOk()->assertSee('Tablou de bord')->assertSee('business-overview'); // the widget loads lazily
        Livewire::test(BusinessOverview::class, ['pageFilters' => ['period' => '30']])->assertSee('Situația afacerii')->assertSee('estimare')
            ->assertSee('Starea integrărilor')->assertSee('Backup și securitate')->assertSee('Nu este scorul Lighthouse')->assertSee('ferestre-2026');
        $this->assertNotNull(Livewire::test(Dashboard::class)->callAction('export')->effects['download'] ?? null);

        Cache::forever('fp.scheduler.heartbeat', now()->subMinutes(3)->toIso8601String());
        $this->assertSame('ok', collect(BiReport::forPeriod('30')->integrations())->firstWhere('label', 'Sarcini programate (cron)')['state']);

        // an editor sees only what they may see
        $editor = User::factory()->create(['is_active' => true]);
        $editor->assignRole('editor');
        $this->actingAs($editor)->get('/admin')->assertOk();
        Livewire::test(BusinessOverview::class)->assertSee('Calitatea paginilor (SEO)')
            ->assertDontSee('Solicitări și vânzări')->assertDontSee('Starea integrărilor');
    }
}
