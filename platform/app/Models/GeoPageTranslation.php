<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GeoPageTranslation extends Model
{
    protected $fillable = ['geo_page_id', 'locale', 'title', 'intro', 'blocks', 'travel_info', 'faq', 'meta_title', 'meta_description'];

    protected $casts = ['blocks' => 'array', 'faq' => 'array'];

    public function geoPage(): BelongsTo
    {
        return $this->belongsTo(GeoPage::class);
    }
}
