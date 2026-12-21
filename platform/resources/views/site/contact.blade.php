@extends('site.layout')
@php
  $phone = $company('phone'); $email = $company('email'); $hours = $company('hours', []);
  $years = (int) date('Y') - (int) $company('founded', 2003);
  $mapQ = $company('maps_query') ?: 'Ferestre Partner, Strada Livezeni 4A, Târgu Mureș';
@endphp
@section('content')
  <header class="page-head page-head--split">
    <div class="container">
      @include('site.partials.breadcrumbs')
      <h1>{{ __('forms.contact_page_title') }}</h1>
      <p class="lead">{{ __('forms.contact_page_lead') }}</p>
    </div>
  </header>

  <section class="section contact-page">
    <div class="container contact-grid">
      <aside class="contact-card" aria-label="{{ __('site.contact') }}">
        <dl class="contact-dl">
          @if ($phone)<div><dt>{{ __('site.phone') }}</dt><dd><a class="contact-big" href="tel:{{ preg_replace('/[^+0-9]/', '', $phone) }}" data-track="click_phone">{{ $phone }}</a></dd></div>@endif
          @if ($email)<div><dt>{{ __('site.email') }}</dt><dd><a href="mailto:{{ $email }}" data-track="click_email">{{ $email }}</a></dd></div>@endif
          <div><dt>{{ __('site.address') }}</dt><dd>{{ $company('street') }}<br>{{ $company('city') }}, jud. {{ $company('county') }}</dd></div>
          @if ($hours)<div><dt>{{ __('site.hours') }}</dt><dd>{{ $hours[app()->getLocale()] ?? $hours['ro'] }}</dd></div>@endif
        </dl>
        @if ($years > 0)
          <p class="contact-years"><span class="num">{{ $years }}+</span> {{ __('forms.experience') }}</p>
        @endif
      </aside>

      <div class="form-panel" id="formular">
        <p class="form-panel__kicker">{{ __('forms.contact_kicker') }}</p>
        <h2 class="form-panel__title">{{ __('forms.contact_title') }}</h2>
        <p class="form-panel__text">{{ __('forms.contact_text') }}</p>
        @include('site.forms.success', ['kind' => 'contact'])
        <form class="lead-form" method="post" action="{{ route('lead.store', 'contact') }}" novalidate data-lead-form="contact" @include('site.forms.msgs') @if (session('lead_sent') === 'contact') hidden @endif>
          @include('site.forms.hidden')
          @include('site.forms.status')
          <div class="form-grid">
            @include('site.forms.field', ['name' => 'name', 'label' => __('forms.name'), 'required' => true, 'ph' => __('forms.name_ph'), 'auto' => 'name', 'class' => 'span-2'])
            @include('site.forms.field', ['name' => 'phone', 'label' => __('forms.phone'), 'type' => 'tel', 'ph' => __('forms.phone_ph'), 'auto' => 'tel'])
            @include('site.forms.field', ['name' => 'email', 'label' => __('forms.email'), 'type' => 'email', 'required' => true, 'ph' => __('forms.email_ph'), 'auto' => 'email'])
            <div class="field span-2">
              <label for="f-subject">{{ __('forms.subject') }}</label>
              <select id="f-subject" name="subject">
                <option value="">{{ __('forms.choose') }}</option>
                @foreach (\App\Models\Lead::SUBJECTS as $k)<option value="{{ $k }}" @selected(old('subject') === $k)>{{ __("forms.options.subjects.$k") }}</option>@endforeach
              </select>
            </div>
            @include('site.forms.field', ['name' => 'message', 'label' => __('forms.message'), 'type' => 'textarea', 'required' => true, 'ph' => __('forms.message_ph'), 'class' => 'span-2'])
          </div>
          @include('site.forms.human-check')
          @include('site.forms.privacy', ['kind' => 'contact'])
          @include('site.forms.marketing')
          <div class="form-actions">
            <p class="form-note">{{ __('forms.required_note') }}</p>
            <button class="btn btn--primary" type="submit" data-label-sending="{{ __('forms.sending') }}">{{ __('forms.send_message') }}</button>
          </div>
        </form>
      </div>
    </div>
  </section>

  @include('site.partials.showroom', ['mode' => 'gallery'])

  <section class="map-block" id="harta" aria-labelledby="map-title">
    <h2 id="map-title" class="visually-hidden">{{ __('forms.map_title') }}</h2>
    <div class="map-block__frame" data-map="https://maps.google.com/maps?q={{ rawurlencode($mapQ) }}&t=m&z=16&output=embed&iwloc=near" data-map-title="{{ __('forms.map_title') }}">
      <div class="map-block__placeholder">
        <p>{{ $company('street') }}, {{ $company('city') }}</p>
        <button class="btn" type="button" data-map-load>{{ __('forms.map_load') }}</button>
        <a class="link-arrow" href="https://www.google.com/maps/search/?api=1&query={{ rawurlencode($mapQ) }}" target="_blank" rel="noopener">{{ __('forms.map_open') }}</a>
        <p class="map-block__note">{{ __('forms.map_note') }}</p>
      </div>
    </div>
  </section>
  @include('site.partials.lightbox')
  @push('scripts')@vite('resources/js/forms.js')@vite('resources/js/portfolio.js')@endpush
@endsection
