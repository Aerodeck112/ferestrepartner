(function () {
  'use strict';

  const viewer = document.querySelector('[data-fpp-viewer]');
  if (!viewer) return;

  const titleEl = viewer.querySelector('[data-fpp-title]');
  const categoryEl = viewer.querySelector('[data-fpp-category]');
  const imageEl = viewer.querySelector('[data-fpp-image]');
  const counterEl = viewer.querySelector('[data-fpp-counter]');
  const thumbsEl = viewer.querySelector('[data-fpp-thumbs]');
  const loaderEl = viewer.querySelector('[data-fpp-loader]');
  const prevBtn = viewer.querySelector('[data-fpp-prev]');
  const nextBtn = viewer.querySelector('[data-fpp-next]');
  const closeButtons = viewer.querySelectorAll('[data-fpp-close]');

  let project = null;
  let currentIndex = 0;
  let previousFocus = null;
  let touchStartX = 0;
  let touchEndX = 0;

  function openViewer(payload, trigger) {
    project = payload;
    currentIndex = 0;
    previousFocus = trigger || document.activeElement;

    titleEl.textContent = payload.title || '';
    categoryEl.textContent = payload.category || '';
    categoryEl.hidden = !payload.category;

    buildThumbs();
    renderImage();

    viewer.classList.add('is-open');
    viewer.setAttribute('aria-hidden', 'false');
    document.documentElement.classList.add('fpp-lock-scroll');
    document.body.classList.add('fpp-lock-scroll');

    const close = viewer.querySelector('.fpp-viewer__close');
    if (close) close.focus({ preventScroll: true });
  }

  function closeViewer() {
    viewer.classList.remove('is-open');
    viewer.setAttribute('aria-hidden', 'true');
    document.documentElement.classList.remove('fpp-lock-scroll');
    document.body.classList.remove('fpp-lock-scroll');
    imageEl.removeAttribute('src');
    project = null;
    if (previousFocus && typeof previousFocus.focus === 'function') {
      previousFocus.focus({ preventScroll: true });
    }
  }

  function buildThumbs() {
    thumbsEl.innerHTML = '';
    if (!project || !Array.isArray(project.images)) return;

    project.images.forEach(function (img, index) {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'fpp-viewer__thumb';
      button.setAttribute('aria-label', 'Fotografia ' + (index + 1));
      button.innerHTML = '<img src="' + escapeAttr(img.thumb || img.large || img.full || '') + '" alt="">';
      button.addEventListener('click', function () {
        currentIndex = index;
        renderImage();
      });
      thumbsEl.appendChild(button);
    });
  }

  function renderImage() {
    if (!project || !project.images || !project.images.length) {
      imageEl.removeAttribute('src');
      imageEl.alt = '';
      counterEl.textContent = '0 / 0';
      prevBtn.hidden = true;
      nextBtn.hidden = true;
      return;
    }

    const image = project.images[currentIndex];
    loaderEl.classList.add('is-loading');
    imageEl.classList.add('is-loading');
    imageEl.alt = image.alt || project.title || '';
    imageEl.src = image.full || image.large;

    imageEl.onload = function () {
      loaderEl.classList.remove('is-loading');
      imageEl.classList.remove('is-loading');
    };

    counterEl.textContent = (currentIndex + 1) + ' / ' + project.images.length;
    const showNav = project.images.length > 1;
    prevBtn.hidden = !showNav;
    nextBtn.hidden = !showNav;

    const thumbs = thumbsEl.querySelectorAll('.fpp-viewer__thumb');
    thumbs.forEach(function (thumb, index) {
      thumb.classList.toggle('is-active', index === currentIndex);
      thumb.setAttribute('aria-current', index === currentIndex ? 'true' : 'false');
    });

    if (thumbs[currentIndex] && thumbs[currentIndex].scrollIntoView) {
      thumbs[currentIndex].scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
    }
  }

  function next() {
    if (!project || !project.images.length) return;
    currentIndex = (currentIndex + 1) % project.images.length;
    renderImage();
  }

  function prev() {
    if (!project || !project.images.length) return;
    currentIndex = (currentIndex - 1 + project.images.length) % project.images.length;
    renderImage();
  }

  function escapeAttr(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/"/g, '&quot;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;');
  }

  document.addEventListener('click', function (e) {
    const cardButton = e.target.closest('.fpp-card__button');
    if (cardButton) {
      const script = cardButton.querySelector('.fpp-project-json');
      if (!script) return;
      try {
        const payload = JSON.parse(script.textContent || '{}');
        openViewer(payload, cardButton);
      } catch (err) {
        console.error('Ferestre Partner Portfolio: date proiect invalide.', err);
      }
      return;
    }

    const filter = e.target.closest('.fpp-filter');
    if (filter) {
      const portfolio = filter.closest('[data-fpp-portfolio]');
      if (!portfolio) return;
      const value = filter.getAttribute('data-filter') || '*';
      portfolio.querySelectorAll('.fpp-filter').forEach(function (button) {
        const active = button === filter;
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-pressed', active ? 'true' : 'false');
      });
      portfolio.querySelectorAll('.fpp-card').forEach(function (card) {
        const terms = (card.getAttribute('data-terms') || '').split(/\s+/);
        const visible = value === '*' || terms.indexOf(value) !== -1;
        card.classList.toggle('is-filtered-out', !visible);
        card.setAttribute('aria-hidden', visible ? 'false' : 'true');
      });
    }
  });

  closeButtons.forEach(function (button) {
    button.addEventListener('click', closeViewer);
  });
  prevBtn.addEventListener('click', prev);
  nextBtn.addEventListener('click', next);

  viewer.addEventListener('touchstart', function (e) {
    touchStartX = e.changedTouches[0].screenX;
  }, { passive: true });
  viewer.addEventListener('touchend', function (e) {
    touchEndX = e.changedTouches[0].screenX;
    const delta = touchEndX - touchStartX;
    if (Math.abs(delta) < 50) return;
    if (delta < 0) next(); else prev();
  }, { passive: true });

  document.addEventListener('keydown', function (e) {
    if (!viewer.classList.contains('is-open')) return;
    if (e.key === 'Escape') closeViewer();
    if (e.key === 'ArrowRight') next();
    if (e.key === 'ArrowLeft') prev();
  });
})();
