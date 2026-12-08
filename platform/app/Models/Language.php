<?php

namespace App\Models;

use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;

class Language extends Model
{
    protected $fillable = ['code', 'name', 'native_name', 'hreflang', 'url_prefix', 'is_default', 'is_active', 'sort'];

    protected $casts = ['is_default' => 'bool', 'is_active' => 'bool'];

    /** Reasons the language cannot be shown on the site yet (blocking). */
    public function activationProblems(): array
    {
        $problems = [];
        $home = PageTranslation::where('locale', $this->code)->where('status', '!=', 'draft')
            ->whereHas('page', fn ($q) => $q->where('template', 'home')->where('status', 'published'))->exists();
        if (! $home) {
            $problems[] = 'prima pagină nu are încă o versiune publicabilă în această limbă';
        }

        return $problems;
    }

    public function publicPages(): int
    {
        return PageTranslation::where('locale', $this->code)->where('status', '!=', 'draft')
            ->whereHas('page', fn ($q) => $q->where('status', 'published'))->count();
    }

    protected static function booted(): void
    {
        static::saved(fn () => Locales::flush());
        static::deleted(fn () => Locales::flush());
    }
}
