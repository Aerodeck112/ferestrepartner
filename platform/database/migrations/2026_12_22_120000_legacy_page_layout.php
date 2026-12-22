<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/**
 * The old site's page layout, faithfully (columns, picture sizes, bold text, buttons, background photos):
 * database/legacy/layout.json, applied by fp:legacy-layout. Pages edited in the admin since the installation are left
 * as they are (the command lists them); the blocks it replaces are saved in storage/app/backups/.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests() || ! is_file(base_path('database/legacy/layout.json'))) {
            return;
        }
        Artisan::call('fp:legacy-layout');
        logger()->info('fp:legacy-layout '.trim(Artisan::output()));
    }

    public function down(): void
    {
        // the backup in storage/app/backups/ is put back with: php artisan fp:legacy-layout --restore=<file>
    }
};
