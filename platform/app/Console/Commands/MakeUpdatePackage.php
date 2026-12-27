<?php

namespace App\Console\Commands;

use App\Support\SiteUpdate;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Builds the update archive installed from Setări › Actualizări: the files changed since a commit (plus the built
 * front-end), each with its SHA-256 in actualizare.json, and the release notes. Run on the development copy, after
 * `npm run build`:  php artisan fp:update-package --from=<commit> --title="..." --notes=CITESTE.txt
 */
class MakeUpdatePackage extends Command
{
    protected $signature = 'fp:update-package {--from= : the commit the site has now} {--title= : one line for the panel}
        {--notes= : text file with the release notes} {--release= : version number (default: today)} {--out= : the .zip to write}
        {--no-vendor : leave out the PHP libraries even when composer.lock changed}';

    protected $description = 'Builds an update archive for Setări › Actualizări';

    public function handle(): int
    {
        if (! $from = $this->option('from')) {
            $this->error('--from=<commit> is required');

            return self::FAILURE;
        }
        $git = function (array $args): array {
            $p = new Process(array_merge(['git'], $args), base_path());
            $p->mustRun();

            return array_values(array_filter(explode("\n", trim($p->getOutput()))));
        };
        $changed = $git(['diff', '--relative', '--name-only', '--diff-filter=ACMR', $from.'..HEAD', '--', '.']);
        $deleted = $git(['diff', '--relative', '--name-only', '--diff-filter=D', $from.'..HEAD', '--', '.']);

        // the built front-end is not in git: always the whole folder (its file names change with every build)
        $built = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(public_path('build'), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $built[] = 'public/build/'.str_replace('\\', '/', substr($f->getPathname(), strlen(public_path('build')) + 1));
        }

        // the PHP libraries: when composer.lock changed, the production libraries (without the development tools) of both
        // versions are installed side by side and only what differs goes into the archive, plus the files to remove
        $vendorFiles = [];
        $vendorRemove = [];
        if (! $this->option('no-vendor') && in_array('composer.lock', $changed, true)) {
            [$vendorFiles, $vendorRemove] = $this->vendorDiff($from);
            $this->info(count($vendorFiles).' library files changed, '.count($vendorRemove).' removed');
        }

        $files = [];
        $skipped = [];
        foreach (array_unique(array_merge($changed, $built)) as $name) {
            if (! SiteUpdate::allowed($name) || ! is_file(base_path($name))) {
                $skipped[] = $name;

                continue;
            }
            $files[$name] = hash_file('sha256', base_path($name));
        }
        foreach ($vendorFiles as $name => $path) {
            $files[$name] = hash_file('sha256', $path);
        }
        ksort($files);
        $release = $this->option('release') ?: now()->format('Y.m.d-Hi');
        $manifest = ['format' => 1, 'version' => $release, 'title' => (string) $this->option('title'), 'created_at' => now()->toIso8601String(),
            'files' => $files, 'remove' => array_values(array_merge(array_filter($deleted, fn ($n) => SiteUpdate::allowed($n) && ! str_starts_with($n, 'public/build/')), $vendorRemove))];

        $out = $this->option('out') ?: storage_path('app/ferestrepartner-actualizare-'.$release.'.zip');
        @unlink($out);
        $zip = new ZipArchive;
        $zip->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $sha) {
            $zip->addFile($vendorFiles[$name] ?? base_path($name), $name);
        }
        $zip->addFromString(SiteUpdate::MANIFEST, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if ($notes = $this->option('notes')) {
            $zip->addFile($notes, SiteUpdate::NOTES);
        }
        $zip->close();
        app('files')->deleteDirectory(storage_path('framework/update-vendor'));   // the two library builds are only needed while zipping

        $this->info(count($files).' files, '.count($manifest['remove']).' to remove → '.$out);
        if ($skipped) {
            $this->line('Not included (outside what an update may write): '.implode(', ', array_slice($skipped, 0, 15)).(count($skipped) > 15 ? ' …' : ''));
        }

        return self::SUCCESS;
    }

    /**
     * @return array{0: array<string, string>, 1: list<string>} vendor files to write (name => file on disk) and to remove
     */
    protected function vendorDiff(string $from): array
    {
        $tmp = storage_path('framework/update-vendor');
        app('files')->deleteDirectory($tmp);
        $build = function (string $dir, string $json, string $lock): array {
            app('files')->ensureDirectoryExists($dir);
            file_put_contents($dir.'/composer.json', $json);
            file_put_contents($dir.'/composer.lock', $lock);
            (new Process(['composer', 'install', '--no-dev', '--prefer-dist', '--no-scripts', '--no-interaction', '--optimize-autoloader', '--no-plugins'], $dir,
                ['COMPOSER_ALLOW_SUPERUSER' => '1'], null, 900))->mustRun();
            $out = [];
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir.'/vendor', \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $rel = 'vendor/'.str_replace('\\', '/', substr($f->getPathname(), strlen($dir.'/vendor') + 1));
                if ($f->isLink() || str_starts_with($rel, 'vendor/bin/') || preg_match('#/\.git/#', $rel)) {
                    continue;
                }
                $out[$rel] = $f->getPathname();
            }

            return $out;
        };
        $show = fn (string $rev, string $file) => (new Process(['git', 'show', $rev.':./'.$file], base_path()))->mustRun()->getOutput();
        $old = $build($tmp.'/old', $show($from, 'composer.json'), $show($from, 'composer.lock'));
        $new = $build($tmp.'/new', (string) file_get_contents(base_path('composer.json')), (string) file_get_contents(base_path('composer.lock')));

        $write = [];
        foreach ($new as $name => $path) {
            if (! isset($old[$name]) || hash_file('sha256', $old[$name]) !== hash_file('sha256', $path)) {
                $write[$name] = $path;
            }
        }

        return [$write, array_values(array_diff(array_keys($old), array_keys($new)))];
    }
}
