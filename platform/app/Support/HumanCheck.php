<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * "Nu sunt robot" for the site forms, without Google or any outside service (no keys, no cookies, GDPR-friendly).
 *
 * With JavaScript the browser solves a small proof of work: it searches the number n for which
 * sha256(salt . n) equals the challenge. A person waits under a second; a spam robot that posts forms by the
 * thousand without running the page pays that time on every message. Without JavaScript (or without the browser's
 * crypto) a simple sum is asked instead. Each answer counts once and expires after two hours.
 */
class HumanCheck
{
    public const TTL = 7200;

    public static function max(): int
    {
        return max(10, (int) config('fp.human_check_max', 60000));
    }

    /** @return array{salt: string, challenge: string, signature: string, max: int} */
    public static function challenge(): array
    {
        $salt = bin2hex(random_bytes(8)).'.'.(time() + self::TTL);   // the expiry travels inside the salt
        $challenge = hash('sha256', $salt.random_int(0, self::max()));

        return ['salt' => $salt, 'challenge' => $challenge, 'signature' => self::sign($challenge), 'max' => self::max()];
    }

    /** @return array{text: string, token: string} */
    public static function question(): array
    {
        $a = random_int(2, 9);
        $b = random_int(1, 9);

        return ['text' => "$a + $b", 'token' => Crypt::encryptString(($a + $b).'|'.(time() + self::TTL))];
    }

    public static function passes(Request $request): bool
    {
        return self::solved($request) || self::answered($request);
    }

    protected static function solved(Request $request): bool
    {
        $salt = (string) $request->input('hc_salt');
        $number = (string) $request->input('hc_number');
        $signature = (string) $request->input('hc_sig');
        if ($salt === '' || $signature === '' || ! ctype_digit($number) || strlen($number) > 9) {
            return false;
        }
        $expires = (int) (explode('.', $salt, 2)[1] ?? 0);
        if ($expires < time() || (int) $number > self::max()) {
            return false;
        }
        if (! hash_equals(self::sign(hash('sha256', $salt.$number)), $signature)) {
            return false;
        }

        return Cache::add('hc:'.$signature, 1, self::TTL);   // one message per solved check
    }

    protected static function answered(Request $request): bool
    {
        $token = (string) $request->input('hc_q');
        $answer = trim((string) $request->input('hc_answer'));
        if ($token === '' || $answer === '') {
            return false;
        }
        try {
            [$expected, $expires] = explode('|', Crypt::decryptString($token), 2) + [1 => 0];
        } catch (\Throwable) {
            return false;
        }

        return (int) $expires >= time() && $answer === $expected && Cache::add('hcq:'.sha1($token), 1, self::TTL);
    }

    protected static function sign(string $challenge): string
    {
        return hash_hmac('sha256', $challenge, (string) config('app.key'));
    }
}
