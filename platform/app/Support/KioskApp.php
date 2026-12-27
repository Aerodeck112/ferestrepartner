<?php

namespace App\Support;

use App\Models\KioskDevice;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The Android app for the showroom tablet: the file the tablet installs, the one-time pairing code, the maintenance
 * PIN and the setup QR code. Nothing secret is kept in plain text: the code and the PIN are stored as hashes, the
 * tablet's key only as a hash, and the Wi-Fi password typed for the QR code is not stored at all.
 */
class KioskApp
{
    public const PACKAGE = 'ro.ferestrepartner.tableta';

    public const ADMIN = self::PACKAGE.'/.KioskAdmin';

    public const APK = 'tableta/ferestre-partner-tableta.apk';

    public const PAIR_HOURS = 24;

    /** @return array{version_code:int, version_name:string, sha256:string, signature:string, size:int}|null */
    public static function apk(): ?array
    {
        $file = resource_path(self::APK);
        $meta = resource_path('tableta/aplicatie.json');
        if (! is_file($file) || ! is_file($meta)) {
            return null;
        }
        $m = json_decode((string) file_get_contents($meta), true);

        return is_array($m) && isset($m['version_code'], $m['sha256'], $m['signature'])
            ? ['version_code' => (int) $m['version_code'], 'version_name' => (string) ($m['version_name'] ?? ''),
                'sha256' => (string) $m['sha256'], 'signature' => (string) $m['signature'], 'size' => (int) filesize($file)]
            : null;
    }

    /** A new 6-digit code, valid 24 hours and for one tablet; a new code replaces the previous one. */
    public static function newPairCode(): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Setting::put('kiosk', 'pair', ['hash' => hash('sha256', $code), 'expires' => now()->addHours(self::PAIR_HOURS)->timestamp]);
        Cache::forget('fp.kiosk.pair.fails');

        return $code;
    }

    public static function pairExpires(): ?int
    {
        $p = Setting::get('kiosk', 'pair');

        return is_array($p) && ($p['expires'] ?? 0) > time() ? (int) $p['expires'] : null;
    }

    /** Checks the code; ten wrong tries cancel it, so it cannot be guessed. */
    /**
     * @param  string|null  $client  who is trying (the IP): ten wrong codes block that address for an hour; after 50 wrong
     *                               codes from everywhere together the code itself is cancelled (1 in 20,000 odds of guessing it)
     */
    public static function usePairCode(string $code, ?string $client = null): bool
    {
        $p = Setting::get('kiosk', 'pair');
        if (! is_array($p) || ($p['expires'] ?? 0) < time()) {
            return false;
        }
        $key = 'fp.kiosk.pair.fails.'.hash('sha256', (string) $client);
        if ((int) Cache::get($key, 0) >= 10) {
            return false;
        }
        if (! hash_equals((string) $p['hash'], hash('sha256', trim($code)))) {
            Cache::add($key, 0, now()->addHour());
            Cache::increment($key);
            if (Cache::increment('fp.kiosk.pair.fails') >= 50) {
                Setting::put('kiosk', 'pair', null);
            }

            return false;
        }
        Setting::put('kiosk', 'pair', null);

        return true;
    }

    /** @return array{0: KioskDevice, 1: string} the tablet and its key (shown to the tablet once, then only its hash is kept) */
    public static function register(array $about): array
    {
        $token = Str::random(48);
        $uuid = Str::limit((string) ($about['device'] ?? Str::uuid()), 64, '');
        $device = KioskDevice::firstOrNew(['uuid' => $uuid]);
        $device->name = $device->name ?: 'Tableta '.(KioskDevice::count() + 1);
        $device->token_hash = hash('sha256', $token);
        $device->fill(self::reported($about));
        $device->last_seen_at = now();
        $device->save();

        return [$device, $token];
    }

    /** What a tablet reports, cut to the columns' sizes. */
    public static function reported(array $a): array
    {
        $s = fn ($v, int $n) => $v === null ? null : Str::limit(strip_tags((string) $v), $n, '');

        return array_filter([
            'model' => $s($a['model'] ?? null, 80),
            'android' => $s($a['android'] ?? null, 20),
            'app_version' => $s($a['version'] ?? null, 20),
            'app_code' => isset($a['version_code']) ? max(0, (int) $a['version_code']) : null,
            'battery' => isset($a['battery']) ? min(100, max(0, (int) $a['battery'])) : null,
            'charging' => isset($a['charging']) ? (bool) $a['charging'] : null,
            'owner' => isset($a['owner']) ? (bool) $a['owner'] : null,
            'state' => $s($a['state'] ?? null, 20),
            'uptime' => isset($a['uptime']) ? max(0, (int) $a['uptime']) : null,
            'error' => array_key_exists('error', $a) ? ($s($a['error'], 255) ?: null) : null,
        ], fn ($v) => $v !== null) + (array_key_exists('error', $a) && blank($a['error']) ? ['error' => null] : []);
    }

    // ------------------------------------------------------------------ maintenance PIN

    public static function setPin(string $pin): void
    {
        $salt = Str::random(16);
        Setting::put('kiosk', 'pin_salt', $salt);
        Setting::put('kiosk', 'pin_hash', hash('sha256', $salt.$pin));
    }

    public static function hasPin(): bool
    {
        return filled(Setting::get('kiosk', 'pin_hash'));
    }

    /** What the tablet needs to check the PIN by itself, also without internet. */
    public static function pinForTablet(): array
    {
        return ['pin_hash' => (string) Setting::get('kiosk', 'pin_hash', ''), 'pin_salt' => (string) Setting::get('kiosk', 'pin_salt', '')];
    }

    // ------------------------------------------------------------------ setup QR code

    /**
     * The QR code read at the tablet's first "Welcome" screen (six taps on the screen open the reader). Android then
     * connects to Wi-Fi, downloads the app from this site, checks its signature and makes it the tablet's manager.
     */
    public static function provisioning(string $pairCode, ?string $ssid = null, ?string $password = null, string $security = 'WPA'): array
    {
        $apk = self::apk();
        $p = [
            'android.app.extra.PROVISIONING_DEVICE_ADMIN_COMPONENT_NAME' => self::ADMIN,
            'android.app.extra.PROVISIONING_DEVICE_ADMIN_PACKAGE_DOWNLOAD_LOCATION' => url('/tableta/aplicatie.apk'),
            'android.app.extra.PROVISIONING_DEVICE_ADMIN_SIGNATURE_CHECKSUM' => $apk['signature'] ?? '',
            'android.app.extra.PROVISIONING_LEAVE_ALL_SYSTEM_APPS_ENABLED' => true,
            'android.app.extra.PROVISIONING_LOCALE' => 'ro_RO',
            'android.app.extra.PROVISIONING_TIME_ZONE' => 'Europe/Bucharest',
            'android.app.extra.PROVISIONING_ADMIN_EXTRAS_BUNDLE' => ['site' => rtrim(url('/'), '/'), 'pair' => $pairCode],
        ];
        if (filled($ssid)) {
            $p['android.app.extra.PROVISIONING_WIFI_SSID'] = $ssid;
            $p['android.app.extra.PROVISIONING_WIFI_SECURITY_TYPE'] = filled($password) ? $security : 'NONE';
            if (filled($password)) {
                $p['android.app.extra.PROVISIONING_WIFI_PASSWORD'] = $password;
            }
        }

        return $p;
    }
}
