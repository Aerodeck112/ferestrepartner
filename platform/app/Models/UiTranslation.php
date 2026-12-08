<?php

namespace App\Models;

use App\Support\UiStrings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Admin override of an interface text (lang/<locale>/<group>.php key). Survives updates: code files are not edited. */
class UiTranslation extends Model
{
    protected $fillable = ['locale', 'group', 'key', 'value', 'updated_by'];

    protected static function booted(): void
    {
        static::saved(fn (UiTranslation $t) => UiStrings::flush($t->locale));
        static::deleted(fn (UiTranslation $t) => UiStrings::flush($t->locale));
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
