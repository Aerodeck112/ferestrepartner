<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    protected $fillable = ['disk', 'path', 'folder', 'original_name', 'mime', 'size', 'width', 'height', 'sha256',
        'alt', 'caption', 'variants', 'legacy_url', 'legacy_wp_id', 'rights'];

    protected $casts = ['alt' => 'array', 'caption' => 'array', 'variants' => 'array'];

    public function url(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }

    public function altText(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return (string) ($this->alt[$locale] ?? $this->alt['ro'] ?? '');
    }

    /** srcset for a format ("webp"|"avif"), largest last. */
    public function srcset(string $format): ?string
    {
        $v = $this->variants[$format] ?? null;
        if (! $v) {
            return null;
        }
        ksort($v, SORT_NUMERIC);
        $disk = Storage::disk($this->disk);

        return collect($v)->map(fn ($path, $w) => $disk->url($path).' '.$w.'w')->implode(', ');
    }

    /** Best small file to use as a plain <img src> (largest webp <= 1280, else original). */
    public function fallbackUrl(int $max = 1280): string
    {
        $v = $this->variants['webp'] ?? [];
        $best = collect($v)->filter(fn ($p, $w) => (int) $w <= $max)->sortKeys()->last();

        return $best ? Storage::disk($this->disk)->url($best) : $this->url();
    }

    /** Alt text the importer derived from a file name ("Untitled design …", "IMG 001", hashes) or the generic brand name. */
    public const WEAK_ALT_REGEX = '(untitled|whatsapp|blob|download|screenshot|^img|^image[0-9 ]|^picture[0-9]|^dsc|^photo|^foto|^[0-9a-f]{6,}|^[0-9 ._()-]+$|^[0-9]+[ _-]?img|^ferestre partner$|^[a-z]{1,3}[ _-]?[0-9]+$|^r[0-9]|[.][0-9a-f]{6,})';

    public function scopeNeedsAlt($query)
    {
        return $query->where(fn ($q) => $q->whereNull('alt')
            ->orWhereRaw("coalesce(json_unquote(json_extract(alt, '$.ro')), '') = ''")
            ->orWhereRaw("lower(json_unquote(json_extract(alt, '$.ro'))) regexp ?", [self::WEAK_ALT_REGEX]));
    }

    public static function isWeakAlt(?string $alt): bool
    {
        $alt = mb_strtolower(trim((string) $alt));

        return $alt === '' || preg_match('/'.self::WEAK_ALT_REGEX.'/u', $alt) === 1;
    }

    public function hasWeakAlt(): bool
    {
        return self::isWeakAlt($this->alt['ro'] ?? null);
    }

    /** Alt text safe to publish: the language's own text, else Romanian, never a file-name-like one ('' = let the caller decide). */
    public function publicAlt(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        foreach ([$this->alt[$locale] ?? null, $this->alt['ro'] ?? null] as $a) {
            if (! self::isWeakAlt($a)) {
                return trim($a);
            }
        }

        return '';
    }

    public function captionText(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return trim((string) ($this->caption[$locale] ?? $this->caption['ro'] ?? ''));
    }

    protected static function booted(): void
    {
        static::deleted(function (Media $m) { // original + every generated variant
            $disk = \Illuminate\Support\Facades\Storage::disk($m->disk);
            $disk->delete(array_merge([$m->path], \Illuminate\Support\Arr::flatten($m->variants ?? [])));
        });
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
