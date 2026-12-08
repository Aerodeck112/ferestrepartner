@php $phone = $company('phone'); $hours = $company('hours', []); @endphp
<section class="section section--dark" aria-labelledby="contact-title">
  <div class="container contact-band">
    <div>
      <h2 id="contact-title">{{ __('site.contact_title') }}</h2>
      <p class="lead">{{ __('site.contact_text') }}</p>
      <div class="btn-row">
        <a class="btn btn--primary" href="{{ $sysPages['quote']['url'] ?? '#' }}">{{ __('site.request_quote') }}</a>
        @isset($sysPages['contact'])<a class="btn" href="{{ $sysPages['contact']['url'] }}">{{ __('site.contact') }}</a>@endisset
      </div>
    </div>
    <ul class="contact-list">
      @if ($phone)<li><span class="k">{{ __('site.phone') }}</span><a href="tel:{{ preg_replace('/[^+0-9]/', '', $phone) }}" data-track="click_phone">{{ $phone }}</a></li>@endif
      @if ($company('email'))<li><span class="k">{{ __('site.email') }}</span><a href="mailto:{{ $company('email') }}" data-track="click_email">{{ $company('email') }}</a></li>@endif
      <li><span class="k">{{ __('site.address') }}</span><span>{{ $company('street') }}, {{ $company('city') }}, jud. {{ $company('county') }}</span></li>
      @if ($hours)<li><span class="k">{{ __('site.hours') }}</span><span>{{ $hours[app()->getLocale()] ?? $hours['ro'] }}</span></li>@endif
    </ul>
  </div>
</section>
