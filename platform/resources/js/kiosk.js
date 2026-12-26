/*
 * Ferestre Partner — showroom tablet (/tableta/).
 *
 * Two states:
 *  - presentation (standby): the company's documents, adverts and photos, one after the other, full screen;
 *  - catalogue: at a touch the picture splits into two window sashes that swing open onto the product range
 *    (the site's own categories, pages, projects and showroom photos, from /tableta/date.json).
 * After a while without a touch the sashes close again over the presentation.
 *
 * Every element is built with textContent (never innerHTML): the texts come from the site's pages.
 */

import pdfWorker from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

const root = document.getElementById('kiosk');
// inside the Android app of the showroom tablet: it is told what the screen shows (for the panel's status)
const app = window.FPTablet || null;
const tell = (state) => { try { if (app) app.state(state); } catch (e) { /* older app */ } };
const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

let D = null;            // content (date.json)
let pending = null;      // newer content, applied at the next return to the presentation
let mode = 'boot';       // boot | standby | app
let stack = [];          // catalogue screens: [{name, arg, scroll}]
let idleTimer = 0;
let idleLeft = 0;
let slideIndex = -1;
let slideTimer = 0;

// ------------------------------------------------------------------ small DOM helper
function h(tag, props = {}, ...kids) {
  const el = document.createElement(tag);
  for (const [k, v] of Object.entries(props || {})) {
    if (v === null || v === undefined || v === false) continue;
    if (k === 'class') el.className = v;
    else if (k === 'text') el.textContent = v;
    else if (k === 'on') for (const [ev, fn] of Object.entries(v)) el.addEventListener(ev, fn);
    else if (k === 'vars') for (const [n, val] of Object.entries(v)) el.style.setProperty(n, val);
    else if (k in el && typeof v !== 'string') el[k] = v;
    else el.setAttribute(k, v === true ? '' : v);
  }
  for (const kid of kids.flat()) if (kid !== null && kid !== undefined && kid !== false) el.append(kid);
  return el;
}

const ICON = {
  back: 'M15 5l-7 7 7 7',
  close: 'M6 6l12 12M18 6L6 18',
  prev: 'M15 5l-7 7 7 7',
  next: 'M9 5l7 7-7 7',
  play: 'M8 5v14l11-7z',
  phone: 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2',
  pin: 'M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21zM12 12a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
  clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2',
  touch: 'M9 11V5.5a1.5 1.5 0 0 1 3 0V11m0-1.5a1.5 1.5 0 0 1 3 0V12m0-1a1.5 1.5 0 0 1 3 0v4a6 6 0 0 1-6 6h-1a6 6 0 0 1-5-2.7L3.5 15a1.6 1.6 0 0 1 2.6-1.8L9 16',
};
function icon(name) {
  const ns = 'http://www.w3.org/2000/svg';
  const svg = document.createElementNS(ns, 'svg');
  svg.setAttribute('viewBox', '0 0 24 24');
  svg.setAttribute('aria-hidden', 'true');
  const p = document.createElementNS(ns, 'path');
  p.setAttribute('d', ICON[name]);
  svg.append(p);
  return svg;
}

function img(pic, { thumb = true, cls = '', eager = false } = {}) {
  if (!pic) return null;
  return h('img', {
    class: cls || null, src: thumb ? (pic.thumb || pic.src) : pic.src, alt: pic.alt || '',
    width: pic.w || null, height: pic.h || null, loading: eager ? 'eager' : 'lazy', decoding: 'async', draggable: 'false',
  });
}

// ------------------------------------------------------------------ skeleton
const ui = {};
function skeleton() {
  root.textContent = '';
  ui.standby = h('section', { class: 'k-standby', 'aria-label': 'Prezentare' },
    ui.stage = h('div', { class: 'k-stage' }),
    ui.progress = h('div', { class: 'k-progress', 'aria-hidden': 'true' }),
    ui.caption = h('p', { class: 'k-caption', 'aria-live': 'polite' }),
    h('div', { class: 'k-standby__foot' },
      h('div', { class: 'k-plaque' }, h('img', { src: D.company.logo, alt: D.company.name, width: 290, height: 101 })),
      h('div', { class: 'k-invite' }, h('span', { class: 'k-invite__ring', 'aria-hidden': 'true' }, icon('touch')),
        h('span', { class: 'k-invite__text' }, h('strong', { text: 'Atingeți ecranul' }), h('span', { text: 'pentru produse, lucrări și showroom' }))),
    ),
  );

  ui.back = h('button', { class: 'k-back', type: 'button', on: { click: back } }, icon('back'), h('span', { text: 'Înapoi' }));
  const tab = (label, name) => h('button', { class: 'k-tab', type: 'button', 'data-tab': name, on: { click: () => go(name, null, true) } }, label);
  ui.app = h('section', { class: 'k-app', 'aria-label': 'Catalog' },
    h('header', { class: 'k-top' },
      ui.back,
      h('button', { class: 'k-top__logo', type: 'button', 'aria-label': 'Acasă', on: { click: () => go('home', null, true) } },
        h('img', { src: D.company.logo, alt: D.company.name, width: 290, height: 101 })),
      h('nav', { class: 'k-tabs', 'aria-label': 'Secțiuni' },
        tab('Produse', 'home'),
        D.featured && D.featured.length ? tab('Profile și culori', 'profiles') : null,
        D.projects.length ? tab('Lucrări realizate', 'projects') : null,
        D.showroom.length ? tab('Showroom', 'showroom') : null,
        D.about ? tab('Despre noi', 'about') : null,
      ),
      h('button', { class: 'k-top__show', type: 'button', on: { click: () => toStandby() } }, icon('play'), h('span', { text: 'Prezentare' })),
    ),
    ui.view = h('main', { class: 'k-view' }),
  );

  ui.sashes = h('div', { class: 'k-sashes', 'aria-hidden': 'true', hidden: true },
    ui.sashL = h('div', { class: 'k-sash k-sash--l' }, h('div', { class: 'k-sash__glass' }), h('span', { class: 'k-sash__handle' })),
    ui.sashR = h('div', { class: 'k-sash k-sash--r' }, h('div', { class: 'k-sash__glass' }), h('span', { class: 'k-sash__handle' })),
  );

  ui.viewer = h('div', { class: 'k-viewer', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Fotografie', hidden: true },
    ui.vImg = h('div', { class: 'k-viewer__stage' }),
    h('button', { class: 'k-viewer__btn k-viewer__prev', type: 'button', 'aria-label': 'Fotografia anterioară', on: { click: () => viewerStep(-1) } }, icon('prev')),
    h('button', { class: 'k-viewer__btn k-viewer__next', type: 'button', 'aria-label': 'Fotografia următoare', on: { click: () => viewerStep(1) } }, icon('next')),
    h('button', { class: 'k-viewer__btn k-viewer__close', type: 'button', 'aria-label': 'Închide', on: { click: closeViewer } }, icon('close')),
    h('div', { class: 'k-viewer__info' }, ui.vTitle = h('p', { class: 'k-viewer__title' }), ui.vCount = h('p', { class: 'k-viewer__count' })),
  );

  ui.idle = h('div', { class: 'k-idle', hidden: true, role: 'alertdialog', 'aria-live': 'assertive' },
    h('div', { class: 'k-idle__box' },
      ui.idleRing = h('div', { class: 'k-idle__ring' }, ui.idleNum = h('span', { text: '10' })),
      h('p', { text: 'Prezentarea reîncepe în câteva secunde.' }),
      h('button', { class: 'k-btn k-btn--primary', type: 'button', on: { click: () => resetIdle() } }, 'Continui să răsfoiesc'),
    ),
  );

  root.append(ui.standby, ui.app, ui.sashes, ui.viewer, ui.idle);
  ui.app.hidden = true;
}

// ------------------------------------------------------------------ presentation (standby)
function startSlides() {
  clearTimeout(slideTimer);
  ui.progress.textContent = '';
  D.slides.forEach(() => ui.progress.append(h('span', {}, h('i'))));
  slideIndex = -1;
  nextSlide();
}

function nextSlide() {
  clearTimeout(slideTimer);
  if (mode !== 'standby' || !D.slides.length) return;
  slideIndex = (slideIndex + 1) % D.slides.length;
  const s = D.slides[slideIndex];
  const secs = D.settings.slideSeconds;
  let el;
  if (s.type === 'video') {
    el = h('video', { class: 'k-slide k-slide--video', src: s.src, muted: true, playsInline: true, autoplay: true, preload: 'auto' });
    el.muted = true;
    el.addEventListener('ended', nextSlide);
    el.addEventListener('error', nextSlide);
    el.play().catch(() => {});
    slideTimer = setTimeout(nextSlide, 180000); // a video that never ends (or stalls) still gives way
  } else {
    el = h('img', { class: 'k-slide', src: s.src, alt: s.alt || '', decoding: 'async', vars: { '--d': `${secs + 2}s` } });
    slideTimer = setTimeout(nextSlide, secs * 1000);
  }
  // "contain" for documents and posters (a certificate must be read whole), "cover" for wide photos
  const ratio = (s.w && s.h) ? s.w / s.h : 1.6;
  const screen = window.innerWidth / window.innerHeight;
  if (s.type === 'image' && Math.abs(Math.log(ratio / screen)) > 0.35) {
    el.classList.replace('k-slide', 'k-slide--whole');   // the frame fades in, the document inside it stays opaque
    const blur = h('img', { class: 'k-slide__blur', src: s.thumb || s.src, alt: '', 'aria-hidden': 'true' });
    el = h('div', { class: 'k-slide k-slide--framed', vars: { '--d': `${secs + 2}s` } }, blur, el);
  }
  // a document shown whole lies on a dark copy of itself: no shading over its lower half
  ui.standby.classList.toggle('is-doc', el.classList.contains('k-slide--framed'));
  const old = ui.stage.querySelectorAll('.k-slide');
  ui.stage.append(el);
  requestAnimationFrame(() => requestAnimationFrame(() => el.classList.add('is-on')));
  setTimeout(() => old.forEach((o) => o.remove()), 1400);

  ui.caption.textContent = '';
  ui.caption.classList.remove('is-on');
  if (s.caption) {
    s.caption.split('\n').forEach((line) => ui.caption.append(h('span', { text: line })));
    setTimeout(() => ui.caption.classList.add('is-on'), 500);
  }
  [...ui.progress.children].forEach((seg, i) => {
    seg.className = i < slideIndex ? 'done' : (i === slideIndex ? 'now' : '');
    seg.style.setProperty('--d', s.type === 'video' ? '0s' : `${secs}s`);
  });
  // the next picture loads while this one is shown
  const n = D.slides[(slideIndex + 1) % D.slides.length];
  if (n && n.type === 'image') { const pre = new Image(); pre.src = n.src; }
}

function currentSlideSrc() {
  const s = D.slides[slideIndex];
  return s && s.type === 'image' ? s.src : null;
}

// ------------------------------------------------------------------ window sashes between the two states
function sashImage(src) {
  for (const sash of [ui.sashL, ui.sashR]) {
    const glass = sash.querySelector('.k-sash__glass');
    glass.textContent = '';
    if (src) glass.append(h('img', { src, alt: '' }));
  }
}

async function toApp() {
  if (mode === 'app') return;
  mode = 'app';
  tell('app');
  clearTimeout(slideTimer);
  ui.standby.querySelectorAll('video').forEach((v) => v.pause());
  stack = [];
  go('home');
  ui.app.hidden = false;
  if (reduceMotion) { ui.standby.hidden = true; resetIdle(); return; }
  sashImage(currentSlideSrc());
  ui.sashes.hidden = false;
  ui.sashes.className = 'k-sashes is-closed';
  ui.standby.hidden = true;
  await frame();
  ui.sashes.classList.add('is-framed');     // the frame shows round the picture: a window
  await wait(260);
  ui.sashes.classList.add('is-open');       // and it opens onto the catalogue
  await wait(1150);
  ui.sashes.hidden = true;
  ui.sashes.className = 'k-sashes';
  resetIdle();
}

async function toStandby() {
  if (mode === 'standby') return;
  tell('standby');
  stopIdle();
  closeViewer();
  if (pending) { D = pending; pending = null; skeleton(); ui.app.hidden = true; mode = 'standby'; startSlides(); return; }
  mode = 'standby';
  ui.standby.hidden = false;
  if (reduceMotion) { ui.app.hidden = true; startSlides(); return; }
  // the next picture of the presentation, seen through the sashes as they close
  const next = D.slides[(slideIndex + 1) % Math.max(D.slides.length, 1)];
  sashImage(next && next.type === 'image' ? next.src : null);
  ui.sashes.hidden = false;
  ui.sashes.className = 'k-sashes is-framed is-open is-instant';
  await frame();
  ui.sashes.classList.remove('is-instant');
  await frame();
  ui.sashes.classList.remove('is-open');
  await wait(1100);
  ui.app.hidden = true;
  startSlides();
  ui.sashes.classList.remove('is-framed');
  await wait(400);
  ui.sashes.hidden = true;
  ui.sashes.className = 'k-sashes';
}

const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const frame = () => new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)));

// ------------------------------------------------------------------ idle: back to the presentation
function resetIdle() {
  if (mode !== 'app') return;
  clearInterval(idleTimer);
  ui.idle.hidden = true;
  idleLeft = D.settings.idle;
  idleTimer = setInterval(() => {
    idleLeft -= 1;
    if (idleLeft <= 10 && idleLeft > 0) {
      ui.idle.hidden = false;
      ui.idleNum.textContent = String(idleLeft);
      ui.idleRing.style.setProperty('--p', String(idleLeft / 10));
    }
    if (idleLeft <= 0) { clearInterval(idleTimer); ui.idle.hidden = true; toStandby(); }
  }, 1000);
}
function stopIdle() { clearInterval(idleTimer); if (ui.idle) ui.idle.hidden = true; }

// ------------------------------------------------------------------ catalogue navigation
function go(name, arg = null, reset = false) {
  if (reset) stack = [];
  const cur = stack[stack.length - 1];
  if (cur) cur.scroll = ui.view.scrollTop;
  stack.push({ name, arg, scroll: 0 });
  render(1);
}
function back() {
  if (stack.length < 2) return;
  stack.pop();
  render(-1);
}

function render(dir) {
  const cur = stack[stack.length - 1];
  const screen = SCREENS[cur.name](cur.arg);
  screen.classList.add('k-screen', dir < 0 ? 'from-left' : 'from-right');
  ui.view.textContent = '';
  ui.view.append(screen);
  ui.view.scrollTop = dir < 0 ? cur.scroll : 0;
  requestAnimationFrame(() => screen.classList.add('is-in'));
  ui.back.hidden = stack.length < 2;
  const tab = stack[0].name === 'node' ? 'home' : stack[0].name;   // the section the customer started from
  ui.app.querySelectorAll('.k-tab').forEach((t) => t.setAttribute('aria-current', t.dataset.tab === tab ? 'page' : 'false'));
}

function childNames(node) {
  return node.children.map((id) => D.nodes[id]?.title).filter(Boolean);
}

function tile(node, size = '') {
  const kids = childNames(node);
  return h('button', { class: `k-tile ${size}`, type: 'button', on: { click: () => go('node', node.id) } },
    h('span', { class: 'k-tile__img' }, img(node.cover) || h('span', { class: 'k-tile__blank' })),
    h('span', { class: 'k-tile__body' },
      h('span', { class: 'k-tile__title', text: node.title }),
      kids.length ? h('span', { class: 'k-tile__sub', text: kids.join(', ') }) : null,
    ),
  );
}

const SCREENS = {
  home() {
    const top = D.top.map((id) => D.nodes[id]).filter(Boolean);
    // the two families the showroom is about (PVC, aluminium) are the large tiles: the first two of the menu
    return h('div', { class: 'k-home' },
      h('h1', { class: 'k-h1', text: 'Ce vă interesează?' }),
      h('div', { class: 'k-grid k-grid--home' },
        top.map((n, i) => tile(n, i < 2 ? 'k-tile--lg' : '')),
        D.featured && D.featured.length ? h('button', { class: 'k-tile k-tile--alt', type: 'button', on: { click: () => go('profiles', null, true) } },
          h('span', { class: 'k-tile__img' }, img(featuredCover())),
          h('span', { class: 'k-tile__body' }, h('span', { class: 'k-tile__title', text: 'Profile și culori' }),
            h('span', { class: 'k-tile__sub', text: D.featured.map((g) => g.title).join(', ') }))) : null,
        D.projects.length ? h('button', { class: 'k-tile k-tile--alt', type: 'button', on: { click: () => go('projects') } },
          h('span', { class: 'k-tile__img' }, img(D.projects[0].cover)),
          h('span', { class: 'k-tile__body' }, h('span', { class: 'k-tile__title', text: 'Lucrări realizate' }),
            h('span', { class: 'k-tile__sub', text: `${D.projects.length} proiecte` }))) : null,
        D.showroom.length ? h('button', { class: 'k-tile k-tile--alt', type: 'button', on: { click: () => go('showroom') } },
          h('span', { class: 'k-tile__img' }, img(D.showroom[0])),
          h('span', { class: 'k-tile__body' }, h('span', { class: 'k-tile__title', text: 'Showroom' }),
            h('span', { class: 'k-tile__sub', text: D.company.address }))) : null,
      ),
    );
  },

  node(id) {
    const n = D.nodes[id];
    if (!n) return SCREENS.home();
    const trail = [];
    for (let p = n.parent; p; p = D.nodes[p]?.parent) trail.unshift(D.nodes[p]);
    const pics = collectImages(n.blocks, n.cover);
    return h('article', { class: 'k-node' },
      h('nav', { class: 'k-trail', 'aria-label': 'Unde sunteți' },
        h('button', { type: 'button', on: { click: () => go('home', null, true) }, text: 'Produse' }),
        trail.map((t) => h('button', { type: 'button', on: { click: () => jumpTo(t.id) }, text: t.title })),
      ),
      !heroShown(n) ? h('h1', { class: 'k-h1', text: n.title }) : h('header', { class: 'k-hero' },
        h('div', { class: 'k-hero__text' }, h('h1', { class: 'k-h1', text: n.title }),
          n.introTitle ? h('p', { class: 'k-lead-title', text: n.introTitle }) : null,
          n.intro ? h('p', { class: 'k-lead', text: n.intro }) : null),
        n.cover ? h('button', { class: 'k-hero__img', type: 'button', 'aria-label': 'Mărește fotografia', on: { click: () => openViewer(pics, 0, n.title) } }, img(n.cover, { thumb: false, eager: true })) : null,
      ),
      n.children.length ? h('section', { class: `k-section${heroShown(n) ? '' : ' k-section--first'}` },
        heroShown(n) ? h('h2', { class: 'k-h2', text: `${n.children.length} ${n.children.length === 1 ? 'variantă' : 'variante'} în ${n.title}` }) : null,
        h('div', { class: `k-grid k-grid--kids k-grid--n${Math.min(n.children.length, 4)}` }, n.children.map((c) => D.nodes[c] && tile(D.nodes[c]))),
      ) : null,
      n.blocks.length ? h('section', { class: 'k-section k-blocks' }, blocks(n.blocks, pics, n.title, heroShown(n) ? n.cover : null)) : null,
    );
  },

  profiles() {
    // the profile systems the company works with and the colours, under their families (PVC, aluminium)
    return h('div', { class: 'k-profiles' },
      h('h1', { class: 'k-h1', text: 'Profile și culori' }),
      D.featured.map((g) => h('section', { class: 'k-section' },
        h('h2', { class: 'k-h2', text: g.title }),
        h('div', { class: `k-grid k-grid--kids k-grid--n${Math.min(g.items.length, 4)}` }, g.items.map((id) => D.nodes[id] && tile(D.nodes[id]))),
      )),
    );
  },

  projects(filter = null) {
    const cats = [...new Set(D.projects.map((p) => p.category).filter(Boolean))];
    const list = D.projects.filter((p) => !filter || p.category === filter);
    const chip = (label, val) => h('button', { class: 'k-chip', type: 'button', 'aria-pressed': String(filter === val),
      on: { click: () => { stack[stack.length - 1].arg = val; render(0); } } }, label);
    return h('div', { class: 'k-projects' },
      h('h1', { class: 'k-h1', text: 'Lucrări realizate' }),
      cats.length > 1 ? h('div', { class: 'k-chips' }, chip('Toate', null), cats.map((c) => chip(c, c))) : null,
      h('div', { class: 'k-grid k-grid--projects' }, list.map((p) => h('button', { class: 'k-tile k-tile--project', type: 'button',
        on: { click: () => openViewer(p.images, 0, p.title) } },
        h('span', { class: 'k-tile__img' }, img(p.cover)),
        h('span', { class: 'k-tile__body' }, h('span', { class: 'k-tile__title', text: p.title }),
          h('span', { class: 'k-tile__sub', text: [p.category, `${p.images.length} fotografii`].filter(Boolean).join(', ') }))))),
    );
  },

  showroom() {
    const c = D.company;
    const fact = (ic, text) => text ? h('li', {}, icon(ic), h('span', { text })) : null;
    return h('div', { class: 'k-showroom' },
      h('header', { class: 'k-showroom__head' },
        h('h1', { class: 'k-h1', text: 'Showroom' }),
        h('ul', { class: 'k-facts' }, fact('pin', c.address), fact('clock', c.hours), fact('phone', c.phone)),
      ),
      justified(D.showroom, D.showroom, 'Showroom'),
    );
  },

  about() {
    const a = D.about;
    const pics = collectImages(a.blocks, a.cover);
    return h('article', { class: 'k-node k-about' },
      h('h1', { class: 'k-h1', text: a.title }),
      h('section', { class: 'k-section k-blocks' }, blocks(a.blocks, pics, a.title)),
    );
  },
};

function featuredCover() {
  for (const g of D.featured) for (const id of g.items) if (D.nodes[id]?.cover) return D.nodes[id].cover;
  return null;
}

// a family with no text of its own opens straight onto its products (its picture is the first product's)
function heroShown(n) { return !!(n.intro || !n.children.length); }

function jumpTo(id) {
  // back to a category already in the path: drop the screens after it
  const i = stack.findIndex((s) => s.name === 'node' && s.arg === id);
  if (i >= 0) { stack = stack.slice(0, i + 1); render(-1); } else go('node', id);
}

// ------------------------------------------------------------------ page content
function collectImages(list, cover) {
  const out = [];
  const add = (p) => { if (p && p.src && !out.some((x) => x.src === p.src)) out.push(p); };
  add(cover);
  for (const b of list) {
    if (b.t === 'row' || b.t === 'figure') add(b.image);
    if (b.t === 'gallery') b.items.forEach(add);
    if (b.t === 'cards') b.items.forEach((c) => !c.node && add(c.image));
  }
  return out;
}

function zoomable(pic, pics, title, opts = {}) {
  if (!pic) return null;
  return h('button', { class: `k-zoom ${opts.cls || ''}`, type: 'button', 'aria-label': 'Mărește fotografia',
    on: { click: () => openViewer(pics, Math.max(0, pics.findIndex((x) => x.src === pic.src)), title) } }, img(pic, opts));
}

function justified(items, pics, title) {
  return h('div', { class: 'k-jg' }, items.map((p) => h('figure', { vars: { '--r': String(p.w && p.h ? p.w / p.h : 1.33) } },
    zoomable(p, pics, title),
    p.caption ? h('figcaption', { text: p.caption }) : null)));
}

function text(b) {
  switch (b.t) {
    case 'h': return h(b.level <= 2 ? 'h2' : 'h3', { class: b.level <= 2 ? 'k-h2' : 'k-h3', text: b.text });
    case 'p': return h('p', { text: b.text });
    case 'ul': return h('ul', { class: 'k-list' }, b.items.map((i) => h('li', { text: i })));
    case 'table': return h('div', { class: 'k-table' }, h('table', {}, b.rows.map((r, i) => h('tr', {}, r.map((c) => h(i === 0 ? 'th' : 'td', { text: c }))))));
    case 'faq': return h('div', { class: 'k-faq' }, b.items.map((f) => h('details', {}, h('summary', { text: f.q }), h('p', { text: f.a }))));
    default: return null;
  }
}

function blocks(list, pics, title, shown = null) {
  // the picture already shown large at the top is not repeated just below it
  const dup = (p) => shown && p && p.src === shown.src;
  list = list.map((b) => {
    if (b.t === 'gallery') return { ...b, items: b.items.filter((i) => !dup(i)) };
    return b;
  }).filter((b) => !(b.t === 'figure' && dup(b.image)) && !(b.t === 'gallery' && !b.items.length));
  const out = [];
  let prose = null;
  const flush = () => { if (prose) { out.push(prose); prose = null; } };
  let flip = false;
  for (const b of list) {
    const t = text(b);
    if (t) { (prose ??= h('div', { class: 'k-prose' })).append(t); continue; }
    flush();
    if (b.t === 'row' && dup(b.image)) {
      out.push(h('div', { class: 'k-prose' }, b.text.map(text)));
    } else if (b.t === 'row') {
      out.push(h('div', { class: `k-row${flip ? ' k-row--flip' : ''}` },
        h('div', { class: 'k-prose' }, b.text.map(text)),
        zoomable(b.image, pics, title, { cls: 'k-row__img' })));
      flip = !flip;
    } else if (b.t === 'text') {
      out.push(h('div', { class: 'k-prose' }, b.items.map(text)));
    } else if (b.t === 'gallery') {
      out.push(justified(b.items, pics, title));
    } else if (b.t === 'figure') {
      out.push(h('figure', { class: 'k-figure' }, zoomable(b.image, pics, title, { thumb: false })));
    } else if (b.t === 'cards') {
      out.push(h('div', { class: 'k-grid' }, b.items.map((c) => (c.node && D.nodes[c.node]) ? tile({ ...D.nodes[c.node], cover: D.nodes[c.node].cover || c.image })
        : h('div', { class: 'k-card' }, zoomable(c.image, pics, title), h('p', { class: 'k-card__title', text: c.title })))));
    } else if (b.t === 'features') {
      out.push(h('ul', { class: 'k-features' }, b.items.map((f) => h('li', {}, f.icon ? img(f.icon, { cls: 'k-features__icon' }) : null, h('p', { text: f.text })))));
    } else if (b.t === 'link' && D.nodes[b.node]) {
      out.push(h('p', {}, h('button', { class: 'k-btn', type: 'button', on: { click: () => go('node', b.node) } }, b.text || D.nodes[b.node].title)));
    }
  }
  flush();
  return out;
}

// ------------------------------------------------------------------ full-screen photos
let vList = [];
let vIndex = 0;
let vTitle = '';
function openViewer(list, index, title) {
  if (!list || !list.length) return;
  vList = list; vIndex = index; vTitle = title || '';
  ui.viewer.hidden = false;
  showViewer(0);
}
function closeViewer() { if (ui.viewer) ui.viewer.hidden = true; }
function viewerStep(d) { if (vList.length > 1) { vIndex = (vIndex + d + vList.length) % vList.length; showViewer(d); } }
function showViewer(dir) {
  const p = vList[vIndex];
  const el = h('img', { src: p.src, alt: p.alt || '', class: dir ? (dir > 0 ? 'from-right' : 'from-left') : '', draggable: 'false' });
  ui.vImg.textContent = '';
  ui.vImg.append(el);
  requestAnimationFrame(() => el.classList.add('is-in'));
  ui.vTitle.textContent = p.caption || vTitle;
  ui.vCount.textContent = vList.length > 1 ? `${vIndex + 1} / ${vList.length}` : '';
  ui.viewer.classList.toggle('is-single', vList.length < 2);
  [vList[(vIndex + 1) % vList.length], vList[(vIndex - 1 + vList.length) % vList.length]].forEach((n) => { if (n) { const i = new Image(); i.src = n.src; } });
}
function swipe(el) {
  let x0 = null;
  el.addEventListener('pointerdown', (e) => { x0 = e.clientX; });
  el.addEventListener('pointerup', (e) => {
    if (x0 === null) return;
    const dx = e.clientX - x0; x0 = null;
    if (Math.abs(dx) > 60) viewerStep(dx < 0 ? 1 : -1);
  });
}

// ------------------------------------------------------------------ tablet behaviour
let wakeLock = null;
async function keepAwake() {
  try { if ('wakeLock' in navigator && document.visibilityState === 'visible') wakeLock = await navigator.wakeLock.request('screen'); } catch (e) { /* not allowed: the tablet's own screen settings apply */ }
}
function fullscreen() {
  const standalone = window.matchMedia('(display-mode: fullscreen), (display-mode: standalone)').matches;
  if (!standalone && !document.fullscreenElement && document.documentElement.requestFullscreen) {
    document.documentElement.requestFullscreen({ navigationUI: 'hide' }).catch(() => {});
  }
}

let worker = null;   // the offline copy's service worker, once active
function precache() {
  if (!worker) return;
  const urls = new Set([D.company.logo]);
  D.slides.forEach((s) => { if (!s.src.startsWith('blob:')) urls.add(s.src); if (s.thumb && !s.thumb.startsWith('blob:')) urls.add(s.thumb); });
  Object.values(D.nodes).forEach((n) => n.cover && urls.add(n.cover.thumb));
  D.projects.forEach((p) => urls.add(p.cover.thumb));
  D.showroom.forEach((p) => urls.add(p.thumb));
  D.slides.forEach((s) => s.type === 'video' && urls.add(s.src));
  pdfSources.forEach((u) => urls.add(u));
  worker.postMessage({ type: 'precache', urls: [...urls].filter(Boolean) });
}

// ------------------------------------------------------------------ PDF documents in the presentation
// Each page of a PDF chosen in the panel becomes a picture of the screen's size, made here on the tablet.
let pdfSources = [];
let pdfBlobs = [];
async function renderPdf(slide) {
  const pdfjs = await import('pdfjs-dist');
  pdfjs.GlobalWorkerOptions.workerSrc = pdfWorker;
  // the whole file in one request (the offline copy keeps it), no fonts loaded into the page, no eval
  const task = pdfjs.getDocument({ url: slide.src, disableRange: true, disableStream: true, disableFontFace: true, isEvalSupported: false,
    standardFontDataUrl: '/vendor/pdfjs/standard_fonts/' });   // the 14 standard PDF fonts (Helvetica, Times…), served by the site
  const doc = await task.promise;
  const out = [];
  const dpr = Math.min(window.devicePixelRatio || 1, 2);
  for (let i = 1; i <= Math.min(doc.numPages, 20); i++) {
    const page = await doc.getPage(i);
    const v1 = page.getViewport({ scale: 1 });
    const scale = Math.min((window.innerWidth * dpr) / v1.width, (window.innerHeight * dpr) / v1.height);
    const vp = page.getViewport({ scale });
    const canvas = document.createElement('canvas');
    canvas.width = Math.floor(vp.width); canvas.height = Math.floor(vp.height);
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height);
    await page.render({ canvasContext: ctx, canvas, viewport: vp }).promise;
    const blob = await new Promise((r) => canvas.toBlob(r, 'image/jpeg', 0.9));
    if (!blob) continue;
    const url = URL.createObjectURL(blob);
    pdfBlobs.push(url);
    out.push({ type: 'image', src: url, w: canvas.width, h: canvas.height, alt: '', caption: i === 1 ? slide.caption : null });
    page.cleanup();
  }
  await task.destroy();
  return out;
}

/** The presentation starts at once without the PDFs; their pages join it as soon as they are ready. */
function withPdfs(data) {
  const raw = data.slides;
  pdfSources = raw.filter((s) => s.type === 'pdf').map((s) => s.src);
  data.slides = raw.filter((s) => s.type !== 'pdf');
  if (!pdfSources.length) return;
  const old = pdfBlobs; pdfBlobs = [];
  (async () => {
    const list = [];
    for (const s of raw) {
      if (s.type !== 'pdf') { list.push(s); continue; }
      try { list.push(...await renderPdf(s)); } catch (e) { console.warn('PDF', s.src, e); /* a damaged or unsupported file is left out */ }
    }
    if (D !== data && pending !== data) return;            // newer content arrived meanwhile
    old.forEach((u) => URL.revokeObjectURL(u));
    data.slides = list;
    if (D === data && mode === 'standby') startSlides();
  })();
}

async function load() {
  const res = await fetch(root.dataset.src, { cache: 'no-cache' });
  if (!res.ok) throw new Error(res.status);
  return res.json();
}

async function refresh() {
  try {
    const fresh = await load();
    if (fresh.version !== D.version) {
      if (mode === 'standby') { D = fresh; withPdfs(D); skeleton(); ui.app.hidden = true; startSlides(); precache(); } else { pending = fresh; withPdfs(pending); }
    }
  } catch (e) { /* offline: keep showing what we have */ }
}

async function boot() {
  try {
    D = await load();
    withPdfs(D);
  } catch (e) {
    root.querySelector('.k-boot')?.append(h('p', { text: 'Se așteaptă conexiunea la internet…' }));
    setTimeout(boot, 20000);
    return;
  }
  skeleton();
  mode = 'standby';
  tell('standby');
  ui.app.hidden = true;
  startSlides();

  ui.standby.addEventListener('click', () => { fullscreen(); toApp(); });
  swipe(ui.viewer);
  document.addEventListener('pointerdown', () => resetIdle(), { passive: true });
  ui.view.addEventListener('scroll', () => { if (idleLeft < D.settings.idle - 1) resetIdle(); }, { passive: true });
  document.addEventListener('contextmenu', (e) => e.preventDefault());
  document.addEventListener('visibilitychange', keepAwake);
  keepAwake();
  setInterval(refresh, 10 * 60 * 1000);

  if ('serviceWorker' in navigator && root.dataset.sw) {
    navigator.serviceWorker.register(root.dataset.sw, { scope: '/tableta/' })
      .then(() => navigator.serviceWorker.ready)
      .then((reg) => { worker = reg.active; setTimeout(precache, 3000); })
      .catch(() => {});
  }
}

boot();
