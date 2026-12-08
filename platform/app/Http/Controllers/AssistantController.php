<?php

namespace App\Http\Controllers;

use App\Models\AiConversation;
use App\Models\Lead;
use App\Services\Ai\AiFailed;
use App\Services\Ai\AiUnavailable;
use App\Services\Ai\Assistant;
use App\Services\Ai\Guard;
use App\Support\AiSettings;
use App\Support\LeadMail;
use App\Support\Locales;
use App\Support\SafeMarkdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Partner AI on the public site: one endpoint answers the visitor, another turns the conversation into a CRM request
 * (quote or hand-over to a consultant). Limits: per connection per hour, per conversation, per day, monthly budget.
 */
class AssistantController extends Controller
{
    public function message(Request $request, Assistant $assistant): JsonResponse
    {
        $locale = $this->locale($request);
        if (! AiSettings::assistantLive()) {
            return $this->unavailable($locale, 503);
        }
        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.(int) AiSettings::get('max_chars')],
            'token' => ['nullable', 'uuid'],
            'page' => ['nullable', 'string', 'max:500'],
        ], ['message.max' => trans('assistant.too_long', ['n' => (int) AiSettings::get('max_chars')], $locale)]);

        $ipHash = hash_hmac('sha256', (string) $request->ip(), config('app.key'));
        $conversation = filled($data['token'] ?? null) ? AiConversation::where('token', $data['token'])->first() : null;

        // limits: the connection, the conversation, the whole site per day
        if (RateLimiter::tooManyAttempts('ai:'.$ipHash, (int) AiSettings::get('per_ip_hour'))
            || Cache::get('fp.ai.day.'.now()->toDateString(), 0) >= (int) AiSettings::get('per_day')) {
            return $this->limit($locale, 'limit_rate', $conversation);
        }
        if ($conversation && $conversation->items()->where('role', 'user')->count() >= (int) AiSettings::get('per_conversation')) {
            return $this->limit($locale, 'limit_conversation', $conversation);
        }
        RateLimiter::hit('ai:'.$ipHash, 3600);
        Cache::add('fp.ai.day.'.now()->toDateString(), 0, now()->addDays(2));
        Cache::increment('fp.ai.day.'.now()->toDateString());

        $conversation ??= AiConversation::create([
            'token' => (string) Str::uuid(), 'locale' => $locale, 'ip_hash' => $ipHash,
            'page' => self::localPage($data['page'] ?? null),
        ]);
        if ($conversation->locale !== $locale) {
            $conversation->locale = $locale; // the visitor switched language on the site
        }

        $message = Guard::mask(trim(preg_replace('/[^\P{C}\n\t]/u', '', $data['message'])));
        $userMsg = $conversation->items()->create(['role' => 'user', 'content' => $message,
            'flags' => Guard::injectionAttempt($message) ? ['injection_attempt'] : null]);

        app()->setLocale($locale);
        try {
            $answer = $assistant->answer($conversation, $message);
        } catch (AiUnavailable) {
            return $this->unavailable($locale, 503, $conversation);
        } catch (AiFailed $e) {
            report($e);
            $conversation->items()->create(['role' => 'event', 'content' => 'Furnizorul AI nu a răspuns: '.Str::limit($e->getMessage(), 250)]);

            return $this->unavailable($locale, 502, $conversation);
        }

        $conversation->items()->create(['role' => 'assistant', 'content' => $answer['text'], 'sources' => $answer['sources'],
            'actions' => $answer['actions'] ?: null,
            'flags' => $answer['flags'] ? array_filter(['codes' => $answer['flags'], 'review' => $answer['review']]) : null]);
        $conversation->fill([
            'messages' => $conversation->messages + 2,
            'input_tokens' => $conversation->input_tokens + $answer['usage']['input'] + $answer['usage']['cache_read'] + $answer['usage']['cache_write'],
            'output_tokens' => $conversation->output_tokens + $answer['usage']['output'],
            'cost' => (float) $conversation->cost + (float) ($answer['cost'] ?? 0),
            'flagged' => $conversation->flagged || in_array('blocked_figures', $answer['flags'], true) || ! empty($userMsg->flags),
            'last_message_at' => now(),
        ])->save();

        return response()->json([
            'token' => $conversation->token,
            'html' => $answer['html'],
            'actions' => $this->actionPayload($answer['actions'], $conversation),
        ]);
    }

    /** The visitor sends the pre-filled form under an answer → CRM request + e-mails, like the site forms. */
    public function submit(Request $request): JsonResponse
    {
        $locale = $this->locale($request);
        app()->setLocale($locale);
        $conversation = AiConversation::where('token', (string) $request->input('token'))->first();
        abort_unless($conversation && $conversation->items()->where('role', 'user')->exists(), 404);
        if ($conversation->lead_id) {
            return response()->json(['ok' => true, 'reference' => $conversation->lead?->reference,
                'html' => e(trans('assistant.sent', ['ref' => $conversation->lead?->reference], $locale))]);
        }
        if (filled($request->input('website'))) { // honeypot
            return response()->json(['ok' => true, 'reference' => null, 'html' => e(trans('assistant.sent', ['ref' => '—'], $locale))]);
        }
        $ipHash = hash_hmac('sha256', (string) $request->ip(), config('app.key'));
        if (RateLimiter::tooManyAttempts('lead:'.$ipHash, 5)) {
            return response()->json(['message' => __('forms.errors.throttle'), 'errors' => ['form' => [__('forms.errors.throttle')]]], 429);
        }
        RateLimiter::hit('lead:'.$ipHash, 600);

        $kind = $request->input('kind') === 'quote' ? 'quote' : 'handoff';
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => [$kind === 'quote' ? 'required' : 'nullable', 'string', 'max:40', 'regex:/^[0-9+().\/\s-]{6,}$/'],
            'preferred_contact' => ['nullable', Rule::in(Lead::CONTACT_METHODS)],
            'city' => [$kind === 'quote' ? 'required' : 'nullable', 'string', 'max:120'],
            'details' => ['nullable', 'string', 'max:5000'],
            'privacy' => ['accepted'],
            'marketing' => ['nullable', 'boolean'],
        ], [
            'required' => __('forms.errors.required'), 'accepted' => __('forms.errors.privacy'), 'email' => __('forms.errors.email'),
            'phone.regex' => __('forms.errors.phone'), 'max' => __('forms.errors.too_long'), 'in' => __('forms.errors.invalid'),
        ], ['name' => __('forms.name'), 'email' => __('forms.email'), 'phone' => __('forms.phone'), 'city' => __('forms.city'), 'details' => __('forms.details')]);

        $draft = (array) $conversation->draft;
        $summary = trim((string) ($data['details'] ?? '')) ?: ($draft['summary'] ?? $draft['handoff_summary'] ?? null);
        $lead = DB::transaction(function () use ($request, $conversation, $kind, $data, $draft, $summary, $locale, $ipHash) {
            $lead = Lead::create([
                'type' => $kind === 'quote' ? 'quote' : 'contact', 'status' => 'new', 'locale' => $locale,
                'fingerprint' => hash('sha256', 'ai|'.$conversation->token),
                'name' => $data['name'], 'email' => Str::lower($data['email']), 'phone' => $data['phone'] ?? null,
                'preferred_contact' => $data['preferred_contact'] ?? null,
                'subject' => $kind === 'quote' ? null : 'products',
                'message' => $summary,
                'products' => $kind === 'quote' ? (($draft['products'] ?? []) ?: ['other']) : (($draft['products'] ?? []) ?: null),
                'project_type' => $draft['project_type'] ?? ($kind === 'quote' ? 'other' : null),
                'openings' => $draft['openings'] ?? null, 'dimensions' => $draft['dimensions'] ?? null,
                'city' => $data['city'] ?? $draft['city'] ?? null, 'county' => $draft['county'] ?? null,
                'source_page' => $conversation->page,
                'referrer' => Str::limit((string) $request->input('ref'), 490, '') ?: null,
                'utm' => array_filter((array) json_decode((string) $request->input('utm'), true) ?: [], fn ($v, $k) => is_string($v)
                    && in_array($k, ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid'], true), ARRAY_FILTER_USE_BOTH) ?: null,
                'ip_hash' => $ipHash, 'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
                'consent_at' => now(),
                'consent_text' => strip_tags(__('forms.privacy_'.($kind === 'quote' ? 'quote' : 'contact'), ['link' => __('forms.privacy_link')])),
                'marketing_consent_at' => ! empty($data['marketing']) ? now() : null,
                'marketing_consent_text' => ! empty($data['marketing']) ? strip_tags(__('forms.marketing')) : null,
                'tags' => ['Partner AI'],
            ]);
            $lead->activities()->create(['type' => 'system', 'body' => ($kind === 'quote' ? 'Cerere de ofertă' : 'Cerere de discuție cu un consultant')
                .' trimisă din conversația cu asistentul Partner AI ('.$conversation->items()->where('role', 'user')->count().' mesaje ale vizitatorului).']);
            $lead->activities()->create(['type' => 'note', 'body' => "Conversația cu Partner AI:\n\n".Str::limit($conversation->transcript(), 15000)]);
            $conversation->update(['status' => $kind === 'quote' ? 'quote' : 'handoff', 'lead_id' => $lead->id]);
            $conversation->items()->create(['role' => 'event', 'content' => 'Solicitare '.$lead->refresh()->reference.' creată în CRM.']);

            return $lead;
        });
        LeadMail::afterResponse($lead);

        return response()->json(['ok' => true, 'reference' => $lead->reference,
            'html' => e(trans('assistant.sent', ['ref' => $lead->reference], $locale))]);
    }

    protected function actionPayload(array $actions, AiConversation $c): array
    {
        $d = (array) $c->draft;

        return array_map(fn ($a) => $a['type'] === 'quote' ? [
            'type' => 'quote',
            'summary' => array_values(array_filter([
                ($d['products'] ?? []) ? collect($d['products'])->map(fn ($p) => __('forms.options.products.'.$p))->implode(', ') : null,
                isset($d['project_type']) ? __('forms.options.project_types.'.$d['project_type']) : null,
                isset($d['openings']) ? __('assistant.openings', ['n' => $d['openings']]) : null,
                $d['dimensions'] ?? null,
                trim(implode(', ', array_filter([$d['city'] ?? null, $d['county'] ?? null]))) ?: null,
            ])),
            'city' => $d['city'] ?? null,
            'details' => $d['summary'] ?? null,
        ] : ['type' => 'handoff', 'details' => $d['handoff_summary'] ?? null], $actions);
    }

    protected function limit(string $locale, string $key, ?AiConversation $c): JsonResponse
    {
        return response()->json(['token' => $c?->token, 'html' => '<p>'.e(trans('assistant.'.$key, [], $locale)).'</p>',
            'actions' => [['type' => 'handoff', 'details' => null]]], 429);
    }

    protected function unavailable(string $locale, int $status, ?AiConversation $c = null): JsonResponse
    {
        return response()->json(['token' => $c?->token, 'html' => '<p>'.e(trans('assistant.offline', [], $locale)).'</p>',
            'actions' => [['type' => 'handoff', 'details' => null]]], $status);
    }

    protected function locale(Request $request): string
    {
        return in_array($request->input('locale'), Locales::activeCodes(), true) ? $request->input('locale') : Locales::default();
    }

    /** Only a path of this site is kept as "page where the conversation started". */
    protected static function localPage(?string $url): ?string
    {
        return $url ? (SafeMarkdown::internal($url) !== null ? Str::limit($url, 490, '') : null) : null;
    }
}
