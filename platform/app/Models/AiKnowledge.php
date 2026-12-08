<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Approved knowledge for Partner AI (FAQ, technical sheets, catalog text, policies) entered by the team. */
class AiKnowledge extends Model
{
    protected $table = 'ai_knowledge';

    public const KINDS = ['faq' => 'Întrebare frecventă', 'technical' => 'Fișă tehnică', 'catalog' => 'Catalog', 'policy' => 'Politică / condiții', 'other' => 'Altele'];

    protected $fillable = ['kind', 'locale', 'title', 'body', 'url', 'is_active', 'approved_by', 'approved_at'];

    protected $casts = ['is_active' => 'bool', 'approved_at' => 'datetime'];

    protected static function booted(): void
    {
        // a changed text must be approved again before the assistant uses it
        static::saving(function (AiKnowledge $k) {
            if ($k->exists && $k->isDirty(['title', 'body', 'url', 'locale']) && ! $k->isDirty('approved_at')) {
                $k->approved_at = null;
                $k->approved_by = null;
            }
        });
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
