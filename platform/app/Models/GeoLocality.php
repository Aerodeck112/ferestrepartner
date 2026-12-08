<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class GeoLocality extends Model
{
    protected $fillable = ['geo_county_id', 'name', 'slug', 'type', 'lat', 'lng', 'is_served', 'sort'];

    protected $casts = ['lat' => 'float', 'lng' => 'float', 'is_served' => 'bool'];

    public const TYPES = ['municipiu' => 'Municipiu', 'oras' => 'Oraș', 'comuna' => 'Comună', 'sat' => 'Sat'];

    protected static function booted(): void
    {
        static::saving(fn (GeoLocality $l) => $l->slug = $l->slug ?: Str::slug($l->name));
    }

    public function county(): BelongsTo
    {
        return $this->belongsTo(GeoCounty::class, 'geo_county_id');
    }
}
