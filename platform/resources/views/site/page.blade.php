@extends('site.layout')
@section('content')
  <header class="page-head">
    <div class="container">
      @include('site.partials.breadcrumbs')
      <h1>{{ \Illuminate\Support\Str::ucfirst($t->title) }}</h1>
    </div>
  </header>
  <div class="section">
    <div @class(['container', 'content-layout', 'content-layout--single' => ! $subpages->count()])>
      <article class="content-main">
        @php
          // the legacy H1 is rendered in the page head; drop a duplicate first heading
          $blocks = $t->blocks ?? [];
          if (($blocks[0]['type'] ?? '') === 'heading' && trim($blocks[0]['text']) === trim($t->title)) array_shift($blocks);
        @endphp
        @include('site.partials.blocks', ['blocks' => $blocks, 'mediaMap' => $mediaMap])
      </article>
      @if ($subpages->count())
        <aside class="content-aside" aria-labelledby="sub-title">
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
