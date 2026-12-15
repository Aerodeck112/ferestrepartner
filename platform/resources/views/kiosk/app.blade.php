<!DOCTYPE html>
<html lang="ro">
<head>
  <meta charset="utf-8">
  {{-- a showroom screen: no zoom, no text selection, the whole screen --}}
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
  <title>Ferestre Partner — showroom</title>
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#2c3135">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <link rel="manifest" href="{{ route('kiosk.manifest') }}">
  <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
  <link rel="apple-touch-icon" href="/images/kiosk-icon-192.png">
  <link rel="preload" href="/fonts/fp-sans-latin-normal.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="preload" href="/fonts/fp-sans-latin-italic.woff2" as="font" type="font/woff2" crossorigin>
  @vite(['resources/css/kiosk.css', 'resources/js/kiosk.js'])
</head>
<body>
  <div id="kiosk" data-src="{{ route('kiosk.data', [], false) }}" data-sw="{{ route('kiosk.sw', [], false) }}">
    <div class="k-boot" role="status"><img src="/images/logo-ferestre-partner.svg" alt="Ferestre Partner" width="290" height="101"></div>
  </div>
  <noscript><p class="k-noscript">Această prezentare are nevoie de JavaScript.</p></noscript>
</body>
</html>
