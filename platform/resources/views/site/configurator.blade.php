@extends('site.layout')
@php
  $steps = __('configurator.steps');
  $total = count($steps);
  $c = fn ($k, $r = []) => __('configurator.'.$k, $r);
@endphp
@section('content')
  <header class="page-head page-head--split">
    <div class="container">
      @include('site.partials.breadcrumbs')
      <p class="page-kicker">{{ $c('kicker') }}</p>
      <h1>{{ $c('title') }}</h1>
      <p class="lead">{{ $c('lead') }}</p>
    </div>
  </header>

  <section class="section cfg-page">
    <div class="container">
      <div class="form-panel" id="formular">
        @include('site.forms.success', ['kind' => 'configurator'])
        <form class="lead-form cfg" method="post" action="{{ route('lead.store', 'configurator') }}" enctype="multipart/form-data" novalidate
              data-lead-form="configurator" data-configurator data-steps="{{ $total }}" @include('site.forms.msgs') @if (session('lead_sent') === 'configurator') hidden @endif>
          @include('site.forms.hidden')
          <script type="application/json" id="cfg-options" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">{!! json_encode($options + ['labels' => [
            'item_n' => $c('item_n'), 'sashes' => $c('sashes'), 'panels' => $c('panels'), 'mm' => $c('mm'), 'system_unsure' => $c('system_unsure'),
            'color_in' => $c('color_in'), 'color_out' => $c('color_out'), 'glazing' => $c('glazing'), 'accessories' => $c('accessories'),
            'items_count' => $c('items_count'), 'items_n' => $c('items_n'), 'pieces_n' => $c('pieces_n'), 'locale' => app()->getLocale(), 'summary_empty' => $c('summary_empty'), 'max_items' => $c('max_items', ['n' => $options['max_items']]),
            'remove_confirm' => $c('remove').'?',
          ]], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) !!}</script>

          <ol class="stepper" data-stepper hidden>
            @foreach ($steps as $i => $s)<li data-step-dot="{{ $i + 1 }}" @if ($i === 0) aria-current="step" @endif><span class="stepper__n">{{ $i + 1 }}</span> {{ $s }}</li>@endforeach
          </ol>
          @include('site.forms.status')

          {{-- 1: project --}}
          <fieldset class="step" data-step="1">
            <legend class="step__title"><span class="step__of" data-step-of>{{ __('forms.step_of', ['n' => 1, 'total' => $total]) }}</span>{{ $c('s1_title') }}</legend>
            <p class="step__text">{{ $c('s1_text') }}</p>
            <fieldset class="field group">
              <legend>{{ $c('client_type') }}</legend>
              <div class="chips">
                @foreach (config('configurator.client_types') as $k)
                  <label class="chip"><input type="radio" name="client_type" value="{{ $k }}" @checked(old('client_type', 'private') === $k)><span>{{ $c("options.client_types.$k") }}</span></label>
                @endforeach
              </div>
            </fieldset>
            @php $err = $errors->first('project_type'); @endphp
            <fieldset @class(['field', 'group', 'field--error' => $err])>
              <legend>{{ $c('project_type') }}<span class="req" aria-hidden="true"> *</span></legend>
              <div class="chips">
                @foreach (\App\Models\Lead::PROJECT_TYPES as $k)
                  <label class="chip"><input type="radio" name="project_type" value="{{ $k }}" required @checked(old('project_type') === $k)><span>{{ __("forms.options.project_types.$k") }}</span></label>
                @endforeach
              </div>
              <p class="field__error" data-error-for="project_type">{{ $err }}</p>
            </fieldset>
            <div class="step__nav"><button class="btn btn--primary" type="button" data-next>{{ __('forms.next') }}</button></div>
          </fieldset>

          {{-- 2: elements --}}
          <fieldset class="step" data-step="2">
            <legend class="step__title"><span class="step__of" data-step-of>{{ __('forms.step_of', ['n' => 2, 'total' => $total]) }}</span>{{ $c('s2_title') }}</legend>
            <p class="step__text">{{ $c('s2_text') }}</p>
            <p class="field__error cfg-items-error" data-error-for="items" role="alert">{{ collect($errors->get('items'))->implode(' ') }}</p>
            <div class="cfg-items" data-items>
              @include('site.partials.configurator-item', ['i' => 0, 'opt' => $options])
            </div>
            <template data-item-template>@include('site.partials.configurator-item', ['i' => '__I__', 'opt' => $options])</template>
            <div class="cfg-add" data-add-row hidden>
              <button type="button" class="btn" data-item-add>+ {{ $c('add_item') }}</button>
              <p class="cfg-count-note" data-items-count aria-live="polite"></p>
            </div>
            <div class="step__nav"><button class="btn" type="button" data-prev>{{ __('forms.back') }}</button><button class="btn btn--primary" type="button" data-next>{{ __('forms.next') }}</button></div>
          </fieldset>

          {{-- 3: services, place, timing, files --}}
          <fieldset class="step" data-step="3">
            <legend class="step__title"><span class="step__of" data-step-of>{{ __('forms.step_of', ['n' => 3, 'total' => $total]) }}</span>{{ $c('s3_title') }}</legend>
            <p class="step__text">{{ $c('s3_text') }}</p>
            <fieldset class="field group">
              <legend>{{ $c('services') }}</legend>
              <div class="chips">
                @foreach (\App\Models\Lead::SERVICES as $k)
                  <label class="chip"><input type="checkbox" name="services[]" value="{{ $k }}" @checked(in_array($k, (array) old('services', ['measurements', 'installation']), true))><span>{{ __("forms.options.services.$k") }}</span></label>
                @endforeach
              </div>
            </fieldset>
            <div class="form-grid">
              @include('site.forms.field', ['name' => 'city', 'label' => __('forms.city'), 'required' => true, 'ph' => __('forms.city_ph'), 'auto' => 'address-level2'])
              @include('site.forms.field', ['name' => 'county', 'label' => __('forms.county'), 'ph' => __('forms.county_ph'), 'auto' => 'address-level1'])
              <div class="field">
                <label for="f-country">{{ $c('country') }}</label>
                <select id="f-country" name="country" autocomplete="country">
                  @foreach ($countries as $code => $label)<option value="{{ $code }}" @selected(old('country', 'RO') === $code)>{{ $label }}</option>@endforeach
                </select>
              </div>
            </div>
            <fieldset class="field group">
              <legend>{{ $c('timeline') }}</legend>
              <div class="chips">
                @foreach (config('configurator.timelines') as $k)
                  <label class="chip"><input type="radio" name="timeline" value="{{ $k }}" @checked(old('timeline') === $k)><span>{{ $c("options.timelines.$k") }}</span></label>
                @endforeach
              </div>
            </fieldset>
            @include('site.forms.field', ['name' => 'details', 'label' => __('forms.details'), 'type' => 'textarea', 'ph' => __('forms.details_ph'), 'rows' => 3])
            <div class="field upload">
              <span class="upload__label" id="f-files-label">{{ $c('files') }}</span>
              <label class="upload__drop" for="f-attachments">
                <span class="upload__btn">{{ __('forms.files_btn') }}</span>
                <span class="upload__status" data-files-status data-none="{{ __('forms.files_none') }}" data-count="{{ __('forms.files_count', ['n' => '{n}']) }}">{{ __('forms.files_none') }}</span>
              </label>
              <input class="upload__input" id="f-attachments" type="file" name="attachments[]" multiple data-max-files="10" data-msg-files-max="{{ __('forms.errors.files_max_n', ['n' => 10]) }}"
                     accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx" aria-describedby="f-files-hint f-attachments-err">
              <p class="field__hint" id="f-files-hint">{{ str_replace(' 5 ', ' 10 ', __('forms.files_hint')) }}</p>
              <p class="field__error" id="f-attachments-err" data-error-for="attachments">{{ $errors->first('attachments') ?: collect($errors->getMessages())->filter(fn ($v, $k) => str_starts_with($k, 'attachments.'))->flatten()->first() }}</p>
            </div>
            <div class="step__nav"><button class="btn" type="button" data-prev>{{ __('forms.back') }}</button><button class="btn btn--primary" type="button" data-next>{{ __('forms.next') }}</button></div>
          </fieldset>

          {{-- 4: summary + contact --}}
          <fieldset class="step" data-step="4">
            <legend class="step__title"><span class="step__of" data-step-of>{{ __('forms.step_of', ['n' => 4, 'total' => $total]) }}</span>{{ $c('s4_title') }}</legend>
            <p class="step__text">{{ $c('s4_text') }}</p>
            <section class="cfg-summary" data-summary hidden aria-labelledby="cfg-summary-title">
              <h3 id="cfg-summary-title">{{ $c('summary') }}</h3>
              <ol class="cfg-summary__list" data-summary-list></ol>
            </section>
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
            @include('site.forms.privacy', ['kind' => 'quote'])
            <div class="step__nav">
              <button class="btn" type="button" data-prev>{{ __('forms.back') }}</button>
              <button class="btn btn--primary" type="submit" data-label-sending="{{ __('forms.sending') }}">{{ $c('send') }}</button>
            </div>
            <p class="form-note">{{ __('forms.required_note') }}</p>
          </fieldset>
        </form>
      </div>
    </div>
  </section>
  @push('scripts')@vite(['resources/js/forms.js', 'resources/js/configurator.js'])@endpush
@endsection
