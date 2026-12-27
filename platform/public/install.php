<?php

/*
 * FERESTRE PARTNER 2.0: installer, run once from the browser (https://domeniu/install.php).
 *
 * It checks the server, writes .env (with a fresh APP_KEY), imports database/install/ferestrepartner.sql.gz into an
 * empty database, creates the first super-admin, links storage, builds the AI index and the caches, can send a test
 * e-mail, then locks itself (storage/app/installed.lock) and tries to delete this file.
 *
 * It refuses to run once .env or the lock exists, so it can never overwrite an installed site. To keep a stranger from
 * installing first and pointing the site at a database they control, only a database on this server (localhost) is
 * accepted. Nothing secret is stored here: passwords go only into .env, on the server.
 */

declare(strict_types=1);
use App\Models\Setting;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Mail;

const FP_MIN_PHP = '8.2.0';
const FP_EXTENSIONS = ['ctype', 'curl', 'dom', 'fileinfo', 'filter', 'gd', 'iconv', 'intl', 'json', 'mbstring', 'openssl',
    'pdo_mysql', 'session', 'tokenizer', 'xml', 'xmlreader'];

/** Quote a value for .env so phpdotenv reads it back exactly (single quotes are literal; no ${} expansion). */
function fp_env_value(string $v): string
{
    if ($v === '') {
        return '';
    }
    if (preg_match('/^[A-Za-z0-9_.:\/@+-]+$/', $v)) {
        return $v;
    }
    if (! str_contains($v, "'")) {
        return "'".$v."'";
    }
    if (! str_contains($v, '$')) {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $v).'"';
    }
    throw new InvalidArgumentException('O valoare conține în același timp apostrof (\') și $. Alege altă parolă.');
}

/** Set KEY=value in .env text (replacing an existing or commented line, else appending). */
function fp_env_set(string $env, string $key, string $value): string
{
    $line = $key.'='.fp_env_value($value);
    $pattern = '/^#?\s*'.preg_quote($key, '/').'=.*$/m';
    if (preg_match($pattern, $env)) {
        return (string) preg_replace_callback($pattern, fn () => $line, $env, 1);
    }

    return rtrim($env)."\n".$line."\n";
}

/**
 * Yield the statements of a mysqldump/mariadb-dump file. Dumps escape newlines inside strings (\n), so a statement
 * ends where a line ends with ";". Comment lines and MariaDB's sandbox marker (unknown to MySQL) are skipped.
 *
 * @param  iterable<string>  $lines
 * @return Generator<string>
 */
function fp_sql_statements(iterable $lines): Generator
{
    $buf = '';
    foreach ($lines as $line) {
        if ($buf === '') {
            $t = ltrim($line);
            if ($t === '' || str_starts_with($t, '--') || str_starts_with($t, '/*M!999999')) {
                continue;
            }
        }
        $buf .= $line;
        if (str_ends_with(rtrim($line), ';')) {
            yield trim($buf);
            $buf = '';
        }
    }
    if (trim($buf) !== '') {
        yield trim($buf);
    }
}

/** @return Generator<string> */
function fp_gz_lines(string $file): Generator
{
    $h = gzopen($file, 'rb');
    if ($h === false) {
        throw new RuntimeException('Nu pot deschide '.basename($file).'.');
    }
    try {
        while (($line = gzgets($h)) !== false) {
            yield $line;
        }
    } finally {
        gzclose($h);
    }
}

function fp_password_problem(string $p): ?string
{
    if (mb_strlen($p) < 12) {
        return 'Parola trebuie să aibă minimum 12 caractere.';
    }
    if (! preg_match('/\p{Lu}/u', $p) || ! preg_match('/\p{Ll}/u', $p)) {
        return 'Parola trebuie să aibă litere mari și mici.';
    }
    if (! preg_match('/\d/', $p)) {
        return 'Parola trebuie să aibă cel puțin o cifră.';
    }

    return null;
}

if (defined('FP_INSTALLER_TEST')) {
    return; // tests load only the helpers above
}

// ---------------------------------------------------------------------------------------------------------------------

$base = dirname(__DIR__);
$envFile = $base.'/.env';
$lockFile = $base.'/storage/app/installed.lock';
$dumpFile = $base.'/database/install/ferestrepartner.sql.gz';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function fp_page(string $title, string $body, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<meta name="robots" content="noindex,nofollow"><title>'.h($title).' · Ferestre Partner</title><style>'
        .':root{--ink:#383e42;--red:#c4161c;--line:#d5dbdd;--ok:#1f7a3f;--warn:#9a6200;--bad:#b3141a;--bg:#f4f6f6}'
        .'*{box-sizing:border-box}body{margin:0;font:16px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:var(--ink);background:var(--bg)}'
        .'header{background:var(--ink);color:#fff;padding:18px 24px;border-bottom:4px solid var(--red)}header b{font-size:18px;letter-spacing:.02em}'
        .'header span{opacity:.75;margin-left:10px;font-size:14px}main{max-width:780px;margin:0 auto;padding:28px 20px 60px}'
        .'h1{font-size:26px;margin:0 0 8px}h2{font-size:19px;margin:30px 0 10px;padding-top:18px;border-top:1px solid var(--line)}'
        .'p.lead{margin:0 0 18px;color:#555}section.box{background:#fff;border:1px solid var(--line);border-radius:6px;padding:18px 20px;margin:16px 0}'
        .'ul.checks{list-style:none;margin:0;padding:0}ul.checks li{padding:5px 0 5px 28px;position:relative;border-bottom:1px solid #eef1f1}'
        .'ul.checks li:last-child{border-bottom:0}ul.checks li:before{position:absolute;left:0;top:5px;font-weight:700}'
        .'li.ok:before{content:"✓";color:var(--ok)}li.warn:before{content:"!";color:var(--warn)}li.bad:before{content:"✕";color:var(--bad)}'
        .'li small{display:block;color:#666}label{display:block;font-weight:600;margin:14px 0 4px}label small{font-weight:400;color:#666}'
        .'input[type=text],input[type=email],input[type=password],input[type=url],input[type=number],select{width:100%;padding:10px 12px;font:inherit;border:1px solid #aab4b8;border-radius:4px;background:#fff}'
        .'input:focus,select:focus,button:focus{outline:3px solid #a9c2bc;outline-offset:1px}.row{display:grid;grid-template-columns:1fr 1fr;gap:0 16px}'
        .'@media(max-width:600px){.row{grid-template-columns:1fr}}.check{display:flex;gap:10px;align-items:flex-start;font-weight:400;margin-top:14px}.check input{margin-top:5px}'
        .'button{margin-top:26px;background:var(--red);color:#fff;border:0;border-radius:4px;padding:13px 26px;font:600 17px/1 inherit;cursor:pointer}'
        .'button:hover{background:#a11217}button[disabled]{background:#9aa3a7;cursor:not-allowed}.err{background:#fdecec;border:1px solid #f0b7b9;color:#7d0e12;padding:12px 16px;border-radius:5px;margin:14px 0}'
        .'.note{background:#fff8e5;border:1px solid #f1d58a;padding:12px 16px;border-radius:5px;margin:14px 0}code,pre{font-family:ui-monospace,Consolas,monospace;font-size:14px}'
        .'pre{background:#2b3033;color:#f2f2f2;padding:12px 14px;border-radius:5px;white-space:pre-wrap;word-break:break-all}a{color:var(--red)}fieldset{border:0;padding:0;margin:0}'
        .'</style></head><body><header><b>FERESTRE PARTNER</b><span>Instalare platformă</span></header><main>'.$body.'</main></body></html>';
    exit;
}

if (is_file($lockFile) || is_file($envFile)) {
    fp_page('Deja instalat', '<h1>Platforma este deja instalată</h1><p class="lead">Instalarea nu se mai poate rula pe acest server, '
        .'ca să nu suprascrie un site care funcționează. Șterge fișierul <code>public/install.php</code> din File Manager.</p>'
        .'<p><a href="/">Deschide site-ul</a> · <a href="/admin">Panoul de administrare</a></p>', 403);
}

// ---- server checks ---------------------------------------------------------------------------------------------------
$checks = [];
$add = function (string $state, string $label, string $hint = '') use (&$checks) {
    $checks[] = [$state, $label, $hint];
};
$add(version_compare(PHP_VERSION, FP_MIN_PHP, '>=') ? 'ok' : 'bad', 'PHP '.PHP_VERSION,
    version_compare(PHP_VERSION, FP_MIN_PHP, '>=') ? '' : 'E nevoie de PHP 8.3 (minimum 8.2): cPanel → MultiPHP Manager.');
$missing = array_values(array_filter(FP_EXTENSIONS, fn ($e) => ! extension_loaded($e)));
$add($missing ? 'bad' : 'ok', 'Extensii PHP', $missing ? 'Lipsesc: '.implode(', ', $missing).'. cPanel → Select PHP Version → Extensions.' : '');
if (! extension_loaded('zip')) {
    $add('warn', 'Extensia zip lipsește', 'Site-ul și panoul funcționează. Fără ea, exporturile se fac în CSV, nu în Excel (.xlsx), iar rapoartele Excel cu '
        .'mai multe foi nu se pot descărca. Activeaz-o când poți: cPanel → Select PHP Version → Extensions → bifează zip.');
}
if (! extension_loaded('exif')) {
    $add('warn', 'Extensia exif lipsește', 'Recomandată pentru fotografiile încărcate din telefon (orientare corectă).');
}
foreach (['vendor/autoload.php' => 'Biblioteci (vendor/)', 'public/build/manifest.json' => 'Fișierele compilate ale site-ului',
    'database/install/ferestrepartner.sql.gz' => 'Baza de date de import'] as $path => $label) {
    $add(is_file($base.'/'.$path) ? 'ok' : 'bad', $label, is_file($base.'/'.$path) ? '' : 'Lipsește '.$path.': arhiva nu a fost dezarhivată complet.');
}
$mediaOk = is_dir($base.'/public/media/legacy');
$add($mediaOk ? 'ok' : 'bad', 'Imaginile site-ului (public/media)', $mediaOk ? '' : 'Lipsește folderul public/media: arhiva nu a fost dezarhivată complet.');
// in public_html the root .htaccess sends every request into public/ and keeps .env, storage/ etc. out of reach
$htOk = is_file($base.'/.htaccess') && is_file($base.'/public/.htaccess');
$add($htOk ? 'ok' : 'bad', 'Fișierele .htaccess', $htOk ? '' : 'Lipsesc fișierele ascunse .htaccess. Dezarhivează din nou arhiva, cu fișierele ascunse.');
$writable = ['' => 'folderul principal (pentru .env)', 'storage' => 'storage/', 'storage/app' => 'storage/app/', 'storage/framework/cache' => 'storage/framework/cache/',
    'storage/framework/views' => 'storage/framework/views/', 'storage/framework/sessions' => 'storage/framework/sessions/', 'storage/logs' => 'storage/logs/',
    'bootstrap/cache' => 'bootstrap/cache/', 'public' => 'public/ (pentru legătura storage)'];
$notWritable = [];
foreach ($writable as $dir => $label) {
    if (! is_writable($base.($dir === '' ? '' : '/'.$dir))) {
        $notWritable[] = $label;
    }
}
$add($notWritable ? 'bad' : 'ok', 'Drepturi de scriere', $notWritable ? 'Nu se poate scrie în: '.implode(', ', $notWritable).'. În File Manager: click dreapta → Change Permissions → 755 (sau 775).' : '');
if (! function_exists('symlink')) {
    $add('warn', 'Funcția symlink este dezactivată', 'Fișierele încărcate din panou nu vor fi publice până nu creezi legătura public/storage. Cere firmei de hosting activarea ei.');
}
$https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
if (! $https) {
    $add('warn', 'Pagina nu este deschisă prin https://', 'Pornește certificatul SSL (cPanel → SSL/TLS Status → AutoSSL) și deschide installer-ul cu https://.');
}
$blocking = (bool) array_filter($checks, fn ($c) => $c[0] === 'bad');

$host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
$defaults = [
    'app_url' => ($https ? 'https://' : 'http://').preg_replace('/^www\./i', '', $host),
    'noindex' => '', 'db_host' => 'localhost', 'db_port' => '3306', 'db_name' => '', 'db_user' => '', 'db_pass' => '', 'db_reset' => '',
    'admin_name' => '', 'admin_email' => '', 'admin_pass' => '', 'admin_pass2' => '', 'notify' => '',
    'mail_mode' => 'smtp', 'mail_host' => '', 'mail_port' => '465', 'mail_secure' => 'smtps', 'mail_user' => '', 'mail_pass' => '',
    'mail_from' => '', 'mail_name' => 'Ferestre Partner', 'mail_test' => '1',
];
$in = $defaults;
$errors = [];
$offerReset = 0;

// ---- install ---------------------------------------------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ! $blocking) {
    foreach ($defaults as $k => $d) {
        $in[$k] = is_string($_POST[$k] ?? null) ? trim((string) $_POST[$k]) : (in_array($k, ['noindex', 'db_reset', 'mail_test'], true) ? '' : $d);
    }
    foreach (['db_pass', 'admin_pass', 'admin_pass2', 'mail_pass'] as $k) {
        $in[$k] = is_string($_POST[$k] ?? null) ? (string) $_POST[$k] : ''; // passwords are kept exactly as typed
    }
    $in['app_url'] = rtrim($in['app_url'], '/');

    if (! preg_match('#^https?://[A-Za-z0-9.\-]+(:\d+)?$#', $in['app_url'])) {
        $errors[] = 'Adresa site-ului trebuie să fie de forma https://ferestrepartner.ro (fără cale la final).';
    }
    if (! in_array(strtolower($in['db_host']), ['localhost', '127.0.0.1', '::1'], true)) {
        $errors[] = 'Serverul bazei de date trebuie să fie localhost (baza de date de pe același hosting).';
    }
    if (! ctype_digit($in['db_port'])) {
        $errors[] = 'Portul bazei de date trebuie să fie un număr (de obicei 3306).';
    }
    // names exactly as cPanel makes them (letters, digits, _): anything else could steer the connection elsewhere
    if (($in['db_name'] !== '' && ! preg_match('/^[A-Za-z0-9_]{1,64}$/', $in['db_name'])) || ($in['db_user'] !== '' && ! preg_match('/^[A-Za-z0-9_]{1,80}$/', $in['db_user']))) {
        $errors[] = 'Numele bazei de date și al utilizatorului pot conține doar litere, cifre și _ (exact cum apar în cPanel).';
    }
    foreach ($in as $k => $v) {
        if (is_string($v) && preg_match('/[\r\n\x00]/', $v)) {
            $errors[] = 'Câmpurile nu pot conține rânduri noi.';
            break;
        }
    }
    if ($in['db_name'] === '' || $in['db_user'] === '') {
        $errors[] = 'Completează numele bazei de date și utilizatorul ei.';
    }
    if ($in['admin_name'] === '' || ! filter_var($in['admin_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Completează numele și o adresă de e-mail validă pentru contul de administrator.';
    }
    if ($p = fp_password_problem($in['admin_pass'])) {
        $errors[] = $p;
    } elseif ($in['admin_pass'] !== $in['admin_pass2']) {
        $errors[] = 'Cele două parole ale administratorului nu sunt identice.';
    }
    $notify = array_values(array_filter(array_map('trim', explode(',', $in['notify']))));
    foreach ($notify as $e) {
        if (! filter_var($e, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Adresa de notificare „'.$e.'” nu este validă.';
        }
    }
    if ($in['mail_mode'] === 'smtp') {
        if ($in['mail_host'] === '' || $in['mail_user'] === '' || $in['mail_pass'] === '' || ! ctype_digit($in['mail_port'])) {
            $errors[] = 'Completează serverul, portul, utilizatorul și parola contului de e-mail (sau alege „completez mai târziu”).';
        }
        if ($in['mail_from'] === '') {
            $in['mail_from'] = $in['mail_user'];
        }
        if (! filter_var($in['mail_from'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Adresa de expeditor nu este validă.';
        }
        if (! in_array($in['mail_secure'], ['smtps', 'smtp'], true)) {
            $errors[] = 'Alege tipul conexiunii de e-mail.';
        }
    }

    $pdo = null;
    if (! $errors) {
        try {
            $pdo = new PDO('mysql:host='.$in['db_host'].';port='.$in['db_port'].';dbname='.$in['db_name'].';charset=utf8mb4',
                $in['db_user'], $in['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10]);
            $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            $maria = stripos($version, 'mariadb') !== false;
            if (version_compare((string) preg_replace('/[^0-9.].*$/', '', $version), $maria ? '10.6' : '8.0', '<')) {
                $errors[] = 'Serverul de baze de date are versiunea '.$version.'. E nevoie de MariaDB 10.6+ sau MySQL 8+.';
            }
            $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type IN ('BASE TABLE','VIEW')")->fetchAll(PDO::FETCH_NUM);
            if ($tables && $in['db_reset'] !== '1') {
                $offerReset = count($tables);
                $errors[] = 'Baza de date „'.$in['db_name'].'” nu este goală (are '.count($tables).' tabele). Folosește o bază nouă, goală, '
                    .'sau bifează mai jos ștergerea tabelelor existente.';
            }
        } catch (PDOException $e) {
            $errors[] = 'Nu mă pot conecta la baza de date: verifică numele bazei, utilizatorul și parola, și că utilizatorul are ALL PRIVILEGES pe bază. '
                .'(Mesajul serverului: '.preg_replace('/^SQLSTATE\[[^\]]*\]\s*(\[\d+\]\s*)?/', '', $e->getMessage()).')';
        }
    }

    if (! $errors) {
        @set_time_limit(900);
        @ini_set('memory_limit', '512M');
        $log = [];
        $envWritten = false;
        try {
            // 1. empty the database if asked, then import
            if ($in['db_reset'] === '1') {
                $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
                foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type IN ('BASE TABLE','VIEW')")->fetchAll(PDO::FETCH_NUM) as [$t, $type]) {
                    $pdo->exec(($type === 'VIEW' ? 'DROP VIEW ' : 'DROP TABLE ').'`'.str_replace('`', '``', $t).'`');
                }
                $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
                $log[] = ['ok', 'Tabelele vechi din baza de date au fost șterse.'];
            }
            $n = 0;
            foreach (fp_sql_statements(fp_gz_lines($dumpFile)) as $sql) {
                $pdo->exec($sql);
                $n++;
            }
            $count = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
            $pages = (int) $pdo->query('SELECT COUNT(*) FROM pages')->fetchColumn();
            $log[] = ['ok', "Baza de date importată: {$count} tabele, {$pages} pagini."];
            $pdo = null;

            // 2. .env
            $env = (string) file_get_contents($base.'/.env.example');
            $values = [
                'APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
                'APP_URL' => $in['app_url'], 'APP_NOINDEX' => $in['noindex'] === '1' ? '1' : '0', 'LOG_LEVEL' => 'warning',
                'DB_CONNECTION' => 'mysql', 'DB_HOST' => $in['db_host'], 'DB_PORT' => $in['db_port'], 'DB_DATABASE' => $in['db_name'],
                'DB_USERNAME' => $in['db_user'], 'DB_PASSWORD' => $in['db_pass'], 'FP_REQUIRE_2FA' => 'true', 'FP_CANONICAL_REDIRECT' => 'true',
                'SESSION_SECURE_COOKIE' => str_starts_with($in['app_url'], 'https://') ? 'true' : 'false',
            ];
            if ($in['mail_mode'] === 'smtp') {
                $values += ['MAIL_MAILER' => 'smtp', 'MAIL_SCHEME' => $in['mail_secure'], 'MAIL_HOST' => $in['mail_host'], 'MAIL_PORT' => $in['mail_port'],
                    'MAIL_USERNAME' => $in['mail_user'], 'MAIL_PASSWORD' => $in['mail_pass'], 'MAIL_FROM_ADDRESS' => $in['mail_from'], 'MAIL_FROM_NAME' => $in['mail_name'] ?: 'Ferestre Partner'];
            } else {
                $values += ['MAIL_MAILER' => 'log'];
            }
            foreach ($values as $k => $v) {
                $env = fp_env_set($env, $k, $v);
            }
            if (file_put_contents($envFile, $env, LOCK_EX) === false) {
                throw new RuntimeException('Nu pot scrie fișierul .env în '.$base.'.');
            }
            @chmod($envFile, 0640);
            $envWritten = true;
            $log[] = ['ok', 'Fișierul de setări .env a fost creat, cu o cheie de criptare nouă.'];

            // 3. boot the application with the new .env
            require $base.'/vendor/autoload.php';
            $app = require $base.'/bootstrap/app.php';
            $kernel = $app->make(Kernel::class);
            $kernel->bootstrap();
            $artisan = function (string $cmd, array $args = []) use ($kernel): string {
                $code = $kernel->call($cmd, $args);
                $out = trim($kernel->output());
                if ($code !== 0) {
                    throw new RuntimeException("Comanda {$cmd} a eșuat: ".mb_substr($out, -600));
                }

                return $out;
            };

            $artisan('migrate', ['--force' => true]);
            $log[] = ['ok', 'Structura bazei de date este la zi.'];

            $user = User::firstOrNew(['email' => $in['admin_email']]);
            $user->forceFill(['name' => $in['admin_name'], 'password' => $in['admin_pass'], 'is_active' => true, 'email_verified_at' => now()])->save();
            $user->syncRoles(['super-admin']);
            $log[] = ['ok', 'Contul de administrator '.$in['admin_email'].' a fost creat.'];

            if ($notify) {
                Setting::put('leads', 'notify_emails', implode(', ', $notify));
                $log[] = ['ok', 'Cererile de ofertă vor fi trimise la: '.implode(', ', $notify).'.'];
            }

            try {
                if (! file_exists($base.'/public/storage')) {
                    $artisan('storage:link');
                }
                $log[] = ['ok', 'Legătura pentru fișierele încărcate din panou (public/storage) a fost creată.'];
            } catch (Throwable $e) {
                $log[] = ['warn', 'Legătura public/storage nu a putut fi creată (symlink dezactivat pe server). Site-ul merge; fișierele încărcate '
                    .'ulterior din panou nu vor fi publice până o creezi: în Terminal, „php artisan storage:link”.'];
            }

            $out = $artisan('fp:ai-index');
            $log[] = ['ok', 'Baza de cunoștințe a asistentului: '.(preg_match('/Total:\s*(\d+)/', $out, $m) ? $m[1].' pasaje.' : 'construită.')];

            $artisan('config:cache');
            $artisan('route:cache');
            $artisan('view:cache');
            $log[] = ['ok', 'Cache-urile de viteză au fost generate.'];

            if ($in['mail_mode'] === 'smtp' && $in['mail_test'] === '1') {
                try {
                    Mail::raw("Acesta este un e-mail de test trimis la instalarea platformei Ferestre Partner.\n\n"
                        ."Dacă îl primești, formularele site-ului pot trimite notificări și confirmări.\n\n".$in['app_url'],
                        fn ($m) => $m->to($in['admin_email'])->subject('Test e-mail: instalare Ferestre Partner'));
                    $log[] = ['ok', 'E-mailul de test a fost predat serverului de e-mail, către '.$in['admin_email'].'. Verifică și folderul Spam.'];
                } catch (Throwable $e) {
                    $log[] = ['warn', 'E-mailul de test NU a putut fi trimis: '.mb_substr($e->getMessage(), 0, 300)
                        .'. Corectează datele MAIL_ din fișierul .env, apoi rulează „php artisan config:cache”.'];
                }
            } elseif ($in['mail_mode'] !== 'smtp') {
                $log[] = ['warn', 'E-mailul nu este configurat: cererile apar în panou, dar nu pleacă notificări și confirmări pe e-mail până '
                    .'completezi datele MAIL_ în .env (vezi INSTALARE.md).'];
            }

            @file_put_contents($lockFile, 'installed '.date('c')."\n");
        } catch (Throwable $e) {
            if ($envWritten) {
                @unlink($envFile); // so the installer can be run again
                foreach (glob($base.'/bootstrap/cache/{config,routes-v7,events}.php', GLOB_BRACE) ?: [] as $f) {
                    @unlink($f);
                }
            }
            $errors[] = 'Instalarea s-a oprit: '.mb_substr($e->getMessage(), 0, 800);
            $offerReset = 1;
        }

        if (! $errors) {
            $deleted = @unlink(__FILE__);
            $php = PHP_BINARY;
            if ($php === '' || preg_match('/(fpm|cgi|httpd|apache|lsphp)/i', basename($php))) {
                $ea = '/usr/local/bin/ea-php'.PHP_MAJOR_VERSION.PHP_MINOR_VERSION;
                $php = @is_executable($ea) ? $ea : 'php';
            }
            $cron = 'cd '.$base.' && '.$php.' artisan schedule:run >> /dev/null 2>&1';
            $items = '';
            foreach ($log as [$s, $msg]) {
                $items .= '<li class="'.$s.'">'.h($msg).'</li>';
            }
            fp_page('Instalare reușită', '<h1>Instalarea s-a încheiat</h1><p class="lead">Mai ai doi pași: cron-ul și prima intrare în panou.</p>'
                .'<section class="box"><ul class="checks">'.$items.'</ul></section>'
                .'<h2>1. Cron (obligatoriu)</h2><p>cPanel → <b>Cron Jobs</b> → „Once Per Minute (* * * * *)” → la Command lipește:</p><pre>'.h($cron).'</pre>'
                .'<p>Fără cron nu se retrimit e-mailurile eșuate, nu vin remindere și nu se refac în fiecare noapte analiza SEO și baza asistentului.</p>'
                .'<h2>2. Prima intrare în panou</h2><p>Deschide <a href="'.h($in['app_url']).'/admin">'.h($in['app_url']).'/admin</a> și intră cu '
                .h($in['admin_email']).'. Panoul îți cere să configurezi autentificarea în doi pași, cu Google Authenticator sau Microsoft Authenticator. '
                .'<b>Descarcă codurile de recuperare</b>: fără telefon și fără ele nu mai poți intra.</p>'
                .($deleted ? '<p class="note">Fișierul install.php s-a șters singur.</p>'
                    : '<p class="err">Șterge acum fișierul <code>public/install.php</code> din File Manager. Oricum nu mai poate fi rulat.</p>')
                .'<p class="note">Păstrează o copie a fișierului <code>.env</code> (din folderul principal): cheia din el criptează datele sensibile din bază.</p>'
                .'<p><a href="'.h($in['app_url']).'/">Deschide site-ul</a></p>');
        }
    }
}

// ---- form ------------------------------------------------------------------------------------------------------------
$v = fn (string $k) => h($in[$k]);
$checked = fn (string $k) => $in[$k] === '1' ? ' checked' : '';
$sel = fn (string $k, string $val) => $in[$k] === $val ? ' selected' : '';
$items = '';
foreach ($checks as [$s, $label, $hint]) {
    $items .= '<li class="'.$s.'">'.h($label).($hint !== '' ? '<small>'.h($hint).'</small>' : '').'</li>';
}
$errHtml = '';
foreach ($errors as $e) {
    $errHtml .= '<div class="err" role="alert">'.h($e).'</div>';
}
$reset = $offerReset ? '<label class="check"><input type="checkbox" name="db_reset" value="1"> <span>Șterge toate tabelele din baza „'.$v('db_name')
    .'” și instalează de la zero. Folosește doar dacă baza e dedicată acestui site (de exemplu după o încercare de instalare eșuată).</span></label>' : '';

fp_page('Instalare', '<h1>Instalare Ferestre Partner</h1><p class="lead">Completezi o singură pagină. Instalarea durează 1–2 minute.</p>'
    .'<section class="box"><b>Verificarea serverului</b><ul class="checks">'.$items.'</ul></section>'
    .$errHtml
    .($blocking ? '<p class="err">Rezolvă mai întâi punctele marcate cu ✕, apoi reîncarcă pagina.</p>' : '')
    .'<form method="post" autocomplete="off"><fieldset'.($blocking ? ' disabled' : '').'>'
    .'<h2>Site</h2><label for="app_url">Adresa site-ului <small>exact cum se deschide în browser</small></label>'
    .'<input type="url" id="app_url" name="app_url" required value="'.$v('app_url').'">'
    .'<label class="check"><input type="checkbox" name="noindex" value="1"'.$checked('noindex').'> <span>Site de probă: nu lăsa Google să-l indexeze '
    .'(nu bifa dacă instalezi direct pe ferestrepartner.ro)</span></label>'
    .'<h2>Baza de date</h2><p>Creeaz-o înainte în cPanel → MySQL® Databases: o bază goală și un utilizator cu ALL PRIVILEGES pe ea.</p>'
    .'<div class="row"><div><label for="db_name">Numele bazei</label><input type="text" id="db_name" name="db_name" required value="'.$v('db_name').'" placeholder="cont_fp"></div>'
    .'<div><label for="db_user">Utilizatorul bazei</label><input type="text" id="db_user" name="db_user" required value="'.$v('db_user').'" placeholder="cont_fpuser"></div></div>'
    .'<label for="db_pass">Parola utilizatorului bazei</label><input type="password" id="db_pass" name="db_pass" value="'.$v('db_pass').'">'
    .'<div class="row"><div><label for="db_host">Server</label><input type="text" id="db_host" name="db_host" value="'.$v('db_host').'"></div>'
    .'<div><label for="db_port">Port</label><input type="text" id="db_port" name="db_port" inputmode="numeric" value="'.$v('db_port').'"></div></div>'
    .$reset
    .'<h2>Contul de administrator</h2><div class="row"><div><label for="admin_name">Nume și prenume</label><input type="text" id="admin_name" name="admin_name" required value="'.$v('admin_name').'"></div>'
    .'<div><label for="admin_email">E-mail (pentru autentificare)</label><input type="email" id="admin_email" name="admin_email" required value="'.$v('admin_email').'"></div></div>'
    .'<div class="row"><div><label for="admin_pass">Parola <small>min. 12 caractere, litere mari și mici, cifre</small></label><input type="password" id="admin_pass" name="admin_pass" required minlength="12" autocomplete="new-password"></div>'
    .'<div><label for="admin_pass2">Parola, încă o dată</label><input type="password" id="admin_pass2" name="admin_pass2" required minlength="12" autocomplete="new-password"></div></div>'
    .'<label for="notify">Cine primește cererile de ofertă <small>una sau mai multe adrese, separate prin virgulă; gol = e-mailul firmei</small></label>'
    .'<input type="text" id="notify" name="notify" value="'.$v('notify').'" placeholder="office@ferestrepartner.ro">'
    .'<h2>E-mail</h2><p>Contul de e-mail de pe hosting prin care pleacă notificările și confirmările. Datele sunt în cPanel → Email Accounts → Connect Devices.</p>'
    .'<label for="mail_mode">Configurare</label><select id="mail_mode" name="mail_mode"><option value="smtp"'.$sel('mail_mode', 'smtp').'>Completez acum datele contului de e-mail</option>'
    .'<option value="later"'.$sel('mail_mode', 'later').'>Completez mai târziu (până atunci nu pleacă e-mailuri)</option></select>'
    .'<div class="row"><div><label for="mail_host">Server de trimitere (SMTP)</label><input type="text" id="mail_host" name="mail_host" value="'.$v('mail_host').'" placeholder="mail.ferestrepartner.ro"></div>'
    .'<div><label for="mail_port">Port</label><input type="text" id="mail_port" name="mail_port" inputmode="numeric" value="'.$v('mail_port').'"></div></div>'
    .'<label for="mail_secure">Conexiune</label><select id="mail_secure" name="mail_secure"><option value="smtps"'.$sel('mail_secure', 'smtps').'>SSL/TLS (port 465)</option>'
    .'<option value="smtp"'.$sel('mail_secure', 'smtp').'>STARTTLS (port 587)</option></select>'
    .'<div class="row"><div><label for="mail_user">Utilizator (adresa de e-mail)</label><input type="text" id="mail_user" name="mail_user" value="'.$v('mail_user').'" placeholder="office@ferestrepartner.ro"></div>'
    .'<div><label for="mail_pass">Parola contului de e-mail</label><input type="password" id="mail_pass" name="mail_pass" value="'.$v('mail_pass').'"></div></div>'
    .'<div class="row"><div><label for="mail_from">Expeditor <small>gol = utilizatorul</small></label><input type="email" id="mail_from" name="mail_from" value="'.$v('mail_from').'"></div>'
    .'<div><label for="mail_name">Numele expeditorului</label><input type="text" id="mail_name" name="mail_name" value="'.$v('mail_name').'"></div></div>'
    .'<label class="check"><input type="checkbox" name="mail_test" value="1"'.$checked('mail_test').'> <span>Trimite la sfârșit un e-mail de test la adresa administratorului</span></label>'
    .'<button type="submit">Instalează</button></fieldset></form>'
    .'<script>(function(){var m=document.getElementById("mail_mode"),s=document.getElementById("mail_secure"),p=document.getElementById("mail_port");'
    .'function t(){["mail_host","mail_port","mail_secure","mail_user","mail_pass","mail_from","mail_name"].forEach(function(i){var e=document.getElementById(i);'
    .'e.disabled=m.value!=="smtp";e.style.opacity=m.value==="smtp"?"":".45"})}'
    .'m.addEventListener("change",t);t();s.addEventListener("change",function(){p.value=s.value==="smtps"?"465":"587"});'
    .'document.querySelector("form").addEventListener("submit",function(){var b=this.querySelector("button");b.disabled=true;b.textContent="Se instalează… (1–2 minute)"})})();</script>');
