<?php

namespace Tests\Feature;

use App\Filament\Pages\ServerSettings;
use App\Models\Setting;
use App\Models\User;
use App\Support\MailSettings;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class ServerSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(): User
    {
        $this->seed(RoleSeeder::class);
        $u = User::factory()->create(['is_active' => true]);
        $u->assignRole('admin');

        return $u;
    }

    public function test_the_cron_tab_shows_the_command_and_whether_it_runs(): void
    {
        Cache::flush();
        $u = $this->admin();
        $this->actingAs($u)->get(ServerSettings::getUrl(panel: 'admin'))->assertOk()
            ->assertSee('artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1', false)->assertSee(base_path())->assertSee('Nu a rulat încă');

        Cache::forever('fp.scheduler.heartbeat', now()->toIso8601String());
        $this->actingAs($u)->get(ServerSettings::getUrl(panel: 'admin'))->assertSee('Funcționează');

        $editor = User::factory()->create(['is_active' => true]);
        $editor->assignRole('editor');
        $this->actingAs($editor)->get(ServerSettings::getUrl(panel: 'admin'))->assertForbidden();
    }

    public function test_smtp_saved_in_the_panel_is_used_and_the_password_is_encrypted(): void
    {
        $u = $this->admin();
        Mail::fake();
        Livewire::actingAs($u)->test(ServerSettings::class)
            ->set('data.host', 'mail.ferestrepartner.ro')->set('data.encryption', 'ssl')->set('data.port', '465')
            ->set('data.username', 'office@ferestrepartner.ro')->set('data.password', 'secret-pass-123')
            ->set('data.from_address', 'office@ferestrepartner.ro')->set('data.from_name', 'Ferestre Partner')
            ->call('save')->assertHasNoErrors();

        $raw = DB::table('settings')->where('group', 'mail')->where('key', 'password')->value('value');
        $this->assertStringNotContainsString('secret-pass-123', (string) $raw);
        $this->assertSame('secret-pass-123', Setting::get('mail', 'password'));

        config(['mail.default' => 'log']);
        MailSettings::apply();
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('mail.ferestrepartner.ro', config('mail.mailers.smtp.host'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame(465, config('mail.mailers.smtp.port'));
        $this->assertSame('office@ferestrepartner.ro', config('mail.from.address'));

        // saving again with an empty password keeps the saved one
        Livewire::actingAs($u)->test(ServerSettings::class)->set('data.port', '587')->set('data.encryption', 'tls')->call('save');
        $this->assertSame('secret-pass-123', Setting::get('mail', 'password'));
        MailSettings::apply();
        $this->assertSame('smtp', config('mail.mailers.smtp.scheme'));
    }
}
