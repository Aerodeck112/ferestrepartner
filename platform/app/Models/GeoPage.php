<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Support\GeoSeo;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Local landing page: county, optionally a locality and/or a service. Public only when published; indexable only
 * when the editor wants it AND the quality checks pass (brief §21: thin pages stay unpublished or noindex).
 */
class GeoPage extends Model
{
    use HasTranslations, SoftDeletes;

    protected $fillable = ['geo_county_id', 'geo_locality_id', 'geo_service_id', 'status', 'is_indexable', 'hero_media_id', 'published_at'];

    protected $casts = ['is_indexable' => 'bool', 'published_at' => 'datetime'];

    protected static function translationModel(): string
    {
        return GeoPageTranslation::class;
    }

    protected static function booted(): void
    {
        static::saving(function (GeoPage $p) {
            if ($p->status === 'published' && ! $p->published_at) {
                $p->published_at = now();
            }
        });
    }

    public function county(): BelongsTo
    {
        return $this->belongsTo(GeoCounty::class, 'geo_county_id');
    }

    public function locality(): BelongsTo
    {
        return $this->belongsTo(GeoLocality::class, 'geo_locality_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(GeoService::class, 'geo_service_id');
    }

    public function hero(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'hero_media_id');
    }

    public function scopePublished($q)
    {
        return $q->where('status', 'published');
    }

    /** Path inside a language, without the language prefix; null when the service has no slug in that language. */
    public function path(?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $parts = [__('routes.areas', [], $locale), $this->county->slug];
        if ($this->locality) {
            $parts[] = $this->locality->slug;
        }
        if ($this->service) {
            if (! $slug = $this->service->slug($locale)) {
                return null;
            }
            $parts[] = $slug;
        }

        return implode('/', $parts);
    }

    public function url(?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $path = $this->path($locale);

        return $path === null ? null : Locales::url($path, $locale);
    }

    /** Area name as used in sentences: "Târgu Mureș", "județul Mureș". */
    public function placeName(): string
    {
        return $this->locality?->name ?? ($this->county->code === 'B' ? 'București' : 'județul '.$this->county->name);
    }

    public function qualityIssues(?string $locale = null): array
    {
        return GeoSeo::qualityIssues($this, $locale ?? Locales::default());
    }

    public function isIndexable(?string $locale = null): bool
    {
        return $this->status === 'published' && $this->is_indexable && $this->qualityIssues($locale) === [];
    }
}
