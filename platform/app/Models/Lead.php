<?php

namespace App\Models;

use App\Support\Configurator;
use App\Support\CrmLink;
use App\Support\LeadScore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Lead extends Model
{
    use SoftDeletes;

    /** Sales pipeline (brief §13), in order. Keys are stored; "spam" is outside the pipeline. */
    public const STATUSES = [
        'new' => 'Lead nou', 'contacted' => 'Contactat', 'qualifying' => 'În calificare', 'measurement' => 'Măsurători programate',
        'offer_prep' => 'Ofertă în pregătire', 'offer_sent' => 'Ofertă transmisă', 'negotiation' => 'Negociere',
        'contract' => 'Contract semnat', 'production' => 'Producție', 'installation' => 'Montaj', 'completed' => 'Finalizat',
        'lost' => 'Pierdut', 'spam' => 'Spam',
    ];

    /** A signed contract counts as won (conversion); the later stages are delivery. */
    public const WON = ['contract', 'production', 'installation', 'completed'];

    /** No further work: kept for reports, erased after the retention period. */
    public const CLOSED = ['completed', 'lost', 'spam'];

    /** Still being sold: alerts, pipeline value. */
    public const OPEN = ['new', 'contacted', 'qualifying', 'measurement', 'offer_prep', 'offer_sent', 'negotiation'];

    public const PRIORITIES = ['low' => 'Scăzută', 'normal' => 'Normală', 'high' => 'Ridicată', 'urgent' => 'Urgentă'];

    public const LOST_REASONS = [
        'price' => 'Preț', 'competitor' => 'A ales alt furnizor', 'timeline' => 'Termen de livrare', 'no_answer' => 'Nu mai răspunde',
        'postponed' => 'Proiect amânat / anulat', 'not_our_product' => 'Nu lucrăm acest produs', 'other' => 'Alt motiv',
    ];

    /** Option keys are stable (stored); labels are translated in lang/{locale}/forms.php. */
    public const PRODUCTS = ['pvc_windows', 'alu_windows', 'entrance_doors', 'sliding_doors', 'shading', 'glass_partitions', 'automation_fire', 'other'];

    public const SERVICES = ['consulting', 'measurements', 'transport', 'dismantling', 'installation'];

    public const PROJECT_TYPES = ['new_build', 'renovation', 'replacement', 'commercial', 'other'];

    public const PROJECT_STAGES = ['idea', 'design', 'permit', 'construction', 'ready', 'existing'];

    /** Indicative budget ranges chosen by the visitor (optional, EUR). */
    public const BUDGETS = ['under_5k', '5_15k', '15_50k', '50_150k', 'over_150k', 'na'];

    public const SUBJECTS = ['products', 'showroom', 'measure_install', 'service', 'partnership', 'other'];

    public const CONTACT_METHODS = ['phone', 'whatsapp', 'email'];

    protected $attributes = ['status' => 'new', 'priority' => 'normal', 'locale' => 'ro'];

    public const TYPES = ['contact' => 'Contact', 'quote' => 'Ofertă', 'configurator' => 'Configurator'];

    protected $fillable = ['contact_id', 'company_id', 'reference', 'client_type', 'country', 'timeline', 'items', 'fingerprint', 'type', 'status', 'locale', 'name', 'email', 'phone', 'company', 'preferred_contact', 'subject',
        'message', 'products', 'services', 'project_type', 'openings', 'city', 'county', 'source_page', 'referrer', 'utm',
        'ip_hash', 'user_agent', 'consent_at', 'consent_text', 'assigned_to', 'estimated_value', 'first_contacted_at', 'closed_at',
        'priority', 'tags', 'score', 'score_reasons', 'lost_reason', 'stage_changed_at', 'alerted_at', 'board_order',
        'project_stage', 'dimensions', 'budget', 'marketing_consent_at', 'marketing_consent_text'];

    protected $casts = ['items' => 'array', 'products' => 'array', 'services' => 'array', 'utm' => 'array', 'consent_at' => 'datetime',
        'first_contacted_at' => 'datetime', 'closed_at' => 'datetime', 'estimated_value' => 'decimal:2',
        'tags' => 'array', 'score_reasons' => 'array', 'stage_changed_at' => 'datetime', 'alerted_at' => 'datetime', 'marketing_consent_at' => 'datetime'];

    protected static function booted(): void
    {
        // DB cascades would skip LeadFile::deleting, so remove the stored files explicitly (GDPR erasure)
        static::forceDeleting(fn (Lead $lead) => $lead->files->each->delete());
        // unique request number given to the client: FP-2026-00042
        static::creating(function (Lead $lead) {
            $lead->stage_changed_at ??= now();
        });
        // the score follows the data (the team's estimated value counts too)
        static::saving(function (Lead $lead) {
            [$lead->score, $lead->score_reasons] = LeadScore::compute($lead);
        });
        static::created(function (Lead $lead) {
            if (! $lead->reference) {
                $lead->forceFill(['reference' => sprintf('FP-%s-%05d', $lead->created_at?->format('Y') ?? date('Y'), $lead->id)])->saveQuietly();
            }
            // same e-mail / phone → same contact; company by name (brief §13 Contacte / Companii)
            CrmLink::lead($lead);
        });
    }

    public function files(): HasMany
    {
        return $this->hasMany(LeadFile::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class)->latest()->orderByDesc('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(LeadTask::class)->orderByRaw('done_at is not null')->orderBy('due_at');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function companyRecord(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function crmProjects(): HasMany
    {
        return $this->hasMany(CrmProject::class);
    }

    public function communications(): HasMany
    {
        return $this->hasMany(Communication::class)->latest('occurred_at')->orderByDesc('id');
    }

    /** Romanian label of a stored option key, for the admin. */
    public static function label(string $group, ?string $key): ?string
    {
        return $key === null ? null : trans("forms.options.$group.$key", [], 'ro');
    }

    /** Label/value rows of what the visitor sent, translated into $locale (e-mails, admin). */
    /** @param bool $forVisitor the confirmation sent to the visitor: without the free text they typed (it could be anyone's address) */
    public function summary(string $locale, bool $forVisitor = false): array
    {
        $t = fn (string $k, array $r = []) => trans('forms.'.$k, $r, $locale);
        $opt = fn (string $g, $keys) => collect((array) $keys)->map(fn ($k) => $t("options.$g.$k"))->implode(', ');
        $rows = [
            [$t('name'), $forVisitor ? Str::limit((string) $this->name, 60) : $this->name], [$t('email'), $this->email], [$t('phone'), $this->phone], [$t('company'), $this->company],
        ];
        $c = fn (string $k) => trans('configurator.'.$k, [], $locale);
        if ($this->type === 'contact') {
            $rows[] = [$t('subject'), $this->subject ? $t("options.subjects.{$this->subject}") : null];
            $rows[] = [$t('message'), $forVisitor ? null : $this->message];
        } elseif ($this->type === 'configurator') {
            $rows[] = [$c('client_type'), $this->client_type ? $c("options.client_types.{$this->client_type}") : null];
            $rows[] = [$t('project_type'), $this->project_type ? $t("options.project_types.{$this->project_type}") : null];
            foreach (array_values($this->items ?? []) as $i => $item) {
                $rows[] = [trans('configurator.item_n', ['n' => $i + 1], $locale), Configurator::describe($item, $locale)];
            }
            $rows[] = [$t('city'), trim($this->city.($this->county ? ', '.$this->county : '').($this->country && $this->country !== 'RO' ? ', '.Configurator::countryName($this->country, $locale) : ''), ', ')];
            $rows[] = [$c('services'), $opt('services', $this->services)];
            $rows[] = [$t('project_stage'), $this->project_stage ? $t("options.project_stages.{$this->project_stage}") : null];
            $rows[] = [$c('timeline'), $this->timeline ? $c("options.timelines.{$this->timeline}") : null];
            $rows[] = [$t('budget'), $this->budget && $this->budget !== 'na' ? $t("options.budgets.{$this->budget}") : null];
            $rows[] = [$t('details'), $forVisitor ? null : $this->message];
            $rows[] = [$t('preferred_contact'), $this->preferred_contact ? $t("options.contact_methods.{$this->preferred_contact}") : null];
            $rows[] = [$t('files'), $this->files()->count() ?: null];
        } else {
            $rows[] = [$c('client_type'), $this->client_type ? $c("options.client_types.{$this->client_type}") : null];
            $rows[] = [$t('steps.0'), $opt('products', $this->products)];
            $rows[] = [$t('project_type'), $this->project_type ? $t("options.project_types.{$this->project_type}") : null];
            $rows[] = [$t('project_stage'), $this->project_stage ? $t("options.project_stages.{$this->project_stage}") : null];
            $rows[] = [$t('openings'), $this->openings];
            $rows[] = [$t('dimensions'), $this->dimensions];
            $rows[] = [$t('city'), trim($this->city.($this->county ? ', '.$this->county : '').($this->country && $this->country !== 'RO' ? ', '.Configurator::countryName($this->country, $locale) : ''), ', ')];
            $rows[] = [$t('services'), $opt('services', $this->services)];
            $rows[] = [$c('timeline'), $this->timeline ? $c("options.timelines.{$this->timeline}") : null];
            $rows[] = [$t('budget'), $this->budget && $this->budget !== 'na' ? $t("options.budgets.{$this->budget}") : null];
            $rows[] = [$t('details'), $forVisitor ? null : $this->message];
            $rows[] = [$t('preferred_contact'), $this->preferred_contact ? $t("options.contact_methods.{$this->preferred_contact}") : null];
            $rows[] = [$t('files'), $this->files()->count() ?: null];
        }

        return array_values(array_filter($rows, fn ($r) => filled($r[1])));
    }

    public function setStatus(string $status, ?User $by = null, ?string $note = null, ?string $lostReason = null): void
    {
        $old = $this->status;
        if ($old === $status || ! isset(self::STATUSES[$status])) {
            return;
        }
        $this->status = $status;
        $this->stage_changed_at = now();
        $this->alerted_at = null;
        // first answer = the lead left "new" for a real stage (response-time report)
        if (! $this->first_contacted_at && $old === 'new' && $status !== 'spam') {
            $this->first_contacted_at = now();
        }
        $this->closed_at = in_array($status, self::CLOSED, true) ? now() : null;
        $this->lost_reason = $status === 'lost' ? ($lostReason && isset(self::LOST_REASONS[$lostReason]) ? $lostReason : 'other') : null;
        $this->save();
        $this->activities()->create(['user_id' => $by?->id, 'type' => 'status', 'body' => $note,
            'meta' => array_filter(['from' => $old, 'to' => $status, 'reason' => $this->lost_reason])]);
        if ($status === 'spam') {
            CrmLink::detachSpam($this);
        }
    }

    /** Tags already used, as suggestions in the admin. */
    public static function allTags(): array
    {
        return static::query()->whereNotNull('tags')->pluck('tags')->flatten()->filter()->unique()->sort()->values()->all();
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /** Where the lead came from, for reports: utm_source, ad click ids, referring site, or direct. */
    public function sourceLabel(): string
    {
        $u = $this->utm ?? [];
        if (! empty($u['utm_source'])) {
            return mb_strtolower($u['utm_source']).(! empty($u['utm_medium']) ? ' / '.mb_strtolower($u['utm_medium']) : '');
        }
        if (! empty($u['gclid'])) {
            return 'google / cpc';
        }
        if (! empty($u['fbclid'])) {
            return 'facebook / social';
        }
        if ($this->referrer && ($host = parse_url($this->referrer, PHP_URL_HOST))) {
            $host = preg_replace('/^www\./', '', $host);

            return str_contains($host, 'google.') ? 'google / organic' : $host.' / referral';
        }

        return $this->ip_hash ? 'direct' : 'introdusă manual';
    }
}
