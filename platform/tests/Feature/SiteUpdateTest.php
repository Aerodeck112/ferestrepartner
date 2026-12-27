<?php

namespace Tests\Feature;

use App\Filament\Pages\SiteUpdates;
use App\Models\User;
use App\Support\SiteUpdate;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/** Setări › Actualizări: an update archive checked, installed into a copy of the site, undone. Never on the real files. */
class SiteUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected string $root;

    protected string $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $base = storage_path('framework/testing/upd-'.Str::random(8));
        $this->root = $base.'/site';
        $this->store = $base.'/store';
        File::ensureDirectoryExists($this->root.'/app/Support');
        File::ensureDirectoryExists($this->root.'/config');
        File::ensureDirectoryExists($this->root.'/public/media');
        file_put_contents($this->root.'/app/Support/Old.php', "<?php // version 1\n");
        file_put_contents($this->root.'/app/Support/Same.php', "<?php // same\n");
        file_put_contents($this->root.'/app/Support/Gone.php', "<?php // removed in version 2\n");
        file_put_contents($this->root.'/.env', "APP_KEY=secret\n");
        file_put_contents($this->root.'/public/media/photo.jpg', 'photo');
        $this->app->instance(SiteUpdate::class, new SiteUpdate($this->root, $this->store));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->root));
        parent::tearDown();
    }

    /** @param array<string, string> $files */
    protected function zip(array $files, ?array $manifest = null, array $extra = []): string
    {
        $path = dirname($this->root).'/'.Str::random(6).'.zip';
        $z = new ZipArchive;
        $z->open($path, ZipArchive::CREATE);
        foreach ($files + $extra as $name => $data) {
            $z->addFromString($name, $data);
        }
        $manifest ??= ['format' => 1, 'version' => '2026.12.27-1000', 'title' => 'Test', 'created_at' => now()->toIso8601String(),
            'files' => array_map(fn ($d) => hash('sha256', $d), $files), 'remove' => ['app/Support/Gone.php']];
        $z->addFromString('actualizare.json', json_encode($manifest));
        $z->addFromString('CITESTE-ACTUALIZARE.txt', 'Ce aduce actualizarea.');
        $z->close();

        return $path;
    }

    protected function good(): string
    {
        return $this->zip([
            'app/Support/Old.php' => "<?php // version 2\n",
            'app/Support/Same.php' => "<?php // same\n",
            'app/Support/New.php' => "<?php // new in version 2\n",
            'database/migrations/2099_01_01_000000_future.php' => "<?php return new class extends Illuminate\\Database\\Migrations\\Migration {};\n",
        ]);
    }

    public function test_the_archive_is_checked_before_anything_is_written(): void
    {
        $u = app(SiteUpdate::class);
        $r = $u->inspect($this->good());
        $this->assertTrue($r['ok'], implode(' ', $r['errors']));
        $this->assertSame(['app/Support/Old.php'], $r['changed']);
        $this->assertSame(['app/Support/New.php', 'database/migrations/2099_01_01_000000_future.php'], $r['new']);
        $this->assertSame(1, $r['same']);
        $this->assertSame(['app/Support/Gone.php'], $r['remove']);
        $this->assertSame(['2099_01_01_000000_future'], $r['migrations']);
        $this->assertSame('Ce aduce actualizarea.', $r['notes']);
        $this->assertStringContainsString('version 1', file_get_contents($this->root.'/app/Support/Old.php'));   // nothing written yet

        foreach (['.env' => 'APP_KEY=stolen', '../outside.php' => 'x', 'storage/app/x' => 'x', 'public/media/photo.jpg' => 'x',
            'public/install.php' => 'x', '.env.production' => 'x', 'bootstrap/cache/config.php' => 'x', 'public/storage/x' => 'x', 'notes.txt' => 'x'] as $name => $data) {
            $r = $u->inspect($this->zip([$name => $data]));
            $this->assertFalse($r['ok'], $name);
            $this->assertStringContainsString('nepermis', implode(' ', $r['errors']), $name);
        }

        // damaged, incomplete, unlisted, no list at all
        $files = ['app/Support/Old.php' => 'v2'];
        $bad = ['format' => 1, 'version' => 'x', 'files' => ['app/Support/Old.php' => hash('sha256', 'other')]];
        $this->assertStringContainsString('deteriorat', implode(' ', $u->inspect($this->zip($files, $bad))['errors']));
        $missing = ['format' => 1, 'version' => 'x', 'files' => ['app/Support/Old.php' => hash('sha256', 'v2'), 'app/Support/Lost.php' => hash('sha256', 'y')]];
        $this->assertStringContainsString('Lipsește din arhivă', implode(' ', $u->inspect($this->zip($files, $missing))['errors']));
        $this->assertStringContainsString('nu e în lista', implode(' ', $u->inspect($this->zip($files, null, ['app/Extra.php' => 'x']))['errors']));
        $z = new ZipArchive;
        $plain = dirname($this->root).'/plain.zip';
        $z->open($plain, ZipArchive::CREATE);
        $z->addFromString('app/Support/Old.php', 'v2');
        $z->close();
        $this->assertStringContainsString('actualizare.json', implode(' ', $u->inspect($plain)['errors']));
        file_put_contents($this->root.'/../half.zip', 'PK not really');
        $this->assertFalse($u->inspect($this->root.'/../half.zip')['ok']);
    }

    public function test_install_copies_the_old_files_aside_and_undo_puts_them_back(): void
    {
        $u = app(SiteUpdate::class);
        $r = $u->install($this->good(), 'admin@test');
        $this->assertTrue($r['ok'], $r['message']);
        $this->assertSame(3, $r['written']);
        $this->assertStringContainsString('version 2', file_get_contents($this->root.'/app/Support/Old.php'));
        $this->assertFileExists($this->root.'/app/Support/New.php');
        $this->assertFileDoesNotExist($this->root.'/app/Support/Gone.php');
        $this->assertSame('2026.12.27-1000', $u->version());
        $this->assertSame("APP_KEY=secret\n", file_get_contents($this->root.'/.env'));
        $this->assertSame('photo', file_get_contents($this->root.'/public/media/photo.jpg'));
        $this->assertSame([], glob($this->root.'/app/Support/*.fp-new'));
        $last = $u->history()[0];
        $this->assertSame(['2026.12.27-1000', 'admin@test', 'installed'], [$last['version'], $last['by'], $last['state']]);
        $this->assertNotNull($u->undoable());

        $this->assertTrue($u->restore($last['backup'])['ok']);
        $this->assertStringContainsString('version 1', file_get_contents($this->root.'/app/Support/Old.php'));
        $this->assertFileDoesNotExist($this->root.'/app/Support/New.php');
        $this->assertFileExists($this->root.'/app/Support/Gone.php');
        $this->assertNull($u->version());
        $this->assertSame('undone', $u->history()[0]['state']);
        $this->assertNull($u->undoable());
    }

    public function test_the_archive_arrives_in_pieces_and_only_the_super_admin_installs(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole('admin');
        $this->actingAs($admin)->get(SiteUpdates::getUrl(panel: 'admin'))->assertForbidden();
        $this->actingAs($admin)->post('/admin-files/actualizare', ['id' => str_repeat('a', 24), 'index' => 0, 'total' => 1,
            'chunk' => UploadedFile::fake()->createWithContent('b', 'x')])->assertForbidden();

        $super = User::factory()->create(['is_active' => true]);
        $super->assignRole('super-admin');
        $this->actingAs($super)->get(SiteUpdates::getUrl(panel: 'admin'))->assertOk()->assertSee('Versiunea instalată')->assertSee('Încarcă și verifică');

        $data = file_get_contents($this->good());
        $size = 1024 * 1024;
        $id = Str::lower(Str::random(24));
        $pieces = str_split($data, $size);   // a small archive: one piece; two pieces are tried below
        foreach ($pieces as $i => $p) {
            $this->actingAs($super)->post('/admin-files/actualizare', ['id' => $id, 'index' => (string) $i, 'total' => (string) count($pieces),
                'chunk' => UploadedFile::fake()->createWithContent('b', $p)])->assertOk();
        }
        $this->assertFileExists($this->store.'/incarcate/'.$id.'.zip');

        // two pieces in the wrong order are refused
        $id2 = Str::lower(Str::random(24));
        $this->actingAs($super)->post('/admin-files/actualizare', ['id' => $id2, 'index' => 1, 'total' => 2,
            'chunk' => UploadedFile::fake()->createWithContent('b', 'x')])->assertStatus(409);
        $this->actingAs($super)->post('/admin-files/actualizare', ['id' => $id2, 'index' => '0', 'total' => '2',
            'chunk' => UploadedFile::fake()->createWithContent('b', str_repeat('x', $size))])->assertOk();
        $this->actingAs($super)->post('/admin-files/actualizare', ['id' => $id2, 'index' => 1, 'total' => 2,
            'chunk' => UploadedFile::fake()->createWithContent('b', 'tail')])->assertOk()->assertJson(['done' => true]);
        $this->assertSame($size + 4, filesize($this->store.'/incarcate/'.$id2.'.zip'));

        // check → install → database step → undo, through the page
        $c = Livewire::actingAs($super)->test(SiteUpdates::class)
            ->call('inspect', 'u:'.$id)->assertSet('step', 'checked')->assertSeeHtml('<strong>1</strong> fișiere se înlocuiesc')
            ->call('install')->assertSet('step', 'installed');
        $this->assertStringContainsString('version 2', file_get_contents($this->root.'/app/Support/Old.php'));
        $this->assertFileDoesNotExist($this->store.'/incarcate/'.$id.'.zip');
        $stamp = app(SiteUpdate::class)->history()[0]['backup'];
        $c->call('undo', $stamp);
        $this->assertStringContainsString('version 1', file_get_contents($this->root.'/app/Support/Old.php'));

        // an archive put on the server by hand, and a path that tries to leave the folder
        copy($this->good(), $this->store.'/manual.zip');
        Livewire::actingAs($super)->test(SiteUpdates::class)->assertSee('manual.zip')->call('inspect', 'm:manual.zip')->assertSet('step', 'checked');
        Livewire::actingAs($super)->test(SiteUpdates::class)->call('inspect', 'm:../../.env')->assertSet('step', null);
    }

    public function test_the_package_command_lists_every_file_with_its_fingerprint(): void
    {
        $out = dirname($this->root).'/pkg.zip';
        $head = trim((string) shell_exec('git -C '.escapeshellarg(base_path()).' rev-parse HEAD~1'));
        $this->artisan('fp:update-package', ['--from' => $head, '--title' => 'Test', '--out' => $out, '--no-vendor' => true])->assertSuccessful();
        $z = new ZipArchive;
        $z->open($out);
        $m = json_decode($z->getFromName('actualizare.json'), true);
        $z->close();
        $this->assertSame(1, $m['format']);
        $this->assertTrue(SiteUpdate::allowed('.env.example'));
        $this->assertFalse(SiteUpdate::allowed('public/media/.htaccess'));   // its rules are repeated in public/.htaccess
        $this->assertFalse(SiteUpdate::allowed('public/media/poza.jpg'));
        $this->assertFalse(SiteUpdate::allowed('public/media/pagini/.htaccess'));
        $this->assertArrayHasKey('public/build/manifest.json', $m['files']);
        $this->assertEmpty(array_filter(array_keys($m['files']), fn ($n) => str_starts_with($n, 'tests/') || $n === '.env'));
        $r = (new SiteUpdate(base_path(), dirname($this->root).'/s2'))->inspect($out);
        $this->assertTrue($r['ok'], implode(' ', $r['errors']));
        $this->assertSame([], $r['changed']);   // built from these very files
    }
}
