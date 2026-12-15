<?php

namespace Tests\Feature;

use App\Filament\Pages\SitePopup;
use App\Models\Media;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

class ShowroomPromoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class, CompanySettingsSeeder::class]);
        $this->page('', 'Acasă', 'home');
        $this->page('ferestre', 'Ferestre');
        $this->page('jaluzele-interioare', 'Jaluzele interioare');
        $this->page('contact', 'Contact', 'contact');
        foreach (['13-sediul-ferestre-partner', '03-receptie-ferestre-partner', '08-jaluzea-lamele-detaliu', '09-jaluzea-lamele-maro'] as $n) {
            Media::create(['disk' => 'media', 'path' => "showroom/$n.jpg", 'folder' => 'showroom', 'original_name' => "$n.jpg", 'mime' => 'image/jpeg',
                'size' => 1000, 'width' => 2000, 'height' => 1331, 'alt' => ['ro' => 'Poză '.$n]]);
        }
    }

    protected function page(string $path, string $title, string $template = 'default'): Page
    {
        $p = Page::create(['template' => $template, 'status' => 'published', 'is_indexable' => true, 'in_sitemap' => true]);
        $p->saveTranslation('ro', ['title' => $title, 'slug' => basename($path) ?: '', 'path' => $path, 'blocks' => []]);

        return $p;
    }

    public function test_the_showroom_photos_are_on_the_home_and_contact_pages_with_a_gallery(): void
    {
        $home = $this->get('http://localhost/?x=1')->assertOk()->getContent();
        $this->assertStringContainsString('class="section showroom showroom--teaser"', $home);
        $this->assertStringContainsString('Vezi toate cele 4 fotografii', $home);
        $this->assertStringContainsString('Poză 13-sediul-ferestre-partner', $home);
        $this->assertStringContainsString('data-gallery', $home);
        $this->assertStringContainsString('id="lightbox"', $home);

        $contact = $this->get('http://localhost/contact/?x=1')->assertOk()->getContent();
        $this->assertStringContainsString('showroom--gallery', $contact);
        $this->assertSame(4, substr_count($contact, 'data-index='));
    }

    public function test_the_popup_shows_the_interior_blinds_but_not_on_forms_their_own_page_or_when_off(): void
    {
        $html = $this->get('http://localhost/ferestre/?x=1')->assertOk()->getContent();
        $this->assertStringContainsString('id="fp-promo"', $html);
        $this->assertStringContainsString('Jaluzele interioare din lemn, bambus sau aluminiu', $html);
        $this->assertStringContainsString('href="http://localhost/jaluzele-interioare/"', $html);
        $this->assertStringNotContainsString('lei', $html);

        $this->get('http://localhost/jaluzele-interioare/?x=1')->assertDontSee('id="fp-promo"', false);
        $this->get('http://localhost/contact/?x=1')->assertDontSee('id="fp-promo"', false);

        Setting::put('promo', 'enabled', false);
        $this->get('http://localhost/ferestre/?x=1')->assertDontSee('id="fp-promo"', false);
    }

    public function test_the_team_edits_the_popup_in_the_panel(): void
    {
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole('editor');
        $this->actingAs($u)->get(SitePopup::getUrl(panel: 'admin'))->assertOk()->assertSee('Popup la intrarea în site');

        Livewire::actingAs($u)->test(SitePopup::class)
            ->set('data.title', 'Jaluzele noi în showroom')
            ->set('data.again', true)
            ->call('save')->assertHasNoErrors();
        $this->assertSame('Jaluzele noi în showroom', Setting::get('promo', 'title'));
        $this->assertSame(2, Setting::get('promo', 'version'));
        $this->get('http://localhost/ferestre/?x=1')->assertSee('Jaluzele noi în showroom')->assertSee('data-promo="2"', false);
    }
}
