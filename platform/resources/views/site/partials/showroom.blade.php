{{--
  Photos of the showroom (Media library, folder "showroom"; the team adds, removes or re-describes them there).
  $mode: "teaser" (home: text + five photos) or "gallery" (contact: every photo). Each photo opens the shared lightbox.
--}}
@php
  $photos = \App\Models\Media::where('folder', 'showroom')->where('mime', 'like', 'image/%')->orderBy('original_name')->get();
  $mode ??= 'teaser';
  $city = $company('city') ?: 'Târgu Mureș';
  $title = __('site.showroom_title', ['city' => $city]);
  $payload = ['title' => __('site.showroom_gallery'), 'category' => $company('street').', '.$city, 'url' => null,
    'images' => $photos->map(fn ($m) => ['src' => $m->fallbackUrl(1600), 'srcset' => $m->srcset('avif') ?: $m->srcset('webp'),
      'thumb' => $m->fallbackUrl(480), 'alt' => $m->publicAlt() ?: __('site.showroom_gallery')])->values()];
  // teaser: the building first, then the inside; the panel order (file names) decides the rest
  $shown = $mode === 'teaser' ? $photos->take(5) : $photos;
  if ($mode === 'teaser' && $photos->count() > 5) {
      $pick = ['13-sediul', '03-receptie', '01-showroom', '06-ferestre', '10-fereastra'];
      $picked = collect($pick)->map(fn ($k) => $photos->search(fn ($m) => str_starts_with($m->original_name, $k)))->filter(fn ($i) => $i !== false);
      $shown = $picked->count() === 5 ? $picked->map(fn ($i) => $photos[$i]) : $photos->take(5);
  }
  // teaser mosaic: a large landscape photo, a portrait one beside it, three landscape photos below. Each place has the
  // shape of its photo, so the photos are shown whole. Missing shapes are taken from the other showroom photos.
  if ($mode === 'teaser') {
      $isP = fn ($m) => \App\Support\ImageRatio::isPortrait($m);
      $rest = $photos->reject(fn ($m) => $shown->contains(fn ($x) => $x->is($m)));
      $wide = $shown->reject($isP)->concat($rest->reject($isP))->values();   // chosen photos first, then the others
      $tall = $shown->filter($isP)->concat($rest->filter($isP))->values();
      $shown = $tall->isEmpty() || $wide->count() < 4
          ? $shown->values()   // not enough photos of each shape: the chosen ones, in their order
          : collect([$wide[0], $tall[0], $wide[1], $wide[2], $wide[3]]);
  }
@endphp
@if ($photos->count())
<section @class(['section', 'showroom', 'showroom--'.$mode]) aria-labelledby="showroom-title" data-portfolio
         data-i18n='@json(['photo' => __('site.photo')])'>
  <div class="container">
    @if ($mode === 'teaser')
      <div class="showroom__grid">
        <div class="showroom__text">
          <h2 id="showroom-title">{{ $title }}</h2>
          <p class="lead">{{ __('site.showroom_text') }}</p>
          <p class="showroom__address">{{ $company('street') }}, {{ $city }}</p>
          <div class="btn-row">
            <button class="btn btn--primary" type="button" data-index="0" aria-haspopup="dialog">{{ __('site.showroom_all', ['n' => $photos->count()]) }}</button>
            @isset($sysPages['contact'])<a class="btn" href="{{ $sysPages['contact']['url'] }}#harta">{{ __('site.showroom_route') }}</a>@endisset
          </div>
        </div>
        <ul class="showroom__mosaic">
          @foreach ($shown as $m)
            <li @class(['showroom__big' => $loop->first, 'showroom__tall' => $loop->index === 1])><a href="{{ $m->fallbackUrl(1600) }}" data-index="{{ $photos->search(fn ($x) => $x->is($m)) }}" aria-haspopup="dialog">
              <x-picture :media="$m" :sizes="$loop->first ? '(min-width: 960px) 36vw, 100vw' : '(min-width: 960px) 18vw, 50vw'" :max="1024" />
            </a></li>
          @endforeach
        </ul>
      </div>
    @else
      <h2 id="showroom-title">{{ $title }}</h2>
      <p class="lead showroom__lead">{{ __('site.showroom_text') }}</p>
      <ul class="showroom__all jg">
        @foreach ($photos as $m)
          <li class="{{ \App\Support\ImageRatio::class($m) }}"><a class="jg__box" href="{{ $m->fallbackUrl(1600) }}" data-index="{{ $loop->index }}" aria-haspopup="dialog">
            <x-picture :media="$m" sizes="(min-width: 1100px) 25vw, (min-width: 700px) 33vw, 50vw" :max="1024" />
          </a></li>
        @endforeach
      </ul>
    @endif
  </div>
  <script type="application/json" data-gallery>@json($payload)</script>
</section>
@endif
