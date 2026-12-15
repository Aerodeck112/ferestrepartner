@php
  $locale = app()->getLocale();
  $hours = $company('hours', []); $hoursText = $hours[$locale] ?? $hours['ro'] ?? null;
  $email = $company('email'); $fb = $company('facebook'); $ig = $company('instagram');
  $place = trim(($company('street') ? $company('street').', ' : '').$company('city'), ', ');
  $mapQuery = $company('maps_query') ?: trim('Ferestre Partner '.$place);
@endphp
<header class="site-header">
  {{-- utility strip: scrolls away; the main bar below stays (the header is sticky at minus the strip's height) --}}
  <div class="topbar">
    <div class="container topbar__inner">
      <ul class="topbar__info">
        @if ($place)<li class="topbar__place"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M8 15s5-4.6 5-8.5A5 5 0 0 0 3 6.5C3 10.4 8 15 8 15z" fill="none" stroke="currentColor" stroke-width="1.4"/><circle cx="8" cy="6.5" r="1.8" fill="currentColor"/></svg><a href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($mapQuery) }}" rel="noopener" target="_blank"><span class="visually-hidden">{{ __('site.address') }}: </span>{{ $place }}</a></li>@endif
        @if ($hoursText)<li class="topbar__hours"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><circle cx="8" cy="8" r="6.3" fill="none" stroke="currentColor" stroke-width="1.4"/><path d="M8 4.5V8l2.4 1.6" fill="none" stroke="currentColor" stroke-width="1.4"/></svg><span><span class="visually-hidden">{{ __('site.hours') }}: </span>{{ $hoursText }}</span></li>@endif
      </ul>
      <ul class="topbar__contact">
        @if ($phone)<li><a class="topbar__phone" href="tel:{{ preg_replace('/[^+0-9]/', '', $phone) }}" data-track="click_phone"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M5.6 1.8 3.5 2.3C2.8 2.5 2.4 3.2 2.5 3.9c.6 4.9 4.7 9 9.6 9.6.7.1 1.4-.3 1.6-1l.5-2.1-2.9-1.3-1.3 1.4A8 8 0 0 1 5.5 6.1l1.4-1.3z" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/></svg><span class="visually-hidden">{{ __('site.call') }}: </span>{{ $phone }}</a></li>@endif
        @if ($email)<li class="topbar__email"><a href="mailto:{{ $email }}" data-track="click_email"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><rect x="1.8" y="3.3" width="12.4" height="9.4" rx="1" fill="none" stroke="currentColor" stroke-width="1.4"/><path d="m2.3 4 5.7 4.6L13.7 4" fill="none" stroke="currentColor" stroke-width="1.4"/></svg><span class="visually-hidden">{{ __('site.email') }}: </span>{{ $email }}</a></li>@endif
        @if ($fb)<li class="topbar__social"><a href="{{ $fb }}" rel="noopener" target="_blank"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M13.5 22v-8.2h2.8l.4-3.2h-3.2V8.5c0-.9.3-1.6 1.6-1.6h1.7V4.1c-.3 0-1.3-.1-2.5-.1-2.5 0-4.2 1.5-4.2 4.3v2.4H7.3v3.2h2.8V22h3.4z"/></svg><span class="visually-hidden">Facebook</span></a></li>@endif
        @if ($ig)<li class="topbar__social"><a href="{{ $ig }}" rel="noopener" target="_blank"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2" d="M7 2.8h10A4.2 4.2 0 0 1 21.2 7v10a4.2 4.2 0 0 1-4.2 4.2H7A4.2 4.2 0 0 1 2.8 17V7A4.2 4.2 0 0 1 7 2.8z"/><circle cx="12" cy="12" r="4.2" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17.4" cy="6.6" r="1.2" fill="currentColor"/></svg><span class="visually-hidden">Instagram</span></a></li>@endif
        @if ($languages->count() > 1)
        <li class="lang">
          <button class="lang__btn" type="button" data-disclosure aria-expanded="false" aria-controls="lang-list"><svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><circle cx="8" cy="8" r="6.3" fill="none" stroke="currentColor" stroke-width="1.3"/><path d="M1.8 8h12.4M8 1.7c-3 3.4-3 9.2 0 12.6M8 1.7c3 3.4 3 9.2 0 12.6" fill="none" stroke="currentColor" stroke-width="1.3"/></svg><span class="visually-hidden">{{ __('site.language') }}: </span>{{ strtoupper($locale) }}<span class="visually-hidden"> — {{ \App\Support\Locales::find($locale)->native_name }}</span><svg class="lang__chev" viewBox="0 0 10 6" width="9" height="6" aria-hidden="true"><path d="M1 1l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.5"/></svg></button>
          <ul class="lang__list" id="lang-list" hidden>
            @foreach ($languages as $l)
              @php $href = $seo->alternates[$l->code] ?? \App\Support\Locales::url('', $l->code); @endphp
              <li><a href="{{ $href }}" hreflang="{{ $l->hreflang }}" lang="{{ $l->hreflang }}" data-lang-choice="{{ $l->code }}" @if ($l->code === $locale) aria-current="true" @endif>{{ $l->native_name }} <span>{{ strtoupper($l->code) }}</span></a></li>
            @endforeach
          </ul>
        </li>
        @endif
      </ul>
    </div>
  </div>
  <div class="container site-header__bar">
    <a class="site-logo" href="{{ \App\Support\Locales::url('') }}" aria-label="Ferestre Partner — {{ __('site.home') }}">
      <img src="{{ asset('images/logo-ferestre-partner.svg') }}" alt="Ferestre Partner" width="290" height="101">
    </a>
    <nav class="nav" id="site-nav" aria-label="{{ __('site.menu') }}">
      <ul class="nav__list">
        @if (! empty($nav))
        <li>
          <button class="nav__toggle" type="button" data-disclosure aria-expanded="false" aria-controls="mega">
            {{ $nav['label'] ?: __('site.products') }}
            <svg class="nav__chev" viewBox="0 0 10 6" aria-hidden="true"><path d="M1 1l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.5"/></svg>
          </button>
          <div class="mega" id="mega" hidden>
            <div class="container mega__inner">
              <div class="mega__side">
              <ul class="mega__tabs" role="tablist" aria-orientation="vertical" data-mega-tabs>
                @foreach ($nav['children'] as $i => $top)
                  <li role="presentation">
                    @if (count($top['children']))
                      <button class="mega__tab" role="tab" type="button" id="mt-{{ $top['id'] }}" aria-controls="mp-{{ $top['id'] }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? 0 : -1 }}">{{ $top['label'] }}</button>
                    @else
                      <a class="mega__tab" href="{{ $top['url'] }}">{{ $top['label'] }}</a>
                    @endif
                  </li>
                @endforeach
              </ul>
              @if (! empty($nav['url']))<a class="mega__all link-arrow" href="{{ $nav['url'] }}">{{ __('site.all_products') }}</a>@endif
              </div>
              @foreach ($nav['children'] as $i => $top)
                @continue(! count($top['children']))
                <div class="mega__panel" role="tabpanel" id="mp-{{ $top['id'] }}" aria-labelledby="mt-{{ $top['id'] }}" @if ($i !== 0) hidden @endif>
                  <h3><a href="{{ $top['url'] }}">{{ $top['label'] }}</a></h3>
                  <div class="mega__cols">
                    @foreach ($top['children'] as $group)
                      <div class="mega__group">
                        <a href="{{ $group['url'] }}">{{ $group['label'] }}</a>
                        @if (count($group['children']))
                          <ul>
                            @foreach ($group['children'] as $leaf)
                              <li><a href="{{ $leaf['url'] }}">{{ $leaf['label'] }}</a>
                                @if (count($leaf['children']))
                                  <ul>@foreach ($leaf['children'] as $deep)<li><a href="{{ $deep['url'] }}">— {{ $deep['label'] }}</a></li>@endforeach</ul>
                                @endif
                              </li>
                            @endforeach
                          </ul>
                        @endif
                      </div>
                    @endforeach
                  </div>
                </div>
              @endforeach
            </div>
          </div>
        </li>
        @endif
        @isset($sysPages['portfolio'])<li><a class="nav__link" href="{{ $sysPages['portfolio']['url'] }}" @if (url()->current().'/' === $sysPages['portfolio']['url'] || url()->current() === rtrim($sysPages['portfolio']['url'], '/')) aria-current="page" @endif>{{ __('site.portfolio') }}</a></li>@endisset
        @isset($sysPages['about'])<li><a class="nav__link" href="{{ $sysPages['about']['url'] }}">{{ __('site.about') }}</a></li>@endisset
        @isset($sysPages['careers'])<li><a class="nav__link" href="{{ $sysPages['careers']['url'] }}" @if (url()->current().'/' === $sysPages['careers']['url'] || url()->current() === rtrim($sysPages['careers']['url'], '/')) aria-current="page" @endif>{{ __('site.careers') }}</a></li>@endisset
        @isset($sysPages['contact'])<li><a class="nav__link" href="{{ $sysPages['contact']['url'] }}">{{ __('site.contact') }}</a></li>@endisset
      </ul>
    </nav>
    <div class="header-actions">
      <a class="btn btn--primary header-cta" href="{{ $quoteUrl }}">{{ __('site.request_quote_short') }}</a>
      <button class="menu-btn" type="button" data-menu-btn aria-expanded="false" aria-controls="site-nav"><span class="menu-btn__icon" aria-hidden="true"><span></span><span></span><span></span></span><span class="menu-btn__label">{{ __('site.menu') }}</span></button>
    </div>
  </div>
</header>
