<?php

namespace Tests\Feature;

use App\Filament\Resources\Menu\MenuResource;
use App\Models\Category;
use App\Models\Media;
use App\Models\Page;
use App\Models\Redirect;
use App\Services\PageSaver;
use App\Support\Locales;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** What the old WordPress site showed must still be shown (migration audit before going live). */
class MigrationParityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class]);
        Locales::flush();
    }

    private function page(string $title, string $slug, array $extra = [], array $blocks = []): Page
    {
        $page = app(PageSaver::class)->save(new Page, $extra + ['template' => 'default', 'status' => 'published', 'is_indexable' => true,
            'in_sitemap' => true, 'tr' => ['ro' => ['title' => $title, 'slug' => $slug, 'blocks' => []]]]);
        $page->translation('ro')->update(['blocks' => $blocks]);   // stored (imported) block format
        if (isset($extra['legacy_wp_id'])) {
            $page->forceFill(['legacy_wp_id' => $extra['legacy_wp_id']])->save();
        }

        return $page;
    }

    public function test_home_keeps_the_old_product_presentations_and_range_intro(): void
    {
        $doors = $this->page('Uși rezidențiale', 'usi-rezidentiale');
        $this->page('Ferestre', 'ferestre');   // one page of the range, so the icon section shows
        Redirect::create(['source' => '/usi-de-intrare/', 'source_hash' => sha1(Redirect::normalize('/usi-de-intrare/')), 'target' => '/usi-rezidentiale/', 'code' => 301, 'is_active' => true]);
        $photo = Media::create(['disk' => 'media', 'path' => 't/usa.jpg', 'original_name' => 'usa.jpg', 'mime' => 'image/jpeg', 'size' => 1, 'width' => 1200, 'height' => 800]);
        $this->page('Acasă', '', ['template' => 'home'], [
            ['type' => 'heading', 'text' => 'Îmbinăm inovația tehnologică cu designul rafinat.'],
            ['type' => 'paragraph', 'text' => 'Carte de vizită a casei'],
            ['type' => 'heading', 'text' => 'uși rezidențiale'],
            ['type' => 'paragraph', 'text' => 'Ușa de la intrare este primul mesaj de bun-venit.'],
            ['type' => 'image', 'media_id' => $photo->id],
            ['type' => 'button', 'text' => 'Descoperă modelele', 'href' => 'https://ferestrepartner.ro/usi-de-intrare/'],
            ['type' => 'heading', 'text' => 'Descoperă gama completă de produse și servicii Ferestre Partner.'],
            ['type' => 'list', 'items' => ['Ferestre', 'Read more']],
        ]);
        PageSaver::flushCaches();

        $this->get('/')->assertOk()
            ->assertSeeInOrder(['Îmbinăm inovația tehnologică cu designul rafinat.', 'Carte de vizită a casei', 'Uși rezidențiale', 'Ușa de la intrare este primul mesaj de bun-venit.'])
            ->assertSee('href="/usi-rezidentiale/"', false)                       // the old link, through the redirect map
            ->assertSee('Descoperă modelele')
            ->assertSee('Descoperă gama completă de produse și servicii Ferestre Partner.') // the client's range intro
            ->assertDontSee(__('site.range_lead', [], 'ro'));
        $this->assertNotNull($doors->id);
    }

    public function test_the_products_menu_links_to_the_products_hub_page(): void
    {
        $this->page('Acasă', '', ['template' => 'home']);
        $products = $this->page('Produse și servicii', 'produse-si-servicii');
        $root = MenuResource::persist(new Category, ['page_id' => $products->id, 'show_in_menu' => true, 'status' => 'published', 'tr' => ['ro' => ['name' => 'Produse și servicii']]]);
        MenuResource::persist(new Category, ['page_id' => $this->page('PVC', 'pvc')->id, 'parent_id' => $root->id, 'show_in_menu' => true, 'status' => 'published', 'tr' => ['ro' => ['name' => 'Tâmplărie PVC']]]);
        PageSaver::flushCaches();

        $this->get('/')->assertOk()
            ->assertSee('class="mega__all link-arrow" href="'.Locales::url('produse-si-servicii', 'ro').'"', false)
            ->assertSee('Toate produsele și serviciile');
    }

    public function test_empty_pages_imported_as_drafts_redirect_to_the_closest_published_page(): void
    {
        $alu = $this->page('Ferestre din aluminiu', 'ferestre-din-aluminiu', [], [['type' => 'paragraph', 'text' => 'Sisteme din aluminiu.']]);
        $system = $this->page('Sistem Cortizo', 'sistem-cortizo', ['parent_id' => $alu->id, 'status' => 'draft', 'legacy_wp_id' => 101]);
        $this->page('Cortizo COR60', 'cortizo-cor60', ['parent_id' => $system->id, 'status' => 'draft', 'legacy_wp_id' => 102]);
        $this->page('Ciornă din admin', 'ciorna');                                   // no legacy id: left alone
        Page::whereHas('translations', fn ($q) => $q->where('slug', 'ciorna'))->update(['status' => 'draft']);
        $this->page('Pagină cu text', 'cu-text', ['legacy_wp_id' => 103], [['type' => 'paragraph', 'text' => 'Text real.']]);

        $this->artisan('fp:hide-empty-pages')->assertSuccessful();

        $this->get('/ferestre-din-aluminiu/sistem-cortizo/cortizo-cor60/')->assertStatus(302)->assertHeader('Location', 'http://localhost/ferestre-din-aluminiu/');
        $this->get('/ferestre-din-aluminiu/sistem-cortizo/')->assertHeader('Location', 'http://localhost/ferestre-din-aluminiu/');
        $this->assertSame(2, Redirect::where('code', 302)->count());
        $this->assertSame(['published'], Page::whereNotNull('legacy_wp_id')->where('status', 'published')->pluck('status')->all()); // the page with text stays

        // idempotent: a second run finds nothing new
        $this->artisan('fp:hide-empty-pages')->expectsOutputToContain('0 empty page(s) hidden')->assertSuccessful();
        $this->assertSame(2, Redirect::count());
    }
}
