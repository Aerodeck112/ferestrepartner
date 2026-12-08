<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A visitor's conversation with Partner AI. Kept for the retention period set in the AI settings (GDPR). */
class AiConversation extends Model
{
    public const STATUSES = ['open' => 'În desfășurare', 'quote' => 'Cerere de ofertă trimisă', 'handoff' => 'Transferată echipei', 'closed' => 'Închisă'];

    protected $fillable = ['token', 'locale', 'ip_hash', 'page', 'status', 'lead_id', 'messages', 'input_tokens', 'output_tokens',
        'cost', 'flagged', 'draft', 'last_message_at'];

    protected $casts = ['cost' => 'decimal:5', 'flagged' => 'bool', 'draft' => 'array', 'last_message_at' => 'datetime'];

    public function items(): HasMany
    {
        return $this->hasMany(AiMessage::class)->orderBy('id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** Plain-text transcript for the CRM (what the visitor and the assistant wrote). */
    public function transcript(): string
    {
        return $this->items->where('role', '!=', 'event')
            ->map(fn (AiMessage $m) => ($m->role === 'user' ? 'Vizitator' : 'Partner AI').': '.$m->content)
            ->implode("\n\n");
    }
}
