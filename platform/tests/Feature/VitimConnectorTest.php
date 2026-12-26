<?php

namespace Tests\Feature;

use App\Filament\Pages\KioskSettings;
use App\Models\Page;
use App\Models\User;
use App\Services\PageSaver;
use App\Support\BiReport;
use App\Support\Locales;
use App\Support\Vitim;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The VITIM AI panel connector: signed commands only, fixes only where a public page lacks something, nothing without the code. */
class VitimConnectorTest extends TestCase
{
    use RefreshDatabase;

    protected const SECRET = 'test-secret-for-signing';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        @unlink(storage_path('app/vitim.json'));
        Vitim::forget();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class]);
        Locales::flush();
        app(PageSaver::class)->save(new Page, ['template' => 'home', 'status' => 'published', 'tr' => ['ro' => ['title' => 'Acasă', 'blocks' => []]]]);
    }

    protected function tearDown(): void
    {
        @unlink(storage_path('app/vitim.json'));
        Vitim::forget();
        parent::tearDown();
    }

    protected function connect(): void
    {
        $code = 'VITIM1-'.rtrim(strtr(base64_encode(json_encode(['u' => 'https://ai.vitim.ro', 'k' => 'site-key', 's' => self::SECRET])), '+/', '-_'), '=');
        config(['services.vitim.code' => $code]);
    }

    protected function command(array $payload, ?string $secret = self::SECRET, ?int $ts = null, ?string $nonce = null)
    {
        $body = json_encode($payload);
        $ts ??= time();
        $nonce ??= Str::random(32);
        $headers = ['X-Vitim-Key' => 'site-key', 'X-Vitim-Timestamp' => (string) $ts, 'X-Vitim-Nonce' => $nonce,
            'X-Vitim-Signature' => hash_hmac('sha256', $ts.'.'.$nonce.'.'.$body, (string) $secret)];
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        foreach ($headers as $k => $v) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $k))] = $v;
        }

        return $this->call('POST', '/vitim/command', [], [], [], $server, $body);
    }

    public function test_without_the_connection_code_nothing_happens(): void
    {
        Http::fake();
        $this->assertFalse(Vitim::connected());
        $this->assertFalse(Vitim::heartbeat());
        $this->command(['action' => 'scan'])->assertUnauthorized();
        Http::assertNothingSent();
        $this->assertSame((string) Vitim::widget(), '');

        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole('admin');
        $row = collect(app(BiReport::class)->integrations())->firstWhere('label', 'Panoul VITIM AI');
        $this->assertSame('off', $row['state']);
    }

    public function test_only_a_signed_fresh_command_is_accepted_without_a_csrf_token(): void
    {
        $this->connect();
        $this->command(['action' => 'scan'])->assertOk()->assertJson(['ok' => true]);

        $this->command(['action' => 'scan'], 'wrong-secret')->assertUnauthorized();
        $this->command(['action' => 'scan'], ts: time() - 600)->assertUnauthorized();          // older than 5 minutes
        $nonce = Str::random(32);
        $this->command(['action' => 'scan'], nonce: $nonce)->assertOk();
        $this->command(['action' => 'scan'], nonce: $nonce)->assertUnauthorized();              // the same request twice
        $this->call('POST', '/vitim/command', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"action":"scan"}')->assertUnauthorized();

        $this->command(['action' => 'run_sql', 'sql' => 'DROP TABLE users'])->assertStatus(422);   // nothing outside the list

        config(['services.vitim.remote_fixes' => false]);
        $this->command(['action' => 'scan'])->assertForbidden();
    }

    public function test_fixes_never_replace_what_the_site_writes_and_skip_private_pages(): void
    {
        $this->connect();
        $before = $this->get('/')->assertOk()->getContent();

        $this->command(['action' => 'seo_fix', 'target' => 'title.meta.lang.viewport.alt.schema.llms', 'data' => ['name' => 'Ferestre Partner', 'city' => 'Târgu Mureș']])
            ->assertOk()->assertJsonMissing(['llms']);   // the site keeps its own llms.txt
        Vitim::forget();

        // the home page already has its title, description, canonical, Open Graph and company data: it stays as the site wrote it
        $after = $this->get('/')->assertOk()->getContent();
        foreach (['/<title>[^<]+<\/title>/', '/<meta name="description"[^>]+>/', '/<link rel="canonical"[^>]+>/'] as $re) {
            preg_match($re, $before, $a);
            preg_match($re, $after, $b);
            $this->assertSame($a, $b);
            $this->assertSame(1, preg_match_all($re, $after));
        }
        $this->assertFalse(Route::has('vitim.llms'));   // /llms.txt stays the site's own
        $this->assertArrayNotHasKey('llms', json_decode(file_get_contents(storage_path('app/vitim.json')), true));

        // a bare page gets only what it lacks
        $bare = Vitim::apply('<html><head><title>Uși</title></head><body><main><p>'.str_repeat('Uși de intrare din aluminiu cu izolație termică. ', 3).'</p><img src="/media/usa-intrare-01.jpg"></main></body></html>',
            Vitim::FIXES, 'https://ferestrepartner.ro/usi/', false);
        $this->assertStringContainsString('<title>Uși</title>', $bare);
        $this->assertStringContainsString('<link rel="canonical" href="https://ferestrepartner.ro/usi/">', $bare);
        $this->assertStringContainsString('alt="Usa intrare"', $bare);

        // never on the panel, for a signed-in user or on the tablet app
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole('editor');
        $panel = $this->actingAs($u)->get(KioskSettings::getUrl(panel: 'admin'))->assertOk()->getContent();
        $this->assertStringNotContainsString('rel="canonical"', $panel);
        $this->assertStringNotContainsString('name="description"', $panel);
        auth()->logout();
        $tablet = $this->get('/tableta/')->assertOk()->getContent();
        $this->assertStringNotContainsString('rel="canonical"', $tablet);
    }

    public function test_the_hourly_signal_carries_only_technical_data(): void
    {
        $this->connect();
        Http::fake(['ai.vitim.ro/*' => Http::response(['ok' => true])]);
        $this->artisan('schedule:test', ['--name' => 'vitim-semnal'])->assertSuccessful();

        Http::assertSent(function (HttpRequest $r) {
            $body = $r->body();
            $data = json_decode($body, true);

            return $r->url() === 'https://ai.vitim.ro/connector/v1/heartbeat'
                && hash_equals(hash_hmac('sha256', $r->header('X-Vitim-Timestamp')[0].'.'.$r->header('X-Vitim-Nonce')[0].'.'.$body, self::SECRET), $r->header('X-Vitim-Signature')[0])
                && array_diff(array_keys($data), ['platform', 'site_url', 'connector_version', 'php_version', 'core_version', 'app_version', 'disk_free_mb', 'https', 'command_url', 'remote_fixes']) === [];
        });
        $row = collect(app(BiReport::class)->integrations())->firstWhere('label', 'Panoul VITIM AI');
        $this->assertSame('ok', $row['state']);
    }
}
