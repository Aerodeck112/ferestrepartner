// Entry popup: shown once per visitor (until the text changes or `data-days` pass), after a short delay,
// only when the cookie banner and the language tip are out of the way. Escape, the X, "Nu acum" or the backdrop close it.
const box = document.getElementById('fp-promo');
if (box) {
  const key = 'fp_promo';
  const version = box.dataset.promo;
  const days = Number(box.dataset.days || 7);
  let seen = null;
  try { seen = JSON.parse(localStorage.getItem(key) || 'null'); } catch (_) { /* private mode */ }
  const fresh = seen && seen.v === version && (days === 0 || Date.now() - seen.t < days * 864e5);
  const remember = () => { try { localStorage.setItem(key, JSON.stringify({ v: version, t: Date.now() })); } catch (_) { /* ignore */ } };
  const card = box.querySelector('.promo__card');
  let opener = null;

  const close = () => {
    remember();
    box.classList.remove('is-in');
    setTimeout(() => { box.hidden = true; }, 250);
    document.removeEventListener('keydown', onKey);
    opener?.focus?.();
  };
  const onKey = (e) => { if (e.key === 'Escape') close(); };
  const busy = () => document.querySelector('.consent:not([hidden]), .langtip, .lightbox:not([hidden]), .assistant[open], [data-assistant-panel]:not([hidden])');
  const show = () => {
    if (busy()) { setTimeout(show, 1500); return; }
    opener = document.activeElement;
    box.hidden = false;
    requestAnimationFrame(() => box.classList.add('is-in'));
    if (window.matchMedia('(min-width: 760px)').matches) card.focus({ preventScroll: true });
    document.addEventListener('keydown', onKey);
    window.dataLayer?.push({ event: 'promo_view' });
  };

  if (!fresh) {
    box.querySelectorAll('[data-promo-close]').forEach((b) => b.addEventListener('click', close));
    box.querySelectorAll('[data-promo-go]').forEach((a) => a.addEventListener('click', remember));
    setTimeout(show, Math.max(1, Number(box.dataset.delay || 4)) * 1000);
  }
}
