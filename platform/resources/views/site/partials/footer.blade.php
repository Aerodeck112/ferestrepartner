<footer class="site-footer">
  <div class="container">
    <div class="footer-grid">
      <div>
        <p class="footer-claim">{{ __('site.footer_claim') }}</p>
        <p>{{ $company('legal_name') }}<br>CUI {{ $company('vat_id') }} · {{ $company('trade_register') }}</p>
      </div>
      <div>
        <h2>{{ __('site.contact') }}</h2>
        <ul>
          @if ($phone)<li><a href="tel:{{ preg_replace('/[^+0-9]/', '', $phone) }}" data-track="click_phone">{{ $phone }}</a></li>@endif
          @if ($company('email'))<li><a href="mailto:{{ $company('email') }}" data-track="click_email">{{ $company('email') }}</a></li>@endif
          <li>{{ $company('street') }}, {{ $company('city') }}</li>
          @php $hours = $company('hours', []); @endphp
          @if ($hours)<li>{{ $hours[app()->getLocale()] ?? $hours['ro'] ?? '' }}</li>@endif
        </ul>
      </div>
      <div>
        <h2>{{ __('site.useful_links') }}</h2>
        <ul>
          @if (! empty($nav['url']))<li><a href="{{ $nav['url'] }}">{{ __('site.products') }}</a></li>@endif
          @isset($sysPages['portfolio'])<li><a href="{{ $sysPages['portfolio']['url'] }}">{{ __('site.portfolio') }}</a></li>@endisset
          @isset($sysPages['about'])<li><a href="{{ $sysPages['about']['url'] }}">{{ __('site.about') }}</a></li>@endisset
          <li><a href="{{ $quoteUrl }}">{{ __('site.request_quote_short') }}</a></li>
          <li><a href="{{ \App\Support\Locales::url(__('routes.areas')) }}">{{ __('site.areas_title') }}</a></li>
          @isset($sysPages['careers'])<li><a href="{{ $sysPages['careers']['url'] }}">{{ $sysPages['careers']['title'] }}</a></li>@endisset
          @isset($sysPages['configurator'])<li><a href="{{ $sysPages['configurator']['url'] }}">{{ $sysPages['configurator']['title'] }}</a></li>@endisset
          @foreach ($sysPages as $k => $p)
            @if (str_starts_with($k, 'legal.'))<li><a href="{{ $p['url'] }}">{{ $p['title'] }}</a></li>@endif
          @endforeach
          @if (\App\Support\Tracking::enabled())<li><button class="footer-linkbtn" type="button" data-consent-open>{{ __('site.consent_settings') }}</button></li>@endif
        </ul>
      </div>
      <div>
        <h2>{{ __('site.follow') }}</h2>
        <ul>
          @if ($company('facebook'))<li><a href="{{ $company('facebook') }}" rel="noopener" target="_blank">Facebook</a></li>@endif
          @if ($company('instagram'))<li><a href="{{ $company('instagram') }}" rel="noopener" target="_blank">Instagram</a></li>@endif
          @if ($company('google_review_url'))<li><a href="{{ $company('google_review_url') }}" rel="noopener" target="_blank">{{ __('site.leave_review') }}</a></li>@endif
          <li><a href="https://reclamatiisal.anpc.ro/" rel="noopener" target="_blank">{{ __('site.anpc') }}</a></li>
        </ul>
      </div>
    </div>
    <div class="footer-legal">
      <span>© {{ date('Y') }} Ferestre Partner · {{ $company('legal_name') }}. {{ __('site.rights') }}</span>
      <span>Powered by <a class="footer-credit" href="https://www.vitim.ro/" rel="noopener" target="_blank">VITIM</a></span>
    </div>
  </div>
</footer>
