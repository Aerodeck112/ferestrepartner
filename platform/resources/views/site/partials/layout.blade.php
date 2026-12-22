{{-- Blocks laid out as on the old site (App\Support\BlockLayout::tree): rows of columns, pictures at the width they had
     in their column, formatted text, buttons. $nodes, $frac (share of the content width), $mediaMap, $lb (picture →
     position in the page's photo viewer), $hl, $alt, $state (ArrayObject: first picture still to come) --}}
@foreach ($nodes as $n)
  @if ($n['kind'] === 'row')
    <div @class(['lay-row', 'lay-row--'.count($n['cols']), 'lay-max lay-max-'.(int) (round(($n['max'] ?? 0) / 40) * 40) => ($n['max'] ?? 0) > 0, 'lay-row--mid' => ($n['valign'] ?? null) === 'middle', 'lay-row--end' => ($n['valign'] ?? null) === 'bottom'])>
      @foreach ($n['cols'] as $c)
        <div class="lay-col {{ \App\Support\BlockLayout::widthClass($c['w']) }}">
          @include('site.partials.layout', ['nodes' => $c['nodes'], 'frac' => $frac * $c['w'] / 100])
        </div>
      @endforeach
    </div>
  @else
    @php $b = $n['b']; $align = in_array($b['align'] ?? null, ['center', 'right'], true) ? 't-'.$b['align'] : null; @endphp
    @switch($b['type'])
      @case('heading')
        @php $lvl = $hl->next($b['level'] ?? 2); @endphp
        <h{{ $lvl }} @class(['lay-h', $align])>{{ $b['text'] }}</h{{ $lvl }}>
        @break
      @case('paragraph')
        <p @class(['lay-p', $align])>{!! \App\Support\RichText::html($b['text'] ?? '') !!}</p>
        @break
      @case('list')
        @php $tag = ! empty($b['ordered']) ? 'ol' : 'ul'; @endphp
        <{{ $tag }} class="lay-list">@foreach ($b['items'] ?? [] as $item)<li>{!! \App\Support\RichText::html(is_array($item) ? ($item['text'] ?? '') : $item) !!}</li>@endforeach</{{ $tag }}>
        @break
      @case('image')
        @php $m = $mediaMap[$b['media_id'] ?? 0] ?? null; @endphp
        @if ($m)
          @php
            $w = max(5, min(100, (int) ($b['w'] ?? 100)));
            $px = (int) max(120, min(1600, round(1360 * $frac * $w / 100)));
            $eager = $state['first']; $state['first'] = false;
            $href = filled($b['href'] ?? null) ? \App\Support\BlockLayout::href($b['href']) : null;
            $idx = $href ? null : ($lb[$n['i']] ?? null);
            $cap = filled($b['caption'] ?? null) ? $b['caption'] : $m->captionText();
          @endphp
          <figure @class(['lay-img', 'lay-iw'.(int) (round($w / 5) * 5), 'lay-img--center' => ($b['align'] ?? null) === 'center', 'lay-img--right' => ($b['align'] ?? null) === 'right', 'lay-img--fl' => ($b['float'] ?? null) === 'left', 'lay-img--fr' => ($b['float'] ?? null) === 'right'])>
            @if ($href)<a href="{{ $href }}">@elseif ($idx !== null)<a class="lay-zoom" href="{{ $m->fallbackUrl(1600) }}" data-index="{{ $idx }}" aria-haspopup="dialog">@endif<x-picture :media="$m" :sizes="'(min-width: 1024px) '.$px.'px, '.($frac * $w > 45 ? '100vw' : '50vw')" :eager="$eager" :alt="$alt($b, $m)" />@if ($href || $idx !== null)</a>@endif
            @if ($cap)<figcaption>{{ $cap }}</figcaption>@endif
          </figure>
        @endif
        @break
      @case('banner')
        @php $m = $mediaMap[$b['media_id'] ?? 0] ?? null; @endphp
        @if ($m)
          @php
            $r = (float) ($b['r'] ?? 1.78);
            $rc = collect([100, 133, 150, 178, 200, 240, 300, 400])->sortBy(fn ($x) => abs($x - $r * 100))->first();
            $eager = $state['first']; $state['first'] = false;
            $idx = $lb[$n['i']] ?? null;
          @endphp
          <figure @class(['lay-banner', 'lay-r'.$rc, 'lay-banner--text' => filled($b['text'] ?? null)])>
            @if ($idx !== null)<a class="lay-zoom" href="{{ $m->fallbackUrl(1600) }}" data-index="{{ $idx }}" aria-haspopup="dialog">@endif<x-picture :media="$m" :sizes="'(min-width: 1024px) '.(int) min(1600, round(1360 * $frac)).'px, 100vw'" :eager="$eager" :alt="$alt($b, $m)" />@if ($idx !== null)</a>@endif
            @if (filled($b['text'] ?? null))<figcaption class="lay-banner__text">{!! nl2br(e($b['text'])) !!}</figcaption>@endif
          </figure>
        @endif
        @break
      @case('gallery')
        <ul class="lay-gallery lay-gallery--{{ (int) ($b['cols'] ?? 4) }}">
          @foreach ($b['items'] ?? [] as $k => $g)
            @php $m = $mediaMap[$g['media_id'] ?? 0] ?? null; @endphp
            @continue(! $m)
            @php $eager = $state['first']; $state['first'] = false; $idx = $lb[$n['i'].'.'.$k] ?? null; @endphp
            <li><figure>
              <a class="lay-zoom" href="{{ $m->fallbackUrl(1600) }}" data-index="{{ $idx }}" aria-haspopup="dialog"><x-picture :media="$m" :sizes="'(min-width: 1024px) '.(int) round(1360 * $frac / max(1, (int) ($b['cols'] ?? 4))).'px, 50vw'" :eager="$eager" :alt="$alt($g, $m)" /></a>
              @if (filled($g['caption'] ?? null))<figcaption>{{ $g['caption'] }}</figcaption>@endif
            </figure></li>
          @endforeach
        </ul>
        @break
      @case('button')
        @php $href = \App\Support\BlockLayout::href($b['href'] ?? ''); @endphp
        @if ($href)<p @class(['lay-btn', $align])><a class="btn btn--primary" href="{{ $href }}">{{ $b['text'] }}</a></p>@endif
        @break
      @case('spacer')
        <div class="lay-sp lay-sp-{{ max(1, min(4, (int) round(((int) ($b['h'] ?? 30)) / 25))) }}" aria-hidden="true"></div>
        @break
      @case('divider')
        <hr class="lay-hr">
        @break
      @default
        @include('site.partials.block', ['b' => $b])
    @endswitch
  @endif
@endforeach
