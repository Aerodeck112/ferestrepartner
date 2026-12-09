@extends('site.layout')
@php
  $locale = app()->getLocale();
  $L = fn ($p) => \App\Support\Locales::url($p);
@endphp
@push('preload')
  @if ($hero && $hero->srcset('webp'))<link rel="preload" as="image" imagesrcset="{{ $hero->srcset('avif') ?: $hero->srcset('webp') }}" imagesizes="100vw" fetchpriority="high">@endif
@endpush
@section('content')
  {{-- Hero: the window opens once onto real project photos; then they change like the products themselves —
       a casement swinging open, a roller shutter rolling up, a sliding door gliding across (slider.js). --}}
  @php $n = $slides->count(); @endphp
  <section class="hero" data-hero aria-labelledby="hero-title">
    <div class="hero__slides" id="hero-slides" @if ($n > 1) data-slider data-interval="{{ $slideInterval * 1000 }}" role="group" aria-roledescription="carousel" aria-label="{{ __('site.slider_label') }}" @endif>
      @foreach ($slides as $i => $s)
        @php $alt = $s['media']->publicAlt() ?: ($s['title'] ? __('site.slide_alt', ['title' => $s['title']]) : __('site.slide_alt_generic', ['n' => $i + 1])); @endphp
        <figure @class(['hero__slide', 'is-active' => $i === 0]) data-slide @if ($n > 1) role="group" aria-roledescription="slide" aria-label="{{ __('site.slide_n', ['n' => $i + 1, 'total' => $n]) }}" @endif @if ($i > 0) aria-hidden="true" @endif>
          @if ($i === 0)
            <x-picture :media="$s['media']" class="hero__media" sizes="100vw" :eager="true" :max="2400" :alt="$alt" />
          @else
            <template data-slide-media><x-picture :media="$s['media']" class="hero__media" sizes="100vw" :max="2400" :alt="$alt" /></template>
          @endif
        </figure>
      @endforeach
    </div>
    <div class="hero__sashes" aria-hidden="true"><span class="hero__sash hero__sash--l"></span><span class="hero__sash hero__sash--r"></span></div>
    <div class="container hero__content">
      <h1 id="hero-title">{{ __('site.hero_title') }}</h1>
      <p class="lead">{{ __('site.hero_lead') }}</p>
      <div class="btn-row">
        <a class="btn btn--primary" href="{{ $sysPages['quote']['url'] ?? '#' }}">{{ __('site.request_quote') }}</a>
        @isset($sysPages['portfolio'])<a class="btn" href="{{ $sysPages['portfolio']['url'] }}">{{ __('site.see_projects') }}</a>@endisset
      </div>
      @if ($n)
      <div class="hero__deck" data-slider-deck>
        <div class="hero__captions" aria-live="off" data-captions>
          @foreach ($slides as $i => $s)
            <p @class(['hero__caption', 'is-current' => $i === 0]) data-caption @if ($i > 0) hidden @endif>
              @if ($s['url'])<a href="{{ $s['url'] }}">@endif
              @if ($s['title'])<span class="hero__caption-title">{{ $s['title'] }}</span>@endif
              @if ($s['category'])<span class="hero__caption-cat">{{ $s['category'] }}</span>@endif
              @if ($s['url'])</a>@endif
            </p>
          @endforeach
        </div>
        @if ($n > 1)
        <div class="hero__controls" data-slider-controls>
          <span class="hero__counter" aria-hidden="true"><span data-counter>1</span> / {{ $n }}</span>
          <ol class="hero__dots">
            @foreach ($slides as $i => $s)
              <li><button type="button" @class(['hero__dot', 'is-current' => $i === 0]) data-goto="{{ $i }}" aria-controls="hero-slides"
                  aria-label="{{ __('site.slider_goto', ['n' => $i + 1, 'title' => $s['title'] ?? '']) }}" @if ($i === 0) aria-current="true" @endif><span class="hero__dot-fill"></span></button></li>
            @endforeach
          </ol>
          <button type="button" class="hero__ctl" data-prev aria-controls="hero-slides" aria-label="{{ __('site.slider_prev') }}"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M15 5l-7 7 7 7" fill="none" stroke="currentColor" stroke-width="2"/></svg></button>
          <button type="button" class="hero__ctl" data-next aria-controls="hero-slides" aria-label="{{ __('site.slider_next') }}"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M9 5l7 7-7 7" fill="none" stroke="currentColor" stroke-width="2"/></svg></button>
          <button type="button" class="hero__ctl" data-play aria-controls="hero-slides" aria-label="{{ __('site.slider_pause') }}" data-label-pause="{{ __('site.slider_pause') }}" data-label-play="{{ __('site.slider_play') }}">
            <svg class="i-pause" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M8 5v14M16 5v14" fill="none" stroke="currentColor" stroke-width="2.4"/></svg>
            <svg class="i-play" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M7 4.5v15l13-7.5z" fill="currentColor"/></svg>
          </button>
        </div>
        @endif
      </div>
      @endif
    </div>
  </section>

  {{-- Product names gliding past like profiles on a production line (decorative; the real links are in the menu) --}}
  @if (! empty($nav['children']))
  <div class="marquee" aria-hidden="true">
    <div class="marquee__track">
      @for ($k = 0; $k < 2; $k++)
        <ul>@foreach ($nav['children'] as $item)<li>{{ $item['label'] }}</li>@endforeach</ul>
      @endfor
    </div>
  </div>
  @endif

  {{-- Company --}}
  <section class="section" aria-labelledby="intro-title">
    <div class="container grid intro-grid">
      <div class="span-7">
        <h2 id="intro-title" class="intro__claim">{{ __('site.intro_title') }}</h2>
      </div>
      <div class="span-5">
        <p class="lead">{{ __('site.intro_text') }}</p>
        @isset($sysPages['about'])<p><a class="link-arrow" href="{{ $sysPages['about']['url'] }}">{{ $sysPages['about']['title'] }}</a></p>@endisset
      </div>
    </div>
    <div class="container">
      <dl class="facts">
        <div><dt>{{ __('site.fact_since') }}</dt><dd class="num">{{ $company('founded') }}</dd></div>
        <div><dt>{{ __('site.fact_systems') }}</dt><dd class="facts__text">{{ __('site.fact_systems_value') }}</dd></div>
        <div><dt>{{ __('site.fact_place') }}</dt><dd class="facts__text">{{ $company('city') }}, {{ $company('street') }}</dd></div>
      </dl>
    </div>
  </section>

  {{-- The product presentations written for the old home page (home page blocks, editable in the page editor) --}}
  @if (! empty($features))
  <section class="section featured" @if ($statement) aria-labelledby="featured-title" @else aria-label="{{ $features[0]['title'] }}" @endif>
    <div class="container">
      @if ($statement)<h2 id="featured-title" class="featured__statement">{{ $statement }}</h2>@endif
      <div class="featured__list">
        @foreach ($features as $f)
          <article class="featured__item">
            @if ($f['media'])
              <div class="featured__img"><x-picture :media="$f['media']" sizes="(min-width: 900px) 50vw, 100vw" :alt="\App\Models\Media::isWeakAlt($f['media']->publicAlt()) ? $f['title'] : $f['media']->publicAlt()" /></div>
            @endif
            <div class="featured__body">
              @if ($f['tagline'])<p class="featured__tagline">{{ $f['tagline'] }}</p>@endif
              <h3>{{ $f['title'] }}</h3>
              <p>{{ $f['text'] }}</p>
              @if ($f['href'] && $f['link'])<p><a class="link-arrow" href="{{ $f['href'] }}">{{ $f['link'] }}</a></p>@endif
            </div>
          </article>
        @endforeach
      </div>
    </div>
  </section>
  @endif

  {{-- Product range (from the category tree) --}}
  <section class="section section--pvc" aria-labelledby="range-title">
    <div class="container">
      <div class="grid section-head">
        <h2 id="range-title" class="span-6">{{ __('site.range_title') }}</h2>
        <p class="lead span-6">{{ $rangeLead ?? __('site.range_lead') }}</p>
      </div>
      <div class="range">
        @foreach ($categories as $c)
          @php $url = $c->url(); $img = isset($cardImages[$c->id]) ? ($cardMedia[$cardImages[$c->id]] ?? null) : null; $n = $c->children()->where('show_in_menu', true)->count(); @endphp
          @continue(! $url)
          <a class="range__item" href="{{ $url }}">
            <div class="range__img">@if ($img)<x-picture :media="$img" sizes="(min-width: 900px) 50vw, 100vw" :decorative="true" />@endif</div>
            <div class="range__body">
              <h3>{{ $c->label() }}</h3>
              @if ($n)<span class="range__count">{{ __('site.subcategories', ['n' => $n]) }}</span>@endif
            </div>
          </a>
        @endforeach
      </div>
    </div>
  </section>

  {{-- Systems --}}
  <section class="section section--dark" aria-labelledby="sys-title">
    <div class="container">
      <div class="grid section-head">
        <h2 id="sys-title" class="span-6">{{ __('site.systems_title') }}</h2>
        <p class="lead span-6">{{ __('site.systems_lead') }}</p>
      </div>
      <div class="systems">
        @foreach (__('site.systems') as $key => $s)
          <div class="systems__col">
            <h3>{{ $s['name'] }}</h3>
            <p>{{ $s['text'] }}</p>
            @if (! empty($systems[$key]) && $systems[$key]->count())
              <ul>@foreach ($systems[$key] as $sp)<li><a href="{{ $L($sp->path) }}">{{ $sp->title }}</a></li>@endforeach</ul>
            @endif
          </div>
        @endforeach
      </div>
    </div>
  </section>

  {{-- Projects: window cards --}}
  @if ($projects->count())
  <section class="section" aria-labelledby="proj-title" data-portfolio data-i18n='@json(['photo' => __('site.photo'), 'shown' => __('site.shown', ['n' => '{n}'])])'>
    <div class="container">
      <div class="grid section-head section-head--end">
        <div class="span-7">
          <h2 id="proj-title">{{ __('site.projects_title') }}</h2>
          <p class="lead">{{ __('site.projects_lead') }}</p>
        </div>
        @isset($sysPages['portfolio'])<p class="span-5 section-head__aside"><a class="link-arrow" href="{{ $sysPages['portfolio']['url'] }}">{{ __('site.all_projects') }}</a></p>@endisset
      </div>
      @include('site.partials.windows', ['projects' => $projects])
    </div>
  </section>
  @include('site.partials.lightbox')
  @push('scripts')@vite('resources/js/portfolio.js')@endpush
  @endif

  {{-- Process (a real sequence) --}}
  <section class="section section--pvc" aria-labelledby="process-title">
    <div class="container">
      <h2 id="process-title">{{ __('site.process_title') }}</h2>
      <ol class="process">
        @foreach (__('site.process') as [$h, $p])
          <li><h3>{{ $h }}</h3><p>{{ $p }}</p></li>
        @endforeach
      </ol>
    </div>
  </section>

  {{-- Audiences --}}
  <section class="section" aria-label="{{ __('site.audience_private_title') }} / {{ __('site.audience_pro_title') }}">
    <div class="container audiences">
      <div class="audience">
        <h2>{{ __('site.audience_private_title') }}</h2>
        <p>{{ __('site.audience_private_text') }}</p>
        @if (! empty($nav['url']))<a class="btn" href="{{ $nav['url'] }}">{{ __('site.see_range') }}</a>@endif
      </div>
      <div class="audience audience--dark">
        <h2>{{ __('site.audience_pro_title') }}</h2>
        <p>{{ __('site.audience_pro_text') }}</p>
        <a class="btn btn--on-dark" href="{{ $sysPages['quote']['url'] ?? '#' }}">{{ __('site.audience_pro_cta') }}</a>
      </div>
    </div>
  </section>

  {{-- Contact / showroom --}}
  @include('site.partials.contact-band')
@endsection
