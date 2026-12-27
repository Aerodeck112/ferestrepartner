<?php

namespace App\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Updates installed from the panel (Setări › Actualizări): the administrator uploads the update archive, the site checks
 * it, shows what changes, copies aside every file it replaces, writes the new files and then applies the database
 * changes. The last update can be undone from the same page.
 *
 * An archive is accepted only with its list of files (actualizare.json, made by `php artisan fp:update-package`), and
 * every file must match its SHA-256 in that list: a damaged or incomplete upload is refused before anything is written.
 * Only the application's own folders are written; never .env, storage/, public/media/ or the installer.
 */
class SiteUpdate
{
    public const MANIFEST = 'actualizare.json';

    public const NOTES = 'CITESTE-ACTUALIZARE.txt';

    /** Folders an update may write (everything else is refused). */
    public const DIRS = ['app/', 'bootstrap/', 'config/', 'database/', 'lang/', 'public/', 'resources/', 'routes/', 'vendor/'];

    /** Files at the top an update may write. */
    public const ROOT_FILES = ['artisan', 'composer.json', 'composer.lock', 'package.json', 'package-lock.json', '.env.example', '.htaccess'];

    /** Never written, whatever the archive says: settings and passwords, uploaded files, caches, the installer. */
    public const NEVER = ['.env', 'storage/', 'public/media/', 'public/storage', 'public/storage/', 'bootstrap/cache/', 'public/install.php', 'install/', '.git/'];

    public const MAX_FILES = 20000;

    public const MAX_BYTES = 600 * 1024 * 1024;

    /** How many earlier versions are kept for undo. */
    public const KEEP = 3;

    public function __construct(protected ?string $root = null, protected ?string $store = null)
    {
        $this->root = rtrim($root ?? base_path(), '/');
        $this->store = rtrim($store ?? storage_path('app/actualizari'), '/');
    }

    public function store(string $sub = ''): string
    {
        $dir = $this->store.($sub !== '' ? '/'.$sub : '');
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /** The version written by the last update installed from the panel (null for a site installed before this page). */
    public function version(): ?string
    {
        $f = $this->root.'/VERSION';

        return is_file($f) ? (trim((string) file_get_contents($f)) ?: null) : null;
    }

    /** Whether a path inside the archive may be written on the site. */
    public static function allowed(string $path): bool
    {
        if ($path === '' || str_contains($path, '\\') || str_contains($path, "\0") || str_starts_with($path, '/') || str_contains($path, ':')
            || preg_match('#(^|/)\.\.?(/|$)#', $path) === 1 || str_contains($path, '//')) {
            return false;
        }
        if ($path === 'public/media/.htaccess') {
            return true;   // the web server's rules for the media folder ship with the code; the pictures themselves never do
        }
        foreach (self::NEVER as $n) {
            if ($path === rtrim($n, '/') || (str_ends_with($n, '/') && str_starts_with($path, $n))) {
                return false;
            }
        }
        if (str_starts_with($path, '.env') && $path !== '.env.example') {
            return false;
        }

        return in_array($path, self::ROOT_FILES, true) || Str::startsWith($path, self::DIRS);
    }

    /** The server can install updates: the zip extension is there and the application folders can be written. */
    public function problems(): array
    {
        $out = [];
        if (! class_exists(ZipArchive::class)) {
            $out[] = 'Lipsește extensia PHP „zip”: cPanel → Select PHP Version → Extensions → bifați zip.';
        }
        foreach (['app', 'config', 'resources', 'routes', 'public', 'database'] as $d) {
            if (is_dir($this->root.'/'.$d) && ! is_writable($this->root.'/'.$d)) {
                $out[] = 'Serverul nu poate scrie în folderul „'.$d.'”. Actualizarea se face atunci prin File Manager, ca până acum.';
                break;
            }
        }
        if (! is_writable($this->store())) {
            $out[] = 'Serverul nu poate scrie în storage/app/actualizari.';
        }

        return $out;
    }

    /**
     * Reads and checks an archive without writing anything.
     *
     * @return array{ok: bool, errors: list<string>, version: ?string, title: ?string, notes: ?string, created_at: ?string,
     *               files: array<string, string>, remove: list<string>, new: list<string>, changed: list<string>, same: int, migrations: list<string>, bytes: int}
     */
    public function inspect(string $zipPath): array
    {
        $r = ['ok' => false, 'errors' => [], 'version' => null, 'title' => null, 'notes' => null, 'created_at' => null,
            'files' => [], 'remove' => [], 'new' => [], 'changed' => [], 'same' => 0, 'migrations' => [], 'bytes' => 0];
        if (! class_exists(ZipArchive::class)) {
            $r['errors'][] = 'Lipsește extensia PHP „zip” pe server.';

            return $r;
        }
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            $r['errors'][] = 'Fișierul nu este o arhivă zip validă (sau încărcarea nu s-a terminat).';

            return $r;
        }
        try {
            $raw = $zip->getFromName(self::MANIFEST);
            $m = is_string($raw) ? json_decode($raw, true) : null;
            if (! is_array($m) || ($m['format'] ?? null) !== 1 || ! is_array($m['files'] ?? null) || empty($m['version'])) {
                $r['errors'][] = 'Arhiva nu are lista de fișiere a actualizării (actualizare.json). Se instalează doar arhivele de actualizare '
                    .'pregătite pentru acest panou; una mai veche se urcă prin File Manager, ca până acum.';

                return $r;
            }
            $r['version'] = Str::limit((string) $m['version'], 40, '');
            $r['title'] = Str::limit(strip_tags((string) ($m['title'] ?? '')), 200, '') ?: null;
            $r['created_at'] = is_string($m['created_at'] ?? null) ? $m['created_at'] : null;
            $notes = $zip->getFromName(self::NOTES);
            $r['notes'] = is_string($notes) ? Str::limit($notes, 20000) : null;

            if ($zip->numFiles > self::MAX_FILES) {
                $r['errors'][] = 'Arhiva are prea multe fișiere.';

                return $r;
            }
            $inZip = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $st = $zip->statIndex($i);
                $name = (string) $st['name'];
                if (str_ends_with($name, '/')) {
                    continue;   // folder entry
                }
                $zip->getExternalAttributesIndex($i, $os, $attr);
                if ($os === ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) {
                    $r['errors'][] = 'Arhiva conține o legătură simbolică ('.$name.'): refuzată.';

                    continue;
                }
                $r['bytes'] += (int) $st['size'];
                if (in_array($name, [self::MANIFEST, self::NOTES], true)) {
                    continue;
                }
                $inZip[$name] = $i;
                if (! self::allowed($name)) {
                    $r['errors'][] = 'Arhiva vrea să scrie un fișier nepermis: '.$name;
                } elseif (! isset($m['files'][$name])) {
                    $r['errors'][] = 'Fișier care nu e în lista actualizării: '.$name;
                }
            }
            if ($r['bytes'] > self::MAX_BYTES) {
                $r['errors'][] = 'Arhiva despachetată ar avea peste '.(self::MAX_BYTES >> 20).' MB.';
            }
            foreach ($m['files'] as $name => $sha) {
                $name = (string) $name;
                if (! isset($inZip[$name])) {
                    $r['errors'][] = 'Lipsește din arhivă: '.$name.' (încărcare incompletă?)';

                    continue;
                }
                if (! is_string($sha) || preg_match('/^[a-f0-9]{64}$/', $sha) !== 1) {
                    $r['errors'][] = 'Amprentă greșită în listă pentru '.$name;

                    continue;
                }
                if (count($r['errors']) > 20) {
                    break;
                }
                $data = $zip->getFromIndex($inZip[$name]);
                if (! is_string($data) || ! hash_equals($sha, hash('sha256', $data))) {
                    $r['errors'][] = 'Fișier deteriorat: '.$name;

                    continue;
                }
                $r['files'][$name] = $sha;
                $target = $this->root.'/'.$name;
                if (! is_file($target)) {
                    $r['new'][] = $name;
                } elseif (hash_file('sha256', $target) !== $sha) {
                    $r['changed'][] = $name;
                } else {
                    $r['same']++;
                }
                if (str_starts_with($name, 'database/migrations/') && str_ends_with($name, '.php')) {
                    $migration = basename($name, '.php');
                    if (! in_array($migration, $this->ranMigrations(), true)) {
                        $r['migrations'][] = $migration;
                    }
                }
            }
            foreach ((array) ($m['remove'] ?? []) as $name) {
                if (is_string($name) && self::allowed($name) && ! isset($m['files'][$name]) && is_file($this->root.'/'.$name)) {
                    $r['remove'][] = $name;
                }
            }
            $r['errors'] = array_values(array_unique(array_slice($r['errors'], 0, 25)));
            $r['ok'] = $r['errors'] === [];

            return $r;
        } finally {
            $zip->close();
        }
    }

    /**
     * Writes the files of a checked archive. Every file it replaces or removes is copied aside first, so the update can
     * be undone. The database changes are applied afterwards, in a new request (finish()), with the new code loaded.
     *
     * @return array{ok: bool, message: string, written: int, backup: ?string}
     */
    public function install(string $zipPath, ?string $by = null): array
    {
        $lock = Cache::lock('fp.site-update', 600);
        if (! $lock->get()) {
            return ['ok' => false, 'message' => 'O altă actualizare rulează chiar acum.', 'written' => 0, 'backup' => null];
        }
        @set_time_limit(600);
        @ignore_user_abort(true);
        $down = false;
        try {
            $check = $this->inspect($zipPath);
            if (! $check['ok']) {
                return ['ok' => false, 'message' => implode(' ', array_slice($check['errors'], 0, 3)), 'written' => 0, 'backup' => null];
            }
            $write = array_merge($check['new'], $check['changed']);
            foreach (array_merge($write, $check['remove']) as $name) {
                if (! $this->writable($this->root.'/'.$name)) {
                    return ['ok' => false, 'message' => 'Serverul nu poate scrie '.$name.'. Nu s-a schimbat nimic.', 'written' => 0, 'backup' => null];
                }
            }

            // the copy aside, kept until KEEP newer updates
            $stamp = now()->format('Ymd-His').'-'.Str::lower(Str::random(4));
            $backup = $this->store('inapoi/'.$stamp);
            foreach (array_merge($check['changed'], $check['remove']) as $name) {
                $dest = $backup.'/files/'.$name;
                @mkdir(dirname($dest), 0755, true);
                if (! @copy($this->root.'/'.$name, $dest)) {
                    throw new RuntimeException('Nu am putut copia deoparte '.$name.'. Nu s-a schimbat nimic.');
                }
            }
            file_put_contents($backup.'/restore.json', json_encode([
                'version_before' => $this->version(), 'version' => $check['version'], 'title' => $check['title'],
                'replaced' => array_values(array_merge($check['changed'], $check['remove'])), 'added' => $check['new'],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            // the public site waits ("back in a minute") while the files are written; the panel stays reachable, so a
            // site left down by a crash in the middle is brought back from Setări › Actualizări
            $this->maintenance(true);
            $down = true;
            $zip = new ZipArchive;
            $zip->open($zipPath, ZipArchive::RDONLY);
            $written = 0;
            try {
                foreach ($write as $name) {
                    $data = $zip->getFromName($name);
                    if (! is_string($data) || ! hash_equals($check['files'][$name], hash('sha256', $data))) {
                        throw new RuntimeException('Fișier deteriorat la despachetare: '.$name);
                    }
                    $this->put($this->root.'/'.$name, $data);
                    $written++;
                }
            } finally {
                $zip->close();
            }
            foreach ($check['remove'] as $name) {
                @unlink($this->root.'/'.$name);
            }
            file_put_contents($this->root.'/VERSION', $check['version']."\n");
            $this->forgetCompiled();

            $this->log(['version' => $check['version'], 'title' => $check['title'], 'by' => $by, 'at' => now()->toIso8601String(),
                'written' => $written, 'removed' => count($check['remove']), 'backup' => $stamp, 'state' => 'installed']);
            $this->prune();

            return ['ok' => true, 'message' => $written.' fișiere scrise.', 'written' => $written, 'backup' => $stamp];
        } catch (\Throwable $e) {
            report($e);
            // put back what was written, from the copy aside
            if (isset($backup) && ($written ?? 0) > 0) {
                $this->restore(basename($backup));
            }

            return ['ok' => false, 'message' => 'Actualizarea s-a oprit: '.Str::limit($e->getMessage(), 300).(isset($written) && $written > 0 ? ' Fișierele de dinainte au fost puse la loc.' : ''),
                'written' => 0, 'backup' => null];
        } finally {
            if ($down) {
                $this->maintenance(false);
            }
            $lock->release();
        }
    }

    /** Second step, in a new request: the database changes of the update, then the caches. */
    public function finish(): array
    {
        $r = DbUpdate::run();
        $this->amendLast(['state' => $r['ok'] ? 'done' : 'db_failed', 'db' => Str::limit($r['output'], 1000)]);

        return $r;
    }

    /** Puts back the files of the version before an update (the database changes stay: new tables do not hurt the old code). */
    public function restore(string $stamp): array
    {
        $dir = $this->store.'/inapoi/'.basename($stamp);
        $info = is_file($dir.'/restore.json') ? json_decode((string) file_get_contents($dir.'/restore.json'), true) : null;
        if (! is_array($info)) {
            return ['ok' => false, 'message' => 'Copia versiunii anterioare nu mai există.'];
        }
        foreach ((array) $info['replaced'] as $name) {
            if (self::allowed($name) && is_file($dir.'/files/'.$name)) {
                $this->put($this->root.'/'.$name, (string) file_get_contents($dir.'/files/'.$name));
            }
        }
        foreach ((array) $info['added'] as $name) {
            if (self::allowed($name)) {
                @unlink($this->root.'/'.$name);
            }
        }
        if ($info['version_before']) {
            file_put_contents($this->root.'/VERSION', $info['version_before']."\n");
        } else {
            @unlink($this->root.'/VERSION');
        }
        $this->forgetCompiled();
        $this->amendWhere($stamp, ['state' => 'undone', 'undone_at' => now()->toIso8601String()]);

        return ['ok' => true, 'message' => 'Fișierele versiunii '.($info['version_before'] ?: 'anterioare').' au fost puse la loc.'];
    }

    /** @return list<array<string, mixed>> newest first */
    public function history(): array
    {
        $f = $this->store.'/istoric.json';
        $all = is_file($f) ? json_decode((string) file_get_contents($f), true) : [];

        return is_array($all) ? array_reverse($all) : [];
    }

    /** The update that can still be undone: the newest one installed, with its copy aside. */
    public function undoable(): ?array
    {
        $last = $this->history()[0] ?? null;

        return $last && $last['state'] !== 'undone' && is_file($this->store.'/inapoi/'.$last['backup'].'/restore.json') ? $last : null;
    }

    // ---------------------------------------------------------------------------------------------------------------

    protected function put(string $target, string $data): void
    {
        if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0755, true)) {
            throw new RuntimeException('Nu am putut crea folderul '.dirname($target));
        }
        $tmp = $target.'.fp-new';
        if (@file_put_contents($tmp, $data) !== strlen($data) || ! @rename($tmp, $target)) {
            @unlink($tmp);
            throw new RuntimeException('Nu am putut scrie '.$target);
        }
        if (function_exists('opcache_invalidate') && str_ends_with($target, '.php')) {
            @opcache_invalidate($target, true);
        }
    }

    protected function writable(string $target): bool
    {
        if (is_file($target)) {
            return is_writable($target) && is_writable(dirname($target));
        }
        $dir = dirname($target);
        while (! is_dir($dir) && $dir !== $this->root && $dir !== '/') {
            $dir = dirname($dir);
        }

        return is_writable($dir);
    }

    protected function ranMigrations(): array
    {
        static $ran = null;
        if ($ran === null) {
            try {
                $repo = app('migrator')->getRepository();
                $ran = $repo->repositoryExists() ? $repo->getRan() : [];
            } catch (\Throwable) {
                $ran = [];
            }
        }

        return $ran;
    }

    /** Public site on hold while files are written (only on the real site, not on a copy in the tests). */
    public function maintenance(bool $on): void
    {
        if ($this->root !== base_path()) {
            return;
        }
        try {
            Artisan::call($on ? 'down' : 'up', $on ? ['--retry' => 30, '--refresh' => 30] : []);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Cached config, routes and views of the old version are dropped; PHP's code cache is emptied. */
    protected function forgetCompiled(): void
    {
        // packages.php and services.php are rebuilt from vendor/composer/installed.json when missing (new libraries)
        foreach (glob($this->root.'/bootstrap/cache/{config,routes-v7,events,packages,services}.php', GLOB_BRACE) ?: [] as $f) {
            @unlink($f);
        }
        if ($this->root === base_path()) {
            try {
                Artisan::call('view:clear');
            } catch (\Throwable) {
            }
            Cache::forget('fp.db.pending');
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    protected function log(array $entry): void
    {
        $f = $this->store().'/istoric.json';
        $all = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
        $all[] = $entry;
        file_put_contents($f, json_encode(array_slice($all, -50), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    protected function amendLast(array $changes): void
    {
        $last = $this->history()[0] ?? null;
        if ($last) {
            $this->amendWhere($last['backup'], $changes);
        }
    }

    protected function amendWhere(string $stamp, array $changes): void
    {
        $f = $this->store.'/istoric.json';
        $all = is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
        foreach ($all as $i => $e) {
            if (($e['backup'] ?? null) === basename($stamp)) {
                $all[$i] = array_merge($e, $changes);
            }
        }
        file_put_contents($f, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /** Keeps the copies aside of the last KEEP updates and drops uploaded archives older than a week. */
    protected function prune(): void
    {
        $dirs = glob($this->store.'/inapoi/*', GLOB_ONLYDIR) ?: [];
        sort($dirs);
        foreach (array_slice($dirs, 0, max(0, count($dirs) - self::KEEP)) as $d) {
            app('files')->deleteDirectory($d);
        }
        foreach (glob($this->store.'/incarcate/*') ?: [] as $f) {
            if (filemtime($f) < time() - 7 * 86400) {
                @unlink($f);
            }
        }
    }
}
