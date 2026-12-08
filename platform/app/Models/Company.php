<?php

namespace App\Models;

use App\Support\CrmLink;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A firm the team works with: client company, builder, architect office, developer, distributor (brief §13 "Companii"). */
class Company extends Model
{
    use SoftDeletes;

    public const KINDS = [
        'company' => 'Companie (client final)', 'builder' => 'Constructor', 'architect' => 'Birou de arhitectură / proiectare',
        'developer' => 'Dezvoltator imobiliar', 'distributor' => 'Distribuitor / revânzător', 'international' => 'Partener internațional',
        'public' => 'Instituție publică', 'other' => 'Altele',
    ];

    protected $fillable = ['name', 'kind', 'cui', 'reg_com', 'email', 'phone', 'website', 'address', 'city', 'county', 'country', 'tags', 'notes', 'assigned_to'];

    protected $casts = ['tags' => 'array'];

    protected $attributes = ['kind' => 'company'];

    protected static function booted(): void
    {
        static::saving(function (Company $c) {
            $c->name_key = CrmLink::companyKey($c->name);
            $c->cui = filled($c->cui) ? strtoupper(preg_replace('/\s+/', '', $c->cui)) : null;
        });
    }

    public function contacts(): HasMany { return $this->hasMany(Contact::class)->orderBy('name'); }
    public function leads(): HasMany { return $this->hasMany(Lead::class)->latest(); }
    public function opportunities(): HasMany { return $this->hasMany(Opportunity::class)->latest(); }
    public function projects(): HasMany { return $this->hasMany(CrmProject::class)->latest(); }
    public function communications(): HasMany { return $this->hasMany(Communication::class)->latest('occurred_at')->orderByDesc('id'); }
    public function tasks(): HasMany { return $this->hasMany(LeadTask::class)->orderByRaw('done_at is not null')->orderBy('due_at'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
}
