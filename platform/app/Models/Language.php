<?php

namespace App\Models;

use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;

class Language extends Model
{
    protected $fillable = ['code', 'name', 'native_name', 'hreflang', 'url_prefix', 'is_default', 'is_active', 'sort'];

    protected $casts = ['is_default' => 'bool', 'is_active' => 'bool'];

    protected static function booted(): void
    {
        static::saved(fn () => Locales::flush());
        static::deleted(fn () => Locales::flush());
    }
}
