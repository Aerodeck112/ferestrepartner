// Ferestre Partner — global behaviour (no framework, ~2 KB).
import "./motion.js";
import "./consent.js";
import "./slider.js";

// Hero: the window opens once the photo is ready (one orchestrated moment).
const hero = document.querySelector('[data-hero]');
if (hero) {
  const img = hero.querySelector('img');
  const open = () => requestAnimationFrame(() => hero.classList.add('is-open'));
  if (!img || img.complete) open(); else { img.addEventListener('load', open, { once: true }); setTimeout(open, 1200); }
}

// Disclosure buttons (mega menu, language list): aria-expanded + aria-controls.
const closeAll = (except) => {
  document.querySelectorAll('[data-disclosure][aria-expanded="true"]').forEach((b) => {
    if (b !== except) { b.setAttribute('aria-expanded', 'false'); document.getElementById(b.getAttribute('aria-controls'))?.setAttribute('hidden', ''); }
  });
};
document.querySelectorAll('[data-disclosure]').forEach((btn) => {
  const panel = document.getElementById(btn.getAttribute('aria-controls'));
  btn.addEventListener('click', (e) => {
    e.stopPropagation();
    const open = btn.getAttribute('aria-expanded') !== 'true';
    closeAll(btn);
    btn.setAttribute('aria-expanded', String(open));
    panel?.toggleAttribute('hidden', !open);
  });
});
document.addEventListener('click', (e) => { if (!e.target.closest('.mega, .lang__list')) closeAll(); });
document.addEventListener('keydown', (e) => {
  if (e.key !== 'Escape') return;
  const openBtn = document.querySelector('[data-disclosure][aria-expanded="true"]');
  closeAll(); openBtn?.focus();
  if (document.body.classList.contains('menu-open')) toggleMenu(false);
});

// Mega menu tabs (desktop): one panel per top-level category.
document.querySelectorAll('[data-mega-tabs]').forEach((list) => {
  const tabs = [...list.querySelectorAll('[role="tab"]')];
  const select = (tab) => tabs.forEach((t) => {
    const on = t === tab;
    t.setAttribute('aria-selected', String(on)); t.tabIndex = on ? 0 : -1;
    document.getElementById(t.getAttribute('aria-controls'))?.toggleAttribute('hidden', !on);
  });
  tabs.forEach((t, i) => {
    t.addEventListener('mouseenter', () => select(t));
    t.addEventListener('focus', () => select(t));
    t.addEventListener('keydown', (e) => {
      const d = e.key === 'ArrowDown' ? 1 : e.key === 'ArrowUp' ? -1 : 0;
      if (d) { e.preventDefault(); tabs[(i + d + tabs.length) % tabs.length].focus(); }
    });
  });
});

// Mobile menu
const menuBtn = document.querySelector('[data-menu-btn]');
function toggleMenu(force) {
  const open = force ?? !document.body.classList.contains('menu-open');
  document.body.classList.toggle('menu-open', open);
  menuBtn?.setAttribute('aria-expanded', String(open));
}
menuBtn?.addEventListener('click', () => toggleMenu());

// Language suggestion: remember explicit choices (never auto-redirect; SEO-safe).
document.querySelectorAll('[data-lang-choice]').forEach((a) => a.addEventListener('click', () => {
  document.cookie = `fp_lang=${a.dataset.langChoice};path=/;max-age=31536000;samesite=lax`;
}));

// Third-party frames (Google Maps, YouTube) load only after an explicit click — no requests before consent.
document.querySelectorAll('[data-map]').forEach((box) => {
  box.querySelector('[data-map-load]')?.addEventListener('click', () => {
    const f = document.createElement('iframe');
    f.src = box.dataset.map; f.title = box.dataset.mapTitle; f.loading = 'lazy'; f.allow = 'autoplay; encrypted-media; picture-in-picture'; f.allowFullscreen = true; f.referrerPolicy = 'no-referrer-when-downgrade';
    box.replaceChildren(f);
  });
});

