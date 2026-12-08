@php $phone = $company('phone'); $sent = session('lead_sent') === $kind; $ref = $sent ? session('lead_ref') : null; @endphp
<div class="form-success" data-form-success tabindex="-1" @unless ($sent) hidden @endunless>
  <span class="form-success__mark" aria-hidden="true"><svg viewBox="0 0 40 40"><path d="M11 21l6 6 13-14" fill="none" stroke="currentColor" stroke-width="2.4"/></svg></span>
  @if ($kind === 'quote')<p class="form-success__kicker">{{ __('forms.quote_ok_kicker') }}</p>@endif
  @if ($kind === 'configurator')
    <h2 class="form-success__title">{{ __('configurator.success_title') }}</h2>
    <p>{{ __('configurator.success_text') }}</p>
  @else
    <h2 class="form-success__title">{{ __($kind === 'quote' ? 'forms.quote_ok_title' : 'forms.contact_ok_title') }}</h2>
    <p>{{ __($kind === 'quote' ? 'forms.quote_ok_text' : 'forms.contact_ok_text') }}</p>
  @endif
  <p class="form-success__ref" data-reference-box @unless ($ref) hidden @endunless>{{ __('forms.reference') }}: <strong data-reference>{{ $ref }}</strong></p>
  @if ($phone)<p class="form-success__urgent">{{ __('forms.urgent') }} <a href="tel:{{ preg_replace('/[^+0-9]/', '', $phone) }}" data-track="click_phone">{{ $phone }}</a></p>@endif
</div>
