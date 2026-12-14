<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Page;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\Setting;
use App\Models\User;
use App\Services\MediaUsage;
use App\Support\HomeSlides;
use App\Support\Locales;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\ProjectCategorySeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class HomeSliderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class, ProjectCategorySeeder::class]);
        Locales::flush();
        $home = Page::create(['template' => 'home', 'status' => 'published', 'is_indexable' => true]);
        $home->saveTranslation('ro', ['title' => 'Acasă', 'slug' => '', 'path' => '', 'blocks' => []]);
    }

    private function photo(string $name, int $w = 1920, int $h = 1080): Media
    {
        return Media::create(['disk' => 'media', 'path' => "t/{$name}.jpg", 'original_name' => "{$name}.jpg", 'mime' => 'image/jpeg', 'size' => 1, 'width' => $w, 'height' => $h]);
    }

    private function project(string $title, Media $cover, bool $review = false): Project
    {
        $p = Project::create(['status' => 'published', 'needs_review' => $review, 'cover_media_id' => $cover->id,
            'project_category_id' => ProjectCategory::where('key', 'comercial')->value('id')]);
        $p->saveTranslation('ro', ['title' => $title, 'slug' => \Illuminate\Support\Str::slug($title)]);

        return $p;
    }

    public function test_automatic_slides_use_only_reviewed_projects_with_wide_photos(): void
    {
        $this->project('Hotel Agora', $this->photo('agora'));
        $this->project('Lucrare de verificat', $this->photo('draft'), review: true);
        $this->project('Ușă înaltă', $this->photo('portrait', 800, 1200));

        $slides = HomeSlides::get('ro');
        $this->assertSame(['Hotel Agora'], $slides->pluck('title')->all());
        $this->assertSame('Comercial', $slides[0]['category']);

        // one slide: no clock, rail or pause button — the photo, the project name as title and a button to the project
        $this->get('/')->assertOk()->assertSee('Hotel Agora')->assertSee(__('site.see_project'))
            ->assertDontSee('data-interval', false)->assertDontSee('data-play', false)->assertDontSee('fps__rail', false);
    }

    public function test_chosen_slides_render_in_order_and_only_the_first_photo_loads_with_the_page(): void
    {
        $a = $this->project('Hotel Agora', $this->photo('agora'));
        $b = $this->project('Smiley Detailing', $this->photo('smiley'));
        $free = $this->photo('showroom');
        Setting::put('home', 'slides', [['media_id' => $b->cover_media_id, 'project_id' => $b->id], ['media_id' => $free->id, 'project_id' => null], ['media_id' => $a->cover_media_id, 'project_id' => $a->id]]);
        Setting::put('home', 'slide_interval', 9);
        Cache::flush();

        $html = $this->get('/')->assertOk()
            ->assertSee('data-interval="9000"', false)
            ->assertSeeInOrder(['Smiley Detailing', 'Hotel Agora'])
            ->assertSee('href="'.$b->url('ro').'"', false)
            ->assertSee('aria-label="Oprește derularea imaginilor"', false)
            ->getContent();
        $this->assertSame(2, substr_count($html, '<template data-slide-media>'));     // slides 2..n wait for the first photo
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'));             // LCP: only the first one

        $this->assertNotEmpty(collect(MediaUsage::of($free))->where('type', 'Prima pagină')); // cannot be deleted while in the slider
    }

    public function test_slider_admin_needs_content_permission(): void
    {
        $sales = User::factory()->create(); $sales->assignRole('sales');
        $this->actingAs($sales)->get('/admin/prima-pagina')->assertForbidden();
        $editor = User::factory()->create(); $editor->assignRole('editor');
        $this->actingAs($editor)->get('/admin/prima-pagina')->assertOk()->assertSee('Adaugă un slide');
    }

    public function test_slides_written_like_the_old_site_show_title_lines_button_rail_and_social_links(): void
    {
        $products = Page::create(['template' => 'default', 'status' => 'published', 'legacy_path' => '/produse-si-servicii']);
        $products->saveTranslation('ro', ['title' => 'Produse și Servicii', 'slug' => 'produse-si-servicii', 'path' => 'produse-si-servicii', 'blocks' => []]);
        $products->saveTranslation('en', ['title' => 'Products and Services', 'slug' => 'products-and-services', 'path' => 'products-and-services', 'blocks' => [], 'status' => 'published']);
        $contact = Page::create(['template' => 'contact', 'status' => 'published']);
        $contact->saveTranslation('ro', ['title' => 'Contact', 'slug' => 'contact', 'path' => 'contact', 'blocks' => []]);
        $a = $this->photo('casa-1');
        $b = $this->photo('casa-2');
        Setting::put('home', 'slides', [
            ['media_id' => $a->id, 'page_id' => $products->id, 'heading' => ['ro' => "Descoperă Produsele\nși Serviciile noastre", 'en' => "Discover our Products\nand Services"], 'button' => ['ro' => 'Produse și Servicii']],
            ['media_id' => $b->id, 'page_id' => $contact->id, 'heading' => ['ro' => "Calitate\nPrecizie\nEficiență"], 'button' => ['ro' => 'Contact']],
        ]);
        Cache::flush();

        $html = $this->get('/')->assertOk()
            ->assertSee('Descoperă Produsele<br>și Serviciile noastre', false)
            ->assertSee('Calitate<br>Precizie<br>Eficiență', false)
            ->assertSee('href="'.Locales::url('produse-si-servicii', 'ro').'"', false)
            ->assertSee('data-interval="9000"', false)                      // 9 s, the old slider's length
            ->assertSee('fps__rail', false)->assertSee('>01</span>', false)->assertSee('>02</span>', false)
            ->assertSee('https://www.facebook.com/FerestrePartner', false)
            ->assertSee('https://www.instagram.com/ferestrepartner/', false)
            ->assertSee('Glisează în jos')->assertSee('href="#after-hero"', false)
            ->getContent();
        $this->assertSame(1, substr_count($html, '<h1'));                   // one h1 on the page, the brand line

        // English: translated title; button named after the English page and linking to it; untranslated title falls back to Romanian
        $en = HomeSlides::get('en');
        $this->assertSame("Discover our Products\nand Services", $en[0]['heading']);
        $this->assertSame('Products and Services', $en[0]['button']);
        $this->assertSame(Locales::url('products-and-services', 'en'), $en[0]['url']);
        $this->assertSame("Calitate\nPrecizie\nEficiență", $en[1]['heading']);
        $this->assertSame('Contact', $en[1]['button']);
    }

    public function test_the_legacy_import_brings_the_two_slides_of_the_old_site_once(): void
    {
        $products = Page::create(['template' => 'default', 'status' => 'published', 'legacy_path' => '/produse-si-servicii']);
        $products->saveTranslation('ro', ['title' => 'Produse și Servicii', 'slug' => 'produse-si-servicii', 'path' => 'produse-si-servicii', 'blocks' => []]);
        $contact = Page::create(['template' => 'contact', 'status' => 'published', 'legacy_path' => '/contact']);
        $contact->saveTranslation('ro', ['title' => 'Contact', 'slug' => 'contact', 'path' => 'contact', 'blocks' => []]);
        $archive = base_path('../migration');
        if (! is_file($archive.'/assets/wp-content/uploads/2025/06/ChatGPT-Image-Jun-24-2025-10_07_32-AM.png')) {
            $this->markTestSkipped('migration archive not present');
        }
        \Illuminate\Support\Facades\Storage::fake('media');

        $this->artisan('fp:import-legacy', ['--path' => $archive, '--only' => 'slider'])->assertSuccessful();
        $slides = Setting::get('home', 'slides');
        $this->assertCount(2, $slides);
        $this->assertSame("Descoperă Produsele\nși Serviciile noastre", $slides[0]['heading']['ro']);
        $this->assertSame('Produse și Servicii', $slides[0]['button']['ro']);
        $this->assertSame($products->id, $slides[0]['page_id']);
        $this->assertSame("Calitate\nPrecizie\nEficiență", $slides[1]['heading']['ro']);
        $this->assertSame($contact->id, $slides[1]['page_id']);
        $this->assertStringEndsWith('ChatGPT-Image-Jun-24-2025-10_07_32-AM.png', Media::find($slides[0]['media_id'])->legacy_url);
        $this->assertNotSame('', Media::find($slides[0]['media_id'])->publicAlt());

        // slides chosen in the admin are never overwritten by a new import
        Setting::put('home', 'slides', [['media_id' => $slides[1]['media_id'], 'heading' => ['ro' => 'Ales de client']]]);
        $this->artisan('fp:import-legacy', ['--path' => $archive, '--only' => 'slider'])->assertSuccessful();
        $this->assertSame('Ales de client', Setting::get('home', 'slides')[0]['heading']['ro']);
    }

    public function test_admin_saves_title_button_page_and_translations_of_each_slide(): void
    {
        $editor = User::factory()->create(); $editor->assignRole('editor');
        $contact = Page::create(['template' => 'contact', 'status' => 'published']);
        $contact->saveTranslation('ro', ['title' => 'Contact', 'slug' => 'contact', 'path' => 'contact', 'blocks' => []]);
        $photo = $this->photo('casa');

        \Livewire\Livewire::actingAs($editor)->test(\App\Filament\Pages\HomePage::class)
            ->set('data.slides', ['a' => ['media_id' => $photo->id, 'page_id' => $contact->id,
                'heading' => ['ro' => "Calitate\nPrecizie", 'en' => 'Quality', 'fr' => ''], 'button' => ['ro' => ' Contact ']]])
            ->set('data.interval', 9)
            ->call('save')->assertHasNoErrors();

        $this->assertSame([['media_id' => $photo->id, 'page_id' => $contact->id, 'heading' => ['ro' => "Calitate\nPrecizie", 'en' => 'Quality'],
            'button' => ['ro' => 'Contact'], 'project_id' => null]], Setting::get('home', 'slides'));
    }
}
