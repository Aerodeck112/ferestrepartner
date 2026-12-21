@extends('site.layout')
@php
  $phone = $company('phone');
  $years = (int) date('Y') - (int) $company('founded', 2003);
  $pre = (array) old('products', array_filter([request('produs')]));
  $steps = __('forms.steps');
@endphp
@section('content')
  <header class="page-head page-head--split">
    <div class="container">
      @include('site.partials.breadcrumbs')
      <p class="page-kicker">{{ __('forms.quote_kicker') }}</p>
      <h1>{{ __('forms.quote_title') }}</h1>
      <p class="lead">{{ __('forms.quote_lead') }}</p>
    </div>
  </header>

  <section class="section quote-page">
    <div class="container contact-grid">
      <aside class="contact-card" aria-label="Ferestre Partner">
        <ul class="quote-points">
          @if ($years > 0)<li><span class="num">{{ $years }}+</span> {{ __('forms.experience') }}</li>@endif
          @foreach (__('forms.quote_points') as $pt)<li>{{ $pt }}</li>@endforeach
        </ul>
        @if ($phone)<p class="contact-urgent">{{ __('forms.urgent') }}<br><a class="contact-big" href="tel:{{ preg_replace('/[^+0-9]/', '', $phone) }}" data-track="click_phone">{{ $phone }}</a></p>@endif
        @isset($sysPages['configurator'])
        <div class="cfg-cta">
          <h2>{{ __('configurator.cta_title') }}</h2>
          <p>{{ __('configurator.cta_text') }}</p>
          <a class="btn" href="{{ $sysPages['configurator']['url'] }}">{{ __('configurator.cta_btn') }}</a>
        </div>
        @endisset
      </aside>

      <div class="form-panel" id="formular">
        @include('site.forms.success', ['kind' => 'quote'])
        <form class="lead-form" method="post" action="{{ route('lead.store', 'quote') }}" enctype="multipart/form-data" novalidate
              data-lead-form="quote" data-steps="4" @include('site.forms.msgs') @if (session('lead_sent') === 'quote') hidden @endif>
          @include('site.forms.hidden')
          <ol class="stepper" data-stepper hidden>
            @foreach ($steps as $i => $s)<li data-step-dot="{{ $i + 1 }}" @if ($i === 0) aria-current="step" @endif><span class="stepper__n">{{ $i + 1 }}</span> {{ $s }}</li>@endforeach
          </ol>
          @include('site.forms.status')

          {{-- step 1: products --}}
          <fieldset class="step" data-step="1">
            <legend class="step__title"><span class="step__of" data-step-of>{{ __('forms.step_of', ['n' => 1, 'total' => 4]) }}</span>{{ __('forms.q1_title') }}</legend>
            <p class="step__text">{{ __('forms.q1_text') }}</p>
            <div class="tiles" data-group-required="products">
              @foreach (\App\Models\Lead::PRODUCTS as $k)
                <label class="tile"><input type="checkbox" name="products[]" value="{{ $k }}" @checked(in_array($k, $pre, true))>
                  <span class="tile__box"><span class="tile__check" aria-hidden="true"></span>{{ __("forms.options.products.$k") }}</span></label>
              @endforeach
            </div>
            <p class="field__error" data-error-for="products">{{ $errors->first('products') }}</p>
            <fieldset class="field group">
              <legend>{{ __('forms.client_type') }}</legend>
              <div class="chips">
                @foreach (config('configurator.client_types') as $k)
                  <label class="chip"><input type="radio" name="client_type" value="{{ $k }}" @checked(old('client_type', 'private') === $k)><span>{{ __("configurator.options.client_types.$k") }}</span></label>
                @endforeach
              </div>
            </fieldset>
            <div class="step__nav"><button class="btn btn--primary" type="button" data-next>{{ __('forms.next') }}</button></div>
          </fieldset>

          {{-- step 2: project --}}
          <fieldset class="step" data-step="2">
            <legend class="step__title"><span class="step__of" data-step-of>{{ __('forms.step_of', ['n' => 2, 'total' => 4]) }}</span>{{ __('forms.q2_title') }}</legend>
            <p class="step__text">{{ __('forms.q2_text') }}</p>
            <div class="form-grid">
              @php $err = $errors->first('project_type'); @endphp
              <div @class(['field', 'span-2', 'field--error' => $err])>
                <label for="f-project_type">{{ __('forms.project_type') }}<span class="req" aria-hidden="true"> *</span></label>
                <select id="f-project_type" name="project_type" required aria-describedby="f-project_type-err">
                  <option value="">{{ __('forms.choose') }}</option>
                  @foreach (\App\Models\Lead::PROJECT_TYPES as $k)<option value="{{ $k }}" @selected(old('project_type') === $k)>{{ __("forms.options.project_types.$k") }}</option>@endforeach
                </select>
                <p class="field__error" id="f-project_type-err" data-error-for="project_type">{{ $err }}</p>
              </div>
              @include('site.forms.field', ['name' => 'city', 'label' => __('forms.city'), 'required' => true, 'ph' => __('forms.city_ph'), 'auto' => 'address-level2', 'value' => \Illuminate\Support\Str::limit((string) request()->query('localitate'), 120, '')])
              @include('site.forms.field', ['name' => 'county', 'label' => __('forms.county'), 'ph' => __('forms.county_ph'), 'auto' => 'address-level1', 'value' => \Illuminate\Support\Str::limit((string) request()->query('judet'), 80, '')])
              <div class="field span-2">
                <label for="f-country">{{ __('forms.country') }}</label>
                <select id="f-country" name="country" autocomplete="country">
                  @foreach ($countries as $code => $label)<option value="{{ $code }}" @selected(old('country', 'RO') === $code)>{{ $label }}</option>@endforeach
                </select>
              </div>
            </div>
            @include('site.forms.project-extra')
            <div class="step__nav"><button class="btn" type="button" data-prev>{{ __('forms.back') }}</button><button class="btn btn--primary" type="button" data-next>{{ __('forms.next') }}</button></div>
          </fieldset>

          {{-- step 3: what to make --}}
          <fieldset class="step" data-step="3">
            <legend class="step__title"><span class="step__of" data-step-of>{{ __('forms.step_of', ['n' => 3, 'total' => 4]) }}</span>{{ __('forms.q2b_title') }}</legend>
            <p class="step__text">{{ __('forms.q2b_text') }}</p>
            <div class="form-grid">
              @include('site.forms.field', ['name' => 'openings', 'label' => __('forms.openings'), 'type' => 'number', 'ph' => __('forms.openings_ph'), 'attrs' => 'min="1" max="5000" inputmode="numeric"'])
              @include('site.forms.field', ['name' => 'dimensions', 'label' => __('forms.dimensions'), 'ph' => __('forms.dimensions_ph'), 'attrs' => 'maxlength="2000"'])
            </div>
            <fieldset class="field group">
              <legend>{{ __('forms.services') }}</legend>
              <div class="chips">
                @foreach (\App\Models\Lead::SERVICES as $k)
                  <label class="chip"><input type="checkbox" name="services[]" value="{{ $k }}" @checked(in_array($k, (array) old('services', []), true))><span>{{ __("forms.options.services.$k") }}</span></label>
                @endforeach
              </div>
            </fieldset>
            @include('site.forms.field', ['name' => 'details', 'label' => __('forms.details'), 'type' => 'textarea', 'ph' => __('forms.details_ph'), 'rows' => 4])
            <div class="field upload">
              <span class="upload__label" id="f-files-label">{{ __('forms.files') }}</span>
              <label class="upload__drop" for="f-attachments">
                <span class="upload__btn">{{ __('forms.files_btn') }}</span>
                <span class="upload__status" data-files-status data-none="{{ __('forms.files_none') }}" data-count="{{ __('forms.files_count', ['n' => '{n}']) }}">{{ __('forms.files_none') }}</span>
              </label>
              <input class="upload__input" id="f-attachments" type="file" name="attachments[]" multiple
                     accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx" aria-describedby="f-files-hint f-attachments-err">
              <p class="field__hint" id="f-files-hint">{{ __('forms.files_hint') }}</p>
              <p class="field__error" id="f-attachments-err" data-error-for="attachments">{{ $errors->first('attachments') ?: collect($errors->getMessages())->filter(fn ($v, $k) => str_starts_with($k, 'attachments.'))->flatten()->first() }}</p>
            </div>
            <div class="step__nav"><button class="btn" type="button" data-prev>{{ __('forms.back') }}</button><button class="btn btn--primary" type="button" data-next>{{ __('forms.next') }}</button></div>
          </fieldset>

          {{-- step 4: contact --}}
          <fieldset class="step" data-step="4">
            <legend class="step__title"><span class="step__of" data-step-of>{{ __('forms.step_of', ['n' => 4, 'total' => 4]) }}</span>{{ __('forms.q3_title') }}</legend>
            <p class="step__text">{{ __('forms.q3_text') }}</p>
            <div class="form-grid">
              @include('site.forms.field', ['name' => 'name', 'label' => __('forms.name'), 'required' => true, 'ph' => __('forms.name_ph'), 'auto' => 'name', 'class' => 'span-2'])
              @include('site.forms.field', ['name' => 'phone', 'label' => __('forms.phone'), 'type' => 'tel', 'required' => true, 'ph' => __('forms.phone_ph'), 'auto' => 'tel'])
              @include('site.forms.field', ['name' => 'email', 'label' => __('forms.email'), 'type' => 'email', 'required' => true, 'ph' => __('forms.email_ph'), 'auto' => 'email'])
              @include('site.forms.field', ['name' => 'company', 'label' => __('forms.company'), 'ph' => __('forms.optional'), 'auto' => 'organization', 'class' => 'span-2'])
            </div>
            <fieldset class="field group">
              <legend>{{ __('forms.preferred_contact') }}</legend>
              <div class="chips">
                @foreach (\App\Models\Lead::CONTACT_METHODS as $k)
                  <label class="chip"><input type="radio" name="preferred_contact" value="{{ $k }}" @checked(old('preferred_contact', 'phone') === $k)><span>{{ __("forms.options.contact_methods.$k") }}</span></label>
                @endforeach
              </div>
            </fieldset>
            @include('site.forms.human-check')
            @include('site.forms.privacy', ['kind' => 'quote'])
            @include('site.forms.marketing')
            <div class="step__nav">
              <button class="btn" type="button" data-prev>{{ __('forms.back') }}</button>
              <button class="btn btn--primary" type="submit" data-label-sending="{{ __('forms.sending') }}">{{ __('forms.send_request') }}</button>
            </div>
            <p class="form-note">{{ __('forms.required_note') }}</p>
          </fieldset>
        </form>
      </div>
    </div>
  </section>
  @push('scripts')@vite('resources/js/forms.js')@endpush
@endsection
