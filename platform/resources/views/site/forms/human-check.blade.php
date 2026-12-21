{{-- "Nu sunt robot" (App\Support\HumanCheck): the browser solves a small puzzle when the box is ticked, or on its own
     while the visitor fills the form; without JavaScript a simple sum is asked instead. No outside service, no cookies. --}}
@php
  $hc = \App\Support\HumanCheck::challenge();
  $hq = \App\Support\HumanCheck::question();
  $hcErr = $errors->first('captcha');
@endphp
<div @class(['hc', 'field--error' => $hcErr]) data-hc data-salt="{{ $hc['salt'] }}" data-challenge="{{ $hc['challenge'] }}" data-max="{{ $hc['max'] }}"
     data-label-checking="{{ __('forms.human.checking') }}" data-label-done="{{ __('forms.human.done') }}">
  <input type="hidden" name="hc_salt" value="{{ $hc['salt'] }}">
  <input type="hidden" name="hc_number" value="" data-hc-number>
  <input type="hidden" name="hc_sig" value="{{ $hc['signature'] }}">
  <div class="hc__widget">
    <button class="hc__box" type="button" role="checkbox" aria-checked="false" data-hc-box aria-describedby="hc-err">
      <span class="hc__tick" aria-hidden="true"><svg viewBox="0 0 20 20"><path d="M4 10.5l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
      <span class="hc__label" data-hc-label>{{ __('forms.human.label') }}</span>
    </button>
    <span class="hc__by">{{ __('forms.human.by') }}</span>
  </div>
  <div class="hc__fallback">
    <label for="hc-answer">{{ __('forms.human.question', ['q' => $hq['text']]) }}</label>
    <input class="hc__answer" id="hc-answer" type="text" name="hc_answer" inputmode="numeric" autocomplete="off" maxlength="3" aria-describedby="hc-err">
    <input type="hidden" name="hc_q" value="{{ $hq['token'] }}">
  </div>
  <p class="field__error" id="hc-err" data-error-for="captcha">{{ $hcErr }}</p>
</div>
