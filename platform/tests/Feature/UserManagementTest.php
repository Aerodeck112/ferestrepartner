<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private static bool $require2fa = false;

    public function createApplication()
    {
        // the "set up 2FA" route is registered at boot, so the flag must be set before the app starts
        putenv('FP_REQUIRE_2FA='.(self::$require2fa ? 'true' : 'false'));
        $_ENV['FP_REQUIRE_2FA'] = $_SERVER['FP_REQUIRE_2FA'] = self::$require2fa ? 'true' : 'false';

        return parent::createApplication();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        self::$require2fa = false;
        putenv('FP_REQUIRE_2FA=false');
        $_ENV['FP_REQUIRE_2FA'] = $_SERVER['FP_REQUIRE_2FA'] = 'false';
    }

    private function user(string $role, array $attrs = []): User
    {
        $u = User::factory()->create($attrs);
        $u->assignRole($role);

        return $u;
    }

    public function test_two_factor_is_required_when_enabled(): void
    {
        self::$require2fa = true;
        $this->refreshApplication();
        $this->seed(RoleSeeder::class);
        $this->assertTrue(config('fp.require_2fa'));

        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/admin')->assertRedirect('http://localhost/admin/multi-factor-authentication/set-up');
        $this->actingAs($admin)->get('/admin/multi-factor-authentication/set-up')->assertOk();

        $admin->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->assertNotSame('JBSWY3DPEHPK3PXP', \DB::table('users')->where('id', $admin->id)->value('app_authentication_secret')); // encrypted at rest
        $this->actingAs($admin->fresh())->get('/admin')->assertOk();
    }

    public function test_inactive_accounts_cannot_enter_and_last_login_is_recorded(): void
    {
        $this->seed(RoleSeeder::class);
        $off = $this->user('editor', ['is_active' => false]);
        $this->actingAs($off)->get('/admin')->assertForbidden();

        $on = $this->user('editor', ['password' => 'Corect#Parola2026']);
        auth()->logout();
        \Auth::attempt(['email' => $on->email, 'password' => 'Corect#Parola2026']);
        $this->assertNotNull($on->fresh()->last_login_at);
    }

    public function test_role_rules(): void
    {
        $this->seed(RoleSeeder::class);
        $super = $this->user('super-admin');
        $admin = $this->user('admin');
        $editor = $this->user('editor');

        $this->actingAs($editor)->get('/admin/utilizatori')->assertForbidden();
        $this->actingAs($admin)->get('/admin/utilizatori')->assertOk();
        $this->actingAs($admin)->get('/admin/utilizatori/'.$super->id.'/edit')->assertForbidden(); // admins cannot touch a super-admin

        $this->actingAs($admin);
        $this->assertArrayNotHasKey('super-admin', UserResource::assignableRoles());
        Livewire::test(EditUser::class, ['record' => $editor->id])
            ->fillForm(['role' => 'sales', 'is_active' => false])->call('save')->assertHasNoFormErrors();
        $this->assertTrue($editor->fresh()->hasRole('sales'));
        $this->assertFalse($editor->fresh()->is_active);

        // the last super-admin cannot demote themselves
        $this->actingAs($super);
        Livewire::test(EditUser::class, ['record' => $super->id])
            ->fillForm(['role' => 'admin'])->call('save')->assertHasFormErrors(['role']);
        $this->assertTrue($super->fresh()->hasRole('super-admin'));
    }
}
