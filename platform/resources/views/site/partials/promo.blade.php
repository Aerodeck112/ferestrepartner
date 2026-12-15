{{-- Entry popup (Conținut › Popup site). Hidden until promo.js decides to show it: once per visitor, after a few seconds,
     never on top of the cookie banner or the language tip, never on the request forms or on the page it advertises. --}}
@php $promo = \App\Support\Promo::forPage(app()->getLocale(), request()->path()); @endphp
@if ($promo)
<div class="promo" id="fp-promo" hidden data-promo="{{ $promo['version'] }}" data-delay="{{ (int) $promo['delay'] }}" data-days="{{ (int) $promo['days'] }}">
  <div class="promo__backdrop" data-promo-close></div>
  <section class="promo__card" role="dialog" aria-modal="false" aria-labelledby="promo-title" tabindex="-1">
    @if ($promo['photos']->count())
      <div @class(['promo__media', 'promo__media--two' => $promo['photos']->count() > 1])>
        @foreach ($promo['photos']->take(2) as $m)
          <x-picture :media="$m" sizes="(min-width: 760px) 190px, 30vw" :max="768" :decorative="true" />
        @endforeach
      </div>
    @endif
    <div class="promo__body">
      <h2 class="promo__title" id="promo-title">{{ $promo['title'] }}</h2>
      @if ($promo['text'])<p class="promo__text">{{ $promo['text'] }}</p>@endif
      <div class="promo__actions">
        @if ($promo['url'])<a class="btn btn--primary" href="{{ $promo['url'] }}" data-promo-go data-track="promo_click">{{ $promo['button'] ?: 'Vezi detalii' }}</a>@endif
        @if ($promo['quote'] && isset($sysPages['quote']))<a class="btn" href="{{ $sysPages['quote']['url'] }}" data-promo-go data-track="promo_quote">{{ __('site.request_quote') }}</a>@endif
      </div>
      <button class="promo__later" type="button" data-promo-close>Nu acum</button>
    </div>
    <button class="promo__close" type="button" data-promo-close aria-label="{{ __('site.close') }}">
      <svg viewBox="0 0 18 18" aria-hidden="true"><path d="M2 2l14 14M16 2L2 16" stroke="currentColor" stroke-width="1.6"/></svg>
    </button>
  </section>
</div>
@endif
