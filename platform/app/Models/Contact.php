<?php

namespace App\Models;

use App\Support\CrmLink;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A person (brief §13 "Contacte"): every request from the same e-mail or phone lands on the same contact, so the team sees
 * the whole history. Created automatically from the site forms; can also be added by hand.
 */
class Contact extends Model
{
    use SoftDeletes;

    protected $fillable = ['company_id', 'name', 'position', 'email', 'phone', 'client_type', 'city', 'county', 'country', 'locale',
        'preferred_contact', 'marketing_consent_at', 'marketing_consent_text', 'tags', 'notes', 'assigned_to'];

    protected $casts = ['tags' => 'array', 'marketing_consent_at' => 'datetime'];

    protected $attributes = ['locale' => 'ro'];

    protected static function booted(): void
    {
        static::saving(function (Contact $c) {
            $c->email = filled($c->email) ? mb_strtolower(trim($c->email)) : null;
            $c->phone_key = CrmLink::phoneKey($c->phone);
        });
        // GDPR erasure of a person: their requests (with files), tasks and communications go too
        static::forceDeleting(function (Contact $c) {
            $c->leads()->withTrashed()->get()->each->forceDelete();
        });
    }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }
    public function leads(): HasMany { return $this->hasMany(Lead::class)->latest(); }
    public function opportunities(): HasMany { return $this->hasMany(Opportunity::class)->latest(); }
    public function projects(): HasMany { return $this->hasMany(CrmProject::class)->latest(); }
    public function communications(): HasMany { return $this->hasMany(Communication::class)->latest('occurred_at')->orderByDesc('id'); }
    public function tasks(): HasMany { return $this->hasMany(LeadTask::class)->orderByRaw('done_at is not null')->orderBy('due_at'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }

    /** Nothing links to this contact any more (safe to erase when it is old). */
    public function isOrphan(): bool
    {
        return ! $this->leads()->withTrashed()->exists() && ! $this->opportunities()->exists() && ! $this->projects()->exists();
    }
}
