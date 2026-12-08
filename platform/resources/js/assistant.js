// Partner AI — visitor assistant (brief §14). Loaded only when the assistant is live (see partials/assistant.blade.php).
// Conversation token lives in sessionStorage (this tab only). Answers arrive as server-rendered safe HTML.
// Contact details are never typed in the chat: the quote / consultant form under an answer posts straight to the CRM.

const cfgEl = document.getElementById('fp-assistant');
const fab = document.querySelector('[data-ai-open]');

if (cfgEl && fab) {
  const cfg = JSON.parse(cfgEl.textContent);
  const t = cfg.t;
  const KEY = 'fp_ai_' + cfg.locale;
  let state = { token: null, log: [] };
  try { state = JSON.parse(sessionStorage.getItem(KEY)) || state; } catch { /* private mode */ }
  const save = () => { try { sessionStorage.setItem(KEY, JSON.stringify(state)); } catch { /* ignore */ } };

  let panel, list, form, input, sendBtn, busy = false;
  document.documentElement.classList.add('has-assistant');

  const el = (tag, attrs = {}, ...children) => {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
      if (v === null || v === undefined || v === false) continue;
      if (k === 'class') n.className = v; else if (k === 'text') n.textContent = v; else n.setAttribute(k, v === true ? '' : v);
    }
    n.append(...children.filter(Boolean));
    return n;
  };

  const scroll = () => { list.scrollTop = list.scrollHeight; };

  const bubble = (role, html, isText = false) => {
    const b = el('div', { class: 'ai-msg ai-msg--' + role });
    if (role === 'user') b.append(el('span', { class: 'visually-hidden', text: t.you + ': ' }));
    const body = el('div', { class: 'ai-msg__body' });
    if (isText) body.textContent = html; else body.innerHTML = html; // server-escaped HTML (SafeMarkdown)
    b.append(body);
    list.append(b);
    scroll();
    return b;
  };

  // ---------- quote / consultant form under an answer
  const field = (name, label, type = 'text', required = false, value = '') => {
    const id = 'ai-f-' + name + '-' + Math.random().toString(36).slice(2, 7);
    const input = type === 'textarea'
      ? el('textarea', { id, name, rows: 3, maxlength: 5000 })
      : el('input', { id, name, type, required, autocomplete: { name: 'name', email: 'email', phone: 'tel', city: 'address-level2' }[name] || null, maxlength: type === 'email' ? 190 : 120 });
    if (value) input.value = value;
    return el('div', { class: 'field' },
      el('label', { for: id }, label, required ? el('span', { class: 'req', 'aria-hidden': 'true', text: ' *' }) : null),
      input,
      el('p', { class: 'field__error', 'data-error-for': name }));
  };

  const actionCard = (a) => {
    const quote = a.type === 'quote';
    const card = el('div', { class: 'ai-card' });
    card.append(el('p', { class: 'ai-card__title', text: quote ? t.quote_title : t.handoff_title }));
    card.append(el('p', { class: 'ai-card__intro', text: quote ? t.quote_intro : t.handoff_intro }));
    if (!state.token) { // no conversation on the server (assistant offline): direct contact only
      if (cfg.phone) card.append(el('p', { class: 'ai-card__call' }, t.or_call + ' ', el('a', { href: cfg.phoneHref, 'data-track': 'click_phone', text: cfg.phone })));
      if (cfg.whatsapp) card.append(el('p', { class: 'ai-card__call' }, el('a', { href: cfg.whatsapp, target: '_blank', rel: 'noopener', 'data-track': 'click_whatsapp', text: 'WhatsApp' })));
      return card;
    }
    if (quote && a.summary?.length) card.append(el('ul', { class: 'ai-card__summary' }, ...a.summary.map((s) => el('li', { text: s }))));
    const f = el('form', { class: 'lead-form ai-form', novalidate: true });
    f.append(
      field('name', t.name, 'text', true),
      field('email', t.email, 'email', true),
      field('phone', t.phone, 'tel', quote),
      quote ? field('city', t.city, 'text', true, a.city || '') : null,
      field('details', t.details, 'textarea', false, a.details || ''),
      el('div', { class: 'hp', 'aria-hidden': 'true' }, el('input', { type: 'text', name: 'website', tabindex: '-1', autocomplete: 'off' })),
    );
    const privId = 'ai-priv-' + Math.random().toString(36).slice(2, 7);
    const priv = el('div', { class: 'check-line' }, el('input', { type: 'checkbox', id: privId, name: 'privacy', value: '1', required: true }),
      el('label', { for: privId }, t.privacy_ok[0], cfg.privacy ? el('a', { href: cfg.privacy, target: '_blank', rel: 'noopener', text: t.privacy_link }) : t.privacy_link, t.privacy_ok[1] || ''),
      el('p', { class: 'field__error', 'data-error-for': 'privacy' }));
    const mkId = 'ai-mk-' + Math.random().toString(36).slice(2, 7);
    const mk = el('div', { class: 'check-line check-line--optional' }, el('input', { type: 'checkbox', id: mkId, name: 'marketing', value: '1' }), el('label', { for: mkId, text: t.marketing }));
    const alert = el('p', { class: 'field__error ai-form__alert', role: 'alert' });
    const submit = el('button', { type: 'submit', class: 'btn btn--primary', text: quote ? t.submit_quote : t.submit_handoff });
    f.append(priv, mk, alert, el('div', { class: 'btn-row' }, submit));
    if (cfg.phone) card.append(f, el('p', { class: 'ai-card__call' }, t.or_call + ' ', el('a', { href: cfg.phoneHref, 'data-track': 'click_phone', text: cfg.phone })));
    else card.append(f);

    f.addEventListener('submit', async (e) => {
      e.preventDefault();
      f.querySelectorAll('[data-error-for]').forEach((p) => { p.textContent = ''; });
      let first = null;
      f.querySelectorAll('input[required]').forEach((i) => {
        if (!i.checkValidity()) {
          const box = f.querySelector(`[data-error-for="${i.name}"]`);
          if (box) box.textContent = i.type === 'checkbox' ? t.privacy_err : t.required.replace(':field', f.querySelector(`label[for="${i.id}"]`)?.childNodes[0]?.textContent?.trim() || '');
          first ??= i;
        }
      });
      if (first) { first.focus(); return; }
      submit.disabled = true;
      const data = new FormData(f);
      data.append('kind', a.type);
      data.append('token', state.token || '');
      data.append('locale', cfg.locale);
      data.append('utm', sessionStorage.getItem('fp_utm') || '');
      data.append('ref', sessionStorage.getItem('fp_ref') || '');
      try {
        const res = await fetch(cfg.submit, { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf } });
        const json = await res.json().catch(() => ({}));
        if (res.ok && json.ok) {
          card.replaceChildren(el('p', { class: 'ai-card__done', role: 'status', text: json.html ? new DOMParser().parseFromString(json.html, 'text/html').body.textContent : '' }));
          state.log.push({ role: 'assistant', html: card.innerHTML });
          save();
          window.dataLayer?.push({ event: 'generate_lead', form_type: 'partner_ai_' + a.type });
          return;
        }
        for (const [name, msgs] of Object.entries(json.errors || {})) {
          const box = f.querySelector(`[data-error-for="${name}"]`) || alert;
          box.textContent = msgs[0];
        }
        if (!json.errors) alert.textContent = json.message || t.error;
      } catch {
        alert.textContent = t.error;
      }
      submit.disabled = false;
    });
    return card;
  };

  const showActions = (actions, after) => {
    for (const a of actions || []) {
      if (!['quote', 'handoff'].includes(a.type)) continue;
      const card = actionCard(a);
      after.append(card);
      list.scrollTop = card.offsetTop - 16; // the form starts in view (the log is the offset parent)
    }
  };

  // ---------- sending
  const send = async (text) => {
    text = text.trim();
    if (!text || busy) return;
    busy = true;
    sendBtn.disabled = true;
    panel.querySelector('.ai-suggest')?.remove();
    bubble('user', text, true);
    state.log.push({ role: 'user', text });
    save();
    input.value = '';
    const wait = el('div', { class: 'ai-msg ai-msg--assistant ai-msg--wait', role: 'status' }, el('span', { class: 'ai-dots', 'aria-hidden': 'true' }), el('span', { class: 'visually-hidden', text: t.thinking }));
    list.append(wait);
    scroll();
    try {
      const res = await fetch(cfg.endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf },
        body: JSON.stringify({ message: text, token: state.token, locale: cfg.locale, page: location.href }),
      });
      const json = await res.json().catch(() => ({}));
      wait.remove();
      if (json.token) state.token = json.token;
      const html = json.html || (json.errors?.message ? '<p>' + json.errors.message[0].replace(/</g, '&lt;') + '</p>' : '<p>' + t.error + '</p>');
      const b = bubble('assistant', html);
      state.log.push({ role: 'assistant', html });
      save();
      showActions(json.actions, b);
    } catch {
      wait.remove();
      bubble('assistant', t.error, true);
    }
    busy = false;
    sendBtn.disabled = false;
    input.focus();
  };

  // ---------- panel
  const build = () => {
    const titleId = 'ai-title';
    panel = el('section', { id: 'ai-panel', class: 'ai-panel', role: 'dialog', 'aria-modal': 'false', 'aria-labelledby': titleId, lang: document.documentElement.lang });
    const head = el('header', { class: 'ai-panel__head' },
      el('div', {}, el('p', { class: 'ai-panel__name', id: titleId, text: cfg.name }), el('p', { class: 'ai-panel__tagline', text: cfg.tagline })),
      el('div', { class: 'ai-panel__tools' },
        el('button', { type: 'button', class: 'ai-panel__new', 'data-ai-new': true, text: t.new_chat }),
        el('button', { type: 'button', class: 'ai-panel__close', 'aria-label': t.close, 'data-ai-close': true },
          el('span', { 'aria-hidden': 'true', text: '×' }))));
    const notice = el('p', { class: 'ai-panel__notice' }, t.notice + ' ', cfg.privacy ? el('a', { href: cfg.privacy, target: '_blank', rel: 'noopener', text: t.privacy }) : null);
    list = el('div', { class: 'ai-panel__log', 'aria-live': 'polite', 'aria-relevant': 'additions' });
    input = el('textarea', { class: 'ai-panel__input', rows: 2, maxlength: 1000, placeholder: t.placeholder, 'aria-label': t.placeholder });
    sendBtn = el('button', { type: 'submit', class: 'btn btn--primary ai-panel__send', text: t.send });
    form = el('form', { class: 'ai-panel__form' }, input, sendBtn);
    const human = el('button', { type: 'button', class: 'ai-panel__human', text: t.talk_human });
    panel.append(head, notice, list, form, human);
    document.body.append(panel);

    const welcome = () => {
      bubble('assistant', t.welcome, true);
      if (!state.log.length) {
        const sug = el('div', { class: 'ai-suggest' }, ...[t.suggestion_1, t.suggestion_2, t.suggestion_3].filter(Boolean)
          .map((s) => el('button', { type: 'button', class: 'ai-suggest__btn', text: s })));
        sug.addEventListener('click', (e) => { const b = e.target.closest('button'); if (b) send(b.textContent); });
        list.append(sug);
      }
    };
    welcome();
    for (const m of state.log) {
      if (m.role === 'user') bubble('user', m.text, true); else bubble('assistant', m.html);
    }

    form.addEventListener('submit', (e) => { e.preventDefault(); send(input.value); });
    input.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(input.value); } });
    human.addEventListener('click', () => {
      const b = bubble('assistant', t.handoff_intro, true);
      showActions([{ type: 'handoff', details: null }], b);
      if (!state.token) human.hidden = true; // the form needs a conversation: ask a question first
    });
    head.querySelector('[data-ai-close]').addEventListener('click', close);
    head.querySelector('[data-ai-new]').addEventListener('click', () => {
      state = { token: null, log: [] };
      save();
      list.replaceChildren();
      welcome();
      input.focus();
    });
    panel.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });
    if (!state.token) human.hidden = true;
    const obs = new MutationObserver(() => { if (state.token) human.hidden = false; });
    obs.observe(list, { childList: true });
  };

  const open = () => {
    if (!panel) build();
    panel.hidden = false;
    requestAnimationFrame(() => panel.classList.add('is-open'));
    fab.setAttribute('aria-expanded', 'true');
    fab.hidden = true;
    input.focus();
    scroll();
  };
  function close() {
    panel.classList.remove('is-open');
    panel.hidden = true;
    fab.hidden = false;
    fab.setAttribute('aria-expanded', 'false');
    fab.focus();
  }
  fab.addEventListener('click', open);
}
