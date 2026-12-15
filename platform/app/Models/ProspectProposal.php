<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A collaboration proposal for a prospect (brief §15 "generare asistată de propuneri comerciale").
 * draft → pending (sent for approval) → approved / rejected → sent.
 * Nothing goes out without an administrator's approval of that one message (brief §15). Proposals made in the panel
 * are sent by hand; those in the automatic suggestion e-mail are sent by the platform once the administrator presses
 * "Sunt de acord" for that firm (approved_via = email), each with a link to stop further messages.
 */
class ProspectProposal extends Model
{
    public const STATUSES = ['draft' => 'Ciornă', 'pending' => 'Așteaptă aprobare', 'approved' => 'Aprobată', 'rejected' => 'Respinsă', 'sent' => 'Trimisă'];

    protected $fillable = ['prospect_id', 'locale', 'subject', 'body', 'status', 'ai_assisted', 'flags', 'review_note', 'created_by',
        'approved_by', 'approved_at', 'sent_by', 'sent_at', 'digest_id', 'to_email', 'approved_via', 'approved_email', 'send_error'];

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

    public function digest(): BelongsTo
    {
        return $this->belongsTo(ProspectDigest::class, 'digest_id');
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
