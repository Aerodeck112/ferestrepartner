<?php

namespace App\Support;

use Filament\Notifications\Notification;

/**
 * Excel (.xlsx) files are zip archives: without PHP's zip extension the exports fall back to CSV (which Excel opens
 * too) and say so, instead of failing. Some shared hostings ship PHP without it.
 */
final class Xlsx
{
    /** Tests set this to simulate a server without the extension. */
    public static ?bool $available = null;

    public static function available(): bool
    {
        return self::$available ?? extension_loaded('zip');
    }

    public static function fallbackNotice(): void
    {
        Notification::make()->warning()->persistent()
            ->title('Am exportat CSV în loc de Excel')
            ->body('Pe server lipsește extensia PHP „zip”, necesară pentru fișierele .xlsx. Fișierul CSV se deschide tot în Excel. '
                .'Extensia se activează din cPanel → Select PHP Version → Extensions (sau o activează firma de hosting).')
            ->send();
    }

    /** For multi-sheet reports that have no CSV form: say why nothing downloads. Returns true when the export can run. */
    public static function guard(): bool
    {
        if (self::available()) {
            return true;
        }
        Notification::make()->danger()->persistent()
            ->title('Raportul Excel nu se poate genera pe acest server')
            ->body('Lipsește extensia PHP „zip”, necesară pentru fișierele .xlsx. Se activează din cPanel → Select PHP Version → Extensions '
                .'(sau o activează firma de hosting). Exportul cererilor funcționează și acum, în format CSV.')
            ->send();

        return false;
    }
}
