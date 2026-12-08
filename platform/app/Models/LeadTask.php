<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A follow-up, call or appointment (measurements, showroom meeting) for someone on the team, with a reminder. */
class LeadTask extends Model
{
    public const TYPES = [
        'call' => 'Apel', 'follow_up' => 'Revenire', 'measurement' => 'Măsurători', 'meeting' => 'Întâlnire / showroom',
        'offer' => 'Pregătire ofertă', 'installation' => 'Montaj', 'other' => 'Altceva',
    ];

    /** Types shown in the calendar sense ("programări"). */
    public const APPOINTMENTS = ['measurement', 'meeting', 'installation'];

    protected $fillable = ['lead_id', 'assigned_to', 'created_by', 'type', 'title', 'notes', 'location', 'due_at', 'done_at', 'reminded_at'];

    protected $casts = ['due_at' => 'datetime', 'done_at' => 'datetime', 'reminded_at' => 'datetime'];

    protected static function booted(): void
    {
        // moving the date re-arms the reminder
        static::saving(function (LeadTask $t) {
            if ($t->isDirty('due_at') && $t->exists) {
                $t->reminded_at = null;
            }
        });
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereNull('done_at');
    }

    public function isOverdue(): bool
    {
        return ! $this->done_at && $this->due_at->isPast();
    }
}
