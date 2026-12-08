{{-- Portfolio "window" cards: left sash = project name, right sash = category; click opens the gallery. --}}
<ul class="windows">
  @foreach ($projects as $p)
    @php
      $t = $p->translation(); $cat = $p->category?->name() ?? ''; $cover = $p->coverImage(); $n = $p->media->count();
      $payload = [
        'title' => $t->title, 'category' => $cat, 'url' => $p->needs_review ? null : $p->url(),
        'images' => $p->media->map(fn ($m) => [
          'src' => $m->fallbackUrl(1600), 'srcset' => $m->srcset('avif') ?: $m->srcset('webp'),
          'thumb' => $m->fallbackUrl(480), 'alt' => $m->publicAlt() ?: $t->title,
        ])->values(),
      ];
    @endphp
    <li data-project data-category="{{ $p->category?->key }}">
      <button class="window" type="button" data-open aria-haspopup="dialog">
        <span class="window__frame">
          <span class="window__opening">
            @if ($cover)<x-picture :media="$cover" img-class="window__photo" sizes="(min-width: 1200px) 30vw, (min-width: 700px) 45vw, 92vw" :decorative="true" :max="1024" :eager="$loop->index < 3 && ($eagerFirst ?? false)" />@endif
            <span class="window__sash window__sash--l">
              <span><span class="window__kind">{{ __('site.project') }}</span> <span class="window__name">{{ $t->title }}</span></span>
              <span class="window__handle" aria-hidden="true"></span>
            </span>
            <span class="window__sash window__sash--r">
              <span class="window__cat">{{ $cat }}</span>
              <span class="window__handle" aria-hidden="true"></span>
              <span class="window__count">{{ trans_choice('site.photos', $n, ['n' => $n]) }}</span>
            </span>
            <span class="window__view">{{ __('site.open_project') }}</span>
          </span>
        </span>
      </button>
      <script type="application/json" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">@json($payload)</script>
    </li>
  @endforeach
</ul>
