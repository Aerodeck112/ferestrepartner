<?php

namespace App\Models;

use App\Support\Translations;
use Illuminate\Database\Eloquent\Model;

/** Technical dictionary entry: the Romanian term and its equivalent used by the trade in each language. */
class TranslationTerm extends Model
{
    protected $fillable = ['term', 'translations', 'do_not_translate', 'status', 'notes'];

    protected $casts = ['translations' => 'array', 'do_not_translate' => 'bool'];

    public const STATUSES = ['proposed' => 'Propus (de verificat)', 'approved' => 'Aprobat'];

    protected static function booted(): void
    {
        static::saving(fn (TranslationTerm $t) => $t->term = trim($t->term));
        static::saved(fn () => Translations::flushTerms());
        static::deleted(fn () => Translations::flushTerms());
    }
}
