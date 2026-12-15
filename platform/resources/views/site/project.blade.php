@extends('site.layout')
@section('content')
  <header class="page-head">
    <div class="container">
      @include('site.partials.breadcrumbs')
      <h1{!! $translated ? '' : ' lang="'.e($t->locale).'"' !!}>{{ \Illuminate\Support\Str::ucfirst($t->title) }}</h1>
      @unless ($translated)<p class="page-head__note">{{ __('site.only_in_original') }}</p>@endunless
      <dl class="spec">
        @if ($project->category)<dt>{{ __('site.category') }}</dt><dd>{{ $project->category->name() }}</dd>@endif
        @if ($project->locality)<dt>{{ __('site.location') }}</dt><dd>{{ $project->locality }}@if ($project->county), {{ $project->county }}@endif</dd>@endif
        @if ($project->year)<dt>{{ __('site.year') }}</dt><dd class="num">{{ $project->year }}</dd>@endif
        @if ($t->systems_used)<dt>{{ __('site.systems_used') }}</dt><dd>{{ $t->systems_used }}</dd>@endif
      </dl>
    </div>
  </header>
  @php
    $cat = $project->category?->name() ?? '';
    $gallery = ['title' => $t->title, 'category' => $cat, 'url' => null, 'images' => $project->media->map(fn ($m, $i) => [
      'src' => $m->fallbackUrl(1600), 'srcset' => $m->srcset('avif') ?: $m->srcset('webp'), 'thumb' => $m->fallbackUrl(480),
      'alt' => $m->publicAlt() ?: $t->title.' — '.($i + 1),
    ])->values()];
  @endphp
  <section class="section" data-portfolio data-i18n='@json(['photo' => __('site.photo')])'>
    <script type="application/json" data-gallery nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">@json($gallery)</script>
    <div class="container">
      @if ($t->description)<div class="prose"{!! $translated ? '' : ' lang="'.e($t->locale).'"' !!}>{!! nl2br(e($t->description)) !!}</div>@endif
      {{-- every photo whole, in its own proportion (justified rows) --}}
      <div class="project-gallery jg">
        @foreach ($project->media as $i => $m)
          <a class="jg__box {{ \App\Support\ImageRatio::class($m) }}" href="{{ $m->fallbackUrl(1600) }}" data-index="{{ $i }}" aria-haspopup="dialog"><x-picture :media="$m" sizes="(min-width: 760px) 50vw, 100vw" :eager="$i === 0" :alt="$m->publicAlt() ?: $t->title.' — '.($i + 1)" /></a>
        @endforeach
      </div>
      <p><a class="link-arrow" href="{{ $seo->breadcrumbs[1]['url'] }}">{{ __('site.back_to_portfolio') }}</a></p>
    </div>
  </section>
  @include('site.partials.lightbox')
  @include('site.partials.cta')
  @push('scripts')@vite('resources/js/portfolio.js')@endpush
@endsection
