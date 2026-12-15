<?php

namespace App\Support;

use App\Models\Setting;

/**
 * SMTP settings saved from the panel (Setări › Cron și e-mail). When a server is saved there it replaces the MAIL_ values
 * of .env; the password is stored encrypted in the database, never in the code. Without it, .env stays in charge.
 */
class MailSettings
{
    public const ENCRYPTIONS = ['ssl' => 'SSL (port 465)', 'tls' => 'STARTTLS (port 587)', 'none' => 'Fără criptare (nerecomandat)'];

    public static function saved(): array
    {
        $g = fn ($k, $d = null) => Setting::get('mail', $k, $d);

        return ['host' => $g('host'), 'port' => $g('port'), 'encryption' => $g('encryption', 'ssl'), 'username' => $g('username'),
            'password' => $g('password'), 'from_address' => $g('from_address'), 'from_name' => $g('from_name')];
    }

    /** Called at boot: the panel's SMTP server, if one was saved, is the one the site uses. */
    public static function apply(): void
    {
        try {
            $s = self::saved();   // read from the settings cache: no query on most requests
        } catch (\Throwable) {
            return;   // no database yet (installation)
        }
        if (blank($s['host'])) {
            return;
        }
        $enc = $s['encryption'] ?: 'ssl';
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.host' => $s['host'],
            'mail.mailers.smtp.port' => (int) ($s['port'] ?: ($enc === 'ssl' ? 465 : 587)),
            'mail.mailers.smtp.scheme' => $enc === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.username' => $s['username'],
            'mail.mailers.smtp.password' => $s['password'],
            'mail.mailers.smtp.timeout' => 20,
        ]);
        if (filled($s['from_address'])) {
            config(['mail.from.address' => $s['from_address'], 'mail.from.name' => $s['from_name'] ?: config('mail.from.name')]);
        }
    }

    /** What the site sends with now, for the panel (no password). */
    public static function current(): array
    {
        $m = config('mail.default');
        $c = config('mail.mailers.'.$m, []);

        return ['mailer' => $m, 'host' => $c['host'] ?? null, 'port' => $c['port'] ?? null, 'username' => $c['username'] ?? null,
            'from' => config('mail.from.address'), 'source' => filled(Setting::get('mail', 'host')) ? 'panou' : '.env'];
    }

    /** The cron line for cPanel, with the PHP of the command line (same logic as the installer). */
    public static function cronCommand(): string
    {
        $php = PHP_BINARY;
        if ($php === '' || preg_match('/(fpm|cgi|httpd|apache|lsphp)/i', basename($php))) {
            $ea = '/usr/local/bin/ea-php'.PHP_MAJOR_VERSION.PHP_MINOR_VERSION;
            $php = @is_executable($ea) ? $ea : 'php';
        }

        return 'cd '.base_path().' && '.$php.' artisan schedule:run >> /dev/null 2>&1';
    }
}
