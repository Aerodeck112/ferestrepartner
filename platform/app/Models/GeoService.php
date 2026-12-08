<?php

namespace App\Models;

use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A service offered in an area (brief §20 list), linked to the product page that describes it. */
class GeoService extends Model
{
    protected $fillable = ['names', 'slugs', 'page_id', 'is_active', 'sort'];

    protected $casts = ['names' => 'array', 'slugs' => 'array', 'is_active' => 'bool'];

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function name(?string $locale = null): ?string
    {
        return $this->names[$locale ?? app()->getLocale()] ?? null;
    }

    public function slug(?string $locale = null): ?string
    {
        return $this->slugs[$locale ?? app()->getLocale()] ?? null;
    }

    public function label(): string
    {
        return $this->names[Locales::default()] ?? '#'.$this->id;
    }
}
