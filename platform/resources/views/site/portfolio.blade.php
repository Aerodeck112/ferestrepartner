@extends('site.layout')
@section('content')
  <header class="page-head">
    <div class="container">
      @include('site.partials.breadcrumbs')
      <h1>{{ \Illuminate\Support\Str::ucfirst($t->title) }}</h1>
      <p class="lead">{{ __('site.portfolio_lead') }}</p>
    </div>
  </header>
  <section class="section" data-portfolio data-i18n='@json(['photo' => __('site.photo'), 'shown' => __('site.shown', ['n' => '{n}'])])'>
    <div class="container">
      @if ($categories->count() > 1)
        <ul class="filters" aria-label="{{ __('site.filter_label') }}">
          <li><button type="button" data-filter="*" aria-pressed="true">{{ __('site.filter_all') }}<span class="count">{{ $projects->count() }}</span></button></li>
          @foreach ($categories as $c)
            <li><button type="button" data-filter="{{ $c->key }}" aria-pressed="false">{{ $c->name() }}<span class="count">{{ $projects->where('project_category_id', $c->id)->count() }}</span></button></li>
          @endforeach
        </ul>
        <p class="visually-hidden" aria-live="polite" data-filter-status></p>
      @endif
      @include('site.partials.windows', ['projects' => $projects, 'eagerFirst' => true])
    </div>
  </section>
  @include('site.partials.lightbox')
  @include('site.partials.cta')
  @push('scripts')@vite('resources/js/portfolio.js')@endpush
@endsection
