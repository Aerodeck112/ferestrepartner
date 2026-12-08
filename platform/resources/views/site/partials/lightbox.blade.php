<div class="lightbox" id="lightbox" role="dialog" aria-modal="true" aria-labelledby="lb-title" hidden>
  <div class="lightbox__top">
    <div>
      <h2 class="lightbox__title" id="lb-title" data-lb-title></h2>
      <span class="lightbox__meta" data-lb-meta></span>
    </div>
    <span class="lightbox__counter" data-lb-counter aria-live="polite"></span>
    <a class="lightbox__link" data-lb-link href="#" hidden>{{ __('site.project_page') }}</a>
    <button class="lightbox__btn" type="button" data-lb-close aria-label="{{ __('site.close') }}">
      <svg viewBox="0 0 18 18" aria-hidden="true"><path d="M2 2l14 14M16 2L2 16" stroke="currentColor" stroke-width="1.6"/></svg>
    </button>
  </div>
  <div class="lightbox__stage" data-lb-stage>
    <button class="lightbox__btn lightbox__prev" type="button" data-lb-prev aria-label="{{ __('site.previous') }}">
      <svg viewBox="0 0 18 18" aria-hidden="true"><path d="M11 3L5 9l6 6" fill="none" stroke="currentColor" stroke-width="1.6"/></svg>
    </button>
    <figure class="lightbox__figure"><img data-lb-img alt=""></figure>
    <button class="lightbox__btn lightbox__next" type="button" data-lb-next aria-label="{{ __('site.next') }}">
      <svg viewBox="0 0 18 18" aria-hidden="true"><path d="M7 3l6 6-6 6" fill="none" stroke="currentColor" stroke-width="1.6"/></svg>
    </button>
  </div>
  <div class="lightbox__thumbs" data-lb-thumbs></div>
</div>
