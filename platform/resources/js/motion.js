// Motion layer: scroll reveals, heading word-rise, window-card "peek", header behaviour, light-through-glass on dark
// sections. Pure CSS transitions driven by classes; everything is skipped when the visitor prefers reduced motion.
// Only content that starts BELOW the fold is hidden-then-revealed, so nothing visible on load ever flashes (no CLS, LCP untouched).

const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// ---- header: compact + shadow after scrolling, hides on scroll down, returns on scroll up
const header = document.querySelector('.site-header');
if (header) {
  let lastY = scrollY; let ticking = false;
  const update = () => {
    const y = scrollY;
    header.classList.toggle('is-scrolled', y > 8);
    if (!document.body.classList.contains('menu-open') && !header.querySelector('[aria-expanded="true"]')) {
      header.classList.toggle('is-hidden', y > 420 && y > lastY + 4);
      if (y < lastY - 4) header.classList.remove('is-hidden');
    }
    lastY = y; ticking = false;
  };
  addEventListener('scroll', () => { if (!ticking) { ticking = true; requestAnimationFrame(update); } }, { passive: true });
  header.addEventListener('focusin', () => header.classList.remove('is-hidden'));
  update();
}

if (!reduce && 'IntersectionObserver' in window) {
  // ---- reveal targets (grouped so siblings stagger)
  const groups = [
    '.section-head > *', '.intro-grid > *', '.facts > div', '.range-icons > li', '.systems__col', '.windows > li',
    '.process > li', '.audiences > *', '.contact-band > *', '.cta-band', '.page-head .lead', '.prose > *', '.blocks > .blk-prose', '.blk-row', '.blk-cards > li', '.blk-gallery > li', '.blk-features > li', '.blocks > .blk-figure',
    '.subnav > li', '.project-gallery > a', '.spec', '.filters > li', '.footer-grid > *', '.marquee',
  ];
  const fold = innerHeight * 0.92;
  const targets = [];
  groups.forEach((sel) => {
    document.querySelectorAll(sel).forEach((el) => {
      if (el.getBoundingClientRect().top < fold || el.classList.contains('rv')) return;
      const sibs = [...el.parentElement.children];
      el.style.setProperty('--i', Math.min(sibs.indexOf(el) % 6, 5));
      el.classList.add('rv');
      if (el.matches('.project-gallery > a')) el.classList.add('rv--wipe');
      targets.push(el);
    });
  });

  // ---- headings rise word by word (h2 of sections below the fold)
  document.querySelectorAll('main .section h2, .cta-band h2, .contact-band h2').forEach((h) => {
    if (h.getBoundingClientRect().top < fold || h.querySelector('.w')) return;
    const text = h.textContent.trim();
    h.setAttribute('aria-label', text);
    h.textContent = '';
    text.split(/\s+/).forEach((word, i) => { // DOM + CSSOM only: CSP forbids inline style attributes
      const outer = document.createElement('span'); outer.className = 'w'; outer.setAttribute('aria-hidden', 'true');
      const inner = document.createElement('span'); inner.textContent = word; inner.style.setProperty('--w', i);
      outer.append(inner); h.append(outer, ' ');
    });
    h.classList.add('rv-words');
    targets.push(h);
  });

  const io = new IntersectionObserver((entries) => {
    entries.forEach((e) => {
      if (!e.isIntersecting) return;
      e.target.classList.add('in');
      io.unobserve(e.target);
    });
  }, { rootMargin: '0px 0px 6% 0px', threshold: 0 }); // starts just before the element enters, so scrolling never waits on it
  targets.forEach((t) => io.observe(t));

  // ---- light through glass: a soft glow follows the pointer on dark surfaces (desktop only)
  if (matchMedia('(hover: hover) and (pointer: fine)').matches) {
    document.querySelectorAll('.section--dark, .audience--dark, .cta-band').forEach((el) => {
      el.classList.add('has-glow');
      let raf = 0;
      el.addEventListener('pointermove', (ev) => {
        cancelAnimationFrame(raf);
        raf = requestAnimationFrame(() => {
          const r = el.getBoundingClientRect();
          el.style.setProperty('--gx', `${ev.clientX - r.left}px`);
          el.style.setProperty('--gy', `${ev.clientY - r.top}px`);
        });
      });
    });
  }
}
