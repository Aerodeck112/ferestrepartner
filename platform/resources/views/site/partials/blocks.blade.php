{{-- Renders ordered content blocks (imported pages / page builder). $blocks, $mediaMap --}}
@php $pendingImages = []; $prevLvl = $headingBase ?? 1; $altContext = $altContext ?? ($t->title ?? null); @endphp
@foreach ($blocks as $b)
  @switch($b['type'])
    @case('heading')
      @php $lvl = min(max((int) ($b['level'] ?? 2), 2), 4, $prevLvl + 1); $prevLvl = $lvl; @endphp {{-- the page title is the only H1; no level is skipped --}}
      <h{{ $lvl }}>{{ $b['text'] }}</h{{ $lvl }}>
      @break
    @case('paragraph')
      <p>{{ $b['text'] }}</p>
      @break
    @case('list')
      @php $tag = ! empty($b['ordered']) ? 'ol' : 'ul'; @endphp
      <{{ $tag }}>@foreach ($b['items'] as $item)<li>{{ $item }}</li>@endforeach</{{ $tag }}>
      @break
    @case('faq')
      <div class="faq">
        @foreach ($b['items'] ?? [] as $f)
          <details class="faq__item"><summary>{{ $f['q'] }}</summary><div class="faq__a">@foreach (preg_split('/\n\s*\n/', trim($f['a'])) as $para)<p>{!! nl2br(e($para)) !!}</p>@endforeach</div></details>
        @endforeach
      </div>
      @break
    @case('table')
      <table>@foreach ($b['rows'] as $i => $row)<tr>@foreach ($row as $cell)@if ($i === 0)<th scope="col">{{ $cell }}</th>@else<td>{{ $cell }}</td>@endif @endforeach</tr>@endforeach</table>
      @break
    @case('image')
      @php $m = $mediaMap[$b['media_id']] ?? null; @endphp
      @if ($m)
        @php $cap = $m->captionText(); @endphp
        <figure><x-picture :media="$m" sizes="(min-width: 1024px) 736px, 100vw" :alt="(\App\Models\Media::isWeakAlt($b['alt'] ?? null) ? $m->publicAlt() : trim($b['alt'])) ?: (string) $altContext" />@if ($cap)<figcaption>{{ $cap }}</figcaption>@endif</figure>
      @endif
      @break
    @case('button')
      @php $href = preg_replace('#^https?://(www\.)?ferestrepartner\.ro#', '', $b['href'] ?? '') ?: '#'; @endphp
      @if ($href && $href !== '#')<p><a class="link-arrow" href="{{ $href }}">{{ $b['text'] }}</a></p>@endif
      @break
    @case('video')
      @php preg_match('#(?:v=|youtu\.be/)([A-Za-z0-9_-]{11})#', $b['src'] ?? '', $yt); @endphp
      @if (! empty($yt[1]))
        <figure class="video-block">
          <div class="map-block__frame video-block__frame" data-map="https://www.youtube-nocookie.com/embed/{{ $yt[1] }}?autoplay=1&rel=0" data-map-title="{{ $b['title'] ?? __('site.video') }}">
            <div class="map-block__placeholder">
              <p>{{ $b['title'] ?? __('site.video') }}</p>
              <button class="btn" type="button" data-map-load>{{ __('site.video_play') }}</button>
              <p class="map-block__note">{{ __('site.video_note') }}</p>
            </div>
          </div>
        </figure>
      @endif
      @break
    @case('embed')
      @break
    @default
  @endswitch
@endforeach
