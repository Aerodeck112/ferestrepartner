{!! '<'.'?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
@foreach ($urls as $u)
  <url>
    <loc>{{ $u['loc'] }}</loc>
@if ($u['lastmod'])
    <lastmod>{{ $u['lastmod']->toAtomString() }}</lastmod>
@endif
@if (count($u['alts']) > 1)
@foreach ($u['alts'] as $code => $href)
    <xhtml:link rel="alternate" hreflang="{{ \App\Support\Locales::find($code)->hreflang ?? $code }}" href="{{ $href }}"/>
@endforeach
@isset($u['alts'][\App\Support\Locales::default()])
    <xhtml:link rel="alternate" hreflang="x-default" href="{{ $u['alts'][\App\Support\Locales::default()] }}"/>
@endisset
@endif
@foreach ($u['images'] as $img)
    <image:image><image:loc>{{ $img }}</image:loc></image:image>
@endforeach
  </url>
@endforeach
</urlset>
