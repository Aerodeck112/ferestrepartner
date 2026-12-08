<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/** Key/value settings editable from the admin (company data, integrations, SEO defaults...). */
class Setting extends Model
{
    protected $fillable = ['group', 'key', 'value', 'is_encrypted'];

    protected $casts = ['value' => 'array', 'is_encrypted' => 'bool'];

    public static function get(string $group, string $key, mixed $default = null): mixed
    {
        $all = Cache::rememberForever('fp.settings', fn () => static::all()->keyBy(fn ($s) => $s->group.'.'.$s->key));
        $s = $all->get($group.'.'.$key);
        if (! $s) {
            return $default;
        }
        $v = $s->value['v'] ?? null;

        return $s->is_encrypted && $v ? Crypt::decryptString($v) : ($v ?? $default);
    }

    public static function put(string $group, string $key, mixed $value, bool $encrypt = false): void
    {
        static::updateOrCreate(['group' => $group, 'key' => $key], [
            'value' => ['v' => $encrypt && $value !== null ? Crypt::encryptString((string) $value) : $value],
            'is_encrypted' => $encrypt,
        ]);
        Cache::forget('fp.settings');
    }
}
