{{-- One content block. $b, $hl (HeadingLevels), $mediaMap, $altContext, $sizes --}}
@switch($b['type'])
  @case('heading')
    @php $lvl = $hl->next($b['level'] ?? 2); @endphp
    <h{{ $lvl }}>{{ $b['text'] }}</h{{ $lvl }}>
    @break
  @case('paragraph')
    <p @class(['t-'.($b['align'] ?? '') => in_array($b['align'] ?? null, ['center', 'right'], true)])>{!! \App\Support\RichText::html($b['text'] ?? '') !!}</p>
    @break
  @case('list')
    @php $tag = ! empty($b['ordered']) ? 'ol' : 'ul'; @endphp
    <{{ $tag }}>@foreach ($b['items'] as $item)<li>{!! \App\Support\RichText::html(is_array($item) ? ($item['text'] ?? '') : $item) !!}</li>@endforeach</{{ $tag }}>
    @break
  @case('faq')
    <div class="faq">
      @foreach ($b['items'] ?? [] as $f)
        <details class="faq__item"><summary>{{ $f['q'] }}</summary><div class="faq__a">@if (! empty($f['media_id']) && ($fm = $mediaMap[$f['media_id']] ?? null))<figure class="faq__img"><x-picture :media="$fm" sizes="(min-width: 900px) 40vw, 90vw" :alt="$f['alt'] ?? $fm->publicAlt()" /></figure>@endif @if (\App\Support\RichText::isHtml($f['a']))<p>{!! \App\Support\RichText::html($f['a']) !!}</p>@else @foreach (preg_split('/\n\s*\n/', trim($f['a'])) as $para)<p>{!! nl2br(e($para)) !!}</p>@endforeach @endif</div></details>
      @endforeach
    </div>
    @break
  @case('table')
    <div class="table-scroll"><table>@foreach ($b['rows'] as $i => $row)<tr>@foreach ($row as $cell)@if ($i === 0)<th scope="col">{{ $cell }}</th>@else<td>{{ $cell }}</td>@endif @endforeach</tr>@endforeach</table></div>
    @break
  @case('image')
    @php $m = $mediaMap[$b['media_id'] ?? 0] ?? null; @endphp
    @if ($m)
      @php $cap = $m->captionText(); @endphp
      <figure class="blk-figure"><x-picture :media="$m" :sizes="$sizes ?? '(min-width: 1024px) 860px, 100vw'" :eager="$eager ?? false" :alt="(\App\Models\Media::isWeakAlt($b['alt'] ?? null) ? $m->publicAlt() : trim($b['alt'])) ?: (string) $altContext" />@if ($cap)<figcaption>{{ $cap }}</figcaption>@endif</figure>
    @endif
    @break
  @case('button')
    @php $href = \App\Support\BlockLayout::href($b['href'] ?? ''); @endphp
    @if ($href)<p><a class="link-arrow" href="{{ $href }}">{{ $b['text'] }}</a></p>@endif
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
  @default
@endswitch
