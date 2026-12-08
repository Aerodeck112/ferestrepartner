<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Kalnoy\Nestedset\NodeTrait;

/** Unlimited-depth product/service tree (nested set). Drives the mega-menu and the catalog. */
class Category extends Model
{
    use HasTranslations, NodeTrait;

    protected $fillable = ['parent_id', 'status', 'is_indexable', 'show_in_menu', 'sort', 'image_media_id', 'page_id'];

    protected $casts = ['is_indexable' => 'bool', 'show_in_menu' => 'bool'];

    protected static function translationModel(): string
    {
        return CategoryTranslation::class;
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_media_id');
    }

    public function label(?string $locale = null): string
    {
        $t = $this->translation($locale);

        return (string) ($t?->menu_label ?: $t?->name);
    }

    public function url(?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $path = $this->page?->translation($locale)?->path;

        return $path === null ? null : \App\Support\Locales::url($path, $locale);
    }
}
