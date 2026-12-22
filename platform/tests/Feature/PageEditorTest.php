<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Redirect;
use App\Models\User;
use App\Services\PageSaver;
use App\Support\Locales;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PageEditorTest extends TestCase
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

    private function saver(): PageSaver
    {
        return app(PageSaver::class);
    }

    private function page(array $base, array $ro, ?array $en = null): Page
    {
        $tr = ['ro' => $ro + ['blocks' => []]];
        if ($en) {
            $tr['en'] = $en + ['blocks' => []];
        }

        return $this->saver()->save(new Page, $base + ['template' => 'default', 'status' => 'published', 'is_indexable' => true, 'in_sitemap' => true, 'tr' => $tr]);
    }

    public function test_new_page_gets_path_from_parent_and_renders_blocks(): void
    {
        $parent = $this->page([], ['title' => 'Tâmplărie din PVC', 'slug' => '']);
        $child = $this->page(['parent_id' => $parent->id], ['title' => 'Ferestre', 'slug' => 'ferestre', 'blocks' => [
            ['type' => 'heading', 'data' => ['level' => '2', 'text' => 'Profile Salamander']],
            ['type' => 'paragraph', 'data' => ['text' => 'Text real despre ferestre.']],
            ['type' => 'list', 'data' => ['items' => ['a' => 'Unu', 'b' => 'Doi'], 'ordered' => true]],
            ['type' => 'paragraph', 'data' => ['text' => '   ']], // empty → dropped
            ['type' => 'video', 'data' => ['src' => 'https://www.youtube.com/watch?v=SfW4aentSyA', 'title' => null]],
        ]]);

        $this->assertSame('tamplarie-din-pvc', $parent->translation('ro')->path);
        $t = $child->translation('ro');
        $this->assertSame('tamplarie-din-pvc/ferestre', $t->path);
        $this->assertCount(4, $t->blocks);
        $this->assertSame(['type' => 'video', 'src' => 'https://www.youtube.com/watch?v=SfW4aentSyA'], $t->blocks[3]);

        $this->get('/tamplarie-din-pvc/ferestre/')->assertOk()
            ->assertSee('Profile Salamander')->assertSee('<ol><li>Unu</li><li>Doi</li></ol>', false)
            ->assertSee('youtube-nocookie.com/embed/SfW4aentSyA', false)
            ->assertDontSee('<iframe', false); // third-party frame only after a click
    }

    public function test_changing_a_published_url_redirects_the_old_one_and_moves_the_subtree(): void
    {
        $parent = $this->page([], ['title' => 'Uși', 'slug' => 'usi'], ['title' => 'Doors', 'slug' => 'doors']);
        $child = $this->page(['parent_id' => $parent->id], ['title' => 'Uși de intrare', 'slug' => 'intrare'], ['title' => 'Entrance doors', 'slug' => 'entrance']);

        $data = $this->saver()->fill($parent);
        $data['tr']['ro']['slug'] = 'usi-noi';
        $this->saver()->save($parent, $data);

        $this->assertSame('usi-noi/intrare', $child->fresh()->translation('ro')->path);
        $this->assertSame('doors/entrance', $child->fresh()->translation('en')->path); // other languages untouched
        $this->get('/usi/')->assertRedirect($this->prepareUrlForRequest('/usi-noi/'));
        $this->get('/usi/intrare/')->assertRedirect($this->prepareUrlForRequest('/usi-noi/intrare/'));
        $this->get('/usi-noi/intrare/')->assertOk();

        // renaming back: the redirect from the live URL is removed (no loop), and the old chain points to the final URL
        $data = $this->saver()->fill($parent->fresh());
        $data['tr']['ro']['slug'] = 'usi';
        $this->saver()->save($parent->fresh(), $data);
        $this->get('/usi/')->assertOk();
        $this->get('/usi-noi/')->assertRedirect($this->prepareUrlForRequest('/usi/'));
        $this->assertSame(0, Redirect::where('source', '/usi/')->count());
    }

    public function test_drafts_do_not_create_redirects_and_paths_stay_unique(): void
    {
        $a = $this->page([], ['title' => 'Despre noi', 'slug' => 'despre']);
        $b = $this->page(['status' => 'draft'], ['title' => 'Altă pagină', 'slug' => 'despre']);
        $this->assertSame('despre-2', $b->translation('ro')->path);

        $data = $this->saver()->fill($b);
        $data['tr']['ro']['slug'] = 'alta';
        $this->saver()->save($b, $data);
        $this->assertSame(0, Redirect::count());

        $reserved = $this->page([], ['title' => 'Admin', 'slug' => 'admin']);
        $this->assertSame('admin-2', $reserved->translation('ro')->path);
    }

    public function test_a_page_cannot_be_moved_under_itself(): void
    {
        $parent = $this->page([], ['title' => 'Părinte', 'slug' => 'parinte']);
        $child = $this->page(['parent_id' => $parent->id], ['title' => 'Copil', 'slug' => 'copil']);
        $data = $this->saver()->fill($parent);
        $data['parent_id'] = $child->id;
        $this->expectException(ValidationException::class);
        $this->saver()->save($parent, $data);
    }

    public function test_deleting_redirects_to_the_parent_and_system_pages_are_protected(): void
    {
        $parent = $this->page([], ['title' => 'Umbrire', 'slug' => 'umbrire']);
        $child = $this->page(['parent_id' => $parent->id], ['title' => 'Jaluzele', 'slug' => 'jaluzele']);
        $this->saver()->delete($child);
        $this->get('/umbrire/jaluzele/')->assertRedirect($this->prepareUrlForRequest('/umbrire/'));

        $contact = $this->page(['template' => 'contact'], ['title' => 'Contact', 'slug' => 'contact']);
        $this->expectException(HttpException::class);
        $this->saver()->delete($contact);
    }

    public function test_page_editor_requires_content_permission(): void
    {
        $page = $this->page([], ['title' => 'Test', 'slug' => 'test']);
        $sales = User::factory()->create();
        $sales->assignRole('sales');
        $this->actingAs($sales)->get('/admin/pagini')->assertForbidden();
        $editor = User::factory()->create();
        $editor->assignRole('editor');
        $this->actingAs($editor)->get('/admin/pagini')->assertOk()->assertSee('Test');
        $this->actingAs($editor)->get('/admin/pagini/'.$page->id.'/edit')->assertOk();
    }

    public function test_a_page_in_a_folder_from_the_old_site_keeps_its_address_when_saved(): void
    {
        $page = Page::create(['template' => 'default', 'status' => 'published', 'is_indexable' => true]);
        $page->saveTranslation('ro', ['title' => 'Aluprof MB77HS', 'slug' => 'aluprof-mb77hs', 'path' => 'usi-culisante-de-aluminiu/aluprof-mb77hs', 'blocks' => []]);
        $data = $this->saver()->fill($page->fresh('translations'));
        $this->saver()->save($page->fresh(), $data);
        $this->assertSame('usi-culisante-de-aluminiu/aluprof-mb77hs', $page->fresh('translations')->translation('ro')->path);
        $this->assertSame(0, Redirect::count());

        // under a real parent page that is then removed from it, the page moves to the top level, as before
        $parent = $this->page([], ['title' => 'Uși', 'slug' => 'usi']);
        $child = $this->page(['parent_id' => $parent->id], ['title' => 'Glisantă', 'slug' => 'glisanta']);
        $this->assertSame('usi/glisanta', $child->translation('ro')->path);
        $data = $this->saver()->fill($child->fresh('translations'));
        $data['parent_id'] = null;
        $this->saver()->save($child->fresh(), $data);
        $this->assertSame('glisanta', $child->fresh('translations')->translation('ro')->path);
    }
}
