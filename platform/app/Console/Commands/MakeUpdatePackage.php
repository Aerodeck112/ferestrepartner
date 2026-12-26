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
        {--notes= : text file with the release notes} {--release= : version number (default: today)} {--out= : the .zip to write}';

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

        $files = [];
        $skipped = [];
        foreach (array_unique(array_merge($changed, $built)) as $name) {
            if (! SiteUpdate::allowed($name) || ! is_file(base_path($name))) {
                $skipped[] = $name;

                continue;
            }
            $files[$name] = hash_file('sha256', base_path($name));
        }
        ksort($files);
        $release = $this->option('release') ?: now()->format('Y.m.d-Hi');
        $manifest = ['format' => 1, 'version' => $release, 'title' => (string) $this->option('title'), 'created_at' => now()->toIso8601String(),
            'files' => $files, 'remove' => array_values(array_filter($deleted, fn ($n) => SiteUpdate::allowed($n) && ! str_starts_with($n, 'public/build/')))];

        $out = $this->option('out') ?: storage_path('app/ferestrepartner-actualizare-'.$release.'.zip');
        @unlink($out);
        $zip = new ZipArchive;
        $zip->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $sha) {
            $zip->addFile(base_path($name), $name);
        }
        $zip->addFromString(SiteUpdate::MANIFEST, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if ($notes = $this->option('notes')) {
            $zip->addFile($notes, SiteUpdate::NOTES);
        }
        $zip->close();

        $this->info(count($files).' files, '.count($manifest['remove']).' to remove → '.$out);
        if ($skipped) {
            $this->line('Not included (outside what an update may write): '.implode(', ', array_slice($skipped, 0, 15)).(count($skipped) > 15 ? ' …' : ''));
        }

        return self::SUCCESS;
    }
}
