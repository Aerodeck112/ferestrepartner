<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * B2B opportunity (brief §13 "Oportunități B2B"): longer sales with firms — a builder's next site, a framework agreement,
 * a tender, an architect who specifies our systems. Separate from the request pipeline; values are the team's estimate.
 */
class Opportunity extends Model
{
    use SoftDeletes;

    public const STAGES = [
        'identified' => 'Identificată', 'contacted' => 'Contactată', 'meeting' => 'Întâlnire / prezentare',
        'proposal' => 'Propunere transmisă', 'negotiation' => 'Negociere', 'won' => 'Câștigată', 'lost' => 'Pierdută',
    ];

    /** Default chance per stage (%); the team can override it. */
    public const PROBABILITY = ['identified' => 10, 'contacted' => 20, 'meeting' => 40, 'proposal' => 60, 'negotiation' => 80, 'won' => 100, 'lost' => 0];

    public const OPEN = ['identified', 'contacted', 'meeting', 'proposal', 'negotiation'];

    public const KINDS = [
        'project' => 'Proiect concret', 'framework' => 'Colaborare recurentă / acord-cadru', 'tender' => 'Licitație',
        'partnership' => 'Prescriere (arhitect / proiectant)', 'reseller' => 'Distribuție / revânzare', 'other' => 'Altele',
    ];

    protected $fillable = ['title', 'company_id', 'contact_id', 'lead_id', 'kind', 'stage', 'value', 'probability', 'expected_close_on',
        'next_step', 'lost_reason', 'notes', 'assigned_to', 'closed_at'];

    protected $casts = ['value' => 'decimal:2', 'expected_close_on' => 'date', 'closed_at' => 'datetime', 'probability' => 'integer'];

    protected $attributes = ['stage' => 'identified', 'kind' => 'project'];

    protected static function booted(): void
    {
        static::creating(fn (Opportunity $o) => $o->company_id ??= $o->contact?->company_id);
        static::saving(function (Opportunity $o) {
            if ($o->probability === null || ($o->isDirty('stage') && ! $o->isDirty('probability')) || in_array($o->stage, ['won', 'lost'], true)) {
                $o->probability = self::PROBABILITY[$o->stage] ?? null; // stage default unless the team set it in the same save
            }
            $closed = in_array($o->stage, ['won', 'lost'], true);
            $o->closed_at = $closed ? ($o->closed_at ?? now()) : null;
            $o->lost_reason = $o->stage === 'lost' ? ($o->lost_reason ?: 'other') : null;
        });
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function contact(): BelongsTo { return $this->belongsTo(Contact::class); }
    public function lead(): BelongsTo { return $this->belongsTo(Lead::class); }
    public function projects(): HasMany { return $this->hasMany(CrmProject::class)->latest(); }
    public function communications(): HasMany { return $this->hasMany(Communication::class)->latest('occurred_at')->orderByDesc('id'); }
    public function tasks(): HasMany { return $this->hasMany(LeadTask::class)->orderByRaw('done_at is not null')->orderBy('due_at'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }

    public function weighted(): float
    {
        return round((float) $this->value * ($this->probability ?? 0) / 100, 2);
    }
}
