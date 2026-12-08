<?php

namespace App\Models;

use App\Support\Locales;
use App\Support\Translations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PageTranslation extends Model
{
    protected $fillable = ['page_id', 'locale', 'title', 'slug', 'path', 'excerpt', 'blocks', 'meta_title',
        'meta_description', 'og_media_id', 'status', 'source_hash', 'reviewed_by', 'reviewed_at'];

    protected $casts = ['blocks' => 'array', 'reviewed_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saving(function (PageTranslation $t) {
            $t->content_hash = Translations::hashOf($t->attributesToArray());
            if ($t->locale === Locales::default()) {
                $t->status = 'approved';

                return;
            }
            $t->status ??= 'review';
            // a translation that is (re)written now is written against the current Romanian text
            if (! $t->isDirty('source_hash') && (! $t->exists || $t->isDirty(Translations::CONTENT_FIELDS))) {
                $t->source_hash = static::where('page_id', $t->page_id)->where('locale', Locales::default())->value('content_hash');
            }
            if ($t->isDirty('status')) {
                $approved = $t->status === 'approved';
                $t->reviewed_by = $approved ? (auth()->id() ?? $t->reviewed_by) : null;
                $t->reviewed_at = $approved ? now() : null;
            }
        });
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Draft translations exist only in the admin. */
    public function isPublic(): bool
    {
        return $this->status !== 'draft';
    }

    public function scopePublic($q)
    {
        return $q->where('status', '!=', 'draft');
    }
}
