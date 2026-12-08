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

        // one slide: no slider controls, just the photo and its caption
        $this->get('/')->assertOk()->assertSee('Hotel Agora')->assertDontSee('data-interval', false)->assertDontSee('data-next', false);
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
        $this->actingAs($editor)->get('/admin/prima-pagina')->assertOk()->assertSee('Adaugă o imagine');
    }
}
