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

    protected $fillable = ['lead_id', 'contact_id', 'company_id', 'opportunity_id', 'crm_project_id', 'prospect_id', 'assigned_to', 'created_by', 'type', 'title', 'notes', 'location', 'due_at', 'done_at', 'reminded_at'];

    protected $casts = ['due_at' => 'datetime', 'done_at' => 'datetime', 'reminded_at' => 'datetime'];

    protected static function booted(): void
    {
        // moving the date re-arms the reminder
        static::saving(function (LeadTask $t) {
            if ($t->isDirty('due_at') && $t->exists) {
                $t->reminded_at = null;
            }
            // the person and the firm follow the record the task was made for
            if ($t->prospect?->company_id) {
                $t->company_id ??= $t->prospect->company_id;
            }
            foreach ([$t->lead, $t->opportunity, $t->project] as $parent) {
                if ($parent) {
                    $t->contact_id ??= $parent->contact_id;
                    $t->company_id ??= $parent->company_id;
                }
            }
        });
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(CrmProject::class, 'crm_project_id');
    }

    /** What the task is about, for lists and the calendar: [label, admin url]. */
    public function about(): ?array
    {
        $u = fn (string $resource, $m) => $resource::getUrl('view', ['record' => $m]);
        $res = 'App\\Filament\\Resources\\';

        return match (true) {
            (bool) $this->lead => [$this->lead->reference.' · '.$this->lead->name, $u($res.'Leads\\LeadResource', $this->lead)],
            (bool) $this->project => [$this->project->reference.' · '.$this->project->name, $u($res.'CrmProjects\\CrmProjectResource', $this->project)],
            (bool) $this->opportunity => [$this->opportunity->title, $u($res.'Opportunities\\OpportunityResource', $this->opportunity)],
            (bool) $this->contact => [$this->contact->name, $u($res.'Contacts\\ContactResource', $this->contact)],
            (bool) $this->company => [$this->company->name, $u($res.'Companies\\CompanyResource', $this->company)],
            (bool) $this->prospect => ['Prospect · '.$this->prospect->name, $u($res.'Prospects\\ProspectResource', $this->prospect)],
            default => null,
        };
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
