// Portfolio: category filters + accessible lightbox gallery (keyboard, swipe, thumbnails, focus trap).
// Several galleries can share the page (home: projects + showroom); one lightbox serves them all.
const roots = [...document.querySelectorAll('[data-portfolio]')];
if (roots.length && document.getElementById('lightbox')) {
  let t = JSON.parse(roots[0].dataset.i18n || '{}');

  // ---- filters (portfolio page)
  const root = roots[0];
  const items = [...root.querySelectorAll('[data-project]')];
  root.querySelectorAll('[data-filter]').forEach((btn) => btn.addEventListener('click', () => {
    const f = btn.dataset.filter;
    root.querySelectorAll('[data-filter]').forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
    items.forEach((li) => { li.hidden = f !== '*' && li.dataset.category !== f; });
    const status = root.querySelector('[data-filter-status]');
    if (status) status.textContent = (t.shown || '{n}').replace('{n}', items.filter((i) => !i.hidden).length);
  }));

  // ---- lightbox
  const box = document.getElementById('lightbox');
  const img = box.querySelector('[data-lb-img]');
  const title = box.querySelector('[data-lb-title]');
  const meta = box.querySelector('[data-lb-meta]');
  const counter = box.querySelector('[data-lb-counter]');
  const thumbs = box.querySelector('[data-lb-thumbs]');
  const link = box.querySelector('[data-lb-link]');
  let project = null; let index = 0; let opener = null;

  const show = (i) => {
    const imgs = project.images;
    index = (i + imgs.length) % imgs.length;
    const cur = imgs[index];
    img.classList.add('is-loading');
    img.onload = () => img.classList.remove('is-loading');
    img.srcset = cur.srcset || ''; img.sizes = '100vw'; img.src = cur.src;
    img.alt = cur.alt || `${project.title} — ${index + 1}`;
    counter.textContent = `${index + 1} / ${imgs.length}`;
    thumbs.querySelectorAll('button').forEach((b, k) => {
      b.setAttribute('aria-current', String(k === index));
      if (k === index) b.scrollIntoView({ block: 'nearest', inline: 'center' });
    });
    // preload neighbour
    const next = imgs[(index + 1) % imgs.length]; if (next) { const p = new Image(); p.srcset = next.srcset || ''; p.src = next.src; }
  };

  const open = (data, trigger, start = 0) => {
    project = data; opener = trigger;
    t = JSON.parse(trigger.closest('[data-portfolio]')?.dataset.i18n || '{}');
    title.textContent = data.title; meta.textContent = data.category;
    link.href = data.url; link.hidden = !data.url;
    thumbs.innerHTML = '';
    data.images.forEach((im, k) => {
      const b = document.createElement('button');
      b.type = 'button'; b.setAttribute('aria-label', `${t.photo || 'Photo'} ${k + 1}`);
      const ti = document.createElement('img'); ti.src = im.thumb || im.src; ti.alt = ''; ti.loading = 'lazy';
      b.append(ti); b.addEventListener('click', () => show(k)); thumbs.append(b);
    });
    box.hidden = false; document.body.style.overflow = 'hidden';
    show(start);
    box.querySelector('[data-lb-close]').focus();
    if (window.dataLayer) window.dataLayer.push({ event: 'view_project', project_title: data.title, project_category: data.category });
  };
  const close = () => { box.hidden = true; document.body.style.overflow = ''; img.removeAttribute('src'); opener?.focus(); };

  roots.forEach((r) => {
    r.querySelectorAll('[data-project]').forEach((li) => {
      const btn = li.querySelector('[data-open]');
      const data = JSON.parse(li.querySelector('script[type="application/json"]').textContent);
      btn.addEventListener('click', () => open(data, btn));
    });
    // project page / showroom: every photo link opens the same gallery at its position
    const gallery = r.querySelector('script[data-gallery]');
    if (gallery) {
      const data = JSON.parse(gallery.textContent);
      r.querySelectorAll('[data-index]').forEach((a) => a.addEventListener('click', (e) => {
        e.preventDefault(); open(data, a, Number(a.dataset.index));
      }));
    }
  });
  box.querySelector('[data-lb-close]').addEventListener('click', close);
  box.querySelector('[data-lb-prev]').addEventListener('click', () => show(index - 1));
  box.querySelector('[data-lb-next]').addEventListener('click', () => show(index + 1));
  box.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') close();
    else if (e.key === 'ArrowRight') show(index + 1);
    else if (e.key === 'ArrowLeft') show(index - 1);
    else if (e.key === 'Tab') { // focus trap
      const f = [...box.querySelectorAll('button:not([hidden]), a:not([hidden])')].filter((el) => el.offsetParent);
      if (!f.length) return;
      if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f.at(-1).focus(); }
      else if (!e.shiftKey && document.activeElement === f.at(-1)) { e.preventDefault(); f[0].focus(); }
    }
  });
  // swipe
  let x0 = null;
  box.querySelector('[data-lb-stage]').addEventListener('touchstart', (e) => { x0 = e.touches[0].clientX; }, { passive: true });
  box.querySelector('[data-lb-stage]').addEventListener('touchend', (e) => {
    if (x0 === null) return; const dx = e.changedTouches[0].clientX - x0; x0 = null;
    if (Math.abs(dx) > 40) show(index + (dx < 0 ? 1 : -1));
  });
  box.addEventListener('click', (e) => { if (e.target === box.querySelector('[data-lb-stage]')) close(); });
}
