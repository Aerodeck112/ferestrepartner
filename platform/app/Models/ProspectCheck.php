<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step in a prospect's verification history. */
class ProspectCheck extends Model
{
    public const UPDATED_AT = null;

    public const KINDS = [
        'found' => 'Găsită la căutare', 'added' => 'Adăugată', 'imported_file' => 'Importată din fișier', 'confirmed' => 'Date confirmate',
        'registry' => 'Verificare ANAF', 'website' => 'Verificare site', 'status' => 'Stare schimbată', 'crm' => 'Importată în CRM',
        'task' => 'Follow-up programat', 'proposal' => 'Propunere', 'list' => 'Listă', 'edited' => 'Modificată',
    ];

    protected $fillable = ['prospect_id', 'user_id', 'kind', 'result', 'summary', 'data'];

    protected $casts = ['data' => 'array'];

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
