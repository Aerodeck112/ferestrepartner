<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Project extends Model
{
    use HasTranslations, SoftDeletes;

    protected $fillable = ['project_category_id', 'status', 'published_at', 'is_featured', 'needs_review', 'locality',
        'county', 'country', 'year', 'lat', 'lng', 'show_on_map', 'cover_media_id', 'sort', 'legacy_source'];

    protected $casts = ['published_at' => 'datetime', 'is_featured' => 'bool', 'needs_review' => 'bool', 'show_on_map' => 'bool'];

    protected static function translationModel(): string
    {
        return ProjectTranslation::class;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProjectCategory::class, 'project_category_id');
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'cover_media_id');
    }

    public function media(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'project_media')->withPivot('sort')->orderByPivot('sort');
    }

    public function coverImage(): ?Media
    {
        return $this->cover ?? $this->media->first();
    }

    public function scopePublished($q)
    {
        return $q->where('status', 'published')->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function url(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return Locales::url(__('routes.portfolio', [], $locale).'/'.$this->t('slug', $locale), $locale);
    }
}
