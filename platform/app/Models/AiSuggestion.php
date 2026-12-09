<?php

namespace App\Models;

use App\Filament\Resources\GeoPages\GeoPageResource;
use App\Filament\Resources\SitePages\PageResource;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** An AI-written text waiting for a person (see the ai_suggestions migration). */
class AiSuggestion extends Model
{
    public const KINDS = ['translation' => 'Traducere', 'geo_draft' => 'Ciornă pagină locală', 'meta' => 'Descriere Google'];

    public const STATUSES = ['queued' => 'Se generează', 'pending' => 'De verificat', 'applied' => 'Aplicată', 'rejected' => 'Respinsă', 'failed' => 'Eșuată'];

    public const STATUS_COLORS = ['queued' => 'gray', 'pending' => 'warning', 'applied' => 'success', 'rejected' => 'gray', 'failed' => 'danger'];

    /** Which permission a person needs to generate or apply a suggestion of this kind. */
    public const PERMISSIONS = ['translation' => ['translations.manage'], 'geo_draft' => ['seo.manage'], 'meta' => ['seo.manage', 'content.manage', 'translations.manage']];

    protected $fillable = ['kind', 'subject_type', 'subject_id', 'locale', 'status', 'proposed', 'current', 'flags', 'figures', 'error',
        'source_hash', 'created_by', 'reviewed_by', 'reviewed_at'];

    protected $casts = ['proposed' => 'array', 'current' => 'array', 'flags' => 'array', 'figures' => 'array', 'reviewed_at' => 'datetime'];

    protected $attributes = ['status' => 'queued'];

    public function subject(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopeOpen($q)
    {
        return $q->whereIn('status', ['queued', 'pending', 'failed']);
    }

    public static function allowed(?User $user, string $kind): bool
    {
        return $user && collect(self::PERMISSIONS[$kind] ?? [])->contains(fn ($p) => $user->can($p));
    }

    /** The kinds this user may see, generate and apply. */
    public static function kindsFor(?User $user): array
    {
        return array_values(array_filter(array_keys(self::KINDS), fn ($k) => self::allowed($user, $k)));
    }

    public function subjectTitle(): string
    {
        $s = $this->subject;
        if (! $s) {
            return 'Pagină ștearsă';
        }

        return $s->translation(Locales::default())?->title ?? '#'.$s->id;
    }

    public function subjectUrl(): ?string
    {
        return match (true) {
            $this->subject instanceof Page => PageResource::getUrl('edit', ['record' => $this->subject]),
            $this->subject instanceof GeoPage => GeoPageResource::getUrl('edit', ['record' => $this->subject]),
            default => null,
        };
    }

    public function languageName(): string
    {
        return Language::where('code', $this->locale)->value('native_name') ?? strtoupper($this->locale);
    }
}
