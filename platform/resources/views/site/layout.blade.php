@php
  $locale = app()->getLocale();
  $lang = \App\Support\Locales::find($locale);
  $quoteUrl = $sysPages['quote']['url'] ?? \App\Support\Locales::url('solicita-oferta');
  $phone = $company('phone');
@endphp
<!DOCTYPE html>
<html lang="{{ $lang->hreflang ?? $locale }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $seo->title }}</title>
  <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">document.documentElement.classList.add('js')</script>
  @if ($seo->description)<meta name="description" content="{{ $seo->description }}">@endif
  <meta name="robots" content="{{ $seo->robots() }}">
  @if ($seo->canonical)<link rel="canonical" href="{{ $seo->canonical }}">@endif
  @foreach ($seo->hreflang() as $alt)<link rel="alternate" hreflang="{{ $alt['hreflang'] }}" href="{{ $alt['href'] }}">
  @endforeach
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="Ferestre Partner">
  <meta property="og:title" content="{{ $seo->title }}">
  @if ($seo->description)<meta property="og:description" content="{{ $seo->description }}">@endif
  @if ($seo->canonical)<meta property="og:url" content="{{ $seo->canonical }}">@endif
  <meta property="og:locale" content="{{ str_replace('-', '_', $lang->hreflang ?? $locale) }}">
  <meta property="og:image" content="{{ $seo->image ?? asset('images/logo-ferestre-partner.png') }}">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="theme-color" content="#383e42">
  <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
  <link rel="preload" href="/fonts/fp-sans-latin-normal.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="/fonts/fp-sans-latin-italic.woff2" as="font" type="font/woff2" crossorigin>
  @stack('preload')
  @vite(['resources/css/site.css', 'resources/js/site.js'])
  @stack('head')
  @if ($tracking = \App\Support\Tracking::ids())
  {{-- Google Consent Mode v2: everything denied until the visitor chooses; tools load only after consent (consent.js) --}}
  <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('consent','default',{ad_storage:'denied',ad_user_data:'denied',ad_personalization:'denied',analytics_storage:'denied',functionality_storage:'granted',security_storage:'granted',wait_for_update:500});</script>
  <script type="application/json" id="fp-tracking" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">{!! json_encode($tracking, JSON_HEX_TAG) !!}</script>
  @endif
  @foreach (array_filter([...$seo->jsonld, $seo->breadcrumbJsonld()]) as $ld)
  <script type="application/ld+json" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">{!! json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
  @endforeach
</head>
<body>
  <a class="skip-link" href="#main">{{ __('site.skip') }}</a>
  @include('site.partials.header', ['quoteUrl' => $quoteUrl, 'phone' => $phone])
  <main id="main">
    @yield('content')
  </main>
  @include('site.partials.footer', ['quoteUrl' => $quoteUrl, 'phone' => $phone])
  @if (! empty($tracking))@include('site.partials.consent')@endif
  @include('site.partials.lang-suggest')
  @unless (in_array($page->template ?? null, ['quote', 'contact', 'configurator', 'careers'], true) || isset($exception))
    @include('site.partials.promo')
  @endunless
  @include('site.partials.assistant', ['phone' => $phone])
  @stack('scripts')
</body>
</html>
