{{-- Partner AI (brief §14): shown only when switched on in the admin, configured with a key and within budget. --}}
@if (\App\Support\AiSettings::assistantLive())
@php
  $privacy = $sysPages['legal.politica-de-confidentialitate']['url'] ?? null;
  $whatsapp = $company('whatsapp');
  $aiConfig = [
    'locale' => $locale,
    'name' => \App\Support\AiSettings::name($locale),
    'tagline' => \App\Support\AiSettings::tagline($locale),
    'endpoint' => route('assistant.message'),
    'submit' => route('assistant.submit'),
    'csrf' => csrf_token(),
    'privacy' => $privacy,
    'phone' => $phone,
    'phoneHref' => $phone ? 'tel:'.preg_replace('/[^0-9+]/', '', $phone) : null,
    'whatsapp' => $whatsapp ? 'https://wa.me/'.preg_replace('/\D/', '', $whatsapp) : null,
    't' => collect(['close', 'privacy', 'placeholder', 'send', 'talk_human', 'thinking', 'error', 'quote_title', 'quote_intro', 'handoff_title',
        'handoff_intro', 'or_call', 'details', 'submit_quote', 'submit_handoff', 'new_chat', 'you', 'suggestion_1', 'suggestion_2', 'suggestion_3'])
        ->mapWithKeys(fn ($k) => [$k => __('assistant.'.$k)])->all() + [
        'welcome' => __('assistant.welcome', ['name' => \App\Support\AiSettings::name($locale)]),
        'notice' => __('assistant.notice', ['provider' => config('ai.providers.'.\App\Support\AiSettings::provider().'.label')]),
        'name' => __('forms.name'), 'email' => __('forms.email'), 'phone' => __('forms.phone'), 'city' => __('forms.city'),
        'privacy_ok' => explode('%LINK%', strip_tags(__('forms.privacy_quote', ['link' => '%LINK%'])), 2),
        'privacy_link' => __('forms.privacy_link'),
        'marketing' => __('forms.marketing'), 'required' => __('forms.errors.required'), 'privacy_err' => __('forms.errors.privacy'),
    ],
  ];
@endphp
<button type="button" class="ai-fab" data-ai-open aria-haspopup="dialog" aria-expanded="false" aria-controls="ai-panel">
  <svg class="ai-fab__icon" width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 4h16v12H9l-5 4z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M8 9h8M8 12h5" stroke="currentColor" stroke-width="1.8"/></svg>
  <span class="ai-fab__label">{{ __('assistant.open') }}</span>
</button>
<script type="application/json" id="fp-assistant" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">{!! json_encode($aiConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@vite('resources/js/assistant.js')
@endif
