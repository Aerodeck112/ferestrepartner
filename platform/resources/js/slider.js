// Home hero slider. Slides 2..n arrive as <template>s and are only built after the first photo has loaded (LCP stays
// the first photo). The clock is the CSS progress bar of the current dot: when it ends, the next slide comes — so
// pausing that animation (hover, focus, pause button, tab hidden, hero off screen) pauses the slider too.
const root = document.querySelector('[data-slider]');
const deck = document.querySelector('[data-slider-deck]');
if (root && deck) {
  const hero = root.closest('[data-hero]');
  const slides = [...root.querySelectorAll('[data-slide]')];
  const dots = [...deck.querySelectorAll('[data-goto]')];
  const caps = [...deck.querySelectorAll('[data-caption]')];
  const captions = deck.querySelector('[data-captions]');
  const counter = deck.querySelector('[data-counter]');
  const playBtn = deck.querySelector('[data-play]');
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const FX = ['sash', 'shutter', 'slide'];
  const ms = Number(root.dataset.interval) || 7000;
  let index = 0, step = 0, busy = false;
  const hold = { user: reduce, hover: false, focus: false, hidden: document.hidden, away: false };

  hero.style.setProperty('--slide-ms', `${ms}ms`);

  const build = (slide) => {
    const tpl = slide.querySelector('template[data-slide-media]');
    if (tpl) {
      const frag = tpl.content.cloneNode(true);
      frag.querySelectorAll('img').forEach((img) => { img.loading = 'eager'; });
      tpl.replaceWith(frag);
    }
    const img = slide.querySelector('img');
    if (!img) return Promise.resolve();
    return (img.complete ? Promise.resolve() : new Promise((ok) => { img.addEventListener('load', ok, { once: true }); img.addEventListener('error', ok, { once: true }); }))
      .then(() => (img.decode ? img.decode().catch(() => {}) : null));
  };

  const sync = () => {
    const paused = Object.values(hold).some(Boolean);
    deck.classList.toggle('is-paused', paused);
    deck.classList.toggle('is-stopped', hold.user);
    captions.setAttribute('aria-live', hold.user ? 'polite' : 'off');
    const label = playBtn.dataset[hold.user ? 'labelPlay' : 'labelPause'];
    playBtn.setAttribute('aria-label', label);
  };

  const go = async (to, dir = 1) => {
    to = (to + slides.length) % slides.length;
    if (busy || to === index) return;
    busy = true;
    await build(slides[to]);
    const from = slides[index], next = slides[to];
    const fx = FX[step++ % FX.length];
    slides.forEach((s) => s.classList.remove('is-leaving', 'is-entering'));
    for (const s of [from, next]) { s.dataset.fx = fx; s.dataset.dir = String(dir); }
    from.classList.remove('is-active');
    from.classList.add('is-leaving');
    from.setAttribute('aria-hidden', 'true');
    next.classList.add('is-active', 'is-entering');
    next.removeAttribute('aria-hidden');

    dots.forEach((d, k) => { d.classList.toggle('is-current', k === to); if (k === to) d.setAttribute('aria-current', 'true'); else d.removeAttribute('aria-current'); });
    caps.forEach((c, k) => { c.hidden = k !== to; c.classList.toggle('is-current', k === to); });
    if (counter) counter.textContent = String(to + 1);
    index = to;
    // warm up the one after, so the next change never waits for the network
    build(slides[(to + 1) % slides.length]);
    setTimeout(() => { from.classList.remove('is-leaving'); next.classList.remove('is-entering'); busy = false; }, reduce ? 0 : 1350);
  };

  // the clock
  deck.addEventListener('animationend', (e) => {
    if (e.animationName === 'fp-progress' && e.target.closest('.hero__dot')?.classList.contains('is-current')) go(index + 1);
  });

  dots.forEach((d) => d.addEventListener('click', () => { const k = Number(d.dataset.goto); go(k, k < index ? -1 : 1); }));
  deck.querySelector('[data-prev]').addEventListener('click', () => go(index - 1, -1));
  deck.querySelector('[data-next]').addEventListener('click', () => go(index + 1, 1));
  playBtn.addEventListener('click', () => { hold.user = !hold.user; sync(); });

  const controls = deck.querySelector('[data-slider-controls]');
  controls.addEventListener('pointerenter', () => { hold.hover = true; sync(); });
  controls.addEventListener('pointerleave', () => { hold.hover = false; sync(); });
  deck.addEventListener('focusin', () => { hold.focus = true; sync(); });
  deck.addEventListener('focusout', (e) => { if (!deck.contains(e.relatedTarget)) { hold.focus = false; sync(); } });
  controls.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowRight') { e.preventDefault(); go(index + 1, 1); }
    if (e.key === 'ArrowLeft') { e.preventDefault(); go(index - 1, -1); }
  });
  document.addEventListener('visibilitychange', () => { hold.hidden = document.hidden; sync(); });
  if ('IntersectionObserver' in window) {
    new IntersectionObserver(([en]) => { hold.away = !en.isIntersecting; sync(); }, { threshold: 0.25 }).observe(hero);
  }

  // swipe on touch screens
  let x0 = null, y0 = 0;
  hero.addEventListener('pointerdown', (e) => { if (e.pointerType !== 'mouse') { x0 = e.clientX; y0 = e.clientY; } }, { passive: true });
  hero.addEventListener('pointerup', (e) => {
    if (x0 === null) return;
    const dx = e.clientX - x0, dy = e.clientY - y0;
    x0 = null;
    if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.5) go(index + (dx < 0 ? 1 : -1), dx < 0 ? 1 : -1);
  }, { passive: true });
  hero.addEventListener('pointercancel', () => { x0 = null; });

  // second photo: after the page has loaded and the browser is idle
  const warm = () => build(slides[1]);
  const idle = window.requestIdleCallback || ((fn) => setTimeout(fn, 1200));
  if (document.readyState === 'complete') idle(warm); else window.addEventListener('load', () => idle(warm), { once: true });

  sync();
}
