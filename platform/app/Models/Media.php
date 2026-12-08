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

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
