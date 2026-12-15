// Lead forms: multi-step quote (per-step validation), inline errors, file count, AJAX submit with graceful fallback,
// UTM/referrer capture, click-to-load map. Without JS the forms post normally and the server validates.

const t = (el, key, fallback) => el?.dataset[key] || fallback;

// ---- attribution: remember how the visitor arrived (first landing in this tab)
(() => {
  const p = new URLSearchParams(location.search);
  const keys = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid'];
  if (keys.some((k) => p.has(k))) sessionStorage.setItem('fp_utm', JSON.stringify(Object.fromEntries(keys.filter((k) => p.has(k)).map((k) => [k, p.get(k)]))));
  if (!sessionStorage.getItem('fp_ref') && document.referrer && !document.referrer.startsWith(location.origin)) sessionStorage.setItem('fp_ref', document.referrer);
})();

const setError = (form, name, msg) => {
  const box = form.querySelector(`[data-error-for="${name}"]`);
  if (box) box.textContent = msg || '';
  const field = box?.closest('.field, .check-line') || box?.previousElementSibling;
  field?.classList?.toggle('field--error', !!msg);
  form.querySelectorAll(`[name="${name}"], [name="${name}[]"]`).forEach((i) => (msg ? i.setAttribute('aria-invalid', 'true') : i.removeAttribute('aria-invalid')));
};

const clientCheck = (form, scope) => {
  let first = null;
  scope.querySelectorAll('input, select, textarea').forEach((el) => {
    if (!el.name || el.type === 'hidden' || el.closest('.hp')) return;
    const name = el.name.replace('[]', '');
    let msg = '';
    if (!el.checkValidity()) {
      msg = el.validity.valueMissing ? (el.type === 'checkbox' ? form.dataset.msgPrivacy : form.dataset.msgRequired) : form.dataset.msgInvalid;
      if (el.type === 'email' && el.validity.typeMismatch) msg = form.dataset.msgEmail;
      const label = scope.querySelector(`label[for="${el.id}"]`)?.childNodes[0]?.textContent?.trim();
      msg = (msg || '').replace(':field', label || '');
    }
    if (el.type !== 'checkbox' || el.required) setError(form, name, msg);
    if (msg && !first) first = el;
  });
  scope.querySelectorAll('[data-group-required]').forEach((g) => {
    const name = g.dataset.groupRequired;
    const ok = g.querySelector('input:checked');
    setError(form, name, ok ? '' : form.dataset.msgProducts);
    if (!ok && !first) first = g.querySelector('input');
  });
  if (first) first.focus();
  return !first;
};

document.querySelectorAll('[data-lead-form]').forEach((form) => {
  const panel = form.closest('.form-panel');
  const success = panel.querySelector('[data-form-success]');
  const alertBox = form.querySelector('[data-form-alert]');
  const submit = form.querySelector('[type="submit"]');

  // ---- steps
  const steps = [...form.querySelectorAll('[data-step]')];
  let current = 1;
  const go = (n, focus = true) => {
    current = n;
    steps.forEach((s) => { s.hidden = Number(s.dataset.step) !== n; });
    form.querySelectorAll('[data-step-dot]').forEach((d) => {
      const k = Number(d.dataset.stepDot);
      d.toggleAttribute('data-done', k < n);
      if (k === n) d.setAttribute('aria-current', 'step'); else d.removeAttribute('aria-current');
    });
    if (focus) { const st = steps[n - 1]; st.querySelector('legend').setAttribute('tabindex', '-1'); st.querySelector('legend').focus({ preventScroll: true }); panel.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
  };
  if (steps.length) {
    form.querySelector('[data-stepper]')?.removeAttribute('hidden');
    // after a server-side error, open the first step that holds one
    const errStep = steps.find((s) => [...s.querySelectorAll('[data-error-for]')].some((e) => e.textContent.trim()));
    go(errStep ? Number(errStep.dataset.step) : 1, false);
    form.querySelectorAll('[data-next]').forEach((b) => b.addEventListener('click', () => { if (clientCheck(form, steps[current - 1])) go(current + 1); }));
    form.querySelectorAll('[data-prev]').forEach((b) => b.addEventListener('click', () => go(current - 1)));
  }

  // ---- file picker status
  const files = form.querySelector('input[type="file"]');
  const status = form.querySelector('[data-files-status]');
  files?.addEventListener('change', () => {
    const n = files.files.length;
    status.textContent = n ? (n === 1 ? files.files[0].name : status.dataset.count.replace('{n}', n)) : status.dataset.none;
    let msg = '';
    if (n > Number(files.dataset.maxFiles || 5)) msg = files.dataset.msgFilesMax || form.dataset.msgFilesMax;
    [...files.files].forEach((f) => { if (!msg && f.size > Number(files.dataset.maxBytes || 8 * 1024 * 1024)) msg = (form.dataset.msgFileSize || '').replace(':file', f.name); });
    setError(form, files.name.replace('[]', ''), msg);
  });

  // ---- submit
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (!clientCheck(form, steps.length ? steps[current - 1] : form)) return;
    if (form.querySelector('[data-error-for="attachments"], [data-error-for="cv"]')?.textContent.trim()) return;
    const data = new FormData(form);
    try { Object.entries(JSON.parse(sessionStorage.getItem('fp_utm') || '{}')).forEach(([k, v]) => data.append(k, v)); } catch (_) { /* ignore */ }
    if (sessionStorage.getItem('fp_ref')) data.append('ref', sessionStorage.getItem('fp_ref'));
    const label = submit.textContent;
    submit.disabled = true; submit.textContent = submit.dataset.labelSending || label;
    form.setAttribute('aria-busy', 'true');
    try {
      const res = await fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
      if (res.ok) {
        const ok = await res.json().catch(() => ({}));
        if (ok.reference) { success.querySelector('[data-reference]').textContent = ok.reference; success.querySelector('[data-reference-box]').hidden = false; }
        form.hidden = true; success.hidden = false; success.focus();
        if (form.dataset.leadForm === 'career') { window.dataLayer?.push({ event: 'job_application' }); return; } // not a sales lead: no ad conversion
        window.dataLayer?.push({ event: 'generate_lead', form_type: form.dataset.leadForm, lead_reference: ok.reference });
        window.fpConversion?.(form.dataset.leadForm);
        return;
      }
      if (res.status === 419) { form.submit(); return; } // expired CSRF token: fall back to a normal post
      const body = await res.json().catch(() => ({}));
      const errors = body.errors || {};
      form.querySelectorAll('[data-error-for]').forEach((b) => setError(form, b.dataset.errorFor, ''));
      Object.entries(errors).forEach(([k, msgs]) => setError(form, k.split('.')[0], msgs[0]));
      alertBox.hidden = false;
      if (errors.form) alertBox.querySelector('p').textContent = errors.form[0];
      if (steps.length) {
        const s = steps.find((st) => [...st.querySelectorAll('[data-error-for]')].some((b) => b.textContent.trim()));
        if (s) go(Number(s.dataset.step));
      }
      alertBox.focus?.();
    } catch (_) {
      form.submit(); // network trouble: let the browser post normally
    } finally {
      submit.disabled = false; submit.textContent = label; form.removeAttribute('aria-busy');
    }
  });
});

// ---- click-to-load map (no Google request before consent by click)
