@extends('site.layout')
@section('content')
  <header class="page-head">
    <div class="container">
      @include('site.partials.breadcrumbs')
      <h1>{{ \Illuminate\Support\Str::ucfirst($t->title) }}</h1>
    </div>
  </header>
  @php
    // the legacy H1 is rendered in the page head; drop a duplicate first heading
    $blocks = $t->blocks ?? [];
    foreach ($blocks as $k => $b) { // the first block that shows something (row markers come before it)
      if (in_array($b['type'] ?? '', ['row', 'col', 'spacer'], true)) continue;
      if (($b['type'] ?? '') === 'heading' && mb_strtolower(trim($b['text'])) === mb_strtolower(trim($t->title))) {
        unset($blocks[$k]); // the page title is already shown above, with the gap that followed it
        while (($blocks[$k + 1]['type'] ?? '') === 'spacer') unset($blocks[++$k]);
        $blocks = array_values($blocks);
      }
      break;
    }
    // a page laid out as on the old site takes the whole width; the section's pages are listed under it
    $wide = \App\Support\BlockLayout::structured($blocks);
  @endphp
  <div class="section">
    <div @class(['container', 'content-layout', 'content-layout--single' => $wide || ! $subpages->count()])>
      <article class="content-main">
        @include('site.partials.blocks', ['blocks' => $blocks, 'mediaMap' => $mediaMap])
      </article>
      @if ($subpages->count())
        <aside @class(['content-aside', 'content-aside--below' => $wide]) aria-labelledby="sub-title">
          <h2 id="sub-title" class="h4">{{ __('site.in_section') }}</h2>
          <ul class="subnav">
            @foreach ($subpages as $sp)
              @php $st = $sp->translation(); @endphp
              @if ($st)<li><a href="{{ \App\Support\Locales::url($st->path) }}">{{ $st->title }}</a></li>@endif
            @endforeach
          </ul>
        </aside>
      @endif
    </div>
  </div>
  @if ($page->template === 'contact')
    @include('site.partials.contact-band')
  @else
    @include('site.partials.cta')
  @endif
@endsection
