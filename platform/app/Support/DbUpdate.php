<?php

namespace App\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * Database changes that came with an update and are not applied yet. On shared hosting there is no terminal, so the
 * panel shows a banner and the administrator applies them with one button (php artisan migrate --force).
 */
class DbUpdate
{
    /** @return array<int, string> names of the migrations not yet run */
    public static function pending(): array
    {
        return Cache::remember('fp.db.pending', 300, function () {
            try {
                $migrator = app('migrator');
                if (! $migrator->repositoryExists()) {
                    return [];
                }
                $files = array_keys($migrator->getMigrationFiles([database_path('migrations')]));

                return array_values(array_diff($files, $migrator->getRepository()->getRan()));
            } catch (\Throwable) {
                return [];
            }
        });
    }

    /** @return array{ok: bool, output: string} */
    public static function run(): array
    {
        @set_time_limit(300);          // a migration can prepare images (several sizes per photo)
        @ignore_user_abort(true);      // finish even if the browser tab is closed
        try {
            $code = Artisan::call('migrate', ['--force' => true]);
            $out = Artisan::output();
            Cache::forget('fp.db.pending');
            Artisan::call('optimize:clear');

            return ['ok' => $code === 0, 'output' => trim($out)];
        } catch (\Throwable $e) {
            report($e);
            Cache::forget('fp.db.pending');

            return ['ok' => false, 'output' => $e->getMessage()];
        }
    }
}
