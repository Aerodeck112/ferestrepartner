<?php

namespace Tests\Feature;

use App\Filament\Pages\KioskSettings;
use App\Models\KioskCommand;
use App\Models\KioskDevice;
use App\Models\Media;
use App\Models\Setting;
use App\Models\User;
use App\Support\Kiosk;
use App\Support\KioskApp;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

/** The Android app of the showroom tablet: pairing, the minute report, the panel's commands, the PIN, the setup QR code. */
class KioskDeviceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->seed([LanguageSeeder::class, RoleSeeder::class]);
    }

    protected function pair(): array
    {
        $code = KioskApp::newPairCode();

        return $this->postJson('/tableta/api/asociere', ['code' => $code, 'device' => 'uuid-1', 'model' => 'HONOR Pad', 'android' => '15',
            'version' => '1.0', 'version_code' => 1])->assertOk()->json();
    }

    public function test_a_tablet_pairs_once_with_the_code_from_the_panel(): void
    {
        $this->postJson('/tableta/api/asociere', ['code' => '000000', 'device' => 'x'])->assertStatus(422);

        $code = KioskApp::newPairCode();
        $res = $this->postJson('/tableta/api/asociere', ['code' => $code, 'device' => 'uuid-1', 'model' => 'HONOR Pad'])->assertOk()->json();
        $this->assertSame(48, strlen($res['token']));
        $d = KioskDevice::sole();
        $this->assertSame('HONOR Pad', $d->model);
        $this->assertSame(hash('sha256', $res['token']), $d->token_hash);   // only the hash is kept
        $this->assertNotSame($res['token'], $d->token_hash);

        // the code works for one tablet only
        $this->postJson('/tableta/api/asociere', ['code' => $code, 'device' => 'uuid-2'])->assertStatus(422);
        $this->assertSame(1, KioskDevice::count());
    }

    public function test_wrong_codes_block_the_guesser_without_cancelling_the_code_for_the_tablet(): void
    {
        $code = KioskApp::newPairCode();
        $wrong = $code === '111111' ? '222222' : '111111';
        for ($i = 0; $i < 10; $i++) {
            KioskApp::usePairCode($wrong, '203.0.113.9');
        }
        $this->assertFalse(KioskApp::usePairCode($code, '203.0.113.9'));   // that address is blocked, even with the right code
        $this->assertTrue(KioskApp::usePairCode($code, '192.168.1.20'));   // the tablet in the showroom still pairs

        $code = KioskApp::newPairCode();
        $wrong = $code === '111111' ? '222222' : '111111';
        for ($i = 0; $i < 50; $i++) {
            KioskApp::usePairCode($wrong, '198.51.100.'.$i);
        }
        $this->assertFalse(KioskApp::usePairCode($code, '192.168.1.20'));  // many addresses together: the code is cancelled
    }

    public function test_the_tablet_reports_and_runs_the_commands_from_the_panel(): void
    {
        $token = $this->pair()['token'];
        $this->postJson('/tableta/api/stare', ['device' => 'uuid-1'])->assertUnauthorized();
        $this->withToken('wrong-token-wrong-token-wrong-token-123')->postJson('/tableta/api/stare', [])->assertUnauthorized();

        $d = KioskDevice::sole();
        $cmd = KioskCommand::create(['kiosk_device_id' => $d->id, 'type' => 'reload']);
        $res = $this->withToken($token)->postJson('/tableta/api/stare', ['battery' => 87, 'charging' => true, 'state' => 'standby',
            'owner' => true, 'error' => '', 'done' => []])->assertOk()->json();
        $this->assertSame([['id' => $cmd->id, 'type' => 'reload']], $res['commands']);
        $d->refresh();
        $this->assertSame(87, $d->battery);
        $this->assertTrue($d->owner && $d->charging && $d->online());
        $this->assertSame('standby', $d->state);

        // confirmed in the next report: not sent again
        $res = $this->withToken($token)->postJson('/tableta/api/stare', ['done' => [$cmd->id]])->assertOk()->json();
        $this->assertSame([], $res['commands']);
        $this->assertNotNull($cmd->fresh()->done_at);

        // removed from the panel: the tablet is told to pair again
        $d->delete();
        $this->withToken($token)->postJson('/tableta/api/stare', [])->assertUnauthorized();
    }

    public function test_the_pin_and_the_app_version_reach_the_tablet(): void
    {
        $token = $this->pair()['token'];
        KioskApp::setPin('2468');
        $res = $this->withToken($token)->postJson('/tableta/api/stare', [])->assertOk()->json();
        $this->assertSame(hash('sha256', $res['pin_salt'].'2468'), $res['pin_hash']);
        $this->assertStringNotContainsString('2468', json_encode($res));

        $apk = KioskApp::apk();
        $this->assertNotNull($apk, 'the app file ships in resources/tableta');
        $this->assertSame(['version_code' => $apk['version_code'], 'url' => '/tableta/aplicatie.apk', 'sha256' => $apk['sha256']], $res['update']);
        $this->assertSame($apk['sha256'], hash_file('sha256', resource_path(KioskApp::APK)));

        $this->get('/tableta/aplicatie.apk')->assertOk()->assertHeader('Content-Type', 'application/vnd.android.package-archive');
    }

    public function test_the_setup_qr_code_carries_the_app_its_signature_and_the_wifi(): void
    {
        $p = KioskApp::provisioning('123456', 'Showroom', 'parola-wifi');
        $this->assertSame('ro.ferestrepartner.tableta/.KioskAdmin', $p['android.app.extra.PROVISIONING_DEVICE_ADMIN_COMPONENT_NAME']);
        $this->assertStringEndsWith('/tableta/aplicatie.apk', $p['android.app.extra.PROVISIONING_DEVICE_ADMIN_PACKAGE_DOWNLOAD_LOCATION']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $p['android.app.extra.PROVISIONING_DEVICE_ADMIN_SIGNATURE_CHECKSUM']);
        $this->assertSame('WPA', $p['android.app.extra.PROVISIONING_WIFI_SECURITY_TYPE']);
        $this->assertSame(['site' => rtrim(url('/'), '/'), 'pair' => '123456'], $p['android.app.extra.PROVISIONING_ADMIN_EXTRAS_BUNDLE']);
        $this->assertArrayNotHasKey('android.app.extra.PROVISIONING_WIFI_SSID', KioskApp::provisioning('1'));
    }

    public function test_the_panel_prepares_a_tablet_sets_the_pin_and_sends_commands(): void
    {
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole('editor');
        $this->pair();
        $d = KioskDevice::sole();

        $this->actingAs($u)->get(KioskSettings::getUrl(panel: 'admin'))->assertOk()
            ->assertSee('Tabletele din showroom')->assertSee($d->name)->assertSee('HONOR Pad')->assertSee('PIN de administrare');

        $c = Livewire::actingAs($u)->test(KioskSettings::class)
            ->call('makeQr', 'Showroom', 'secret-wifi');
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $c->get('qr'));
        $this->assertMatchesRegularExpression('/^\d{6}$/', $c->get('pairCode'));
        $this->assertNotNull(KioskApp::pairExpires());
        $this->assertStringNotContainsString('secret-wifi', json_encode(Setting::all()->toArray()));   // the Wi-Fi password is not stored

        $c->set('data.pin', '12')->call('save')->assertHasErrors(['data.pin']);
        $c->set('data.pin', '2468')->call('save')->assertHasNoErrors();
        $this->assertTrue(KioskApp::hasPin());
        $salt = Setting::get('kiosk', 'pin_salt');
        $this->assertSame(hash('sha256', $salt.'2468'), Setting::get('kiosk', 'pin_hash'));

        $c->call('command', $d->id, 'format-disk')->assertStatus(404);
        $c = Livewire::actingAs($u)->test(KioskSettings::class)->call('command', $d->id, 'clear');
        $this->assertSame('clear', KioskCommand::sole()->type);
        $this->assertSame($u->id, KioskCommand::sole()->user_id);
    }

    public function test_pdf_documents_and_profiles_reach_the_tablet(): void
    {
        $pdf = Media::create(['disk' => 'media', 'path' => 'tableta/2026/certificat.pdf', 'folder' => 'tableta/2026', 'original_name' => 'certificat.pdf',
            'mime' => 'application/pdf', 'size' => 1000]);
        Setting::put('kiosk', 'slides', [$pdf->id]);
        Kiosk::forget();
        $slides = Kiosk::payload()['slides'];
        $this->assertSame('pdf', $slides[0]['type']);
        $this->assertStringEndsWith('certificat.pdf', $slides[0]['src']);

        $nodes = [
            'c1' => ['title' => 'Tâmplărie din PVC', 'parent' => null],
            'c2' => ['title' => 'Ferestre', 'parent' => 'c1'],
            'c3' => ['title' => 'Salamander bluEvolution 82', 'parent' => 'c2'],
            'c4' => ['title' => 'Culori', 'parent' => 'c2'],
            'c5' => ['title' => 'Tâmplărie aluminiu', 'parent' => null],
            'c6' => ['title' => 'Sistem Reynaers', 'parent' => 'c5'],
            'c7' => ['title' => 'Reynaers CS77', 'parent' => 'c6'],
        ];
        $this->assertSame([['title' => 'Tâmplărie din PVC', 'items' => ['c3', 'c4']], ['title' => 'Tâmplărie aluminiu', 'items' => ['c7']]],
            Kiosk::featuredGroups([], $nodes));
        $this->assertSame([['title' => 'Tâmplărie aluminiu', 'items' => ['c6']]], Kiosk::featuredGroups(['c6', 'missing'], $nodes));
    }

    public function test_the_tablet_page_may_show_the_pdf_pages_it_draws(): void
    {
        $this->get('/tableta/')->assertOk()->assertHeader('Content-Security-Policy');
        $this->assertStringContainsString("img-src 'self' data: blob:", $this->get('/tableta/')->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('blob:', $this->get('/')->headers->get('Content-Security-Policy'));
    }
}
