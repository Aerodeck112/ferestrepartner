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

// Language: remember explicit choices; on a first visit, discreetly offer this page in the browser's language
// (never an automatic redirect: crawlers and visitors always get the URL they asked for).
const setLang = (code) => { document.cookie = `fp_lang=${code};path=/;max-age=31536000;samesite=lax`; };
document.querySelectorAll('[data-lang-choice]').forEach((a) => a.addEventListener('click', () => setLang(a.dataset.langChoice)));
const suggestEl = document.getElementById('fp-lang-suggest');
if (suggestEl && !/(?:^|; )fp_lang=/.test(document.cookie)) {
  const options = JSON.parse(suggestEl.textContent || '{}');
  const current = suggestEl.dataset.current;
  let pick = null;
  for (const pref of navigator.languages || [navigator.language || '']) {
    const code = String(pref).toLowerCase().split('-')[0];
    if (code === current) break; // the visitor already reads this language
    if (options[code]) { pick = code; break; }
  }
  if (pick) {
    const o = options[pick];
    const box = document.createElement('aside');
    box.className = 'langtip'; box.lang = o.lang; box.setAttribute('aria-label', o.text);
    const p = document.createElement('p'); p.textContent = o.text;
    const go = document.createElement('a'); go.className = 'btn btn--primary langtip__go'; go.href = o.href; go.hreflang = o.lang; go.textContent = o.yes;
    const no = document.createElement('button'); no.type = 'button'; no.className = 'langtip__no'; no.textContent = o.no;
    const close = () => { box.classList.remove('is-in'); setTimeout(() => box.remove(), 300); };
    go.addEventListener('click', () => setLang(pick));
    no.addEventListener('click', () => { setLang(current); close(); });
    box.addEventListener('keydown', (e) => { if (e.key === 'Escape') { setLang(current); close(); } });
    const actions = document.createElement('div'); actions.className = 'langtip__actions'; actions.append(go, no);
    box.append(p, actions);
    const show = () => { document.body.append(box); requestAnimationFrame(() => box.classList.add('is-in')); };
    // the cookie choice comes first; the language offer waits until that banner is closed
    const consent = document.querySelector('[data-consent]');
    if (consent && !consent.hidden) {
      const mo = new MutationObserver(() => { if (consent.hidden) { mo.disconnect(); show(); } });
      mo.observe(consent, { attributes: true, attributeFilter: ['hidden'] });
    } else { show(); }
  }
}

// Third-party frames (Google Maps, YouTube) load only after an explicit click — no requests before consent.
document.querySelectorAll('[data-map]').forEach((box) => {
  box.querySelector('[data-map-load]')?.addEventListener('click', () => {
    const f = document.createElement('iframe');
    f.src = box.dataset.map; f.title = box.dataset.mapTitle; f.loading = 'lazy'; f.allow = 'autoplay; encrypted-media; picture-in-picture'; f.allowFullscreen = true; f.referrerPolicy = 'no-referrer-when-downgrade';
    box.replaceChildren(f);
  });
});


// Service-area map: name and coverage of the county under the pointer / keyboard focus
document.querySelectorAll('[data-geo-map]').forEach((fig) => {
  const info = fig.querySelector('[data-geo-info]');
  const initial = info?.textContent;
  let active = null;
  const set = (el) => {
    active?.classList.remove('is-active');
    active = el; el?.classList.add('is-active');
    if (info) info.textContent = el ? el.dataset.geoName : initial;
  };
  fig.addEventListener('pointerover', (e) => set(e.target.closest('[data-geo-name]')));
  fig.addEventListener('pointerleave', () => set(null));
  fig.addEventListener('focusin', (e) => set(e.target.closest('[data-geo-name]')));
});
