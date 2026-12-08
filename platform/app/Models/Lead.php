<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use SoftDeletes;

    public const STATUSES = [
        'new' => 'Nouă', 'contacted' => 'Contactat', 'qualified' => 'Calificată', 'offer_sent' => 'Ofertă trimisă',
        'won' => 'Câștigată', 'lost' => 'Pierdută', 'spam' => 'Spam',
    ];

    /** Option keys are stable (stored); labels are translated in lang/{locale}/forms.php. */
    public const PRODUCTS = ['pvc_windows', 'alu_windows', 'entrance_doors', 'sliding_doors', 'shading', 'glass_partitions', 'automation_fire', 'other'];

    public const SERVICES = ['consulting', 'measurements', 'transport', 'dismantling', 'installation'];

    public const PROJECT_TYPES = ['new_build', 'renovation', 'replacement', 'commercial', 'other'];

    public const SUBJECTS = ['products', 'showroom', 'measure_install', 'service', 'partnership', 'other'];

    public const CONTACT_METHODS = ['phone', 'whatsapp', 'email'];

    protected $attributes = ['status' => 'new', 'locale' => 'ro'];

    public const TYPES = ['contact' => 'Contact', 'quote' => 'Ofertă', 'configurator' => 'Configurator'];

    protected $fillable = ['reference', 'client_type', 'country', 'timeline', 'items', 'fingerprint', 'type', 'status', 'locale', 'name', 'email', 'phone', 'company', 'preferred_contact', 'subject',
        'message', 'products', 'services', 'project_type', 'openings', 'city', 'county', 'source_page', 'referrer', 'utm',
        'ip_hash', 'user_agent', 'consent_at', 'consent_text', 'assigned_to', 'estimated_value', 'first_contacted_at', 'closed_at'];

    protected $casts = ['items' => 'array', 'products' => 'array', 'services' => 'array', 'utm' => 'array', 'consent_at' => 'datetime',
        'first_contacted_at' => 'datetime', 'closed_at' => 'datetime', 'estimated_value' => 'decimal:2'];

    protected static function booted(): void
    {
        // DB cascades would skip LeadFile::deleting, so remove the stored files explicitly (GDPR erasure)
        static::forceDeleting(fn (Lead $lead) => $lead->files->each->delete());
        // unique request number given to the client: FP-2026-00042
        static::created(function (Lead $lead) {
            if (! $lead->reference) {
                $lead->forceFill(['reference' => sprintf('FP-%s-%05d', $lead->created_at?->format('Y') ?? date('Y'), $lead->id)])->saveQuietly();
            }
        });
    }

    public function files(): HasMany
    {
        return $this->hasMany(LeadFile::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class)->latest();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** Romanian label of a stored option key, for the admin. */
    public static function label(string $group, ?string $key): ?string
    {
        return $key === null ? null : trans("forms.options.$group.$key", [], 'ro');
    }

    /** Label/value rows of what the visitor sent, translated into $locale (e-mails, admin). */
    public function summary(string $locale): array
    {
        $t = fn (string $k, array $r = []) => trans('forms.'.$k, $r, $locale);
        $opt = fn (string $g, $keys) => collect((array) $keys)->map(fn ($k) => $t("options.$g.$k"))->implode(', ');
        $rows = [
            [$t('name'), $this->name], [$t('email'), $this->email], [$t('phone'), $this->phone], [$t('company'), $this->company],
        ];
        $c = fn (string $k) => trans('configurator.'.$k, [], $locale);
        if ($this->type === 'contact') {
            $rows[] = [$t('subject'), $this->subject ? $t("options.subjects.{$this->subject}") : null];
            $rows[] = [$t('message'), $this->message];
        } elseif ($this->type === 'configurator') {
            $rows[] = [$c('client_type'), $this->client_type ? $c("options.client_types.{$this->client_type}") : null];
            $rows[] = [$t('project_type'), $this->project_type ? $t("options.project_types.{$this->project_type}") : null];
            foreach (array_values($this->items ?? []) as $i => $item) {
                $rows[] = [trans('configurator.item_n', ['n' => $i + 1], $locale), \App\Support\Configurator::describe($item, $locale)];
            }
            $rows[] = [$t('city'), trim($this->city.($this->county ? ', '.$this->county : '').($this->country && $this->country !== 'RO' ? ', '.\App\Support\Configurator::countryName($this->country, $locale) : ''), ', ')];
            $rows[] = [$c('services'), $opt('services', $this->services)];
            $rows[] = [$c('timeline'), $this->timeline ? $c("options.timelines.{$this->timeline}") : null];
            $rows[] = [$t('details'), $this->message];
            $rows[] = [$t('preferred_contact'), $this->preferred_contact ? $t("options.contact_methods.{$this->preferred_contact}") : null];
            $rows[] = [$t('files'), $this->files()->count() ?: null];
        } else {
            $rows[] = [$t('steps.0'), $opt('products', $this->products)];
            $rows[] = [$t('project_type'), $this->project_type ? $t("options.project_types.{$this->project_type}") : null];
            $rows[] = [$t('openings'), $this->openings];
            $rows[] = [$t('city'), trim($this->city.($this->county ? ', '.$this->county : ''), ', ')];
            $rows[] = [$t('services'), $opt('services', $this->services)];
            $rows[] = [$t('details'), $this->message];
            $rows[] = [$t('preferred_contact'), $this->preferred_contact ? $t("options.contact_methods.{$this->preferred_contact}") : null];
            $rows[] = [$t('files'), $this->files()->count() ?: null];
        }

        return array_values(array_filter($rows, fn ($r) => filled($r[1])));
    }

    public function setStatus(string $status, ?User $by = null, ?string $note = null): void
    {
        $old = $this->status;
        if ($old === $status) {
            return;
        }
        $this->status = $status;
        if ($status === 'contacted' && ! $this->first_contacted_at) {
            $this->first_contacted_at = now();
        }
        $this->closed_at = in_array($status, ['won', 'lost', 'spam'], true) ? now() : null;
        $this->save();
        $this->activities()->create(['user_id' => $by?->id, 'type' => 'status', 'body' => $note,
            'meta' => ['from' => $old, 'to' => $status]]);
    }
}
