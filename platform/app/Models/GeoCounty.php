<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** County (or Bucharest) with the coverage the company offers there. */
class GeoCounty extends Model
{
    protected $fillable = ['code', 'name', 'slug', 'region', 'seat', 'lat', 'lng', 'coverage', 'notes'];

    protected $casts = ['lat' => 'float', 'lng' => 'float'];

    /** What the company says about an area. Commercial terms are always confirmed individually (brief §17). */
    public const COVERAGE = [
        'local' => 'Zonă principală (showroom, echipă proprie)',
        'regular' => 'Proiecte frecvente',
        'on_request' => 'Proiecte analizate la cerere',
        'none' => 'Nu lucrăm momentan',
    ];

    public function localities(): HasMany
    {
        return $this->hasMany(GeoLocality::class)->orderBy('sort')->orderBy('name');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(GeoPage::class);
    }

    public function label(): string
    {
        return $this->code === 'B' ? 'Municipiul București' : 'Județul '.$this->name;
    }
}
