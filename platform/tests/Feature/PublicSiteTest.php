<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\Redirect;
use App\Support\Locales;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\ProjectCategorySeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    /** Laravel's test client trims trailing slashes; this site's canonical URLs keep them (WordPress-compatible). */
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
        $home->saveTranslation('en', ['title' => 'Home', 'slug' => '', 'path' => '', 'blocks' => []]);
        $pf = Page::create(['template' => 'portfolio', 'status' => 'published', 'is_indexable' => true]);
        $pf->saveTranslation('ro', ['title' => 'Portofoliu', 'slug' => 'portfolio-grid', 'path' => 'portfolio-grid', 'blocks' => []]);
        $draft = Page::create(['template' => 'default', 'status' => 'draft', 'is_indexable' => false]);
        $draft->saveTranslation('ro', ['title' => 'Ciornă', 'slug' => 'ciorna', 'path' => 'ciorna', 'blocks' => []]);

        $p = Project::create(['status' => 'published', 'project_category_id' => ProjectCategory::where('key', 'comercial')->value('id')]);
        $p->saveTranslation('ro', ['title' => 'Hotel Agora', 'slug' => 'hotel-agora']);

        Redirect::create(['source' => '/ferestre/', 'target' => '/tamplarie-din-pvc/ferestre/', 'code' => 301, 'is_active' => true]);
        Redirect::create(['source' => '/adp-popup/home-newsletter/', 'target' => null, 'code' => 410, 'is_active' => true]);
    }

    public function test_home_renders_with_security_headers_and_staging_noindex(): void
    {
        $r = $this->get('/');
        $r->assertOk()->assertSee('Calitatea nu este o opțiune', false)->assertSee('noindex, follow', false);
        $this->assertStringContainsString("script-src 'self' 'nonce-", $r->headers->get('Content-Security-Policy'));
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));
        $this->get('/en/')->assertOk()->assertSee('lang="en"', false);
    }

    public function test_portfolio_shows_window_cards_and_project_page(): void
    {
        $this->get('/portfolio-grid/')->assertOk()->assertSee('class="windows"', false)->assertSee('Hotel Agora')->assertSee('Comercial');
        $this->get('/portofoliu/hotel-agora/')->assertOk()->assertSee('<h1>Hotel Agora</h1>', false)
            ->assertSee('rel="canonical" href="http://localhost/portofoliu/hotel-agora/"', false);
        $this->get('/portofoliu/nu-exista/')->assertNotFound();
    }

    public function test_trailing_slash_is_canonical(): void
    {
        $this->get('/portfolio-grid')->assertStatus(301)->assertHeader('Location', 'http://localhost/portfolio-grid/');
    }

    public function test_legacy_urls_redirect_individually_or_answer_410(): void
    {
        $this->get('/ferestre/')->assertStatus(301)->assertHeader('Location', 'http://localhost/tamplarie-din-pvc/ferestre/');
        $this->get('/ferestre')->assertStatus(301)->assertHeader('Location', 'http://localhost/tamplarie-din-pvc/ferestre/');
        $this->get('/adp-popup/home-newsletter/')->assertStatus(410)->assertSee('nu mai există', false);
        $this->assertSame(2, Redirect::where('source', '/ferestre/')->value('hits'));
    }

    public function test_drafts_and_inactive_languages_are_not_public(): void
    {
        $this->get('/ciorna/')->assertNotFound();
        $this->get('/es/')->assertNotFound(); // Spanish exists but is not activated yet
    }

    public function test_robots_and_sitemap(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /');
        // a static public/robots.txt would be served by Apache instead of this route (staging indexable, no Sitemap line)
        $this->assertFileDoesNotExist(public_path('robots.txt'));
        $this->get('/sitemap.xml')->assertOk()->assertSee('<urlset', false)->assertSee('/portofoliu/hotel-agora/', false);
    }

    public function test_admin_requires_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/projects')->assertRedirect('/admin/login');
    }
}
