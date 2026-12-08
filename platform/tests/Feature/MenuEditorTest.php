<?php

namespace Tests\Feature;

use App\Filament\Resources\Menu\MenuResource;
use App\Models\Category;
use App\Models\Page;
use App\Services\PageSaver;
use App\Support\Locales;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class MenuEditorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class]);
        Locales::flush();
    }

    private function page(string $title, string $slug, ?int $parent = null): Page
    {
        return app(PageSaver::class)->save(new Page, ['template' => 'default', 'status' => 'published', 'is_indexable' => true,
            'in_sitemap' => true, 'parent_id' => $parent, 'tr' => ['ro' => ['title' => $title, 'slug' => $slug, 'blocks' => []]]]);
    }

    public function test_items_are_created_ordered_moved_and_shown_in_the_site_menu(): void
    {
        $home = app(PageSaver::class)->save(new Page, ['template' => 'home', 'status' => 'published', 'tr' => ['ro' => ['title' => 'Acasă', 'blocks' => []]]]);
        $products = $this->page('Produse', 'produse');
        $root = MenuResource::persist(new Category, ['page_id' => $products->id, 'show_in_menu' => true, 'status' => 'published', 'tr' => ['ro' => ['name' => 'Produse și servicii']]]);
        $pvc = MenuResource::persist(new Category, ['page_id' => $this->page('PVC', 'pvc')->id, 'parent_id' => $root->id, 'show_in_menu' => true, 'status' => 'published', 'tr' => ['ro' => ['name' => 'Tâmplărie PVC']]]);
        $alu = MenuResource::persist(new Category, ['page_id' => $this->page('Aluminiu', 'aluminiu')->id, 'parent_id' => $root->id, 'show_in_menu' => true, 'status' => 'published', 'tr' => ['ro' => ['name' => 'Tâmplărie aluminiu', 'menu_label' => 'Aluminiu']]]);

        $this->assertSame([$pvc->id, $alu->id], $root->fresh()->children()->defaultOrder()->pluck('id')->all());
        $alu->fresh()->up();
        $this->assertSame([$alu->id, $pvc->id], $root->fresh()->children()->defaultOrder()->pluck('id')->all());

        // move PVC under Aluminiu, then hide it from the menu
        MenuResource::persist($pvc->fresh(), array_merge(MenuResource::fill($pvc->fresh()->load('translations')), ['parent_id' => $alu->id]));
        $this->assertSame($alu->id, $pvc->fresh()->parent_id);
        $this->assertTrue($pvc->fresh()->isDescendantOf($root->fresh()));

        PageSaver::flushCaches();
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('Aluminiu', $html); // short menu label wins
        $this->assertStringContainsString('Tâmplărie PVC', $html);

        $data = MenuResource::fill($pvc->fresh()->load('translations'));
        $data['show_in_menu'] = false;
        MenuResource::persist($pvc->fresh(), $data);
        $this->assertStringNotContainsString('Tâmplărie PVC', $this->get('/')->getContent());
        $this->assertTrue($home->exists);
    }
}
