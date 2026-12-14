// Home slider — behaviour of the WordPress site's slider (see site.css "Hero slider" for the timeline).
// Slides 2..n arrive as <template>s and are built only after the first photo has loaded (LCP stays the first photo).
// The clock is the CSS animation of the yellow rail: when it ends the next slide comes, so pausing that animation
// (pause button, keyboard focus inside, tab hidden, slider scrolled away, reduced motion) pauses the slider too.
const hero = document.querySelector('.fps[data-hero]');
if (hero) {
  const root = hero.querySelector('[data-slider]');
  const slides = [...hero.querySelectorAll('[data-slide]')];
  const fill = hero.querySelector('[data-fill]');
  const counter = hero.querySelector('[data-counter]');
  const playBtn = hero.querySelector('[data-play]');
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const ms = Number(root?.dataset.interval) || 9000;
  const pad = (n) => String(n).padStart(2, '0');
  let index = 0, busy = false;
  const hold = { user: reduce, focus: false, hidden: document.hidden, away: false };

  hero.style.setProperty('--slide-ms', `${ms}ms`);

  // title → words → letters, each letter with its place in the line-up (--i) for the 30 ms stagger
  const split = (title) => {
    if (!title || title.dataset.split) return;
    title.dataset.split = '1';
    const said = document.createElement('span'); // screen readers read the words, not the letters
    said.className = 'visually-hidden';
    said.textContent = title.textContent.replace(/\s+/g, ' ').trim();
    let i = 0;
    const walk = (node) => {
      [...node.childNodes].forEach((n) => {
        if (n.nodeType !== Node.TEXT_NODE) return;
        const frag = document.createDocumentFragment();
        n.textContent.split(/(\s+)/).forEach((part) => {
          if (!part) return;
          if (/^\s+$/.test(part)) { frag.append(' '); return; }
          const w = document.createElement('span');
          w.className = 'fps__w';
          w.setAttribute('aria-hidden', 'true');
          for (const ch of part) {
            const c = document.createElement('span');
            c.className = 'fps__c';
            c.style.setProperty('--i', String(i++));
            c.textContent = ch;
            w.append(c);
          }
          frag.append(w);
        });
        n.replaceWith(frag);
      });
    };
    walk(title);
    title.append(said);
  };

  const build = (slide) => {
    const tpl = slide.querySelector('template[data-slide-media]');
    if (tpl) {
      const frag = tpl.content.cloneNode(true);
      frag.querySelectorAll('img').forEach((img) => { img.loading = 'eager'; });
      tpl.replaceWith(frag);
    }
    split(slide.querySelector('[data-title]'));
    const img = slide.querySelector('img');
    if (!img) return Promise.resolve();
    return (img.complete ? Promise.resolve() : new Promise((ok) => { img.addEventListener('load', ok, { once: true }); img.addEventListener('error', ok, { once: true }); }))
      .then(() => (img.decode ? img.decode().catch(() => {}) : null));
  };

  // restart the rail animation for the new slide
  const restartClock = () => {
    if (!fill) return;
    hero.classList.remove('is-running');
    void fill.offsetWidth;
    hero.classList.add('is-running');
  };

  const sync = () => {
    hero.classList.toggle('is-paused', Object.values(hold).some(Boolean));
    hero.classList.toggle('is-stopped', hold.user);
    if (playBtn) playBtn.setAttribute('aria-label', playBtn.dataset[hold.user ? 'labelPlay' : 'labelPause']);
  };

  const go = async (to) => {
    to = (to + slides.length) % slides.length;
    if (busy || to === index) return;
    busy = true;
    await build(slides[to]);
    const from = slides[index], next = slides[to];
    from.classList.remove('is-active');
    from.classList.add('is-leaving');
    from.setAttribute('aria-hidden', 'true');
    from.inert = true;
    next.classList.remove('is-in', 'is-leaving');
    void next.offsetWidth; // replay its entrance from the start
    next.classList.add('is-active', 'is-in');
    next.removeAttribute('aria-hidden');
    next.inert = false;
    if (counter) counter.textContent = pad(to + 1);
    index = to;
    restartClock();
    build(slides[(to + 1) % slides.length]); // warm up the one after
    setTimeout(() => { from.classList.remove('is-leaving', 'is-in'); busy = false; }, reduce ? 0 : 1000);
  };

  // first slide: in as soon as its photo is ready (the white page, then the photo fades in — as on the old site)
  const first = slides[0];
  const start = () => requestAnimationFrame(() => {
    split(first?.querySelector('[data-title]'));
    first?.classList.add('is-in');
    hero.classList.add('is-open');
    if (root) restartClock();
  });
  const img0 = first?.querySelector('img');
  if (!img0 || img0.complete) start(); else { img0.addEventListener('load', start, { once: true }); img0.addEventListener('error', start, { once: true }); setTimeout(start, 2500); }

  if (root && slides.length > 1) {
    fill?.addEventListener('animationend', (e) => { if (e.animationName === 'fps-rail') go(index + 1); });
    playBtn?.addEventListener('click', () => { hold.user = !hold.user; sync(); if (!hold.user) restartClock(); });
    hero.addEventListener('focusin', (e) => { if (e.target !== playBtn) { hold.focus = true; sync(); } });
    hero.addEventListener('focusout', (e) => { if (!hero.contains(e.relatedTarget)) { hold.focus = false; sync(); } });
    hero.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowRight') { e.preventDefault(); go(index + 1); }
      if (e.key === 'ArrowLeft') { e.preventDefault(); go(index - 1); }
    });
    document.addEventListener('visibilitychange', () => { hold.hidden = document.hidden; sync(); });
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(([en]) => { hold.away = !en.isIntersecting; sync(); }, { threshold: 0.25 }).observe(hero);
    }

    // swipe (touch, and mouse drag as on the old slider)
    let x0 = null, y0 = 0;
    hero.addEventListener('pointerdown', (e) => { if (!e.target.closest('a, button')) { x0 = e.clientX; y0 = e.clientY; } }, { passive: true });
    hero.addEventListener('pointerup', (e) => {
      if (x0 === null) return;
      const dx = e.clientX - x0, dy = e.clientY - y0;
      x0 = null;
      if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.5) go(index + (dx < 0 ? 1 : -1));
    }, { passive: true });
    hero.addEventListener('pointercancel', () => { x0 = null; });

    const warm = () => build(slides[1]);
    const idle = window.requestIdleCallback || ((fn) => setTimeout(fn, 1200));
    if (document.readyState === 'complete') idle(warm); else window.addEventListener('load', () => idle(warm), { once: true });
    sync();
  }

  // "Glisează în jos": smooth scroll to what follows the slider (1 s, as before)
  hero.querySelector('[data-scroll-below]')?.addEventListener('click', (e) => {
    const target = document.getElementById('after-hero');
    if (!target) return;
    e.preventDefault();
    target.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
    target.focus({ preventScroll: true });
  });
}
