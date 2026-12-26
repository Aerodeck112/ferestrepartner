<?php

namespace Tests\Feature;

use App\Filament\Pages\KioskSettings;
use App\Filament\Resources\Menu\MenuResource;
use App\Models\Category;
use App\Models\Media;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Services\PageSaver;
use App\Support\Kiosk;
use App\Support\Locales;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class KioskTest extends TestCase
{
    use RefreshDatabase;

    protected Category $pvc;

    protected Category $alu;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class]);
        Locales::flush();

        app(PageSaver::class)->save(new Page, ['template' => 'home', 'status' => 'published', 'tr' => ['ro' => ['title' => 'Acasă', 'blocks' => []]]]);
        $root = MenuResource::persist(new Category, ['page_id' => $this->page('Produse', 'produse', [])->id, 'show_in_menu' => true, 'status' => 'published',
            'tr' => ['ro' => ['name' => 'Produse și servicii']]]);
        $this->pvc = MenuResource::persist(new Category, ['page_id' => $this->page('Tâmplărie din PVC', 'pvc', [
            ['type' => 'paragraph', 'data' => ['text' => 'Ferestre și uși din profile PVC Salamander, montate de echipa noastră în Târgu Mureș și împrejurimi.']],
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Avantaje']],
        ])->id, 'parent_id' => $root->id, 'show_in_menu' => true, 'status' => 'published', 'tr' => ['ro' => ['name' => 'Tâmplărie din PVC']]]);
        $this->alu = MenuResource::persist(new Category, ['page_id' => $this->page('Tâmplărie aluminiu', 'aluminiu', [])->id, 'parent_id' => $root->id,
            'show_in_menu' => true, 'status' => 'published', 'tr' => ['ro' => ['name' => 'Tâmplărie aluminiu']]]);
        MenuResource::persist(new Category, ['page_id' => $this->page('Uși culisante', 'usi-culisante', [])->id, 'parent_id' => $this->alu->id,
            'show_in_menu' => true, 'status' => 'published', 'tr' => ['ro' => ['name' => 'Uși culisante']]]);

        Media::create(['disk' => 'media', 'path' => 'showroom/01-sediu.jpg', 'folder' => 'showroom', 'original_name' => '01-sediu.jpg', 'mime' => 'image/jpeg',
            'size' => 1000, 'width' => 2000, 'height' => 1331, 'alt' => ['ro' => 'Sediul Ferestre Partner']]);
    }

    protected function page(string $title, string $slug, array $blocks): Page
    {
        return app(PageSaver::class)->save(new Page, ['template' => 'default', 'status' => 'published', 'is_indexable' => true,
            'in_sitemap' => true, 'tr' => ['ro' => ['title' => $title, 'slug' => $slug, 'blocks' => $blocks]]]);
    }

    public function test_the_tablet_app_is_served_hidden_from_search_engines(): void
    {
        $this->get('/tableta/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('id="kiosk"', false)->assertSee('/tableta/date.json', false)->assertSee('manifest.webmanifest', false);
        $this->get('/tableta/manifest.webmanifest')->assertOk()->assertJsonPath('display', 'fullscreen')->assertJsonPath('start_url', '/tableta/');
        $sw = $this->get('/tableta/sw.js')->assertOk();
        $this->assertStringContainsString('javascript', $sw->headers->get('Content-Type'));
        $this->assertStringContainsString('fp-kiosk-', $sw->getContent());
        config(['app.noindex' => false]);
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /tableta');
    }

    public function test_the_content_comes_from_the_site_catalogue_and_showroom(): void
    {
        $json = $this->getJson('/tableta/date.json')->assertOk()->json();

        $this->assertSame('Ferestre Partner', $json['company']['name']);
        $this->assertSame(['c'.$this->pvc->id, 'c'.$this->alu->id], $json['top']);
        $pvc = $json['nodes']['c'.$this->pvc->id];
        $this->assertSame('Tâmplărie din PVC', $pvc['title']);
        $this->assertStringContainsString('profile PVC Salamander', $pvc['intro']);
        $this->assertCount(1, $json['nodes']['c'.$this->alu->id]['children']);
        $this->assertSame('Sediul Ferestre Partner', $json['showroom'][0]['alt']);
        $this->assertSame('/media/showroom/01-sediu.jpg', $json['slides'][0]['src']);   // nothing chosen: automatic presentation
        $this->assertSame(8, $json['settings']['slideSeconds']);
        $this->assertNotEmpty($json['version']);
    }

    public function test_hidden_categories_and_the_switch_off(): void
    {
        Setting::put('kiosk', 'hidden', [$this->alu->id]);
        Kiosk::forget();
        $json = $this->getJson('/tableta/date.json')->json();
        $this->assertSame(['c'.$this->pvc->id], $json['top']);
        $this->assertCount(1, $json['nodes']);            // the sliding doors went with their family

        Setting::put('kiosk', 'enabled', false);
        $this->get('/tableta/')->assertNotFound();
        $this->get('/tableta/date.json')->assertNotFound();
    }

    public function test_the_team_uploads_company_documents_and_sets_the_order_in_the_panel(): void
    {
        Storage::fake('media');
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole('editor');
        $this->actingAs($u)->get(KioskSettings::getUrl(panel: 'admin'))->assertOk()->assertSee('Tableta de prezentare')->assertSee('/tableta/')->assertSee('Pregătește o tabletă nouă');

        Livewire::actingAs($u)->test(KioskSettings::class)
            ->set('data.upload', [UploadedFile::fake()->image('certificat-iso.jpg', 900, 1270)])
            ->set('data.slide_seconds', '12')
            ->call('save')->assertHasNoErrors();

        $doc = Media::where('original_name', 'like', 'certificat-iso-%')->firstOrFail();
        $this->assertStringStartsWith('tableta/', $doc->folder);
        $showroom = Media::where('folder', 'showroom')->value('id');
        $this->assertSame([$showroom, $doc->id], Setting::get('kiosk', 'slides'));   // what was rolling, then the new document

        $json = $this->getJson('/tableta/date.json')->json();
        $this->assertCount(2, $json['slides']);
        $this->assertSame(900, $json['slides'][1]['w']);
        $this->assertSame(12, $json['settings']['slideSeconds']);

        // a reorder in the panel is what the tablet plays
        $c = Livewire::actingAs($u)->test(KioskSettings::class);
        $this->assertCount(2, $c->get('data.slides'));                                 // the saved order is loaded back
        $c->set('data.slides', ['x' => ['id' => (string) $doc->id]])->call('save')->assertHasNoErrors();
        $this->assertSame([$doc->id], Setting::get('kiosk', 'slides'));
        $this->assertCount(1, $this->getJson('/tableta/date.json')->json('slides'));
    }

    public function test_only_the_content_team_opens_the_tablet_settings(): void
    {
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole('sales');
        $this->actingAs($u)->get(KioskSettings::getUrl(panel: 'admin'))->assertForbidden();
    }
}
