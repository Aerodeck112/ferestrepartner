#!/usr/bin/env node
/*
 * Phase 2 / step 9: the old pages' LAYOUT, read from the archived HTML rendered in a browser with the saved theme files.
 *
 * 04_extract_content.py kept the words and pictures in order but flattened them: plain-text paragraphs (no bold, no
 * links), no columns, no picture sizes. This step re-reads every archived page (all languages, the same pages the
 * platform imported) as the old site showed it at 1440 px and writes, next to page.json,
 *
 *   content/<lang>/<path>/layout.json   {url, lang, sections: [{cols: [{w, blocks: [...]}]}]}
 *
 * Blocks: heading {level, text, align} | paragraph {html, align} | list {ordered, items: [html]} |
 *   image {src, alt, w (% of its column), align, href (page link) | lightbox, caption} |
 *   gallery {items: [{src, alt, caption}], cols} | button {text, href, align} | spacer {h} | divider | table {rows} |
 *   faq {items: [{q, a}]} | video {src} | section (a nested row of columns, same shape)
 *
 * html keeps only <strong> <em> <u> <br> <a href>. Nothing is fetched from the live domain (it serves the new site):
 * every request is answered from migration/raw and migration/assets.
 *
 *   NODE_PATH=$(npm root -g) node migration/tools/09_layout.js [path-filter]
 */
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const MIG = path.resolve(__dirname, '..');
const TYPES = { '.css': 'text/css', '.js': 'application/javascript', '.png': 'image/png', '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.webp': 'image/webp', '.svg': 'image/svg+xml', '.gif': 'image/gif', '.woff': 'font/woff', '.woff2': 'font/woff2', '.ttf': 'font/ttf' };

const csv = (f) => {
  const rows = []; const txt = fs.readFileSync(f, 'utf8');
  let row = [], cur = '', q = false;
  for (let i = 0; i < txt.length; i++) {
    const c = txt[i];
    if (q) { if (c === '"' && txt[i + 1] === '"') { cur += '"'; i++; } else if (c === '"') q = false; else cur += c; continue; }
    if (c === '"') q = true; else if (c === ',') { row.push(cur); cur = ''; } else if (c === '\n') { row.push(cur); rows.push(row); row = []; cur = ''; } else if (c !== '\r') cur += c;
  }
  if (cur || row.length) { row.push(cur); rows.push(row); }
  const head = rows.shift();
  return rows.filter((r) => r.length === head.length).map((r) => Object.fromEntries(head.map((h, i) => [h, r[i]])));
};

// original upload for a resized / CDN variant (same rules as 04_extract_content.py)
const aliases = new Map(csv(path.join(MIG, 'inventory/asset-aliases.csv')).map((r) => [r.variant_url, r.original_url]));
const downloaded = new Set(csv(path.join(MIG, 'inventory/media-inventory.csv')).map((r) => r.url));
const orig = (u) => {
  if (!u || u.startsWith('data:')) return null;
  const sp = u.match(/^https?:\/\/cdn\.shortpixel\.ai\/spai\/[^/]+\/(.+)$/);
  if (sp) u = 'https://' + sp[1];
  let p; try { p = new URL(u); } catch (e) { return null; }
  const host = p.host.includes('ferestrepartner') ? p.host.replace('www.', '') : p.host;
  u = `https://${host}${p.pathname}`;
  if (aliases.has(u)) return aliases.get(u);
  const m = p.pathname.match(/^(.*?)(-\d{2,5}x\d{2,5})(\.[a-z0-9]+)$/i);
  if (m && p.pathname.includes('/uploads/')) { const c = `https://${host}${m[1]}${m[3]}`; if (downloaded.has(c)) return c; }
  return u;
};

const local = (p) => {
  for (const base of ['assets/_theme', 'assets', 'assets/_external']) {
    const f = path.join(MIG, base, p);
    if (fs.existsSync(f) && fs.statSync(f).isFile()) return f;
  }
  const m = p.match(/^(.*?)-\d{2,5}x\d{2,5}(\.[a-z0-9]+)$/i);
  return m ? local(m[1] + m[2]) : null;
};

// ---------------------------------------------------------------- runs in the page
function readLayout() {
  const doc = document.querySelector('[data-elementor-type="wp-page"],[data-elementor-type="wp-post"]');
  if (!doc) return null;
  const visible = (el) => { const r = el.getBoundingClientRect(); const cs = getComputedStyle(el); return cs.display !== 'none' && cs.visibility !== 'hidden' && (r.width > 0 || r.height > 0); };
  const align = (el) => { const a = getComputedStyle(el).textAlign; return a === 'center' ? 'center' : (a === 'right' || a === 'end') ? 'right' : null; };
  const src = (img) => { for (const a of ['data-src', 'data-lazy-src', 'src']) { const v = img.getAttribute(a); if (v && !v.startsWith('data:')) return v; } const ss = img.getAttribute('srcset') || img.getAttribute('data-srcset'); return ss ? ss.split(',').pop().trim().split(/\s+/)[0] : null; };

  // inline rich text: <strong> <em> <u> <br> <a href>; a newline in a pre-wrap element is a line break
  const inline = (root) => {
    const pre = /pre/.test(getComputedStyle(root).whiteSpace);
    const out = [];
    const esc = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const walk = (n) => {
      for (const c of n.childNodes) {
        if (c.nodeType === 3) { let t = esc(c.nodeValue); t = pre ? t.replace(/[ \t]*\n[ \t]*/g, '\n').replace(/\n/g, '<br>') : t.replace(/\s+/g, ' '); out.push(t); continue; }
        if (c.nodeType !== 1 || !visible(c) && c.tagName !== 'BR') continue;
        const tag = c.tagName.toLowerCase();
        if (tag === 'br') { out.push('<br>'); continue; }
        if (['script', 'style', 'img', 'svg', 'iframe', 'noscript'].includes(tag)) continue;
        const fw = parseInt(getComputedStyle(c).fontWeight, 10);
        const parentFw = parseInt(getComputedStyle(c.parentElement).fontWeight, 10);
        const bold = tag === 'strong' || tag === 'b' || (fw >= 600 && parentFw < 600);
        const it = tag === 'em' || tag === 'i';
        const u = tag === 'u';
        const href = tag === 'a' ? c.getAttribute('href') : null;
        if (href) out.push(`<a href="${href.replace(/"/g, '&quot;')}">`);
        if (bold) out.push('<strong>'); if (it) out.push('<em>'); if (u) out.push('<u>');
        walk(c);
        if (u) out.push('</u>'); if (it) out.push('</em>'); if (bold) out.push('</strong>');
        if (href) out.push('</a>');
        if (['div', 'p', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'].includes(tag)) out.push('<br>');
      }
    };
    walk(root);
    return out.join('')
      .replace(/<strong>(\s*)<\/strong>/g, '$1').replace(/<\/strong>(\s*)<strong>/g, '$1')
      .replace(/(\s*<br>\s*)+$/g, '').replace(/^(\s*<br>\s*)+/g, '')
      .replace(/\s*<br>\s*/g, '<br>').replace(/[ \u00a0]{2,}/g, ' ').trim();
  };
  const plain = (s) => s.replace(/<br>/g, ' ').replace(/<[^>]+>/g, '').replace(/&nbsp;/g, ' ').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/\s+/g, ' ').trim();

  const textBlocks = (root, blocks) => {
    for (const c of root.children) {
      if (!visible(c)) continue;
      const tag = c.tagName.toLowerCase();
      if (/^h[1-6]$/.test(tag)) { const t = plain(inline(c)); if (t) blocks.push({ type: 'heading', level: +tag[1], text: t, align: align(c) }); continue; }
      if (tag === 'ul' || tag === 'ol') { const items = [...c.querySelectorAll(':scope > li')].map((li) => inline(li)).filter((x) => plain(x)); if (items.length) blocks.push({ type: 'list', ordered: tag === 'ol', items }); continue; }
      if (tag === 'table') { const rows = [...c.querySelectorAll('tr')].map((tr) => [...tr.children].map((td) => plain(inline(td)))); if (rows.length) blocks.push({ type: 'table', rows }); continue; }
      if (tag === 'img') { blocks.push({ type: 'image', src: src(c), alt: c.alt || '', w: 100, align: null, href: null, lightbox: false, caption: null }); continue; }
      if (tag === 'div' && c.querySelector('p,ul,ol,h1,h2,h3,h4,h5,h6,table')) { textBlocks(c, blocks); continue; }
      const imgs = [...c.querySelectorAll('img')].filter((img) => visible(img));
      const h = inline(c);
      const pic = (img) => ({ type: 'image', src: src(img), alt: img.alt || '', w: Math.round(100 * img.getBoundingClientRect().width / root.getBoundingClientRect().width), align: align(c), href: null, lightbox: false, caption: null });
      // a small picture floated beside the text (an icon at the start of a line): before the text, floated
      const floated = imgs.filter((img) => ['left', 'right'].includes(getComputedStyle(img).float));
      floated.forEach((img) => blocks.push({ ...pic(img), float: getComputedStyle(img).float }));
      if (plain(h)) blocks.push({ type: 'paragraph', html: h, align: align(c) });
      imgs.filter((img) => !floated.includes(img)).forEach((img) => blocks.push(pic(img)));
    }
  };

  const widget = (w, colWidth, blocks) => {
    const t = w.getAttribute('data-widget_type') || '';
    const box = w.querySelector('.elementor-widget-container') || w;
    if (t.startsWith('spacer')) { const h = Math.round(w.getBoundingClientRect().height); if (h >= 8) blocks.push({ type: 'spacer', h }); return; }
    if (t.startsWith('divider')) { blocks.push({ type: 'divider' }); return; }
    if (t.startsWith('heading')) {
      const el = box.querySelector('.elementor-heading-title') || box;
      const tag = el.tagName.toLowerCase();
      const html = inline(el);
      const txt = plain(html);
      if (!txt) return;
      // the old pages used heading widgets for long formatted text (bold labels + lines): that is a paragraph
      if (!/^h[1-6]$/.test(tag) || html.includes('<br>') || txt.length > 160) { blocks.push({ type: 'paragraph', html, align: align(el), size: parseFloat(getComputedStyle(el).fontSize) }); return; }
      blocks.push({ type: 'heading', level: +tag[1], text: txt, align: align(el) });
      return;
    }
    if (t.startsWith('trx_sc_title')) {
      const el = box.querySelector('.sc_item_title');
      const sub = box.querySelector('.sc_item_subtitle');
      const descr = box.querySelector('.sc_item_descr');
      if (sub && plain(inline(sub))) blocks.push({ type: 'paragraph', html: inline(sub), align: align(sub), kicker: true });
      if (el) { const tag = el.tagName.toLowerCase(); const txt = plain(inline(el)); if (txt) blocks.push({ type: 'heading', level: /^h[1-6]$/.test(tag) ? +tag[1] : 2, text: txt, align: el.classList.contains('sc_align_center') ? 'center' : el.classList.contains('sc_align_right') ? 'right' : align(el) }); }
      if (descr) textBlocks(descr.children.length ? descr : descr.parentElement, blocks);
      box.querySelectorAll('.sc_item_button a, a.sc_button').forEach((a) => blocks.push({ type: 'button', text: plain(inline(a)), href: a.getAttribute('href'), align: align(a.parentElement) }));
      return;
    }
    if (t.startsWith('trx_sc_button') || t.startsWith('button')) {
      box.querySelectorAll('a').forEach((a) => { const txt = plain(inline(a)); if (txt) blocks.push({ type: 'button', text: txt, href: a.getAttribute('href'), align: align(a.parentElement) }); });
      return;
    }
    if (t.startsWith('text-editor')) { textBlocks(box, blocks); return; }
    if (t.startsWith('image-gallery')) {
      const g = box.querySelector('.gallery');
      const cols = +((g && g.className.match(/gallery-columns-(\d+)/)) || [0, 4])[1];
      const items = [...box.querySelectorAll('.gallery-item')].map((fi) => { const img = fi.querySelector('img'); const cap = fi.querySelector('figcaption'); return img ? { src: (fi.querySelector('a') || {}).href || src(img), alt: img.alt || '', caption: cap ? plain(inline(cap)) : null } : null; }).filter(Boolean);
      if (items.length) blocks.push({ type: 'gallery', cols, items });
      return;
    }
    if (t.startsWith('image')) {
      const img = box.querySelector('img');
      if (!img) return;
      const a = img.closest('a');
      const href = a ? a.getAttribute('href') : null;
      const toFile = href && (/\.(jpe?g|png|webp|gif)(\?|$)/i.test(href) || a.hasAttribute('data-elementor-open-lightbox'));
      const cap = box.querySelector('figcaption');
      blocks.push({ type: 'image', src: toFile ? href : src(img), alt: img.alt || '', w: Math.min(100, Math.round(100 * img.getBoundingClientRect().width / colWidth)), align: align(box), href: toFile ? null : href, lightbox: !!toFile, caption: cap ? plain(inline(cap)) : null });
      return;
    }
    if (t.startsWith('accordion') || t.startsWith('toggle')) {
      // the answers are folded away: unfold them so their bold text and line breaks can be read
      box.querySelectorAll('.elementor-tab-content').forEach((c) => { c.style.display = 'block'; c.hidden = false; });
      const items = [...box.querySelectorAll('.elementor-accordion-item, .elementor-toggle-item')].map((it) => { const c = it.querySelector('.elementor-tab-content'); const img = c && [...c.querySelectorAll('img')].find((i) => /ferestrepartner\.ro\/wp-content\/uploads\//.test(src(i))); return { q: plain(inline(it.querySelector('.elementor-tab-title'))), a: c ? inline(c) : '', ...(img ? { src: src(img), alt: img.alt || '' } : {}) }; }).filter((x) => x.q && plain(x.a));
      if (items.length) blocks.push({ type: 'faq', items });
      return;
    }
    if (t.startsWith('icon-list')) {
      const items = [...box.querySelectorAll('.elementor-icon-list-item')].map((li) => inline(li.querySelector('.elementor-icon-list-text') || li)).filter((x) => plain(x));
      if (items.length) blocks.push({ type: 'list', ordered: false, items });
      return;
    }
    if (t.startsWith('video')) {
      const s = w.getAttribute('data-settings') || '';
      const m = s.match(/"youtube_url":"([^"]+)"/);
      if (m) blocks.push({ type: 'video', src: m[1].replace(/\\\//g, '/') });
      return;
    }
    if (t.startsWith('trx_sc_icons')) {
      box.querySelectorAll('.sc_icons_item').forEach((it) => {
        const img = it.querySelector('img'); const title = it.querySelector('.sc_icons_item_title'); const d = it.querySelector('.sc_icons_item_description');
        if (img) blocks.push({ type: 'image', src: src(img), alt: img.alt || '', w: Math.round(100 * img.getBoundingClientRect().width / colWidth), align: align(it), href: null, lightbox: false, caption: null, icon: true });
        if (title && plain(inline(title))) blocks.push({ type: 'heading', level: 4, text: plain(inline(title)), align: align(title) });
        if (d) textBlocks(d.querySelector('p') ? d : d.parentElement, blocks);
      });
      return;
    }
    // shortcode / maps / slider / progress: handled by the page template or not part of the content
  };

  const row = (container) => {
    const W = container.getBoundingClientRect().width;
    const cols = [];
    const colEls = [];
    for (const col of container.querySelectorAll(':scope > .elementor-column')) {
      if (!visible(col)) continue;
      colEls.push(col);
      const wrap = col.querySelector(':scope > .elementor-widget-wrap') || col;
      const cw = wrap.getBoundingClientRect().width || 1;
      const blocks = [];
      for (const el of wrap.children) {
        if (!visible(el)) continue;
        if (el.matches('section.elementor-section, .elementor-inner-section')) {
          const inner = el.querySelector(':scope > .elementor-container');
          if (inner) { const s = row(inner); if (s.cols.length) blocks.push({ type: 'section', ...s }); }
        } else if (el.matches('[data-widget_type]')) widget(el, cw, blocks);
      }
      cols.push({ w: Math.round(1000 * col.getBoundingClientRect().width / W) / 10, blocks });
    }
    // a background photo of the section or of a column (the old pages showed some large photos only this way)
    const bgOf = (el) => {
      if (!el) return null;
      for (const x of [el, el.querySelector(':scope > .elementor-motion-effects-container > .elementor-motion-effects-layer')]) {
        if (!x) continue;
        const m = getComputedStyle(x).backgroundImage.match(/url\(["']?([^"')]+)["']?\)/);
        if (m) { const r = el.getBoundingClientRect(); return { src: m[1], r: Math.round(100 * r.width / Math.max(1, r.height)) / 100, h: Math.round(r.height) }; }
      }
      return null;
    };
    cols.forEach((c, i) => { const colEl = colEls[i]; const bg = colEl && (bgOf(colEl.querySelector(':scope > .elementor-widget-wrap')) || bgOf(colEl)); if (bg) c.bg = bg; });
    const sc = container.parentElement.className;
    const valign = /content-middle/.test(sc) ? 'middle' : /content-bottom/.test(sc) ? 'bottom' : null;
    const out = valign ? { cols, valign } : { cols };
    const bg = bgOf(container.parentElement);
    if (bg) out.bg = bg;
    return out;
  };

  const sections = [];
  for (const sec of doc.querySelectorAll(':scope > .elementor-section-wrap > section, :scope > section')) {
    if (!visible(sec)) continue;
    const c = sec.querySelector(':scope > .elementor-container');
    if (!c) continue;
    const s = row(c);
    s.max = Math.round(c.getBoundingClientRect().width); // boxed width of the section (some pages used a narrow column)
    if (s.bg || s.cols.some((x) => x.blocks.length || x.bg)) sections.push(s);
  }
  return sections;
}

(async () => {
  const filter = process.argv[2] || '';
  const rows = csv(path.join(MIG, 'inventory/content-inventory.csv')).filter((r) => ['real', 'system', 'legal'].includes(r.class) && r.html_file.includes(filter));
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1440, height: 900 } });
  await ctx.route('**/*', async (route) => {
    const u = new URL(route.request().url());
    if (u.hostname === 'old.local' && u.pathname.startsWith('/__page/')) {
      const f = path.join(MIG, decodeURIComponent(u.pathname.slice(8)));
      return route.fulfill({ body: fs.readFileSync(f), contentType: 'text/html; charset=utf-8' });
    }
    let p = u.pathname;
    const sp = u.href.match(/cdn\.shortpixel\.ai\/spai\/[^/]+\/(?:www\.)?ferestrepartner\.ro(\/.*)$/);
    if (sp) p = new URL('https://x' + sp[1]).pathname;
    if (sp || /ferestrepartner\.ro$/.test(u.hostname) || u.hostname === 'old.local') {
      const f = local(decodeURIComponent(p));
      if (f) return route.fulfill({ body: fs.readFileSync(f), contentType: TYPES[path.extname(f).toLowerCase()] || 'application/octet-stream' });
      return route.abort();
    }
    if (/fonts\.(googleapis|gstatic)\.com$/.test(u.hostname)) return route.continue();
    return route.abort();
  });
  const pg = await ctx.newPage();
  let n = 0;
  for (const r of rows) {
    await pg.goto('https://old.local/__page/' + r.html_file, { waitUntil: 'load', timeout: 60000 }).catch(() => {});
    await pg.evaluate(() => {
      document.querySelectorAll('img').forEach((i) => { for (const a of ['data-src', 'data-lazy-src']) if (i.getAttribute(a)) i.src = i.getAttribute(a); i.loading = 'eager'; });
      document.querySelectorAll('.elementor-invisible').forEach((e) => e.classList.remove('elementor-invisible'));
    });
    await pg.waitForLoadState('networkidle').catch(() => {});
    await pg.waitForTimeout(300);
    const sections = await pg.evaluate(readLayout);
    // picture addresses -> the original upload (what the platform's media library holds)
    const fix = (blocks) => blocks.forEach((x) => {
      if (x.type === 'image') x.src = orig(x.src);
      if (x.type === 'gallery') x.items.forEach((i) => { i.src = orig(i.src); });
      if (x.type === 'section') x.cols.forEach((c) => fix(c.blocks));
    });
    const fixBg = (x) => { if (x && x.bg) x.bg.src = orig(x.bg.src); };
    const fixRow = (s) => { fixBg(s); s.cols.forEach((c) => { fixBg(c); fix(c.blocks); c.blocks.forEach((b) => b.type === 'section' && fixRow(b)); }); };
    (sections || []).forEach(fixRow);
    const out = path.join(MIG, path.dirname(r.content_file), 'layout.json');
    fs.writeFileSync(out, JSON.stringify({ url: r.url, lang: r.lang, ro_path: r.ro_path, sections: sections || [] }, null, 1));
    n++;
    if (n % 20 === 0) console.log(n, '/', rows.length);
  }
  console.log('layout files', n);
  await b.close();
})();
