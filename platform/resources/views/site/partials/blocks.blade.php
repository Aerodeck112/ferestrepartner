{{-- Renders ordered content blocks (imported pages / page builder). $blocks, $mediaMap --}}
@php $pendingImages = []; @endphp
@foreach ($blocks as $b)
  @switch($b['type'])
    @case('heading')
      @php $lvl = min(max((int) ($b['level'] ?? 2), 2), 4); @endphp
      <h{{ $lvl }}>{{ $b['text'] }}</h{{ $lvl }}>
      @break
    @case('paragraph')
      <p>{{ $b['text'] }}</p>
      @break
    @case('list')
      <ul>@foreach ($b['items'] as $item)<li>{{ $item }}</li>@endforeach</ul>
      @break
    @case('table')
      <table>@foreach ($b['rows'] as $i => $row)<tr>@foreach ($row as $cell)@if ($i === 0)<th scope="col">{{ $cell }}</th>@else<td>{{ $cell }}</td>@endif @endforeach</tr>@endforeach</table>
      @break
    @case('image')
      @php $m = $mediaMap[$b['media_id']] ?? null; @endphp
      @if ($m)
        <figure><x-picture :media="$m" sizes="(min-width: 1024px) 736px, 100vw" :alt="$b['alt'] ?: $m->altText()" /></figure>
      @endif
      @break
    @case('button')
      @php $href = preg_replace('#^https?://(www\.)?ferestrepartner\.ro#', '', $b['href'] ?? '') ?: '#'; @endphp
      @if ($href && $href !== '#')<p><a class="link-arrow" href="{{ $href }}">{{ $b['text'] }}</a></p>@endif
      @break
    @case('video')
    @case('embed')
      @break
    @default
  @endswitch
@endforeach
