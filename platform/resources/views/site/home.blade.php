@extends('site.layout')
@php
  $locale = app()->getLocale();
  $L = fn ($p) => \App\Support\Locales::url($p);
@endphp
@push('preload')
  @if ($hero && $hero->srcset('webp'))<link rel="preload" as="image" imagesrcset="{{ $hero->srcset('avif') ?: $hero->srcset('webp') }}" imagesizes="100vw" fetchpriority="high">@endif
@endpush
@section('content')
  {{-- Hero: the slider of the WordPress site, rebuilt without Slider Revolution (slider.js + site.css "Hero slider").
       Full-width photo that fades in and slowly zooms, a large Bebas Neue title whose letters rise one by one, one white
       button, a vertical yellow progress rail with the slide number, social links and "scroll down". --}}
  @php $n = $slides->count(); $fb = $company('facebook'); $ig = $company('instagram'); @endphp
  <section class="fps" data-hero aria-labelledby="hero-title">
    <h1 id="hero-title" class="visually-hidden">{{ __('site.hero_title') }}</h1>
    <div class="fps__slides" id="hero-slides" @if ($n > 1) data-slider data-interval="{{ $slideInterval * 1000 }}" role="group" aria-roledescription="carousel" aria-label="{{ __('site.slider_label') }}" @endif>
      @foreach ($slides as $i => $s)
        @php $alt = $s['media']->publicAlt() ?: ($s['title'] ? __('site.slide_alt', ['title' => $s['title']]) : __('site.slide_alt_generic', ['n' => $i + 1])); @endphp
        <div @class(['fps__slide', 'is-active' => $i === 0]) data-slide @if ($n > 1) role="group" aria-roledescription="slide" aria-label="{{ __('site.slide_n', ['n' => $i + 1, 'total' => $n]) }}" @endif @if ($i > 0) aria-hidden="true" inert @endif>
          <div class="fps__bg">
            @if ($i === 0)
              <x-picture :media="$s['media']" class="fps__media" sizes="100vw" :eager="true" :max="2400" :alt="$alt" />
            @else
              <template data-slide-media><x-picture :media="$s['media']" class="fps__media" sizes="100vw" :max="2400" :alt="$alt" /></template>
            @endif
          </div>
          <div class="fps__mid">
            <p class="fps__title" data-title>{!! collect(preg_split('/\R/u', $s['heading']))->map(fn ($l) => e(trim($l)))->filter()->implode('<br>') !!}</p>
            @if ($s['url'])
              <a class="fps__btn" href="{{ $s['url'] }}">{{ $s['button'] }}<svg class="fps__btn-arrow" viewBox="0 0 16 12" width="16" height="12" aria-hidden="true"><path d="M0 6h14M9 1l5 5-5 5" fill="none" stroke="currentColor" stroke-width="1.5"/></svg></a>
            @endif
          </div>
        </div>
      @endforeach
    </div>
    @if ($n > 1)
      <div class="fps__rail" aria-hidden="true"><span class="fps__fill" data-fill></span></div>
      <span class="fps__num fps__num--cur" aria-hidden="true" data-counter>01</span>
      <span class="fps__num fps__num--tot" aria-hidden="true">{{ sprintf('%02d', $n) }}</span>
      <button type="button" class="fps__pause" data-play aria-controls="hero-slides" aria-label="{{ __('site.slider_pause') }}" data-label-pause="{{ __('site.slider_pause') }}" data-label-play="{{ __('site.slider_play') }}">
        <svg class="i-pause" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M8 5v14M16 5v14" fill="none" stroke="currentColor" stroke-width="2.4"/></svg>
        <svg class="i-play" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M7 4.5v15l13-7.5z" fill="currentColor"/></svg>
      </button>
    @endif
    <div class="fps__bottom">
      @if ($fb || $ig)
        <ul class="fps__social">
          @if ($fb)<li><a href="{{ $fb }}" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="currentColor" d="M13.5 22v-8.2h2.8l.4-3.2h-3.2V8.5c0-.9.3-1.6 1.6-1.6h1.7V4.1c-.3 0-1.3-.1-2.5-.1-2.5 0-4.2 1.5-4.2 4.3v2.4H7.3v3.2h2.8V22h3.4z"/></svg><span class="visually-hidden">Facebook</span></a></li>@endif
          @if ($ig)<li><a href="{{ $ig }}" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2" d="M7 2.8h10A4.2 4.2 0 0 1 21.2 7v10a4.2 4.2 0 0 1-4.2 4.2H7A4.2 4.2 0 0 1 2.8 17V7A4.2 4.2 0 0 1 7 2.8z"/><circle cx="12" cy="12" r="4.2" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17.4" cy="6.6" r="1.2" fill="currentColor"/></svg><span class="visually-hidden">Instagram</span></a></li>@endif
        </ul>
      @endif
      <a class="fps__down" href="#after-hero" data-scroll-below>{{ __('site.scroll_down') }}<svg class="fps__down-arrow" viewBox="0 0 22 14" width="22" height="14" aria-hidden="true"><path d="M0 7h20M14 1l6 6-6 6" fill="none" stroke="currentColor" stroke-width="1.6"/></svg></a>
    </div>
  </section>
  <div id="after-hero" tabindex="-1"></div>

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
          {{-- a portrait picture gets a narrower column, so it is shown whole without towering over the text --}}
          <article @class(['featured__item', 'featured__item--portrait' => $f['media'] && (\App\Support\ImageRatio::of($f['media']) ?? 2) < 1.2])>
            @if ($f['media'])
              <div class="featured__img"><x-picture :media="$f['media']" sizes="(min-width: 900px) 50vw, 100vw" :alt="\App\Models\Media::isWeakAlt($f['media']->publicAlt()) ? $f['title'] : $f['media']->publicAlt()" /></div>
            @endif
            <div class="featured__body">
              @if ($f['tagline'])<p class="featured__tagline">{{ $f['tagline'] }}</p>@endif
              <h3>{{ $f['title'] }}</h3>
              <p>{{ $f['text'] }}</p>
              @if ($f['href'] && $f['link'])<p class="featured__cta"><a class="btn btn--primary" href="{{ $f['href'] }}">{{ $f['link'] }}</a></p>@endif
            </div>
          </article>
        @endforeach
      </div>
    </div>
  </section>
  @endif

  {{-- Product range: the red icons of the old home page, two rows of four, each a link to its page --}}
  @if (count($rangeIcons))
  <section class="section section--pvc" aria-labelledby="range-title">
    <div class="container">
      <div class="grid section-head">
        <h2 id="range-title" class="span-6">{{ __('site.range_title') }}</h2>
        <p class="lead span-6">{{ $rangeLead ?? __('site.range_lead') }}</p>
      </div>
      <ul class="range-icons">
        @foreach ($rangeIcons as $r)
          <li>
            <a class="range-icons__item" href="{{ $r['url'] }}">
              <span class="range-icons__icon">@include('site.partials.range-icon', ['name' => $r['icon']])</span>
              <h3 class="range-icons__title">{{ $r['title'] }}</h3>
              <span class="range-icons__more">{{ __('site.see_range') }}</span>
            </a>
          </li>
        @endforeach
      </ul>
      @if (! empty($nav['url']))<p class="range-icons__all"><a class="link-arrow" href="{{ $nav['url'] }}">{{ __('site.all_products') }}</a></p>@endif
    </div>
  </section>
  @endif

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

  {{-- The showroom: photos from the media library (folder "showroom") --}}
  @include('site.partials.showroom', ['mode' => 'teaser'])

  {{-- Contact --}}
  @include('site.partials.contact-band')
  @include('site.partials.lightbox')
  @push('scripts')@vite('resources/js/portfolio.js')@endpush
@endsection
