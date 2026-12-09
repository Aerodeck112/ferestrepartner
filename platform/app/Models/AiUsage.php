<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One request to an AI provider: tokens and the ESTIMATED cost (prices from Admin › Partner AI › Setări). */
class AiUsage extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ai_usage';

    public const FEATURES = ['assistant' => 'Asistent site', 'proposal' => 'Propunere B2B', 'translation' => 'Traducere', 'geo_draft' => 'Ciornă pagină locală',
        'meta' => 'Descriere Google', 'test' => 'Test conexiune'];

    protected $fillable = ['feature', 'provider', 'model', 'ai_conversation_id', 'input_tokens', 'output_tokens', 'cache_read_tokens',
        'cache_write_tokens', 'cost', 'latency_ms', 'ok', 'error'];

    protected $casts = ['cost' => 'decimal:5', 'ok' => 'bool'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }
}
