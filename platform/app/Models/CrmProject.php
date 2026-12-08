<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Execution project after a signed contract (brief §13 "Proiecte"): measurements → production → installation.
 * Not the same as the portfolio projects shown on the site (App\Models\Project).
 */
class CrmProject extends Model
{
    use SoftDeletes;

    public const STATUSES = [
        'planning' => 'Planificare', 'measurements' => 'Măsurători', 'production' => 'Producție', 'delivery' => 'Livrare',
        'installation' => 'Montaj', 'completed' => 'Finalizat', 'on_hold' => 'În așteptare', 'cancelled' => 'Anulat',
    ];

    public const ACTIVE = ['planning', 'measurements', 'production', 'delivery', 'installation'];

    protected $fillable = ['name', 'contact_id', 'company_id', 'lead_id', 'opportunity_id', 'status', 'address', 'city', 'county', 'country',
        'value', 'starts_on', 'installation_on', 'completed_on', 'notes', 'assigned_to'];

    protected $casts = ['value' => 'decimal:2', 'starts_on' => 'date', 'installation_on' => 'date', 'completed_on' => 'date'];

    protected $attributes = ['status' => 'planning'];

    protected static function booted(): void
    {
        static::creating(fn (CrmProject $p) => $p->company_id ??= $p->contact?->company_id);
        static::saving(function (CrmProject $p) {
            if ($p->isDirty('status') && $p->status === 'completed') {
                $p->completed_on ??= now('Europe/Bucharest')->toDateString();
            }
        });
        static::created(function (CrmProject $p) {
            $p->forceFill(['reference' => sprintf('PR-%s-%04d', $p->created_at->format('Y'), $p->id)])->saveQuietly();
        });
    }

    public function contact(): BelongsTo { return $this->belongsTo(Contact::class); }
    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function lead(): BelongsTo { return $this->belongsTo(Lead::class); }
    public function opportunity(): BelongsTo { return $this->belongsTo(Opportunity::class); }
    public function communications(): HasMany { return $this->hasMany(Communication::class)->latest('occurred_at')->orderByDesc('id'); }
    public function tasks(): HasMany { return $this->hasMany(LeadTask::class)->orderByRaw('done_at is not null')->orderBy('due_at'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }

    /** Project started from a request: copies who, where and the estimated value. */
    public static function fromLead(Lead $lead, array $over = []): self
    {
        return self::create(array_merge([
            'name' => trim(($lead->company ?: $lead->name).($lead->city ? ' – '.$lead->city : '')),
            'contact_id' => $lead->contact_id, 'company_id' => $lead->company_id, 'lead_id' => $lead->id,
            'city' => $lead->city, 'county' => $lead->county, 'country' => $lead->country,
            'value' => $lead->estimated_value, 'assigned_to' => $lead->assigned_to,
        ], $over));
    }
}
