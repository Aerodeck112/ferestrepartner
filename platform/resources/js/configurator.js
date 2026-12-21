// Joinery configurator: several elements per request, options filtered by kind/material, indicative drawing
// (same rules as App\Support\Configurator::sketch), summary before sending. forms.js does steps, validation and sending.
const form = document.querySelector('[data-configurator]');
if (form) {
  const OPT = JSON.parse(document.getElementById('cfg-options').textContent);
  const L = OPT.labels;
  // plural forms by CLDR category (ro: one / few / other = "20 de …")
  const rules = new Intl.PluralRules(L.locale || document.documentElement.lang || 'ro');
  const plural = (forms, n) => (forms[rules.select(n)] ?? forms.other).replace(':n', n);
  const list = form.querySelector('[data-items]');
  const tpl = form.querySelector('[data-item-template]');
  const addRow = form.querySelector('[data-add-row]');
  const addBtn = form.querySelector('[data-item-add]');
  const countNote = form.querySelector('[data-items-count]');
  const summary = form.querySelector('[data-summary]');
  const summaryList = form.querySelector('[data-summary-list]');
  const items = () => [...list.querySelectorAll('[data-item]')];
  const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  // default openings when the kind or the number of sashes changes
  const DEFAULTS = {
    window: { 1: ['tilt_turn_right'], 2: ['turn_left', 'tilt_turn_right'], 3: ['tilt_turn_left', 'fixed', 'tilt_turn_right'], 4: ['tilt_turn_left', 'fixed', 'fixed', 'tilt_turn_right'] },
    balcony_door: { 1: ['tilt_turn_right'], 2: ['turn_left', 'tilt_turn_right'], 3: ['tilt_turn_left', 'fixed', 'tilt_turn_right'] },
    entrance_door: { 1: ['turn_right'], 2: ['fixed', 'turn_right'], 3: ['fixed', 'turn_right', 'fixed'] },
    sliding_door: { 2: ['fixed', 'slide_left'], 3: ['slide_right', 'fixed', 'slide_left'], 4: ['fixed', 'slide_right', 'slide_left', 'fixed'] },
  };
  const defaultsFor = (kind, n) => DEFAULTS[kind]?.[n] || Array.from({ length: n }, () => OPT.kinds[kind].openings.includes('fold') ? 'fold' : OPT.kinds[kind].openings[0]);

  const val = (el, f) => {
    const els = [...el.querySelectorAll(`[data-f="${f}"]`)];
    if (!els.length) return null;
    if (els[0].type === 'radio') return els.find((e) => e.checked)?.value ?? null;
    if (els[0].type === 'checkbox') return els.filter((e) => e.checked).map((e) => e.value);
    return els[0].value;
  };
  const read = (el) => ({
    kind: val(el, 'kind'), material: val(el, 'material'), system: val(el, 'system'), sliding_type: val(el, 'sliding_type'),
    qty: Number(val(el, 'qty')) || 1, width: Number(val(el, 'width')) || 0, height: Number(val(el, 'height')) || 0,
    sashes: [...el.querySelectorAll('[data-sash-row]:not([hidden]) select')].map((s) => s.value),
    color_in: val(el, 'color_in'), color_out: val(el, 'color_out'), glazing: val(el, 'glazing'),
    glass: val(el, 'glass') || [], accessories: val(el, 'accessories') || [], notes: val(el, 'notes') || '',
  });

  // ---------------------------------------------------------------- drawing (keep in step with Configurator::sketch)
  const sketch = (it, size, interactive = false) => {
    const W0 = Math.max(it.width || 1000, 1), H0 = Math.max(it.height || 1000, 1);
    const k = 200 / Math.max(W0, H0), W = W0 * k, H = H0 * k, pad = 22, f = 6;
    const hex = (c) => OPT.colors[c]?.hex || '#d9dddf';
    const cin = hex(it.color_in), cout = hex(it.color_out);
    const line = ['white', 'other', 'unsure', null].includes(it.color_in) ? '#5d666b' : '#1f2224';
    const sashes = it.sashes.length ? it.sashes : ['fixed'];
    const sw = (W - 2 * f) / sashes.length, door = it.kind !== 'window';
    const x0 = pad, y0 = 6, r = (n) => Math.round(n * 10) / 10;
    let s = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${r(W + pad + 6)} ${r(H + pad + 6)}" width="${size}" aria-hidden="true" font-family="sans-serif">`;
    s += `<rect x="${r(x0 - 1)}" y="${r(y0 - 1)}" width="${r(W + 2)}" height="${r(H + 2)}" fill="${cin}" stroke="${cout}" stroke-width="2"/>`;
    sashes.forEach((op, i) => {
      const sx = x0 + f + i * sw, sy = y0 + f, sh = H - 2 * f, inset = op === 'fixed' ? 1 : 4;
      const gx = sx + inset, gy = sy + inset, gw = sw - 2 * inset, gh = sh - 2 * inset;
      const panel = it.kind === 'entrance_door' && op !== 'fixed';
      s += `<g${interactive ? ` class="cfg-sash-hit" data-sash-i="${i}"` : ''}>`;
      s += `<rect x="${r(sx)}" y="${r(sy)}" width="${r(sw)}" height="${r(sh)}" fill="${cin}" stroke="${line}" stroke-width="0.8"/>`;
      s += `<rect x="${r(gx)}" y="${r(gy)}" width="${r(gw)}" height="${r(gh)}" fill="${panel ? cin : '#dbe7ea'}" stroke="${line}" stroke-width="0.6"/>`;
      s += symbol(op, gx, gy, gw, gh, line, door, H0, i, r) + '</g>';
    });
    s += `<text x="${r(x0 + W / 2)}" y="${r(y0 + H + 16)}" font-size="9" text-anchor="middle" fill="#5d666b">${W0}</text>`;
    s += `<text x="${r(x0 - 9)}" y="${r(y0 + H / 2)}" font-size="9" text-anchor="middle" fill="#5d666b" transform="rotate(-90 ${r(x0 - 9)} ${r(y0 + H / 2)})">${H0}</text>`;
    return s + '</svg>';
  };
  const symbol = (op, x, y, w, h, c, door, H0, i, r) => {
    const p = (pts, dash) => `<polyline points="${pts.map((q) => `${r(q[0])},${r(q[1])}`).join(' ')}" fill="none" stroke="${c}" stroke-width="0.8"${dash ? ' stroke-dasharray="3 2"' : ''}/>`;
    const hy = door ? y + h - Math.min(Math.max((1050 / Math.max(H0, 1)) * h, 8), h - 8) : y + h / 2;
    const handle = (hx) => `<rect x="${r(hx - 1.2)}" y="${r(hy - 5)}" width="2.4" height="10" rx="1" fill="${c}"/>`;
    // the lines meet on the handle side (opening side): hinges left → apex on the right; tilt → apex at the top
    const turnL = [[x, y], [x + w, y + h / 2], [x, y + h]];
    const turnR = [[x + w, y], [x, y + h / 2], [x + w, y + h]];
    const tilt = [[x, y + h], [x + w / 2, y], [x + w, y + h]];
    const arrow = (dir) => {
      const cy = y + h / 2, a = x + w * 0.2, b = x + w * 0.8, [from, to] = dir < 0 ? [b, a] : [a, b];
      return `<line x1="${r(from)}" y1="${r(cy)}" x2="${r(to)}" y2="${r(cy)}" stroke="${c}" stroke-width="1.2"/><polyline points="${r(to - 6 * dir)},${r(cy - 5)} ${r(to)},${r(cy)} ${r(to - 6 * dir)},${r(cy + 5)}" fill="none" stroke="${c}" stroke-width="1.2"/>`;
    };
    switch (op) {
      case 'turn_left': return p(turnL) + handle(x + w - 4);
      case 'turn_right': return p(turnR) + handle(x + 4);
      case 'tilt_turn_left': return p(turnL) + p(tilt, true) + handle(x + w - 4);
      case 'tilt_turn_right': return p(turnR) + p(tilt, true) + handle(x + 4);
      case 'tilt': return p(tilt) + `<rect x="${r(x + w / 2 - 5)}" y="${r(y + 3)}" width="10" height="2.4" rx="1" fill="${c}"/>`;
      case 'slide_left': return arrow(-1);
      case 'slide_right': return arrow(1);
      case 'fold': return p(i % 2 ? turnR : turnL);
      case 'pivot': return `<line x1="${r(x + w / 3)}" y1="${r(y)}" x2="${r(x + w / 3)}" y2="${r(y + h)}" stroke="${c}" stroke-width="0.8" stroke-dasharray="4 2 1 2"/>` + p([[x + w / 3, y], [x + w, y + h / 2], [x + w / 3, y + h]]) + handle(x + w - 4);
      default: return `<text x="${r(x + w / 2)}" y="${r(y + h / 2 + 3)}" font-size="9" text-anchor="middle" fill="${c}">F</text>`;
    }
  };

  // ---------------------------------------------------------------- one element
  const describe = (it) => `${it.qty} × ${OPT.kinds[it.kind]?.label || ''}, ${OPT.materials[it.material] || ''} — ${it.width || '?'} × ${it.height || '?'} ${L.mm}`;

  const setOptions = (select, entries, keep) => {
    const current = keep ?? select.value;
    select.replaceChildren(...entries.map(([v, label]) => new Option(label, v)));
    select.value = entries.some(([v]) => v === current) ? current : entries[0]?.[0] ?? '';
  };

  const sync = (el, changed = null) => {
    const kind = val(el, 'kind') || 'window';
    const K = OPT.kinds[kind];
    // material
    const mats = [...el.querySelectorAll('[data-f="material"]')];
    mats.forEach((m) => { m.disabled = !K.materials.includes(m.value); m.closest('.chip').classList.toggle('is-off', m.disabled); });
    if (!mats.some((m) => m.checked && !m.disabled)) mats.find((m) => !m.disabled).checked = true;
    const material = val(el, 'material');
    // systems for this kind + material (only those with a page on the site)
    const sys = el.querySelector('[data-f="system"]');
    setOptions(sys, [['unsure', L.system_unsure], ...Object.entries(OPT.systems).filter(([, s]) => s.material === material && s.kinds.includes(kind)).map(([k, s]) => [k, s.label])]);
    const link = el.querySelector('[data-system-link]');
    link.hidden = sys.value === 'unsure';
    if (!link.hidden) link.href = OPT.systems[sys.value].url;
    // sliding type
    const slidingField = el.querySelector('[data-sliding-field]');
    slidingField.hidden = kind !== 'sliding_door';
    const st = el.querySelector('[data-f="sliding_type"]');
    st.disabled = slidingField.hidden;
    setOptions(st, Object.entries(OPT.sliding_types).filter(([, t]) => t.materials.includes(material)).map(([k, t]) => [k, t.label]));
    // default size for a new kind, unless the visitor typed one
    const w = el.querySelector('[data-f="width"]'), h = el.querySelector('[data-f="height"]');
    if (changed === 'kind' && !w.dataset.touched && !h.dataset.touched) { w.value = K.size[0]; h.value = K.size[1]; }
    // sashes / panels
    const panels = ['sliding_door', 'folding_door'].includes(kind);
    const countInput = el.querySelector('[data-f="sash_count"]');
    const [min, max] = K.sashes;
    countInput.min = min; countInput.max = max;
    if (changed === 'kind') countInput.value = K.default_sashes;
    const n = Math.min(Math.max(Number(countInput.value) || K.default_sashes, min), max);
    countInput.value = n;
    el.querySelector('[data-sash-minus]').disabled = n <= min;
    el.querySelector('[data-sash-plus]').disabled = n >= max;
    el.querySelector('.cfg-sashes').hidden = min === max && max === 1;
    const lbl = el.querySelector('[data-sash-label]');
    lbl.textContent = panels ? lbl.dataset.panels : lbl.dataset.sashes;
    const box = el.querySelector('[data-sash-list]');
    let rows = [...box.querySelectorAll('[data-sash-row]')];
    while (rows.length < max) { const c = rows[0].cloneNode(true); box.append(c); rows.push(c); }
    const defaults = defaultsFor(kind, n);
    const reset = changed === 'kind' || changed === 'sash_count';
    rows.forEach((row, i) => {
      const on = i < n;
      row.hidden = !on;
      const sel = row.querySelector('select');
      sel.disabled = !on;
      const nameLabel = row.querySelector('[data-sash-name]');
      nameLabel.textContent = (panels ? nameLabel.dataset.panel : nameLabel.dataset.sash).replace('{n}', i + 1);
      setOptions(sel, K.openings.map((o) => [o, OPT.openings[o]]), reset ? (defaults[i] || K.openings[0]) : undefined);
    });
    paint(el);
  };

  const paint = (el) => {
    const it = read(el);
    el.querySelectorAll('[data-color-name]').forEach((n) => { n.textContent = OPT.colors[it[n.dataset.colorName]]?.label || ''; });
    el.querySelector('[data-drawing]').innerHTML = sketch(it, 360, true);
    el.querySelector('[data-item-mini]').innerHTML = sketch(it, 64);
    el.querySelector('[data-item-desc]').textContent = describe(it);
    refreshList();
  };

  const renumber = () => {
    items().forEach((el, i) => {
      el.querySelectorAll('[name], [id], [for], [aria-describedby], [data-error-for]').forEach((n) => {
        for (const a of ['name', 'id', 'for', 'aria-describedby', 'data-error-for']) {
          const v = n.getAttribute(a);
          if (v) n.setAttribute(a, v.replace(/items\[(\d+|__I__)\]/g, `items[${i}]`).replace(/cfg-(\d+|__I__)-/g, `cfg-${i}-`));
        }
      });
      // cloned sash rows share ids: make them unique
      el.querySelectorAll('[data-sash-row]').forEach((row, s) => { row.querySelector('select').id = `cfg-${i}-sash${s}`; row.querySelector('label').htmlFor = `cfg-${i}-sash${s}`; });
      el.querySelector('[data-item-title]').textContent = L.item_n.replace(':n', i + 1);
    });
  };

  const open = (el, focus = false) => {
    items().forEach((x) => {
      const on = x === el;
      x.classList.toggle('is-open', on);
      x.querySelector('[data-item-body]').hidden = !on;
      x.querySelector('[data-item-actions]').hidden = on;
    });
    if (!el) return;
    if (focus) el.querySelector('[data-f="kind"]:checked')?.focus({ preventScroll: true });
    el.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'nearest' });
  };

  const prepare = (el) => {
    el.querySelector('[data-item-foot]').hidden = false;
    el.querySelector('[data-drawing-hint]').hidden = false;
  };

  const add = (source = null) => {
    if (items().length >= OPT.max_items) return;
    let el;
    if (source) {
      el = source.cloneNode(true); // keeps typed values and checked radios
      const srcSelects = source.querySelectorAll('select');
      el.querySelectorAll('select').forEach((s, i) => { s.value = srcSelects[i].value; });
      el.querySelectorAll('[name]').forEach((n) => n.setAttribute('name', n.name.replace(/items\[\d+\]/, 'items[__I__]')));
      source.after(el);
    } else {
      el = tpl.content.firstElementChild.cloneNode(true);
      list.append(el);
    }
    renumber();
    prepare(el);
    sync(el);
    open(el, true);
  };

  const refreshList = () => {
    const all = items();
    const q = all.reduce((sum, el) => sum + (Number(val(el, 'qty')) || 0), 0);
    countNote.textContent = all.length >= OPT.max_items ? L.max_items : L.items_count.replace(':items', plural(L.items_n, all.length)).replace(':pieces', plural(L.pieces_n, q));
    addBtn.disabled = all.length >= OPT.max_items;
    all.forEach((el) => { el.querySelector('[data-item-remove]').hidden = all.length < 2; });
    // summary for the last step
    summary.hidden = !all.length;
    summaryList.innerHTML = all.map((el) => {
      const it = read(el);
      const lines = [
        `<strong>${esc(describe(it))}</strong>`,
        esc(it.system === 'unsure' ? L.system_unsure : OPT.systems[it.system]?.label) + (it.sliding_type && it.kind === 'sliding_door' ? ` · ${esc(OPT.sliding_types[it.sliding_type]?.label)}` : ''),
        esc(it.sashes.map((s) => OPT.openings[s]).join(' | ')),
        `${esc(L.color_in)}: ${esc(OPT.colors[it.color_in]?.label)} · ${esc(L.color_out)}: ${esc(OPT.colors[it.color_out]?.label)}`,
        `${esc(L.glazing)}: ${esc([OPT.glazing[it.glazing], ...it.glass.map((g) => OPT.glass_features[g])].filter(Boolean).join(', '))}`,
        it.accessories.length ? `${esc(L.accessories)}: ${esc(it.accessories.map((a) => OPT.accessories[a]).join(', '))}` : '',
        it.notes ? `<em>${esc(it.notes)}</em>` : '',
      ].filter(Boolean);
      return `<li><span class="cfg-summary__fig">${sketch(it, 96)}</span><span>${lines.join('<br>')}</span></li>`;
    }).join('');
  };

  // ---------------------------------------------------------------- events (delegated: elements come and go)
  list.addEventListener('change', (e) => {
    const el = e.target.closest('[data-item]');
    if (!el) return;
    const f = e.target.dataset.f;
    if (f === 'width' || f === 'height') e.target.dataset.touched = '1';
    sync(el, f);
  });
  list.addEventListener('input', (e) => {
    const el = e.target.closest('[data-item]');
    if (el && ['width', 'height', 'qty', 'notes'].includes(e.target.dataset.f)) { e.target.dataset.touched = '1'; paint(el); }
  });
  list.addEventListener('click', (e) => {
    const el = e.target.closest('[data-item]');
    if (!el) return;
    const t = e.target;
    if (t.closest('[data-item-edit]') || (t.closest('[data-item-mini], .cfg-item__head') && !el.classList.contains('is-open'))) { open(el, true); return; }
    if (t.closest('[data-item-dup]')) { add(el); return; }
    if (t.closest('[data-item-remove]')) {
      if (items().length < 2) return;
      const prev = el.previousElementSibling || el.nextElementSibling;
      el.remove(); renumber(); refreshList(); open(prev, true); return;
    }
    if (t.closest('[data-item-done]')) { open(null); el.querySelector('[data-item-edit]').focus(); return; }
    const count = el.querySelector('[data-f="sash_count"]');
    if (t.closest('[data-sash-minus]')) { count.value = Number(count.value) - 1; sync(el, 'sash_count'); return; }
    if (t.closest('[data-sash-plus]')) { count.value = Number(count.value) + 1; sync(el, 'sash_count'); return; }
    // tap a sash in the drawing → next opening type
    const hit = t.closest('[data-sash-i]');
    if (hit) {
      const sel = el.querySelectorAll('[data-sash-row]:not([hidden]) select')[Number(hit.dataset.sashI)];
      const opts = [...sel.options].map((o) => o.value);
      sel.value = opts[(opts.indexOf(sel.value) + 1) % opts.length];
      paint(el);
    }
  });
  addBtn.addEventListener('click', () => add());

  // leaving the elements step: open the first element with a problem so forms.js can point at the field
  const step2Next = form.querySelector('[data-step="2"] [data-next]');
  step2Next?.addEventListener('click', () => {
    const bad = items().find((el) => [...el.querySelectorAll('input, select')].some((i) => !i.disabled && !i.checkValidity()));
    if (bad && !bad.classList.contains('is-open')) open(bad);
  }, true);
  form.addEventListener('submit', () => refreshList(), true);

  // start
  addRow.hidden = false;
  items().forEach((el) => { prepare(el); sync(el, 'init'); });
  if (items()[0]) open(items()[0]);
}
