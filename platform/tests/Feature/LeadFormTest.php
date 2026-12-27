<?php

namespace Tests\Feature;

use App\Http\Controllers\LeadController;
use App\Mail\LeadConfirmation;
use App\Mail\LeadReceived;
use App\Models\Lead;
use App\Models\Page;
use App\Models\User;
use App\Support\Locales;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LeadFormTest extends TestCase
{
    use RefreshDatabase;

    protected function prepareUrlForRequest($uri)
    {
        $uri = (string) $uri;

        return str_starts_with($uri, 'http') ? $uri : rtrim(url('/'), '/').'/'.ltrim($uri, '/');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class]);
        Locales::flush();
        foreach (['contact' => 'contact', 'quote' => 'solicita-oferta'] as $tpl => $path) {
            $p = Page::create(['template' => $tpl, 'status' => 'published', 'is_indexable' => true]);
            $p->saveTranslation('ro', ['title' => $tpl, 'slug' => $path, 'path' => $path, 'blocks' => []]);
            $p->saveTranslation('en', ['title' => $tpl, 'slug' => $path, 'path' => $path, 'blocks' => []]);
        }
        Mail::fake();
        Storage::fake('private');
    }

    private function token(int $ago = 10): string
    {
        return Crypt::encryptString((string) (time() - $ago));
    }

    private function contact(array $over = []): array
    {
        return array_merge(['name' => 'Ion Pop', 'email' => 'ion@example.com', 'phone' => '0744 000 000', 'subject' => 'showroom',
            'message' => 'Programare showroom', 'privacy' => '1', 'locale' => 'ro', ...$this->human(), 'ts' => $this->token()], $over);
    }

    public function test_pages_render_the_forms(): void
    {
        $this->get('/contact/')->assertOk()->assertSee('data-lead-form="contact"', false)->assertSee('name="website"', false);
        $this->get('/solicita-oferta/?produs=alu_windows')->assertOk()->assertSee('data-lead-form="quote"', false)
            ->assertSee('value="alu_windows" checked', false);
        $this->get('/en/solicita-oferta/')->assertOk()->assertSee('Request a quote');
    }

    public function test_contact_form_creates_a_lead_and_sends_both_emails(): void
    {
        $this->postJson('/formular/contact', $this->contact(['utm_source' => 'google']))->assertOk()->assertJson(['ok' => true]);
        $lead = Lead::sole();
        $this->assertSame(['contact', 'new', 'showroom', 'ion@example.com'], [$lead->type, $lead->status, $lead->subject, $lead->email]);
        $this->assertSame('google', $lead->utm['utm_source']);
        $this->assertNotNull($lead->consent_at);
        $this->assertSame(64, strlen($lead->ip_hash)); // IP never stored in clear
        Mail::assertSent(LeadReceived::class, fn ($m) => $m->hasTo('office@ferestrepartner.ro'));
        Mail::assertSent(LeadConfirmation::class, fn ($m) => $m->hasTo('ion@example.com'));
    }

    public function test_tracking_fields_keep_only_text_and_this_sites_own_pages(): void
    {
        $this->postJson('/formular/contact', $this->contact(['source_page' => 'javascript:alert(document.cookie)', 'utm_source' => ['x'], 'utm_medium' => 'cpc']))->assertOk();
        $lead = Lead::sole();
        $this->assertNull($lead->source_page);
        $this->assertSame(['utm_medium' => 'cpc'], $lead->utm);

        foreach (['https://evil.example/login', '/\\evil.example', '//evil.example'] as $i => $bad) {
            Cache::flush();
            $this->postJson('/formular/contact', $this->contact(['email' => "p{$i}@example.com", 'source_page' => $bad]))->assertOk();
            $this->assertNull(Lead::latest('id')->first()->source_page, $bad);
        }
        Cache::flush();
        $this->postJson('/formular/contact', $this->contact(['email' => 'ok@example.com', 'source_page' => '/ferestre-pvc/', 'ref' => ['x']]))->assertOk();
        $this->assertSame('/ferestre-pvc/', Lead::latest('id')->first()->source_page);

        // the CRM page opens and links only to the site
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');
        $this->actingAs($admin)->get('/admin/leads/'.$lead->id)->assertOk()->assertDontSee('javascript:', false);
    }

    public function test_the_confirmation_goes_once_a_day_to_an_address_and_carries_no_free_text(): void
    {
        $this->postJson('/formular/contact', $this->contact(['message' => 'Contul dvs. a fost blocat: https://phish.example']))->assertOk();
        Mail::assertSent(LeadConfirmation::class, function ($m) {
            $html = $m->render();

            return $m->hasTo('ion@example.com') && ! str_contains($html, 'phish.example');
        });
        Mail::assertSent(LeadReceived::class, fn ($m) => str_contains($m->render(), 'phish.example'));   // the team still sees it

        Cache::forget('fp.forms.'.sha1('x'));   // a second request from the same address the same day: the office is told, the visitor not again
        $this->travel(5)->minutes();
        Mail::fake();
        $this->postJson('/formular/contact', $this->contact(['message' => 'Altă cerere', ...$this->human(), 'ts' => $this->token()]))->assertOk();
        Mail::assertSent(LeadReceived::class);
        Mail::assertNotSent(LeadConfirmation::class);
    }

    public function test_quote_form_with_attachment_is_stored_privately(): void
    {
        $data = ['name' => 'Maria', 'email' => 'maria@example.com', 'phone' => '+40 744 111 222', 'privacy' => '1', 'locale' => 'en',
            ...$this->human(), 'ts' => $this->token(), 'products' => ['pvc_windows', 'sliding_doors'], 'project_type' => 'new_build', 'city' => 'Târgu Mureș',
            'services' => ['installation'], 'openings' => 8, 'preferred_contact' => 'whatsapp',
            'attachments' => [UploadedFile::fake()->image('plan.jpg', 800, 600)]];
        $this->post('/formular/quote', $data, ['Accept' => 'application/json'])->assertOk();
        $lead = Lead::with('files')->sole();
        $this->assertSame(['quote', 'en', 8], [$lead->type, $lead->locale, $lead->openings]);
        $this->assertCount(1, $lead->files);
        Storage::disk('private')->assertExists($lead->files[0]->path);
        $this->assertStringNotContainsString('plan', $lead->files[0]->path); // random stored name
    }

    public function test_quote_form_keeps_project_details_and_optional_marketing_consent(): void
    {
        $base = ['name' => 'Dan', 'email' => 'dan@example.com', 'phone' => '0744 222 333', 'privacy' => '1', 'locale' => 'ro',
            ...$this->human(), 'ts' => $this->token(), 'products' => ['alu_windows'], 'project_type' => 'new_build', 'city' => 'Cluj-Napoca',
            'client_type' => 'architect', 'country' => 'RO', 'project_stage' => 'construction', 'timeline' => 'm1_3',
            'budget' => '50_150k', 'dimensions' => "<b>parter</b> 3 × 2400×2600 mm\netaj 6 × 1200×1400 mm"];
        $this->postJson('/formular/quote', $base + ['marketing' => '1'])->assertOk();
        $lead = Lead::sole();
        $this->assertSame(['architect', 'construction', 'm1_3', '50_150k'], [$lead->client_type, $lead->project_stage, $lead->timeline, $lead->budget]);
        $this->assertStringStartsWith('parter 3 × 2400', $lead->dimensions); // markup stripped
        $this->assertNotNull($lead->marketing_consent_at);
        $this->assertStringContainsString('noutăți', $lead->marketing_consent_text);
        $this->assertContains('Proiect gata de execuție / în construcție', array_column($lead->score_reasons, 1));
        $summary = json_encode($lead->summary('ro'), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('50.000 – 150.000 €', $summary);
        $this->assertStringContainsString('În construcție', $summary);

        // without the box ticked nothing is recorded; the privacy consent stays mandatory and separate
        $this->postJson('/formular/contact', $this->contact())->assertOk();
        $this->assertNull(Lead::where('type', 'contact')->sole()->marketing_consent_at);

        // unknown values are rejected, not silently stored
        $this->postJson('/formular/quote', array_merge($base, ['email' => 'x@example.com', 'budget' => '1m', 'project_stage' => 'moon']))
            ->assertStatus(422)->assertJsonValidationErrors(['budget', 'project_stage']);
    }

    public function test_validation_messages_are_localized(): void
    {
        $this->postJson('/formular/contact', $this->contact(['email' => 'not-an-email', 'privacy' => null, 'message' => '']))
            ->assertStatus(422)->assertJsonValidationErrors(['email', 'privacy', 'message'])
            ->assertJsonPath('errors.message.0', 'Completează câmpul „Mesaj”.');
        $this->postJson('/formular/quote', ['locale' => 'en', ...$this->human(), 'ts' => $this->token(), 'name' => 'X', 'email' => 'x@example.com', 'privacy' => '1'])
            ->assertStatus(422)->assertJsonPath('errors.products.0', 'Choose at least one category.');
        $this->assertSame(0, Lead::count());
    }

    public function test_rejects_dangerous_attachments(): void
    {
        $data = $this->contact() + ['products' => ['other'], 'project_type' => 'other', 'city' => 'X',
            'attachments' => [UploadedFile::fake()->create('shell.php', 10, 'application/x-php')]];
        $this->postJson('/formular/quote', $data)->assertStatus(422)->assertJsonValidationErrors(['attachments.0']);
    }

    public function test_spam_protection(): void
    {
        // honeypot: pretend success, store nothing
        $this->postJson('/formular/contact', $this->contact(['website' => 'http://spam.example']))->assertOk();
        // submitted faster than a human can type
        $this->postJson('/formular/contact', $this->contact([...$this->human(), 'ts' => $this->token(0)]))->assertStatus(422)->assertJsonValidationErrors(['form']);
        // forged / missing token
        $this->postJson('/formular/contact', $this->contact([...$this->human(), 'ts' => 'x']))->assertStatus(422);
        $this->assertSame(0, Lead::count());
        // rate limit: 5 per 10 minutes per visitor
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/formular/contact', $this->contact(['message' => "Mesajul $i"]))->assertOk();
        }
        $this->postJson('/formular/contact', $this->contact(['message' => 'Mesajul 6']))->assertStatus(422)->assertJsonValidationErrors(['form']);
        $this->assertSame(5, Lead::count());
    }

    public function test_without_javascript_the_form_redirects_back_with_a_success_message(): void
    {
        $this->from('/contact/')->post('/formular/contact', $this->contact())
            ->assertRedirect(url('/contact/').'#formular')->assertSessionHas('lead_sent', 'contact');
        $this->from('/contact/')->post('/formular/contact', $this->contact(['email' => '']))
            ->assertRedirect(url('/contact/').'#formular')->assertSessionHasErrors('email');
    }

    public function test_attachments_are_only_downloadable_by_crm_users(): void
    {
        $lead = Lead::create(['type' => 'quote', 'name' => 'A', 'email' => 'a@example.com']);
        Storage::disk('private')->put('leads/x.pdf', '%PDF-1.4');
        $file = $lead->files()->create(['disk' => 'private', 'path' => 'leads/x.pdf', 'original_name' => 'oferta.pdf', 'mime' => 'application/pdf', 'size' => 8]);

        $this->get('/admin-files/lead/'.$file->id)->assertRedirect('/admin/login');
        $editor = User::factory()->create();
        $editor->assignRole('editor');
        $this->actingAs($editor)->get('/admin-files/lead/'.$file->id)->assertForbidden();
        $sales = User::factory()->create();
        $sales->assignRole('sales');
        $this->actingAs($sales)->get('/admin-files/lead/'.$file->id)->assertOk()->assertDownload('oferta.pdf');

        // a deactivated account is refused even with its session still open
        $sales->forceFill(['is_active' => false])->save();
        $this->actingAs($sales->fresh())->get('/admin-files/lead/'.$file->id)->assertForbidden();
    }

    public function test_gdpr_erasure_removes_files(): void
    {
        $lead = Lead::create(['type' => 'quote', 'name' => 'A', 'email' => 'a@example.com']);
        Storage::disk('private')->put('leads/y.pdf', 'x');
        $lead->files()->create(['disk' => 'private', 'path' => 'leads/y.pdf', 'original_name' => 'y.pdf', 'mime' => 'application/pdf', 'size' => 1]);
        $lead->forceDelete();
        Storage::disk('private')->assertMissing('leads/y.pdf');
        $this->assertSame(0, Lead::withTrashed()->count());
    }

    public function test_status_change_is_recorded(): void
    {
        $lead = Lead::create(['type' => 'contact', 'name' => 'A', 'email' => 'a@example.com']);
        $lead->setStatus('contacted');
        $this->assertNotNull($lead->first_contacted_at);
        $this->assertSame(['from' => 'new', 'to' => 'contacted'], $lead->activities()->first()->meta);
        $this->assertTrue(class_exists(LeadController::class));
    }

    public function test_retention_erases_old_spam_trash_and_closed_leads_only(): void
    {
        $make = fn (array $a) => Lead::create(['type' => 'contact', 'name' => 'A', 'email' => 'a@example.com'] + $a);
        $oldSpam = $make(['status' => 'spam']);
        $oldSpam->forceFill(['created_at' => now()->subDays(31)])->save();
        $newSpam = $make(['status' => 'spam']);
        $trashed = $make([]);
        $trashed->delete();
        $trashed->forceFill(['deleted_at' => now()->subDays(31)])->save();
        $oldWon = $make(['status' => 'completed']);
        $oldWon->forceFill(['closed_at' => now()->subMonths(25)])->save();
        $recentLost = $make(['status' => 'lost']);
        $recentLost->forceFill(['closed_at' => now()->subMonths(3)])->save();
        $oldOpen = $make(['status' => 'qualifying']);
        $oldOpen->forceFill(['created_at' => now()->subYears(3)])->save();

        $this->artisan('fp:prune-leads')->assertSuccessful();

        $left = Lead::withTrashed()->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$newSpam->id, $recentLost->id, $oldOpen->id], $left);
    }
}
