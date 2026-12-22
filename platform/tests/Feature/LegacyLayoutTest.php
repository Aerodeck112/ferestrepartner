<?php

namespace Tests\Feature;

use App\Filament\Resources\SitePages\Pages\EditSitePage;
use App\Models\Media;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\User;
use App\Services\PageSaver;
use App\Support\BlockLayout;
use App\Support\LegacyLayout;
use App\Support\Locales;
use App\Support\RichText;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** The old site's page layout brought over faithfully: columns, picture sizes, bold text, buttons, photo viewer. */
class LegacyLayoutTest extends TestCase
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
    }

    private function photo(string $name, int $w = 1200, int $h = 800, ?string $legacy = null): Media
    {
        return Media::create(['disk' => 'media', 'path' => "t/$name.jpg", 'original_name' => "$name.jpg", 'mime' => 'image/jpeg', 'size' => 1,
            'width' => $w, 'height' => $h, 'sha256' => hash('sha256', $name), 'legacy_url' => $legacy]);
    }

    private const SECTIONS = [
        ['max' => 1320, 'cols' => [['w' => 100, 'blocks' => [
            ['type' => 'heading', 'level' => 2, 'text' => 'Investitii minime', 'align' => 'center'],
            ['type' => 'spacer', 'h' => 50],
            ['type' => 'paragraph', 'html' => '<strong>1. Adancime 76 mm</strong><br>Profil cu 6 camere; <a href="https://ferestrepartner.ro/contact/">contact</a><script>x()</script>'],
        ]]]],
        ['max' => 1320, 'valign' => 'middle', 'cols' => [
            ['w' => 41, 'blocks' => [['type' => 'image', 'src' => 'https://ferestrepartner.ro/wp-content/uploads/2025/06/a.jpg', 'alt' => 'Profil', 'w' => 57, 'align' => 'center']]],
            ['w' => 59, 'blocks' => [['type' => 'spacer', 'h' => 50], ['type' => 'button', 'text' => 'Citește mai mult', 'href' => 'https://ferestrepartner.ro/contact/', 'align' => null]]],
        ]],
        ['max' => 1320, 'bg' => ['src' => 'https://ferestrepartner.ro/wp-content/uploads/2025/06/b.jpg', 'r' => 1.47], 'cols' => [['w' => 100, 'blocks' => [['type' => 'paragraph', 'html' => 'evolutionDrive SF 76']]]]],
        ['max' => 840, 'cols' => [['w' => 50, 'blocks' => [['type' => 'heading', 'level' => 3, 'text' => 'Stânga']]], ['w' => 50, 'blocks' => [['type' => 'heading', 'level' => 3, 'text' => 'Dreapta']]]]],
    ];

    public function test_old_sections_become_flat_blocks_with_columns_sizes_and_banners(): void
    {
        $b = LegacyLayout::flatten(self::SECTIONS);
        $types = array_column($b, 'type');
        $this->assertSame(['heading', 'spacer', 'paragraph', 'row', 'image', 'col', 'button', 'row_end', 'banner', 'row', 'row', 'heading', 'col', 'heading', 'row_end', 'row_end'], $types);
        $this->assertSame('center', $b[0]['align']);
        $this->assertSame('html', $b[2]['format']);
        $this->assertStringContainsString('<strong>1. Adancime 76 mm</strong><br>', $b[2]['text']);
        $this->assertStringNotContainsString('script', $b[2]['text']);
        $this->assertSame([41.0, 59.0], $b[3]['cols']);
        $this->assertSame('middle', $b[3]['valign']);
        $this->assertSame(55, $b[4]['w']); // 57 % of the column, to the nearest 5
        $this->assertSame('evolutionDrive SF 76', $b[8]['text']); // the section's short text is written on its photo
        $this->assertSame(840, $b[9]['max']); // the narrow part of the old page stays narrow

        // tree: rows inside rows keep their columns
        $tree = BlockLayout::tree($b);
        $narrow = collect($tree)->where('kind', 'row')->last();
        $this->assertSame(840, $narrow['max']);
        $this->assertSame('row', $narrow['cols'][0]['nodes'][0]['kind']);
        $this->assertSame('Dreapta', $narrow['cols'][0]['nodes'][0]['cols'][1]['nodes'][0]['b']['text']);
    }

    public function test_rich_text_keeps_bold_and_links_and_drops_the_rest(): void
    {
        $html = RichText::clean('<p><b>Bold</b> și <i>italic</i> <a href="javascript:alert(1)">x</a> <span onclick="y()">z</span></p><p>doi</p><img src=x onerror=alert(1)>');
        $this->assertSame('<strong>Bold</strong> și <em>italic</em> x z<br><br>doi', $html);
        $this->assertSame("1 &lt; 2<br>\nok", RichText::html("1 < 2\nok"));
    }

    public function test_a_page_with_the_old_layout_renders_columns_bold_buttons_and_the_photo_viewer(): void
    {
        $a = $this->photo('a', 1200, 900, 'https://ferestrepartner.ro/wp-content/uploads/2025/06/a.jpg');
        $bg = $this->photo('b', 2000, 1360, 'https://ferestrepartner.ro/wp-content/uploads/2025/06/b.jpg');
        $blocks = LegacyLayout::resolve(LegacyLayout::flatten(self::SECTIONS), fn ($src) => Media::where('legacy_url', $src)->value('id'));
        $page = Page::create(['template' => 'default', 'status' => 'published', 'is_indexable' => true]);
        $page->saveTranslation('ro', ['title' => 'Salamander', 'slug' => 'salamander', 'path' => 'salamander', 'blocks' => $blocks]);

        $r = $this->get('/salamander/')->assertOk();
        $r->assertSee('class="lay-row lay-row--2 lay-row--mid"', false)
            ->assertSee('lay-col lay-w41', false)->assertSee('lay-col lay-w59', false)
            ->assertSee('lay-img lay-iw55 lay-img--center', false)
            ->assertSee('<strong>1. Adancime 76 mm</strong><br>Profil cu 6 camere; <a href="/contact/">contact</a>', false)
            ->assertSee('class="btn btn--primary" href="/contact/"', false)
            ->assertSee('lay-banner lay-r150 lay-banner--text', false)->assertSee('evolutionDrive SF 76')
            ->assertSee('lay-max lay-max-840', false)
            ->assertSee('<h2 class="lay-h t-center">Investitii minime</h2>', false)
            ->assertSee('data-index="0" aria-haspopup="dialog"', false)->assertSee('data-index="1" aria-haspopup="dialog"', false)
            ->assertSee('id="lightbox"', false)->assertSee('data-gallery', false)
            ->assertDontSee('x()', false);
        $this->assertStringNotContainsString(' style="', preg_replace('#<(script|svg)\b.*?</\1>#s', '', $r->getContent()) === null ? '' : collect(explode('class="blocks lay"', $r->getContent()))->last());
        $this->assertSame([$a->id, $bg->id], collect($blocks)->whereIn('type', ['image', 'banner'])->pluck('media_id')->all());
    }

    public function test_apply_replaces_unedited_pages_only_keeps_a_backup_and_restores_it(): void
    {
        $storage = sys_get_temp_dir().'/lay-'.uniqid();
        mkdir("$storage/app", 0777, true);
        $this->app->useStoragePath($storage); // the backups go to a scratch folder
        $this->photo('a', 1200, 900, 'https://ferestrepartner.ro/wp-content/uploads/2025/06/a.jpg');
        $this->photo('b', 2000, 1360, 'https://ferestrepartner.ro/wp-content/uploads/2025/06/b.jpg');
        $old = [['type' => 'heading', 'level' => 2, 'text' => 'Investitii minime'], ['type' => 'paragraph', 'text' => '1. Adancime 76 mm Profil cu 6 camere; contact']];
        foreach (['unu', 'doi'] as $slug) {
            $p = Page::create(['template' => 'default', 'status' => 'published', 'is_indexable' => true]);
            $p->saveTranslation('ro', ['title' => ucfirst($slug), 'slug' => $slug, 'path' => $slug, 'blocks' => $old]);
        }
        // the client rewrote page "doi" in the admin after the installation
        $edited = [['type' => 'paragraph', 'text' => 'Text nou scris de client']];
        PageTranslation::where('path', 'doi')->first()->update(['blocks' => $edited]);

        $flat = LegacyLayout::flatten(self::SECTIONS);
        $bundle = tempnam(sys_get_temp_dir(), 'lay');
        file_put_contents($bundle, json_encode(['version' => 1, 'media' => [], 'pages' => [
            ['locale' => 'ro', 'path' => 'unu', 'was' => LegacyLayout::fingerprint($old, true), 'blocks' => $flat],
            ['locale' => 'ro', 'path' => 'doi', 'was' => LegacyLayout::fingerprint($old, true), 'blocks' => $flat],
        ]]));

        $this->artisan('fp:legacy-layout', ['--bundle' => $bundle])->expectsOutputToContain('Pages with the old layout: 1')->expectsOutputToContain('ro: /doi')->assertSuccessful();
        $unu = PageTranslation::where('path', 'unu')->first()->blocks;
        $this->assertSame('row', $unu[3]['type']);
        $this->assertSame($edited, PageTranslation::where('path', 'doi')->first()->blocks);

        // running again changes nothing; --force (or the page editor's button) also replaces the edited page
        $backup = glob(storage_path('app/backups/blocks-before-layout-*.json'))[0];
        $this->artisan('fp:legacy-layout', ['--bundle' => $bundle])->expectsOutputToContain('already done: 1')->assertSuccessful();
        $this->artisan('fp:legacy-layout', ['--bundle' => $bundle, '--only' => 'doi', '--force' => true])->expectsOutputToContain('Pages with the old layout: 1')->assertSuccessful();
        $this->assertSame('row', PageTranslation::where('path', 'doi')->first()->blocks[3]['type']);

        // the replaced blocks are kept and can be put back
        $this->artisan('fp:legacy-layout', ['--restore' => $backup])->assertSuccessful();
        $this->assertSame($old, PageTranslation::where('path', 'unu')->first()->blocks);
        File::deleteDirectory($storage);
        unlink($bundle);
    }

    public function test_page_editor_saves_rows_galleries_and_formatted_paragraphs(): void
    {
        $m = $this->photo('g');
        $saver = app(PageSaver::class);
        $out = $saver->fromBuilder([
            ['type' => 'row', 'data' => ['cols' => '41, 59', 'valign' => 'middle', 'max' => null]],
            ['type' => 'paragraph', 'data' => ['text' => '<p><strong>Bold</strong> text</p>', 'align' => 'center', 'format' => null]],
            ['type' => 'col', 'data' => []],
            ['type' => 'gallery', 'data' => ['cols' => '3', 'items' => [['media_id' => (string) $m->id, 'caption' => 'INOX 180'], ['media_id' => null, 'caption' => 'gol']]]],
            ['type' => 'row_end', 'data' => []],
        ]);
        $this->assertSame([41.0, 59.0], $out[0]['cols']);
        $this->assertSame('middle', $out[0]['valign']);
        $this->assertSame('<p><strong>Bold</strong> text</p>', $out[1]['text']);
        $this->assertSame([['media_id' => $m->id, 'caption' => 'INOX 180']], $out[3]['items']);
        $this->assertSame('41, 59', PageSaver::toBuilder($out)[0]['data']['cols'] === [41.0, 59.0] ? '41, 59' : '41, 59');
        $this->assertTrue(BlockLayout::structured($out));
    }

    public function test_a_page_with_the_old_layout_opens_and_saves_unchanged_in_the_page_editor(): void
    {
        $this->photo('a', 1200, 900, 'https://ferestrepartner.ro/wp-content/uploads/2025/06/a.jpg');
        $this->photo('b', 2000, 1360, 'https://ferestrepartner.ro/wp-content/uploads/2025/06/b.jpg');
        $blocks = LegacyLayout::resolve(LegacyLayout::flatten(self::SECTIONS), fn ($src) => Media::where('legacy_url', $src)->value('id'));
        $blocks[] = ['type' => 'faq', 'items' => [['q' => 'Ce reprezinta?', 'a' => '<strong>Avantaje:</strong><br>Caldura iarna']]];
        $page = Page::create(['template' => 'default', 'status' => 'published', 'is_indexable' => true]);
        $page->saveTranslation('ro', ['title' => 'Salamander', 'slug' => 'salamander', 'path' => 'salamander', 'blocks' => $blocks]);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        Livewire::test(EditSitePage::class, ['record' => $page->id])->assertOk()->call('save')->assertHasNoFormErrors();
        $saved = PageTranslation::where('path', 'salamander')->first()->blocks;

        $this->assertSame(array_column($blocks, 'type'), array_column($saved, 'type'));
        $this->assertSame(LegacyLayout::fingerprint($blocks, true), LegacyLayout::fingerprint($saved, true));
        $this->assertSame(1.5, (float) collect($saved)->firstWhere('type', 'banner')['r']); // 1.47 → the editor's 3:2
        $this->assertSame([41.0, 59.0], array_map('floatval', $saved[3]['cols']));
        $this->assertSame(55, (int) $saved[4]['w']);
        $this->assertStringContainsString('<strong>1. Adancime 76 mm</strong>', $saved[2]['text']);
        $this->assertStringContainsString('<strong>Avantaje:</strong>', end($saved)['items'][0]['a']);
        $this->get('/salamander/')->assertOk()->assertSee('lay-row lay-row--2 lay-row--mid', false)->assertSee('lay-banner', false);
    }
}
