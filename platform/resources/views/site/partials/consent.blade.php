{{-- Cookie consent (only rendered when a measurement/marketing tool is configured). Reject is as easy as accept. --}}
@php $cookiePage = $sysPages['legal.politica-de-cookie'] ?? null; @endphp
<section class="consent" id="consent" role="dialog" aria-modal="false" aria-labelledby="consent-title" hidden data-consent>
  <h2 class="consent__title" id="consent-title">{{ __('site.consent_title') }}</h2>
  <p class="consent__text">{{ __('site.consent_text') }} @if ($cookiePage)<a href="{{ $cookiePage['url'] }}">{{ __('site.consent_policy') }}</a>@endif</p>
  <form class="consent__prefs" data-consent-prefs hidden>
    <label class="consent__opt"><input type="checkbox" checked disabled> <span><strong>{{ __('site.consent_necessary') }}</strong> <small>({{ __('site.consent_always') }})</small><br><small>{{ __('site.consent_necessary_desc') }}</small></span></label>
    <label class="consent__opt"><input type="checkbox" name="stats"> <span><strong>{{ __('site.consent_stats') }}</strong><br><small>{{ __('site.consent_stats_desc') }}</small></span></label>
    <label class="consent__opt"><input type="checkbox" name="mkt"> <span><strong>{{ __('site.consent_marketing') }}</strong><br><small>{{ __('site.consent_marketing_desc') }}</small></span></label>
  </form>
  <div class="consent__actions">
    <button class="btn consent__btn" type="button" data-consent-reject>{{ __('site.consent_reject') }}</button>
    <button class="btn consent__btn" type="button" data-consent-accept>{{ __('site.consent_accept') }}</button>
    <button class="consent__link" type="button" data-consent-customize aria-expanded="false">{{ __('site.consent_customize') }}</button>
    <button class="btn consent__btn" type="button" data-consent-save hidden>{{ __('site.consent_save') }}</button>
  </div>
</section>
