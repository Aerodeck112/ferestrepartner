@extends('site.layout')
@php
  $phone = $company('phone');
  $blocks = $t->blocks ?? [];
  if (($blocks[0]['type'] ?? '') === 'heading' && trim($blocks[0]['text']) === trim($t->title)) array_shift($blocks);
  $sent = session('job_sent');
  $cvErr = $errors->first('cv');
  $privacy = $sysPages['legal.politica-de-confidentialitate']['url'] ?? null;
  // the hiring poster: newest picture of the media folder "cariera" (the team replaces it there)
  $poster = \App\Models\Media::where('folder', 'cariera')->where('mime', 'like', 'image/%')->latest('id')->first();
@endphp
@section('content')
  <header class="page-head">
    <div class="container">
      @include('site.partials.breadcrumbs')
      <h1>{{ \Illuminate\Support\Str::ucfirst($t->title) }}</h1>
    </div>
  </header>

  <section class="section">
    <div class="container careers-grid">
      <article class="content-main">
        @if ($poster)
          <figure class="careers-poster"><x-picture :media="$poster" sizes="(min-width: 1280px) 620px, (min-width: 961px) 50vw, 100vw" :eager="true" :alt="$poster->publicAlt() ?: $t->title" /></figure>
        @endif
        @include('site.partials.blocks', ['blocks' => $blocks, 'mediaMap' => $mediaMap])
        @if ($phone)
          <p class="careers-call">Preferi să vorbim direct? Sună-ne la <a href="tel:{{ preg_replace('/[^+0-9]/', '', $phone) }}" data-track="click_phone">{{ $phone }}</a>.</p>
        @endif
      </article>

      <div class="form-panel" id="aplica">
        <h2 class="form-panel__title">Aplică pentru post</h2>
        <p class="form-panel__text">Lasă-ne datele tale și te sunăm noi. CV-ul nu este obligatoriu.</p>
        <div class="form-success" data-form-success tabindex="-1" @unless ($sent) hidden @endunless>
          <span class="form-success__mark" aria-hidden="true"><svg viewBox="0 0 40 40"><path d="M11 21l6 6 13-14" fill="none" stroke="currentColor" stroke-width="2.4"/></svg></span>
          <h2 class="form-success__title">Am primit aplicarea ta</h2>
          <p>Mulțumim! Te contactăm telefonic în zilele următoare.</p>
        </div>
        <form class="lead-form" method="post" action="{{ route('career.apply') }}" enctype="multipart/form-data" novalidate data-lead-form="career"
              @include('site.forms.msgs') data-msg-file-size="Fișierul „:file” depășește 5 MB." @if ($sent) hidden @endif>
          @include('site.forms.hidden')
          @include('site.forms.status')
          <div class="form-grid">
            @include('site.forms.field', ['name' => 'name', 'label' => 'Nume și prenume', 'required' => true, 'auto' => 'name', 'class' => 'span-2'])
            @include('site.forms.field', ['name' => 'phone', 'label' => 'Telefon', 'type' => 'tel', 'required' => true, 'auto' => 'tel'])
            @include('site.forms.field', ['name' => 'email', 'label' => 'E-mail', 'type' => 'email', 'auto' => 'email'])
            @include('site.forms.field', ['name' => 'city', 'label' => 'Localitatea în care locuiești', 'auto' => 'address-level2'])
            @php $expErr = $errors->first('experience'); @endphp
            <div @class(['field', 'field--error' => $expErr])>
              <label for="f-experience">Experiență în montaj<span class="req" aria-hidden="true"> *</span></label>
              <select id="f-experience" name="experience" required aria-describedby="f-experience-err" @if ($expErr) aria-invalid="true" @endif>
                <option value="">Alege</option>
                @foreach (\App\Models\JobApplication::EXPERIENCE as $k => $label)<option value="{{ $k }}" @selected(old('experience') === $k)>{{ $label }}</option>@endforeach
              </select>
              <p class="field__error" id="f-experience-err" data-error-for="experience">{{ $expErr }}</p>
            </div>
            @include('site.forms.field', ['name' => 'message', 'label' => 'Câteva cuvinte despre tine (opțional)', 'type' => 'textarea', 'rows' => 4, 'class' => 'span-2'])
            <div @class(['field', 'upload', 'span-2', 'field--error' => $cvErr])>
              <span class="upload__label">CV (opțional)</span>
              <label class="upload__drop" for="f-cv">
                <span class="upload__btn">Alege fișierul</span>
                <span class="upload__status" data-files-status data-none="Niciun fișier ales" data-count="{n} fișiere">Niciun fișier ales</span>
              </label>
              <input class="upload__input" id="f-cv" type="file" name="cv" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" data-max-files="1" data-max-bytes="5242880" aria-describedby="f-cv-hint f-cv-err">
              <p class="field__hint" id="f-cv-hint">PDF, Word sau o poză, cel mult 5 MB.</p>
              <p class="field__error" id="f-cv-err" data-error-for="cv">{{ $cvErr }}</p>
            </div>
          </div>
          @include('site.forms.human-check')
          @php $pErr = $errors->first('privacy'); @endphp
          <div @class(['check-line', 'field--error' => $pErr])>
            <input type="checkbox" id="f-privacy" name="privacy" value="1" required @checked(old('privacy')) aria-describedby="f-privacy-err">
            <label for="f-privacy">{{ \App\Http\Controllers\CareerController::CONSENT }}@if ($privacy) <a href="{{ $privacy }}" target="_blank" rel="noopener">Politica de confidențialitate</a>.@endif</label>
            <p class="field__error" id="f-privacy-err" data-error-for="privacy">{{ $pErr }}</p>
          </div>
          <div class="form-actions">
            <p class="form-note">{{ __('forms.required_note') }}</p>
            <button class="btn btn--primary" type="submit" data-label-sending="{{ __('forms.sending') }}">Trimite aplicarea</button>
          </div>
        </form>
      </div>
    </div>
  </section>
  @push('scripts')@vite('resources/js/forms.js')@endpush
@endsection
