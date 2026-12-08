(function(){
  'use strict';

  const cfg = window.FPForms || {};

  function q(root, sel){ return root.querySelector(sel); }
  function qa(root, sel){ return Array.from(root.querySelectorAll(sel)); }

  function showFieldError(field, message){
    clearFieldError(field);
    field.classList.add('is-invalid');
    const el = document.createElement('div');
    el.className = 'fp-field-error';
    el.textContent = message;
    const holder = field.closest('.fp-field');
    if(holder) holder.appendChild(el);
  }

  function clearFieldError(field){
    field.classList.remove('is-invalid');
    const holder = field.closest('.fp-field');
    if(holder){
      const old = holder.querySelector('.fp-field-error');
      if(old) old.remove();
    }
  }

  function validateField(field){
    clearFieldError(field);
    if(field.type === 'checkbox' && field.required && !field.checked){ return false; }
    const value = (field.value || '').trim();
    if(field.required && !value){
      showFieldError(field, cfg.messages?.required || 'Câmp obligatoriu.');
      return false;
    }
    if(field.type === 'email' && value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)){
      showFieldError(field, cfg.messages?.email || 'E-mail invalid.');
      return false;
    }
    if(field.type === 'tel' && field.required && value.replace(/\D/g,'').length < 7){
      showFieldError(field, cfg.messages?.phone || 'Telefon invalid.');
      return false;
    }
    return true;
  }

  function validateStep(form, step){
    let ok = true;
    qa(step, 'input[required],select[required],textarea[required]').forEach(field => {
      if(!validateField(field)) ok = false;
    });
    if(step.dataset.step === '1'){
      const checked = qa(step, 'input[name="products[]"]:checked');
      const err = q(step, '[data-error-for="products"]');
      if(!checked.length){
        if(err) err.textContent = cfg.messages?.required || 'Selectează cel puțin o categorie.';
        ok = false;
      }else if(err){ err.textContent = ''; }
    }
    const consent = q(step, '.fp-consent input[required]');
    if(consent){
      const wrap = consent.closest('.fp-consent');
      if(!consent.checked){ wrap?.classList.add('is-invalid'); ok = false; }
      else wrap?.classList.remove('is-invalid');
    }
    return ok;
  }

  function initMultistep(form){
    const steps = qa(form, '.fp-step');
    let current = 1;
    function go(stepNo){
      current = Math.max(1, Math.min(steps.length, stepNo));
      steps.forEach(s => s.classList.toggle('is-active', Number(s.dataset.step) === current));
      const prog = qa(form, '.fp-progress-step');
      prog.forEach((p, i) => {
        p.classList.toggle('is-active', i + 1 === current);
        p.classList.toggle('is-done', i + 1 < current);
      });
      qa(form, '.fp-progress-line').forEach((l, i) => l.classList.toggle('is-done', i + 1 < current));
      const rect = form.getBoundingClientRect();
      if(rect.top < 80) window.scrollTo({top: window.scrollY + rect.top - 80, behavior:'smooth'});
    }
    qa(form, '[data-next]').forEach(btn => btn.addEventListener('click', () => {
      const step = q(form, '.fp-step.is-active');
      if(validateStep(form, step)) go(current + 1);
    }));
    qa(form, '[data-prev]').forEach(btn => btn.addEventListener('click', () => go(current - 1)));
  }

  function initFiles(form){
    const input = q(form, 'input[type="file"]');
    if(!input) return;
    const list = q(form, '.fp-file-list');
    input.addEventListener('change', () => {
      if(list) list.innerHTML = '';
      const files = Array.from(input.files || []);
      let invalid = files.length > (cfg.maxFiles || 5);
      files.forEach(file => { if(file.size > (cfg.maxFileSize || 8388608)) invalid = true; });
      if(invalid){
        input.value = '';
        if(list) list.innerHTML = '<span class="fp-field-error">' + (cfg.messages?.files || 'Fișiere nevalide.') + '</span>';
        return;
      }
      files.forEach(file => {
        const pill = document.createElement('span');
        pill.className = 'fp-file-pill';
        pill.textContent = file.name;
        list?.appendChild(pill);
      });
    });
  }

  function initForm(form){
    if(form.matches('.fp-multistep')) initMultistep(form);
    initFiles(form);

    qa(form, 'input,select,textarea').forEach(field => {
      field.addEventListener('input', () => clearFieldError(field));
      field.addEventListener('change', () => {
        clearFieldError(field);
        if(field.name === 'privacy') field.closest('.fp-consent')?.classList.remove('is-invalid');
      });
    });

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const visibleStep = q(form, '.fp-step.is-active');
      if(visibleStep && !validateStep(form, visibleStep)) return;
      if(!visibleStep && !validateStep(form, form)) return;

      const notice = q(form, '.fp-form-notice');
      if(notice) notice.textContent = '';
      const submit = q(form, '.fp-submit');
      const original = submit ? submit.innerHTML : '';
      if(submit){ submit.disabled = true; submit.textContent = cfg.messages?.sending || 'Se trimite...'; }

      const data = new FormData(form);
      data.set('nonce', cfg.nonce || '');

      try{
        const res = await fetch(cfg.ajaxUrl, {method:'POST', body:data, credentials:'same-origin'});
        const json = await res.json();
        if(!res.ok || !json.success) throw new Error(json?.data?.message || cfg.messages?.genericError || 'Eroare.');
        const container = form.closest('.fp-wrap');
        form.hidden = true;
        const success = q(container, '.fp-success');
        if(success){ success.hidden = false; success.scrollIntoView({behavior:'smooth', block:'center'}); }
        form.reset();
      }catch(err){
        if(notice) notice.textContent = err.message || cfg.messages?.genericError || 'A apărut o eroare.';
      }finally{
        if(submit){ submit.disabled = false; submit.innerHTML = original; }
      }
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.fp-form[data-fp-form]').forEach(initForm);
  });
})();
