<?php

namespace Tests\Feature;

use App\Filament\Pages\DatabaseUpdate;
use App\Filament\Pages\ProspectAutomation;
use App\Mail\ProspectDigestMail;
use App\Mail\ProspectProposalMail;
use App\Models\Prospect;
use App\Models\ProspectDigest;
use App\Models\ProspectExclusion;
use App\Models\ProspectProposal;
use App\Models\Setting;
use App\Models\User;
use App\Services\Prospecting\EmailFinder;
use App\Services\Prospecting\Outreach;
use App\Services\Prospecting\WebsiteCheck;
use App\Support\DbUpdate;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\GeoSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ProspectOutreachTest extends TestCase
{
    use RefreshDatabase;

    protected const PLACES = 'https://places.googleapis.com/v1/places:searchText';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class, GeoSeeder::class]);
        Http::preventStrayRequests();
        WebsiteCheck::$resolver = fn () => ['93.184.216.34'];
    }

    protected function tearDown(): void
    {
        WebsiteCheck::$resolver = null;
        parent::tearDown();
    }

    protected function place(string $id, string $name, string $site): array
    {
        return ['id' => $id, 'displayName' => ['text' => $name], 'formattedAddress' => 'Str. 1, Alba Iulia, România', 'websiteUri' => $site,
            'addressComponents' => [
                ['longText' => 'Alba Iulia', 'types' => ['locality']],
                ['longText' => 'Județul Alba', 'types' => ['administrative_area_level_1']],
                ['longText' => 'România', 'shortText' => 'RO', 'types' => ['country']],
            ], 'businessStatus' => 'OPERATIONAL', 'primaryTypeDisplayName' => ['text' => 'Firmă de construcții']];
    }

    public function test_the_agent_finds_the_firms_published_mailbox_and_never_keeps_a_persons_address(): void
    {
        $p = Prospect::create(['name' => 'Alba Construct Grup SRL', 'category' => 'builder', 'county' => 'Alba', 'website' => 'https://www.albaconstruct.ro/']);
        Http::fake([
            'https://www.albaconstruct.ro/' => Http::response('<html><a href="/despre/">Despre noi</a> <a href="/contact-us/">Contact</a> <a href="/blog/">Blog</a>'
                .'<script>var x="sentry@sentry.io"</script><img src="logo@2x.png"></html>'),
            'https://www.albaconstruct.ro/contact-us/' => Http::response('<p>Director: ion.popescu@albaconstruct.ro</p><p>Scrieți-ne: office [at] albaconstruct [dot] ro</p>'),
            'https://www.albaconstruct.ro/despre/' => Http::response('<p>despre</p>'),
        ]);

        $r = app(EmailFinder::class)->find($p);

        $this->assertSame('office@albaconstruct.ro', $r['email']);
        $this->assertSame('https://www.albaconstruct.ro/contact-us/', $r['url']);
        $p->refresh();
        $this->assertSame(['office@albaconstruct.ro', 'https://www.albaconstruct.ro/contact-us/'], [$p->email, $p->email_source_url]);
        $this->assertNotNull($p->email_checked_at);
        $this->assertStringContainsString('E-mail găsit pe site-ul firmei', $p->checks()->first()->summary);
        Http::assertNotSent(fn ($req) => str_contains($req->url(), '/blog/'));   // only contact / about pages are read

        $finder = app(EmailFinder::class);
        // Cloudflare-protected address and a free-mail box named after the firm
        $cf = bin2hex(chr(0x42).implode('', array_map(fn ($c) => chr(ord($c) ^ 0x42), str_split('contact@albaconstruct.ro'))));
        $this->assertContains('contact@albaconstruct.ro', $finder->emails('<a class="__cf_email__" data-cfemail="'.$cf.'">[email&#160;protected]</a>'));
        $this->assertGreaterThan(0, $finder->score('albaconstruct@yahoo.com', $p));
        $this->assertSame(0, $finder->score('maria.ionescu@gmail.com', $p));
        $this->assertSame(0, $finder->score('ion.popescu@albaconstruct.ro', $p));

        $none = Prospect::create(['name' => 'Fără Site SRL', 'category' => 'builder', 'county' => 'Alba']);
        $this->assertNull(app(EmailFinder::class)->find($none)['email']);
    }

    public function test_every_few_days_one_county_is_searched_and_the_suggestions_are_emailed_to_the_office(): void
    {
        Mail::fake();
        Setting::put('ai', 'key_places', 'places-key', encrypt: true);
        Setting::put('prospecting', 'auto_categories', ['builder']);
        Http::fake([
            self::PLACES => Http::response(['places' => [
                $this->place('p1', 'Alba Construct SRL', 'https://albaconstruct.ro'),
                $this->place('p2', 'Casa Bună Proiect', 'https://casabuna.ro'),
                $this->place('p3', 'Fără Email SRL', 'https://faraemail.ro'),
            ]]),
            'https://albaconstruct.ro*' => Http::response('<a href="mailto:office@albaconstruct.ro">office@albaconstruct.ro</a>'),
            'https://casabuna.ro*' => Http::response('<p>contact@casabuna.ro</p>'),
            'https://faraemail.ro*' => Http::response('<p>Sunați-ne.</p>'),
        ]);

        $this->assertTrue(Outreach::due());
        $this->assertSame('Alba', Outreach::nextCounty());
        $this->artisan('fp:prospects-digest')->assertSuccessful();

        $d = ProspectDigest::firstOrFail();
        $this->assertSame(['Alba', 1, 3, 3, 2], [$d->county, $d->requests, $d->added, $d->sites_checked, $d->emails_found]);
        $this->assertCount(2, $d->proposal_ids);
        $this->assertNotNull($d->sent_at);
        Mail::assertSent(ProspectDigestMail::class, fn ($m) => $m->hasTo(Outreach::DEFAULT_RECIPIENT));
        Mail::assertNotSent(ProspectProposalMail::class);   // nothing goes to a firm without approval

        $proposal = ProspectProposal::firstOrFail();
        $this->assertSame('pending', $proposal->status);
        $this->assertStringNotContainsString('[', $proposal->body);     // complete text, signed by the company
        $this->assertStringContainsString('Echipa Ferestre Partner', $proposal->body);
        $html = (new ProspectDigestMail($d))->render();
        $this->assertStringContainsString('Sunt de acord', $html);
        $this->assertStringContainsString('signature=', $html);

        // the county moves on and the next run waits for its day
        $this->assertNotSame('Alba', Outreach::nextCounty());
        $this->assertFalse(Outreach::due());
        $this->travel(3)->days();
        $this->assertTrue(Outreach::due());
        $this->artisan('fp:prospects-digest', ['--county' => 'Alba'])->assertSuccessful();
        $this->assertSame(0, count(ProspectDigest::latest('id')->first()->proposal_ids));   // the same firms are not proposed twice
    }

    public function test_approving_from_the_email_sends_the_proposal_once_and_the_firm_is_not_proposed_again(): void
    {
        Mail::fake();
        [$proposal, $url] = $this->pendingProposal();

        $this->get(route('outreach.review', ['proposal' => $proposal->id]))->assertForbidden();   // only the signed link opens it
        $this->get($url)->assertOk()->assertSee('Sunt de acord')->assertSee('office@albaconstruct.ro')->assertSee('noindex', false);
        $this->assertSame('pending', $proposal->fresh()->status);  // opening the link changes nothing

        $this->post($url, ['decision' => 'send', 'to_email' => 'office@albaconstruct.ro', 'subject' => 'Colaborare', 'body' => "Bună ziua,\n\nText modificat."])
            ->assertRedirect($url);

        $proposal->refresh();
        $this->assertSame(['sent', 'email', "Bună ziua,\n\nText modificat."], [$proposal->status, $proposal->approved_via, $proposal->body]);
        Mail::assertSent(ProspectProposalMail::class, function ($m) {
            $html = $m->render();

            return $m->hasTo('office@albaconstruct.ro') && str_contains($html, 'Text modificat') && str_contains($html, 'dezabonare');
        });
        $this->assertTrue(ProspectExclusion::covers(null, 'albaconstruct.ro', null));
        $this->get($url)->assertOk()->assertSee('Mesajul a fost trimis');

        $this->post($url, ['decision' => 'send', 'to_email' => 'office@albaconstruct.ro', 'subject' => 'x', 'body' => 'y']);
        Mail::assertSentCount(1);
    }

    public function test_placeholders_block_sending_and_a_rejected_firm_is_remembered(): void
    {
        Mail::fake();
        [$proposal, $url] = $this->pendingProposal();
        $this->post($url, ['decision' => 'send', 'to_email' => 'office@albaconstruct.ro', 'subject' => 'Colaborare', 'body' => 'Bună ziua, [completați motivul].'])
            ->assertSessionHasErrors('body');
        Mail::assertNothingSent();

        $this->post($url, ['decision' => 'reject', 'forget' => '1'])->assertRedirect($url);
        $this->assertSame('rejected', $proposal->fresh()->status);
        $this->assertSame('rejected', $proposal->prospect->fresh()->status);
        $this->assertTrue(ProspectExclusion::covers(null, 'albaconstruct.ro', null));
        Mail::assertNothingSent();
    }

    public function test_a_firm_can_ask_not_to_be_contacted_again(): void
    {
        Mail::fake();
        [$proposal] = $this->pendingProposal();
        $url = URL::signedRoute('outreach.optout', ['e' => 'office@albaconstruct.ro', 'd' => 'albaconstruct.ro']);
        $this->get('/dezabonare?e=office@albaconstruct.ro')->assertForbidden();
        $this->get($url)->assertOk()->assertSee('Nu doriți alte mesaje');
        $this->post($url)->assertOk()->assertSee('Nu vă vom mai scrie');

        $this->assertSame('rejected', $proposal->fresh()->status);
        $this->assertTrue(ProspectExclusion::covers(null, null, 'office@albaconstruct.ro'));
        $this->assertSame('rejected', Prospect::first()->status);
    }

    public function test_settings_page_and_database_update_page(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin);
        $this->get(ProspectAutomation::getUrl())->assertOk()->assertSee('Prospectare automată')->assertSee('parteneraluplast@yahoo.com');
        $this->assertSame([], DbUpdate::pending());
        $this->get(DatabaseUpdate::getUrl())->assertOk()->assertSee('Baza de date este la zi');
    }

    public function test_the_link_from_the_email_sends_only_to_the_firm(): void
    {
        Mail::fake();
        [$proposal, $url] = $this->pendingProposal();
        $body = ['decision' => 'send', 'subject' => 'Colaborare', 'body' => "Bună ziua,\n\nText."];
        $this->post($url, $body + ['to_email' => 'victima@gmail.com'])->assertSessionHasErrors('to_email');
        $this->post($url, $body + ['to_email' => 'altcineva@evil.example'])->assertSessionHasErrors('to_email');
        $this->assertSame('pending', $proposal->fresh()->status);
        Mail::assertNothingSent();

        // another address on the firm's own domain is fine
        $this->post($url, $body + ['to_email' => 'vanzari@albaconstruct.ro'])->assertSessionHasNoErrors();
        $this->assertSame(['sent', 'vanzari@albaconstruct.ro'], [$proposal->fresh()->status, $proposal->fresh()->to_email]);
    }

    /** @return array{0: ProspectProposal, 1: string} */
    protected function pendingProposal(): array
    {
        $p = Prospect::create(['name' => 'Alba Construct SRL', 'category' => 'builder', 'county' => 'Alba', 'website' => 'https://albaconstruct.ro',
            'email' => 'office@albaconstruct.ro', 'email_source_url' => 'https://albaconstruct.ro/contact/']);
        $d = ProspectDigest::create(['county' => 'Alba', 'recipients' => 'parteneraluplast@yahoo.com']);
        $proposal = app(Outreach::class)->propose($p, $d);

        return [$proposal->fresh('prospect'), ProspectDigestMail::reviewUrl($proposal)];
    }
}
