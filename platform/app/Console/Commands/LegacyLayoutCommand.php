<?php

namespace App\Console\Commands;

use App\Models\Media;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Services\MediaService;
use App\Support\LegacyLayout;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * The old site's page layout, faithfully: columns, picture sizes, bold text, buttons (App\Support\LegacyLayout).
 *
 *   php artisan fp:legacy-layout --build   (developer) migration/content/*\/layout.json → database/legacy/layout.json
 *   php artisan fp:legacy-layout           applies database/legacy/layout.json to the pages
 *
 * Applying replaces a page's blocks only while the page still holds the imported content (same words, same pictures):
 * a page edited in Admin › Pagini since the installation is left as it is and listed (--force replaces it too).
 * The blocks it replaces are saved first in storage/app/backups/; --restore=<file> puts them back.
 */
class LegacyLayoutCommand extends Command
{
    protected $signature = 'fp:legacy-layout {--build : build the bundle from the migration archive} {--path= : migration archive (with --build)}
        {--force : also replace pages edited since the installation} {--only= : one page path} {--dry : report only} {--restore= : backup file to put back}
        {--bundle= : another bundle file (tests)}';

    protected $description = 'Bring over the old site\'s page layout (columns, picture sizes, bold text, buttons)';

    public const BUNDLE = 'database/legacy/layout.json';

    public function handle(MediaService $svc): int
    {
        if ($this->option('restore')) {
            return $this->restore((string) $this->option('restore'));
        }

        return $this->option('build') ? $this->build() : $this->apply($svc);
    }

    // ------------------------------------------------------------------ build (developer machine, with the archive)
    protected function build(): int
    {
        $root = rtrim($this->option('path') ?: base_path('../migration'), '/');
        if (! is_file("$root/inventory/content-inventory.csv")) {
            $this->error("Migration archive not found in $root");

            return self::FAILURE;
        }
        $inv = [];
        foreach ($this->csv("$root/inventory/media-inventory.csv") as $r) {
            $inv[str_replace('://www.', '://', $r['url'])] = $r;
        }
        $haveSha = Media::pluck('sha256')->flip();
        $pages = [];
        $media = [];
        $assets = base_path('database/assets/legacy');
        foreach ($this->csv("$root/inventory/content-inventory.csv") as $r) {
            if (! in_array($r['class'], ['real', 'system', 'legal'], true)) {
                continue;
            }
            $f = $root.'/'.dirname(preg_replace('#^migration/#', '', $r['content_file'])).'/layout.json';
            $path = trim($r['ro_path'], '/');
            $tr = PageTranslation::where('locale', $r['lang'])->where('path', $path)->first();
            if (! is_file($f) || ! $tr || ! in_array(Page::find($tr->page_id)?->template, LegacyLayout::TEMPLATES, true)) {
                continue;
            }
            $blocks = LegacyLayout::flatten(json_decode(file_get_contents($f), true)['sections'] ?? []);
            if (! $blocks) {
                continue;
            }
            $walk = function (array $srcs) use (&$media, $inv, $haveSha, $root, $assets) {
                foreach ($srcs as $src) {
                    $row = $inv[str_replace('://www.', '://', $src)] ?? null;
                    if (! $row || isset($media[$src])) {
                        continue;
                    }
                    $entry = ['sha' => $row['sha256'], 'alt' => html_entity_decode($row['alt'] ?? '')];
                    if (! isset($haveSha[$row['sha256']])) { // never imported: ship the file with the update
                        $abs = $root.'/'.preg_replace('#^migration/#', '', $row['local']);
                        if (is_file($abs)) {
                            $rel = preg_replace('#^.*/uploads/#', '', $row['local']);
                            File::ensureDirectoryExists(dirname("$assets/$rel"));
                            copy($abs, "$assets/$rel");
                            $entry['file'] = $rel;
                        }
                    }
                    $media[$src] = $entry;
                }
            };
            $srcs = [];
            foreach ($blocks as $b) {
                if (in_array($b['type'], ['image', 'banner'], true)) {
                    $srcs[] = $b['src'];
                }
                foreach (in_array($b['type'], ['gallery', 'faq'], true) ? $b['items'] : [] as $i) {
                    if (! empty($i['src'])) {
                        $srcs[] = $i['src'];
                    }
                }
            }
            $walk($srcs);
            $pages[] = ['locale' => $r['lang'], 'path' => $path, 'was' => LegacyLayout::fingerprint($tr->blocks ?? [], true), 'blocks' => $blocks];
        }
        File::ensureDirectoryExists(dirname(base_path(self::BUNDLE)));
        file_put_contents(base_path(self::BUNDLE), json_encode(['version' => 1, 'pages' => $pages, 'media' => $media], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->info(count($pages).' pages, '.count($media).' pictures ('.collect($media)->whereNotNull('file')->count().' new files) → '.self::BUNDLE);

        return self::SUCCESS;
    }

    // ------------------------------------------------------------------ apply (any installation)
    protected function apply(MediaService $svc): int
    {
        $file = $this->option('bundle') ?: base_path(self::BUNDLE);
        if (! is_file($file)) {
            $this->error('Missing '.$file);

            return self::FAILURE;
        }
        $bundle = json_decode(file_get_contents($file), true);
        $cache = [];
        $resolve = function (string $src) use ($bundle, $svc, &$cache): ?int {
            if (array_key_exists($src, $cache)) {
                return $cache[$src];
            }
            $e = $bundle['media'][$src] ?? null;
            $id = Media::where('legacy_url', $src)->value('id')
                ?? Media::where('legacy_url', str_replace('://', '://www.', $src))->value('id')
                ?? ($e ? Media::where('sha256', $e['sha'])->value('id') : null);
            if (! $id && $e && ! empty($e['file']) && is_file($abs = base_path('database/assets/legacy/'.$e['file'])) && ! $this->option('dry')) {
                preg_match('#^(\d{4}/\d{2})/#', $e['file'], $m);
                $id = $svc->importLocalFile($abs, 'legacy/'.($m[1] ?? 'misc'), [
                    'legacy_url' => $src, 'alt' => filled($e['alt']) ? ['ro' => $e['alt']] : null, 'rights' => 'own',
                ])->id;
            }

            return $cache[$src] = $id;
        };

        $done = $same = $edited = $missing = 0;
        $skipped = [];
        $backup = [];
        foreach ($bundle['pages'] as $p) {
            if ($this->option('only') && trim((string) $this->option('only'), '/') !== $p['path']) {
                continue;
            }
            $tr = PageTranslation::where('locale', $p['locale'])->where('path', $p['path'])->first();
            if (! $tr) {
                $missing++;

                continue;
            }
            $current = $tr->blocks ?? [];
            if (LegacyLayout::fingerprint($current) === LegacyLayout::fingerprint($p['blocks'])
                && collect($current)->contains(fn ($b) => in_array($b['type'] ?? '', ['row', 'spacer'], true) || isset($b['w']))) {
                $same++; // already applied

                continue;
            }
            if (LegacyLayout::fingerprint($current, true) !== $p['was'] && ! $this->option('force')) {
                $edited++;
                $skipped[] = "{$p['locale']}: /{$p['path']}";

                continue;
            }
            $blocks = LegacyLayout::resolve($p['blocks'], $resolve);
            if ($this->option('dry')) {
                $done++;

                continue;
            }
            $backup[] = ['id' => $tr->id, 'locale' => $tr->locale, 'path' => $tr->path, 'blocks' => $current];
            DB::table('page_translations')->where('id', $tr->id)->update(['blocks' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => now()]);
            $done++;
        }
        if ($backup) {
            $base = 'backups/blocks-before-layout-'.now()->format('Ymd-His');
            $name = "$base.json";
            for ($n = 2; is_file(storage_path("app/$name")); $n++) { // two runs in the same second keep both copies
                $name = "$base-$n.json";
            }
            File::ensureDirectoryExists(storage_path('app/backups'));
            file_put_contents(storage_path('app/'.$name), json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $this->line("Backup: storage/app/$name");
            Cache::forget('fp.kiosk.payload'); // the tablet's catalogue reads the pages
        }
        $this->info(($this->option('dry') ? '[dry] ' : '')."Pages with the old layout: $done; already done: $same; edited since installation (left as they are): $edited".($missing ? "; not found: $missing" : ''));
        foreach ($skipped as $s) {
            $this->line("  - $s");
        }

        return self::SUCCESS;
    }

    /** True when the bundle holds the old layout of the page at this (Romanian) path. */
    public static function hasPage(string $path): bool
    {
        static $paths = null;
        if ($paths === null) {
            $f = base_path(self::BUNDLE);
            $paths = is_file($f) ? array_flip(array_column(json_decode(file_get_contents($f), true)['pages'] ?? [], 'path')) : [];
        }

        return $path !== '' && isset($paths[trim($path, '/')]);
    }

    protected function restore(string $file): int
    {
        $abs = is_file($file) ? $file : storage_path('app/'.ltrim($file, '/'));
        if (! is_file($abs)) {
            $this->error("Backup not found: $file");

            return self::FAILURE;
        }
        $rows = json_decode(file_get_contents($abs), true) ?: [];
        foreach ($rows as $r) {
            DB::table('page_translations')->where('id', $r['id'])->update(['blocks' => json_encode($r['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => now()]);
        }
        Cache::forget('fp.kiosk.payload');
        $this->info(count($rows).' pages restored');

        return self::SUCCESS;
    }

    protected function csv(string $abs): array
    {
        $fh = fopen($abs, 'r');
        $head = fgetcsv($fh, escape: '\\');
        $out = [];
        while (($row = fgetcsv($fh, escape: '\\')) !== false) {
            if (count($row) === count($head)) {
                $out[] = array_combine($head, $row);
            }
        }
        fclose($fh);

        return $out;
    }
}
