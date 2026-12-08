<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Setting;
use App\Support\Locales;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CookieConsentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class]);
        Locales::flush();
        $home = Page::create(['template' => 'home', 'status' => 'published', 'is_indexable' => true]);
        $home->saveTranslation('ro', ['title' => 'Acasă', 'slug' => '', 'path' => '', 'blocks' => []]);
    }

    public function test_without_measurement_tools_there_is_no_banner_and_no_third_party_host(): void
    {
        $r = $this->get('/')->assertOk()
            ->assertDontSee('data-consent', false)->assertDontSee('id="fp-tracking"', false)->assertDontSee("gtag('consent'", false);
        $csp = $r->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('googletagmanager', $csp);
        $this->assertStringNotContainsString('facebook', $csp);
    }

    public function test_with_ga4_the_banner_appears_but_nothing_loads_before_consent(): void
    {
        Setting::put('tracking', 'ga4_id', 'G-TEST12345');
        Cache::flush();

        $r = $this->get('/')->assertOk()
            ->assertSee('data-consent-accept', false)->assertSee('data-consent-reject', false)
            ->assertSee('id="fp-tracking"', false)->assertSee('"ga4":"G-TEST12345"', false)
            ->assertSee("analytics_storage:'denied'", false)
            ->assertSee('data-consent-open', false)              // footer link to change the choice later
            ->assertDontSee('src="https://www.googletagmanager.com', false); // loaded by consent.js only after "accept"
        $csp = $r->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('script-src \'self\' \'nonce-', $csp);
        $this->assertStringContainsString('https://www.googletagmanager.com', $csp);
        $this->assertStringNotContainsString('connect.facebook.net', $csp); // only the configured tool's hosts
    }

    public function test_meta_pixel_opens_only_meta_hosts(): void
    {
        Setting::put('tracking', 'meta_pixel_id', '123456789012345');
        Cache::flush();

        $csp = $this->get('/')->assertOk()->assertSee('data-consent', false)->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://connect.facebook.net', $csp);
        $this->assertStringNotContainsString('googletagmanager', $csp);
    }
}
