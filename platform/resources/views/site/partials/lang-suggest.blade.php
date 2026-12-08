@php
  // Versions of THIS page in other active languages, worded in that language (brief §17: propose, never force).
  $suggest = collect($seo->alternates)->except($locale)
    ->filter(fn ($href, $code) => \Illuminate\Support\Facades\Lang::hasForLocale('site.lang_suggest', $code))
    ->map(fn ($href, $code) => ['href' => $href, 'lang' => \App\Support\Locales::find($code)->hreflang ?? $code,
      'text' => __('site.lang_suggest', [], $code), 'yes' => __('site.lang_switch', [], $code), 'no' => __('site.lang_stay', [], $code)]);
@endphp
@if ($suggest->isNotEmpty())
<script type="application/json" id="fp-lang-suggest" data-current="{{ $locale }}" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">{!! json_encode($suggest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@endif
