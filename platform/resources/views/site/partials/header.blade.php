@php $locale = app()->getLocale(); @endphp
<header class="site-header">
  <div class="container site-header__bar">
    <a class="site-logo" href="{{ \App\Support\Locales::url('') }}" aria-label="Ferestre Partner — {{ __('site.home') }}">
      <picture>
        <source type="image/webp" srcset="{{ asset('images/logo-ferestre-partner-160.webp') }} 160w, {{ asset('images/logo-ferestre-partner.webp') }} 320w" sizes="128px">
        <img src="{{ asset('images/logo-ferestre-partner.png') }}" alt="Ferestre Partner" width="320" height="160">
      </picture>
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
        @isset($sysPages['contact'])<li><a class="nav__link" href="{{ $sysPages['contact']['url'] }}">{{ __('site.contact') }}</a></li>@endisset
      </ul>
    </nav>
    <div class="header-actions">
      @if ($phone)<a class="header-phone" href="tel:{{ preg_replace('/[^+0-9]/', '', $phone) }}" data-track="click_phone">{{ $phone }}</a>@endif
      @if ($languages->count() > 1)
      <div class="lang">
        <button class="lang__btn" type="button" data-disclosure aria-expanded="false" aria-controls="lang-list" ><span class="visually-hidden">{{ __('site.language') }}: </span>{{ strtoupper($locale) }}<span class="visually-hidden"> — {{ \App\Support\Locales::find($locale)->native_name }}</span></button>
        <ul class="lang__list" id="lang-list" hidden>
          @foreach ($languages as $l)
            @php $href = $seo->alternates[$l->code] ?? \App\Support\Locales::url('', $l->code); @endphp
            <li><a href="{{ $href }}" hreflang="{{ $l->hreflang }}" lang="{{ $l->hreflang }}" data-lang-choice="{{ $l->code }}" @if ($l->code === $locale) aria-current="true" @endif>{{ $l->native_name }} <span>{{ strtoupper($l->code) }}</span></a></li>
          @endforeach
        </ul>
      </div>
      @endif
      <a class="btn btn--primary" href="{{ $quoteUrl }}">{{ __('site.request_quote_short') }}</a>
      <button class="btn menu-btn" type="button" data-menu-btn aria-expanded="false" aria-controls="site-nav">{{ __('site.menu') }}</button>
    </div>
  </div>
</header>
