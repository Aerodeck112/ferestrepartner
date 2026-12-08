<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Page extends Model
{
    use HasTranslations, SoftDeletes;

    protected $fillable = ['parent_id', 'template', 'status', 'published_at', 'is_indexable', 'in_sitemap', 'sort',
        'hero_media_id', 'legacy_wp_id', 'legacy_path'];

    protected $casts = ['published_at' => 'datetime', 'is_indexable' => 'bool', 'in_sitemap' => 'bool'];

    protected static function translationModel(): string
    {
        return PageTranslation::class;
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Page::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Page::class, 'parent_id')->orderBy('sort');
    }

    public function hero(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'hero_media_id');
    }

    public function scopePublished($q)
    {
        return $q->where('status', 'published')->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    /** URL in $locale when that translation is public, otherwise the default-language URL (never a 404 link). */
    public function publicUrl(?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $all = $this->relationLoaded('translations') ? $this->translations : $this->translations()->get();
        $t = $all->first(fn ($x) => $x->locale === $locale && $x->isPublic()) ?? $all->firstWhere('locale', \App\Support\Locales::default());

        return $t ? \App\Support\Locales::url($t->path, $t->locale) : null;
    }
}
