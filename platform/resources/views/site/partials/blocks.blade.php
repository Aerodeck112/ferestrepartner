{{-- Renders a page's content blocks as layout segments (App\Support\BlockLayout): product cards, photo grids, text
     beside its image, and plain text. $blocks, $mediaMap; optional $headingBase, $altContext --}}
@php
  $hl = new \App\Support\HeadingLevels($headingBase ?? 1);
  $structured = \App\Support\BlockLayout::structured($blocks ?? []);
  $altContext = $altContext ?? ($t->title ?? null);
  $segments = $structured ? [] : \App\Support\BlockLayout::segments($blocks ?? [], $mediaMap ?? []);
  $firstImage = true; // the first picture of the page may be the largest paint: load it right away
  $alt = fn (array $b, $m) => (\App\Models\Media::isWeakAlt($b['alt'] ?? null) ? $m->publicAlt() : trim($b['alt'])) ?: (string) $altContext;
@endphp
@if ($structured)
  @php
    // every photo of the page opens in the photo viewer, in page order (pictograms and logos stay as they are)
    $lb = []; $photos = [];
    $photo = fn ($m, array $b) => $m && $m->width >= 400 && $m->height >= 250 && (int) ($b['w'] ?? 100) >= 15 && blank($b['href'] ?? null);
    foreach (array_values($blocks ?? []) as $i => $b) {
      if (in_array($b['type'] ?? '', ['image', 'banner'], true) && $photo($m = $mediaMap[$b['media_id'] ?? 0] ?? null, $b)) { $lb[$i] = count($photos); $photos[] = [$m, $b]; }
      foreach (($b['type'] ?? '') === 'gallery' ? ($b['items'] ?? []) : [] as $k => $g) {
        if ($m = $mediaMap[$g['media_id'] ?? 0] ?? null) { $lb[$i.'.'.$k] = count($photos); $photos[] = [$m, $g]; }
      }
    }
    $gallery = ['title' => (string) $altContext, 'category' => '', 'url' => null, 'images' => collect($photos)->map(fn ($p) => [
      'src' => $p[0]->fallbackUrl(1600), 'srcset' => $p[0]->srcset('avif') ?: $p[0]->srcset('webp'), 'thumb' => $p[0]->fallbackUrl(480), 'alt' => $alt($p[1], $p[0]),
    ])->values()];
  @endphp
  <div class="blocks lay" @if ($photos) data-portfolio data-i18n='@json(['photo' => __('site.photo')])' @endif>
    @if ($photos)<script type="application/json" data-gallery nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">@json($gallery)</script>@endif
    @include('site.partials.layout', ['nodes' => \App\Support\BlockLayout::tree($blocks ?? []), 'frac' => 1, 'state' => new \ArrayObject(['first' => true])])
  </div>
  @if ($photos)
    @include('site.partials.lightbox')
    @push('scripts')@vite('resources/js/portfolio.js')@endpush
  @endif
@else
<div class="blocks">
@foreach ($segments as $seg)
  @switch($seg['kind'])
    @case('prose')
      <div class="blk-prose">
        @foreach ($seg['blocks'] as $b)@include('site.partials.block', ['b' => $b])@endforeach
      </div>
      @break
    @case('row')
      @php $m = $mediaMap[$seg['image']['media_id'] ?? 0] ?? null; @endphp
      @if ($m)
        @php $eager = $firstImage; $firstImage = false; @endphp
        <div @class(['blk-row', 'blk-row--flip' => $seg['flip']])>
          <div class="blk-row__text">
            @foreach ($seg['text'] as $b)@include('site.partials.block', ['b' => $b])@endforeach
          </div>
          <figure class="blk-row__media"><x-picture :media="$m" sizes="(min-width: 1024px) 560px, 100vw" :eager="$eager" :alt="$alt($seg['image'], $m)" />@if ($cap = $m->captionText())<figcaption>{{ $cap }}</figcaption>@endif</figure>
        </div>
      @else
        <div class="blk-prose">@foreach ($seg['text'] as $b)@include('site.partials.block', ['b' => $b])@endforeach</div>
      @endif
      @break
    @case('cards')
      @php $lvl = $hl->next($seg['items'][0]['heading']['level'] ?? 2); @endphp
      <ul class="blk-cards">
        @foreach ($seg['items'] as $c)
          @php $m = $c['image'] ? ($mediaMap[$c['image']['media_id'] ?? 0] ?? null) : null; $eager = $m && $firstImage; if ($m) $firstImage = false; @endphp
          <li class="blk-card">
            @if ($m)<div @class(['blk-card__img', 'blk-card__img--whole' => \App\Support\ImageRatio::wouldCrop($m, 4 / 3)])><x-picture :media="$m" sizes="(min-width: 1280px) 420px, (min-width: 700px) 45vw, 100vw" :eager="$eager" :alt="$alt($c['image'], $m)" /></div>@endif
            <div class="blk-card__body">
              <h{{ $lvl }} class="blk-card__title">@if ($c['href'])<a href="{{ $c['href'] }}">{{ $c['heading']['text'] }}</a>@else{{ $c['heading']['text'] }}@endif</h{{ $lvl }}>
              @if ($c['href'] && $c['text'])<span class="blk-card__more" aria-hidden="true">{{ $c['text'] }}</span>@endif
            </div>
          </li>
        @endforeach
      </ul>
      @break
    @case('features')
      <ul class="blk-features">
        @foreach ($seg['items'] as $f)
          @php $m = $mediaMap[$f['image']['media_id'] ?? 0] ?? null; @endphp
          <li>@if ($m)<span class="blk-features__icon"><x-picture :media="$m" sizes="56px" :max="240" :decorative="true" /></span>@endif<p>{{ $f['text'] }}</p></li>
        @endforeach
      </ul>
      @break
    @case('gallery')
      @php
        $ms = collect($seg['items'])->map(fn ($g) => $mediaMap[$g['image']['media_id'] ?? 0] ?? null);
        $portrait = $ms->filter()->filter(fn ($m) => $m->width && $m->height && $m->height > $m->width * 1.15)->count() > $ms->filter()->count() / 2;
        // a catalogue of door models packs many narrow pictures in a row; photos get taller rows. Every picture is
        // shown whole, in its own proportion (justified rows, .jg)
        $tall = $portrait && $ms->filter()->count() >= 5;
      @endphp
      <ul @class(['blk-gallery', 'jg', 'blk-gallery--tall' => $tall, 'blk-gallery--portrait' => $portrait && ! $tall])>
        @foreach ($seg['items'] as $k => $g)
          @php $m = $ms[$k]; @endphp
          @continue(! $m)
          @php
            $eager = $firstImage; $firstImage = false;
            $cap = $g['caption'] ?: $m->captionText();
            $gAlt = $alt($g['image'], $m);
            // the caption already names the picture: repeating it as alt text makes screen readers say it twice
            if ($cap && mb_strtolower(trim($gAlt)) === mb_strtolower(trim($cap))) { $gAlt = ''; }
            $r = \App\Support\ImageRatio::of($m) ?? 1.33;
            $px = (int) min(1360, round($r * ($tall ? 300 : 260)));
          @endphp
          <li class="{{ \App\Support\ImageRatio::class($m) }}"><figure>
            <div class="blk-gallery__img jg__box"><x-picture :media="$m" :sizes="'(min-width: 1024px) '.$px.'px, '.($r > 1.6 ? '100vw' : '60vw')" :eager="$eager" :alt="$gAlt" :decorative="$gAlt === ''" /></div>
            @if ($cap)<figcaption>{{ $cap }}</figcaption>@endif
          </figure></li>
        @endforeach
      </ul>
      @break
    @case('figure')
      @php $eager = $firstImage; $firstImage = false; @endphp
      @include('site.partials.block', ['b' => $seg['image'], 'sizes' => '(min-width: 1024px) 860px, 100vw'])
      @php $eager = false; @endphp
      @break
    @default
      @include('site.partials.block', ['b' => $seg['block']])
  @endswitch
@endforeach
</div>
@endif
