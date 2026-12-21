<?php

namespace Tests\Feature;

use App\Mail\LeadConfirmation;
use App\Mail\LeadReceived;
use App\Models\Lead;
use App\Models\Page;
use App\Support\Configurator;
use App\Support\Locales;
use Database\Seeders\CompanySettingsSeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ConfiguratorTest extends TestCase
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
        Configurator::flush();
        $this->artisan('fp:system-pages')->assertSuccessful();
        // one published system page (PVC window) and one draft (ALU) -> only the first is offered
        foreach (['salamander_be82' => 'published', 'aluprof_mb86nsi' => 'draft'] as $key => $status) {
            $path = config("configurator.systems.$key.page");
            $p = Page::create(['template' => 'page', 'status' => $status, 'is_indexable' => true]);
            $p->saveTranslation('ro', ['title' => $key, 'slug' => basename($path), 'path' => $path, 'blocks' => []]);
        }
        Configurator::flush();
        Mail::fake();
        Storage::fake('private');
    }

    private function payload(array $items = null, array $over = []): array
    {
        return array_merge([
            'client_type' => 'private', 'project_type' => 'new_build', 'city' => 'Târgu Mureș', 'county' => 'Mureș', 'country' => 'RO',
            'timeline' => 'm1_3', 'project_stage' => 'permit', 'services' => ['measurements', 'installation'],
            'name' => 'Ana Pop', 'email' => 'Ana@Example.com', 'phone' => '0744 000 111', 'preferred_contact' => 'phone',
            'privacy' => '1', 'locale' => 'ro', ...$this->human(), 'ts' => Crypt::encryptString((string) (time() - 30)),
            'items' => $items ?? [[
                'kind' => 'window', 'material' => 'pvc', 'system' => 'salamander_be82', 'width' => '1200', 'height' => '1400', 'qty' => '2',
                'sash_count' => '2', 'sashes' => ['turn_left', 'tilt_turn_right'], 'color_in' => 'white', 'color_out' => 'anthracite',
                'glazing' => 'triple', 'glass' => ['acoustic', 'bogus'], 'accessories' => ['roller_shutter'], 'notes' => '<b>bucătărie</b>',
            ]],
        ], $over);
    }

    public function test_page_renders_with_only_published_systems(): void
    {
        $this->get('/configurator/')->assertOk()
            ->assertSee('data-lead-form="configurator"', false)
            ->assertSee('id="cfg-options"', false)
            ->assertSee('Salamander bluEvolution 82')
            ->assertDontSee('Aluprof MB-86')
            ->assertSee('name="items[0][width]"', false);
        $this->get('/en/configurator/')->assertOk();
        $this->get('/hu/konfigurator/')->assertOk();
        $this->get('/fr/configurateur/')->assertOk();
    }

    public function test_system_pages_command_is_idempotent(): void
    {
        $this->artisan('fp:system-pages')->assertSuccessful();
        $this->assertSame(1, Page::where('template', 'configurator')->count());
    }

    public function test_submission_creates_a_lead_with_reference_and_clean_items(): void
    {
        $res = $this->postJson('/formular/configurator', $this->payload())->assertOk()->assertJson(['ok' => true]);
        $lead = Lead::sole();
        $this->assertMatchesRegularExpression('/^FP-\d{4}-\d{5}$/', $lead->reference);
        $res->assertJson(['reference' => $lead->reference]);
        $this->assertSame(['configurator', 'ana@example.com', 'private', 'RO', 'm1_3'],
            [$lead->type, $lead->email, $lead->client_type, $lead->country, $lead->timeline]);
        $this->assertSame('permit', $lead->project_stage);
        $this->assertNull($lead->marketing_consent_at); // optional box left unticked
        $it = $lead->items[0];
        $this->assertSame('salamander_be82', $it['system']);
        $this->assertSame([2, 1200, 1400], [$it['qty'], $it['width'], $it['height']]);
        $this->assertSame(['acoustic'], $it['glass']); // unknown values dropped
        $this->assertSame('bucătărie', $it['notes']); // markup stripped
        $this->assertStringContainsString('Salamander bluEvolution 82', json_encode($lead->summary('ro'), JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('<svg', Configurator::sketch($it, 200));

        Mail::assertSent(LeadReceived::class, fn ($m) => str_contains($m->envelope()->subject, $lead->reference));
        Mail::assertSent(LeadConfirmation::class, fn ($m) => $m->hasTo('ana@example.com') && str_contains($m->envelope()->subject, $lead->reference));
    }

    public function test_unpublished_or_mismatched_system_falls_back_to_recommendation(): void
    {
        $items = [
            ['kind' => 'window', 'material' => 'alu', 'system' => 'aluprof_mb86nsi', 'width' => 1000, 'height' => 1000], // draft page
            ['kind' => 'window', 'material' => 'alu', 'system' => 'salamander_be82', 'width' => 1000, 'height' => 1000], // PVC system on ALU
            ['kind' => 'folding_door', 'material' => 'alu', 'sash_count' => 99, 'width' => 3600, 'height' => 2300, 'color_in' => 'pink'],
        ];
        $this->postJson('/formular/configurator', $this->payload($items))->assertOk();
        $got = Lead::sole()->items;
        $this->assertSame(['unsure', 'unsure'], [$got[0]['system'], $got[1]['system']]);
        $this->assertCount(7, $got[2]['sashes']); // clamped to the kind's maximum
        $this->assertSame('unsure', $got[2]['color_in']);
    }

    public function test_invalid_or_missing_elements_are_rejected(): void
    {
        $bad = $this->payload([['kind' => 'window', 'material' => 'pvc', 'width' => 50, 'height' => 1400]]);
        $this->postJson('/formular/configurator', $bad)->assertStatus(422)->assertJsonValidationErrors('items');
        $this->postJson('/formular/configurator', $this->payload([], ['items' => []]))->assertStatus(422)->assertJsonValidationErrors('items');
        $this->postJson('/formular/configurator', $this->payload([['kind' => 'rocket', 'width' => 1000, 'height' => 1000]]))
            ->assertStatus(422)->assertJsonValidationErrors('items');
        $this->assertSame(0, Lead::count());
    }

    public function test_the_same_project_sent_twice_keeps_one_lead(): void
    {
        $a = $this->postJson('/formular/configurator', $this->payload())->assertOk()->json('reference');
        $b = $this->postJson('/formular/configurator', $this->payload())->assertOk()->json('reference');
        $this->assertSame($a, $b);
        $this->assertSame(1, Lead::count());
    }

    public function test_form_works_without_javascript(): void
    {
        $this->from('/configurator/')->post('/formular/configurator', $this->payload())->assertRedirect();
        $this->assertSame(1, Lead::count());
        $this->get('/configurator/')->assertSee(Lead::sole()->reference);
    }

    public function test_counts_use_correct_plural_forms(): void
    {
        $this->assertSame('un element, o bucată în total', Configurator::count([['qty' => 1]], 'ro'));
        $this->assertSame('2 elemente, 25 de bucăți în total', Configurator::count([['qty' => 5], ['qty' => 20]], 'ro'));
        $this->assertSame('1 element, 3 pieces in total', Configurator::count([['qty' => 3]], 'en'));
    }
}
