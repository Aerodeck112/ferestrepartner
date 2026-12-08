<div class="container">
  <div class="cta-band">
    <h2>{{ __('site.cta_title') }}</h2>
    <a class="btn btn--primary" href="{{ ($sysPages['quote']['url'] ?? '#').(! empty($quoteProduct) ? '?produs='.$quoteProduct : '') }}">{{ __('site.request_quote') }}</a>
  </div>
</div>
