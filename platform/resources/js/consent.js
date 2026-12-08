// Cookie consent + tag loading. Nothing third-party is requested before an explicit choice (GDPR, Consent Mode v2).
const cfgEl = document.getElementById('fp-tracking');
const box = document.querySelector('[data-consent]');
if (cfgEl && box) {
  const ids = JSON.parse(cfgEl.textContent || '{}');
  const nonce = cfgEl.nonce || document.querySelector('script[nonce]')?.nonce || '';
  const NAME = 'fp_consent'; const VERSION = '1';
  const read = () => {
    const m = document.cookie.match(/(?:^|; )fp_consent=([^;]+)/); if (!m) return null;
    const [v, stats, mkt] = decodeURIComponent(m[1]).split('|');
    return v === VERSION ? { stats: stats === '1', mkt: mkt === '1' } : null; // new version → ask again
  };
  const write = (c) => {
    const val = [VERSION, c.stats ? 1 : 0, c.mkt ? 1 : 0, Math.floor(Date.now() / 1000)].join('|');
    document.cookie = `${NAME}=${encodeURIComponent(val)};path=/;max-age=${60 * 60 * 24 * 182};samesite=lax${location.protocol === 'https:' ? ';secure' : ''}`;
  };
  const addScript = (src, inline) => {
    const s = document.createElement('script'); s.nonce = nonce;
    if (src) { s.async = true; s.src = src; } else { s.textContent = inline; }
    document.head.append(s);
  };
  let loaded = {};
  const apply = (c) => {
    window.gtag?.('consent', 'update', {
      analytics_storage: c.stats ? 'granted' : 'denied',
      ad_storage: c.mkt ? 'granted' : 'denied', ad_user_data: c.mkt ? 'granted' : 'denied', ad_personalization: c.mkt ? 'granted' : 'denied',
    });
    if (ids.gtm && (c.stats || c.mkt) && !loaded.gtm) {
      loaded.gtm = true;
      window.dataLayer.push({ 'gtm.start': Date.now(), event: 'gtm.js' });
      addScript(`https://www.googletagmanager.com/gtm.js?id=${encodeURIComponent(ids.gtm)}`);
    } else if (ids.ga4 && !ids.gtm && c.stats && !loaded.ga4) {
      loaded.ga4 = true;
      addScript(`https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(ids.ga4)}`);
      window.gtag('js', new Date()); window.gtag('config', ids.ga4, { anonymize_ip: true });
    }
    // Google Ads conversion tag (marketing consent only); reuses gtag.js when GA4 already loaded it
    if (ids.ads && c.mkt && !loaded.ads) {
      loaded.ads = true;
      const aw = ids.ads.split('/')[0];
      if (!loaded.ga4) { addScript(`https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(aw)}`); window.gtag('js', new Date()); }
      window.gtag('config', aw);
    }
    if (ids.meta && c.mkt && !loaded.meta) {
      loaded.meta = true;
      /* eslint-disable */
      !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];}(window,document);
      /* eslint-enable */
      addScript('https://connect.facebook.net/en_US/fbevents.js');
      window.fbq('init', ids.meta); window.fbq('track', 'PageView');
    }
    window.dataLayer?.push({ event: 'consent_update', consent_stats: c.stats, consent_marketing: c.mkt });
    current = c;
  };
  let current = { stats: false, mkt: false };
  // conversion of a sent form, to the tools the visitor agreed to (GTM reads the generate_lead event from dataLayer)
  window.fpConversion = (formType) => {
    if (loaded.ga4) window.gtag('event', 'generate_lead', { form_type: formType });
    if (loaded.ads && current.mkt) window.gtag('event', 'conversion', { send_to: ids.ads });
    if (loaded.meta && current.mkt) window.fbq('track', 'Lead', { content_category: formType });
  };

  const prefs = box.querySelector('[data-consent-prefs]');
  const customize = box.querySelector('[data-consent-customize]');
  const save = box.querySelector('[data-consent-save]');
  const show = (current) => {
    if (current) { prefs.stats.checked = current.stats; prefs.mkt.checked = current.mkt; }
    box.hidden = false; requestAnimationFrame(() => box.classList.add('is-in'));
  };
  const hide = () => { box.classList.remove('is-in'); box.hidden = true; };
  const choose = (c) => {
    const before = read();
    write(c); hide();
    // revoking a granted category: reload so the already-loaded tags stop running
    if (before && ((before.stats && !c.stats) || (before.mkt && !c.mkt))) { location.reload(); return; }
    apply(c);
  };
  box.querySelector('[data-consent-accept]').addEventListener('click', () => choose({ stats: true, mkt: true }));
  box.querySelector('[data-consent-reject]').addEventListener('click', () => choose({ stats: false, mkt: false }));
  customize.addEventListener('click', () => {
    const open = prefs.hidden; prefs.hidden = !open; save.hidden = !open; customize.setAttribute('aria-expanded', String(open));
  });
  save.addEventListener('click', () => choose({ stats: prefs.stats.checked, mkt: prefs.mkt.checked }));
  document.querySelectorAll('[data-consent-open]').forEach((b) => b.addEventListener('click', () => { show(read()); box.querySelector('button').focus(); }));

  const current = read();
  if (current) apply(current); else show(null);
}
