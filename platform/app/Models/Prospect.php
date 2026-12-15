<?php

namespace App\Models;

use App\Support\Configurator;
use App\Support\CrmLink;
use App\Support\Prospecting;
use App\Support\ProspectScore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A firm that could become a partner (brief §15). Kept apart from the CRM until someone imports it.
 * Rows found through Google keep Google's text only until a person confirms it (google_content) or the retention ends.
 */
class Prospect extends Model
{
    protected $fillable = ['name', 'category', 'country', 'county', 'city', 'address', 'website', 'phone', 'email', 'email_source_url', 'email_checked_at', 'cui', 'activity', 'caen',
        'size', 'project_types', 'source', 'source_ref', 'source_url', 'source_note', 'google_content', 'google_expires_at', 'business_status',
        'registry_status', 'verified_at', 'verified_by', 'verified_source', 'reason', 'status', 'rejected_reason', 'company_id',
        'assigned_to', 'created_by', 'notes'];

    protected $casts = ['project_types' => 'array', 'score_reasons' => 'array', 'google_content' => 'bool',
        'google_expires_at' => 'datetime', 'verified_at' => 'datetime', 'email_checked_at' => 'datetime', 'score' => 'integer'];

    protected $attributes = ['country' => 'RO', 'status' => 'new', 'source' => 'manual'];

    protected static function booted(): void
    {
        static::saving(function (Prospect $p) {
            $p->name = trim($p->name);
            $p->name_key = CrmLink::companyKey($p->name);
            $p->country = strtoupper($p->country ?: 'RO');
            $p->website = Prospecting::normalizeUrl($p->website);
            $p->domain = Prospecting::domainOf($p->website);
            $p->county = $p->country === 'RO' ? Prospecting::county($p->county) : $p->county;
            $p->cui = filled($p->cui) ? strtoupper(preg_replace('/^RO|\s+/i', '', $p->cui)) : null;
            $p->email = filled($p->email) ? mb_strtolower(trim($p->email)) : null;
            if (! $p->google_content) {
                $p->google_expires_at = null;
            }
            [$p->score, $p->score_reasons] = ProspectScore::compute($p);
            $p->relevance = ProspectScore::relevance($p->score);
        });
    }

    public function checks(): HasMany
    {
        return $this->hasMany(ProspectCheck::class)->latest('id');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(ProspectProposal::class)->latest('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(LeadTask::class)->orderByRaw('done_at is not null')->orderBy('due_at');
    }

    public function lists(): BelongsToMany
    {
        return $this->belongsToMany(ProspectList::class, 'prospect_list_items')->withPivot('added_by', 'created_at');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', ['new', 'qualified']);
    }

    public function categoryLabel(): string
    {
        return Prospecting::CATEGORIES[$this->category]['label'] ?? $this->category;
    }

    public function place(): string
    {
        return implode(', ', array_filter([$this->city, $this->county && $this->country === 'RO' ? 'jud. '.$this->county : $this->county,
            $this->country !== 'RO' ? Configurator::countryName($this->country, 'ro') : null]));
    }

    /** Write an entry in the verification history. */
    public function log(string $kind, string $summary, string $result = 'info', ?array $data = null): ProspectCheck
    {
        return $this->checks()->create(['kind' => $kind, 'summary' => mb_substr($summary, 0, 500), 'result' => $result,
            'data' => $data, 'user_id' => auth()->id()]);
    }

    /** A person confirmed name, place and contact details on an official source: the record is the team's own from now on. */
    public function confirm(string $source, ?array $values = null): void
    {
        $this->fill($values ?? []);
        $this->forceFill(['google_content' => false, 'google_expires_at' => null, 'verified_at' => now(), 'verified_by' => auth()->id(),
            'verified_source' => mb_substr($source, 0, 190)])->save();
        $this->log('confirmed', 'Date confirmate pe: '.$source, 'ok');
    }
}
