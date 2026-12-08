<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Page;
use App\Models\User;
use App\Services\MediaService;
use App\Services\MediaUsage;
use App\Services\PageSaver;
use App\Support\Locales;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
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
        Storage::fake('media');
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class]);
        Locales::flush();
    }

    private function image(?array $alt = null): Media
    {
        $file = UploadedFile::fake()->image('foto.jpg', 900, 600);
        $m = app(MediaService::class)->storeUpload($file, 'teste');
        $m->update(['alt' => $alt]);

        return $m->fresh();
    }

    public function test_weak_alt_texts_are_detected_and_never_published(): void
    {
        foreach (['', 'Untitled design 2024 09 23T100833.608', 'IMG 001', '9c56f834 4f7a 45b2', 'Picture3', 'f5', 'hero.bc3dd902', 'download (18)', 'Ferestre Partner'] as $weak) {
            $this->assertTrue(Media::isWeakAlt($weak), $weak);
        }
        $this->assertFalse(Media::isWeakAlt('Ferestre PVC antracit la o casă din Târgu Mureș'));

        $m = $this->image(['ro' => 'Ușă de intrare din aluminiu', 'en' => 'IMG 002']);
        $this->assertSame('Ușă de intrare din aluminiu', $m->publicAlt('en')); // weak EN → Romanian
        $this->assertSame(0, Media::needsAlt()->whereKey($m->id)->count());
        $this->assertSame(1, Media::needsAlt()->whereKey($this->image(['ro' => 'Untitled design 7'])->id)->count());
    }

    public function test_page_blocks_use_the_library_alt_when_their_own_is_weak_and_usage_blocks_deletion(): void
    {
        $m = $this->image(['ro' => 'Fereastră cu triplu vitraj']);
        $page = app(PageSaver::class)->save(new Page, ['template' => 'default', 'status' => 'published', 'is_indexable' => true, 'in_sitemap' => true,
            'tr' => ['ro' => ['title' => 'Ferestre', 'slug' => 'ferestre', 'blocks' => [
                ['type' => 'image', 'data' => ['media_id' => $m->id, 'alt' => 'Untitled design 2024']],
            ]]]]);
        $this->get('/ferestre/')->assertOk()->assertSee('alt="Fereastră cu triplu vitraj"', false)->assertDontSee('Untitled design');

        $this->assertSame(1, MediaUsage::count($m));
        $this->assertSame('Ferestre', MediaUsage::of($m)[0]['label']);
        $this->assertTrue($page->exists);
    }

    public function test_deleting_removes_the_original_and_its_variants(): void
    {
        $m = $this->image();
        $files = array_merge([$m->path], \Illuminate\Support\Arr::flatten($m->variants ?? []));
        $this->assertNotEmpty($m->variants['webp'] ?? []);
        foreach ($files as $f) {
            Storage::disk('media')->assertExists($f);
        }
        $m->delete();
        foreach ($files as $f) {
            Storage::disk('media')->assertMissing($f);
        }
    }

    public function test_library_requires_media_permission(): void
    {
        $m = $this->image();
        $sales = User::factory()->create(); $sales->assignRole('sales');
        $this->actingAs($sales)->get('/admin/biblioteca-media')->assertForbidden();
        $editor = User::factory()->create(); $editor->assignRole('editor');
        $this->actingAs($editor)->get('/admin/biblioteca-media')->assertOk();
        $this->actingAs($editor)->get('/admin/biblioteca-media/'.$m->id.'/edit')->assertOk()->assertSee('Nefolosită');
    }
}
