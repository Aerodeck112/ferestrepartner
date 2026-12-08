@extends('site.layout')
@section('content')
  @php $quote = ($sysPages['quote']['url'] ?? '#').($quoteQuery ? '?'.$quoteQuery : ''); @endphp
  <header class="page-head">
    <div class="container">
      @include('site.partials.breadcrumbs')
      <h1>{{ $t->title }}</h1>
      @if ($t->intro)<p class="lead">{{ $t->intro }}</p>@endif
      <ul class="geo-facts">
        <li>{{ __('site.coverage_'.$page->county->coverage) }}</li>
        @if ($distance)<li>{{ __('site.areas_distance', ['km' => $distance, 'city' => $origin]) }}</li>@endif
      </ul>
    </div>
  </header>
  <div class="section">
    <div class="container content-layout">
      <article class="prose">
        @if ($page->hero)<figure><x-picture :media="$page->hero" sizes="(min-width: 1024px) 736px, 100vw" :alt="$page->hero->publicAlt()" /></figure>@endif
        @include('site.partials.blocks', ['blocks' => $t->blocks ?? [], 'mediaMap' => $mediaMap])
        @if ($t->travel_info)
          <h2>{{ __('site.areas_travel') }}</h2>
          @foreach (preg_split('/\n\s*\n/', trim($t->travel_info)) as $para)<p>{!! nl2br(e($para)) !!}</p>@endforeach
          <p class="geo-group__note">{{ __('site.areas_terms') }}</p>
        @endif
        @if ($faq)
          <h2>{{ __('site.faq') }}</h2>
          <div class="faq">
            @foreach ($faq as $f)
              <details class="faq__item"><summary>{{ $f['q'] }}</summary><div class="faq__a">@foreach (preg_split('/\n\s*\n/', trim($f['a'])) as $para)<p>{!! nl2br(e($para)) !!}</p>@endforeach</div></details>
            @endforeach
          </div>
        @endif
        <p><a class="btn btn--primary" href="{{ $quote }}">{{ __('site.areas_quote', ['place' => $page->locality?->name ?? $page->county->name]) }}</a></p>
      </article>
      <aside class="content-aside">
        @if ($servicePage && ($sp = $servicePage->translation()) && $sp->isPublic())
          <h2 class="h4">{{ __('site.areas_about_service') }}</h2>
          <ul class="subnav"><li><a href="{{ $servicePage->publicUrl() }}">{{ \Illuminate\Support\Str::ucfirst($sp->title) }}</a></li></ul>
        @endif
        @if ($siblings->isNotEmpty())
          <h2 class="h4">{{ __('site.areas_more', ['place' => $page->county->name]) }}</h2>
          <ul class="subnav">
            @foreach ($siblings as $s)<li><a href="{{ $s->url() }}">{{ $s->translation()->title }}</a></li>@endforeach
          </ul>
        @endif
        @if ($page->county->localities->where('is_served', true)->isNotEmpty() && ! $page->locality)
          <h2 class="h4">{{ __('site.areas_localities') }}</h2>
          <p class="geo-localities">{{ $page->county->localities->where('is_served', true)->pluck('name')->implode(', ') }}</p>
        @endif
        <p><a class="link-arrow" href="{{ \App\Support\Locales::url(__('routes.areas')) }}">{{ __('site.areas_all') }}</a></p>
      </aside>
    </div>
  </div>
  @if ($projects->isNotEmpty())
    <section class="section section--pvc" aria-labelledby="area-projects" data-portfolio data-i18n='@json(['photo' => __('site.photo'), 'shown' => __('site.shown', ['n' => '{n}'])])'>
      <div class="container">
        <h2 id="area-projects">{{ __('site.areas_projects') }}</h2>
        @include('site.partials.windows', ['projects' => $projects, 'eagerFirst' => false])
      </div>
    </section>
    @include('site.partials.lightbox')
    @push('scripts')@vite('resources/js/portfolio.js')@endpush
  @endif
@endsection
