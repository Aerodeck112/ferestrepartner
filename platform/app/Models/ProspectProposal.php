<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A collaboration proposal for a prospect (brief §15 "generare asistată de propuneri comerciale").
 * draft → pending (sent for approval) → approved / rejected; "sent" only records that someone sent it by hand.
 * The platform never sends it: brief §15 forbids automated unsolicited commercial messages.
 */
class ProspectProposal extends Model
{
    public const STATUSES = ['draft' => 'Ciornă', 'pending' => 'Așteaptă aprobare', 'approved' => 'Aprobată', 'rejected' => 'Respinsă', 'sent' => 'Trimisă (manual)'];

    protected $fillable = ['prospect_id', 'locale', 'subject', 'body', 'status', 'ai_assisted', 'flags', 'review_note', 'created_by',
        'approved_by', 'approved_at', 'sent_by', 'sent_at'];

    protected $casts = ['flags' => 'array', 'ai_assisted' => 'bool', 'approved_at' => 'datetime', 'sent_at' => 'datetime'];

    protected static function booted(): void
    {
        // any change to the text after approval sends it back for approval
        static::saving(function (ProspectProposal $p) {
            if ($p->exists && $p->isDirty(['subject', 'body']) && in_array($p->getOriginal('status'), ['approved', 'pending'], true)) {
                $p->status = 'draft';
                $p->approved_by = null;
                $p->approved_at = null;
            }
        });
    }

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
