@extends('site.layout')
@section('content')
  @php
    $coverageOrder = ['local', 'regular', 'on_request', 'none'];
    $countyPage = fn ($id) => ($byCounty[$id] ?? collect())->first(fn ($p) => ! $p->geo_locality_id && ! $p->geo_service_id);
  @endphp
  <header class="page-head">
    <div class="container">
      @include('site.partials.breadcrumbs')
      <h1>{{ __('site.areas_title') }}</h1>
      <p class="lead">{{ __('site.areas_intro', ['city' => $origin]) }}</p>
    </div>
  </header>
  <section class="section" aria-labelledby="map-title">
    <div class="container geo">
      <h2 id="map-title" class="visually-hidden">{{ __('site.areas_map') }}</h2>
      <figure class="geo-map" data-geo-map>
        <svg viewBox="{{ $map['viewBox'] }}" role="group" aria-label="{{ __('site.areas_map') }}">
          @foreach ($map['paths'] as $code => $shape)
            @php $c = $counties[$code] ?? null; $cp = $c ? $countyPage($c->id) : null; $cov = $c->coverage ?? 'none'; @endphp
            @if ($c)
              @php $label = $c->name.' — '.__('site.coverage_'.$cov); @endphp
              @if ($cp)
                <a href="{{ $cp->url() }}" class="geo-map__area geo-map__area--{{ $cov }} has-page" data-geo-name="{{ $label }}"><path d="{{ $shape['d'] }}"><title>{{ $label }}</title></path></a>
              @else
                <path class="geo-map__area geo-map__area--{{ $cov }}" d="{{ $shape['d'] }}" data-geo-name="{{ $label }}" tabindex="-1"><title>{{ $label }}</title></path>
              @endif
            @endif
          @endforeach
        </svg>
        <figcaption>
          <p class="geo-map__info" data-geo-info aria-live="polite">{{ __('site.areas_hint') }}</p>
          <ul class="geo-legend">
            @foreach ($coverageOrder as $cov)
              @if ($counties->where('coverage', $cov)->isNotEmpty())
                <li><span class="geo-legend__swatch geo-map__area--{{ $cov }}"></span>{{ __('site.coverage_'.$cov) }}</li>
              @endif
            @endforeach
          </ul>
          <p class="geo-map__credit">{{ __('site.map_credit') }}</p>
        </figcaption>
      </figure>

      <div class="geo-list">
        @foreach ($coverageOrder as $cov)
          @php $group = $counties->where('coverage', $cov)->sortBy('name'); @endphp
          @continue($group->isEmpty() || $cov === 'none')
          <section class="geo-group" aria-labelledby="cov-{{ $cov }}">
            <h2 id="cov-{{ $cov }}" class="h4">{{ __('site.coverage_'.$cov) }}</h2>
            @if ($cov === 'on_request')
              <p class="geo-group__note">{{ __('site.areas_on_request') }}</p>
            @endif
            <ul class="geo-group__list @if ($cov === 'on_request') geo-group__list--inline @endif">
              @foreach ($group as $c)
                @php $pages = $byCounty[$c->id] ?? collect(); $cp = $countyPage($c->id); @endphp
                <li>
                  @if ($cp)<a href="{{ $cp->url() }}">{{ $c->name }}</a>@else{{ $c->name }}@endif
                  @if ($pages->count() > ($cp ? 1 : 0))
                    <ul class="geo-group__pages">
                      @foreach ($pages->reject(fn ($p) => $cp && $p->is($cp)) as $p)
                        <li><a href="{{ $p->url() }}">{{ $p->translation()->title }}</a></li>
                      @endforeach
                    </ul>
                  @endif
                </li>
              @endforeach
            </ul>
          </section>
        @endforeach
        <p class="geo-group__note">{{ __('site.areas_terms') }}</p>
      </div>
    </div>
  </section>
  @include('site.partials.cta')
@endsection
