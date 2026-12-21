<?php

namespace Tests\Feature;

use App\Mail\LeadConfirmation;
use App\Mail\LeadReceived;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Page;
use App\Support\HumanCheck;
use App\Support\Locales;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AntiSpamTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class]);
        Locales::flush();
        $p = Page::create(['template' => 'contact', 'status' => 'published', 'is_indexable' => true]);
        $p->saveTranslation('ro', ['title' => 'Contact', 'slug' => 'contact', 'path' => 'contact', 'blocks' => []]);
        Mail::fake();
        config(['fp.human_check_max' => 300]);   // a small puzzle, solved here the way the browser does
    }

    private function form(array $over = []): array
    {
        return array_merge(['name' => 'Ion Pop', 'email' => 'ion@example.com', 'phone' => '0744 000 000', 'message' => 'Aș dori o ofertă pentru 3 ferestre.',
            'privacy' => '1', 'locale' => 'ro', 'ts' => Crypt::encryptString((string) (time() - 20))], $over);
    }

    /** The browser's part: the number n for which sha256(salt . n) is the challenge. */
    private function solve(array $c): array
    {
        foreach (range(0, $c['max']) as $n) {
            if (hash('sha256', $c['salt'].$n) === $c['challenge']) {
                return ['hc_salt' => $c['salt'], 'hc_number' => (string) $n, 'hc_sig' => $c['signature']];
            }
        }
        $this->fail('puzzle not solved');
    }

    public function test_the_forms_show_the_robot_check(): void
    {
        $html = $this->get('http://localhost/contact/?x=1')->assertOk()->getContent();
        $this->assertStringContainsString('data-hc ', $html);
        $this->assertStringContainsString('Nu sunt robot', $html);
        $this->assertMatchesRegularExpression('/Verificare anti-spam: cât fac \d \+ \d\?/u', $html);   // without JavaScript
    }

    public function test_a_message_without_the_check_is_refused(): void
    {
        $this->postJson('/formular/contact', $this->form())->assertStatus(422)->assertJsonValidationErrors(['captcha']);
        $this->postJson('/formular/contact', $this->form(['hc_q' => Crypt::encryptString('9|'.(time() + 60)), 'hc_answer' => '8']))
            ->assertStatus(422)->assertJsonValidationErrors(['captcha']);
        $this->assertSame(0, Lead::withTrashed()->count());
        Mail::assertNothingQueued();
        Mail::assertNothingSent();
    }

    public function test_a_solved_check_counts_for_one_message_and_cannot_be_forged(): void
    {
        $solved = $this->solve(HumanCheck::challenge());
        $this->postJson('/formular/contact', $this->form($solved))->assertOk();
        $this->assertSame(1, Lead::count());

        // the same answer again (a robot replaying the request) is refused
        $this->postJson('/formular/contact', $this->form($solved + ['message' => 'Alt mesaj, alt text.']))
            ->assertStatus(422)->assertJsonValidationErrors(['captcha']);

        // a made-up answer, or one with another signature, is refused
        $forged = ['hc_salt' => 'abc.'.(time() + 999), 'hc_number' => '1', 'hc_sig' => hash('sha256', 'x')];
        $this->postJson('/formular/contact', $this->form($forged + ['message' => 'Încă un mesaj.']))->assertStatus(422);

        // an expired one too
        $salt = 'abc.'.(time() - 1);
        $old = ['hc_salt' => $salt, 'hc_number' => '5', 'hc_sig' => hash_hmac('sha256', hash('sha256', $salt.'5'), config('app.key'))];
        $this->postJson('/formular/contact', $this->form($old + ['message' => 'Mesaj vechi.']))->assertStatus(422);
        $this->assertSame(1, Lead::count());
    }

    public function test_a_validation_error_does_not_spend_the_check(): void
    {
        $solved = $this->solve(HumanCheck::challenge());
        $this->postJson('/formular/contact', $this->form($solved + ['email' => 'nu-e-email']))->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->postJson('/formular/contact', $this->form($solved))->assertOk();   // corrected and sent again: still valid
        $this->assertSame(1, Lead::count());
    }

    public function test_obvious_spam_goes_to_the_spam_tab_without_emails(): void
    {
        $this->postJson('/formular/contact', $this->form($this->human() + [
            'name' => 'Best SEO', 'email' => 'seo@example.net',
            'message' => 'We can put your site on the first page of Google. https://spam.example/a https://spam.example/b',
        ]))->assertOk();   // the sender learns nothing

        $lead = Lead::sole();
        $this->assertSame('spam', $lead->status);
        $this->assertStringContainsString('Marcată automat ca spam', $lead->activities()->latest('id')->value('body'));
        $this->assertNull($lead->contact_id);
        $this->assertSame(0, Contact::count());
        Mail::assertNotQueued(LeadReceived::class);
        Mail::assertNotSent(LeadReceived::class);
        Mail::assertNotSent(LeadConfirmation::class);

        // a normal request still reaches the office
        $this->postJson('/formular/contact', $this->form($this->human() + ['email' => 'maria@example.com']))->assertOk();
        $this->assertSame('new', Lead::where('email', 'maria@example.com')->value('status'));
    }
}
