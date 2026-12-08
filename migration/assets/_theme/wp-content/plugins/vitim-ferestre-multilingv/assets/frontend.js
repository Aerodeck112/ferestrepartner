/* VITIM local-only translations for content injected after the initial HTML render.
 * No remote endpoints, no cookies, no content transmission.
 */
(function () {
  'use strict';
  const dictionary = window.VFMOfflineDictionary || {};
  if (!Object.keys(dictionary).length) return;
  const skipSelector = 'script,style,svg,math,code,pre,textarea,iframe,[translate="no"],.notranslate,.vfm-switcher,[contenteditable="true"],#wpadminbar';
  const attrs = ['title', 'placeholder', 'aria-label', 'aria-description', 'alt', 'data-title', 'data-placeholder', 'data-tooltip'];
  function normalized(value) {
    return String(value || '').replace(/[\u00a0\u202f]/g, ' ').replace(/\s+/g, ' ').trim();
  }
  function canTranslate(parent) {
    return parent && parent.nodeType === 1 && !(parent.closest && parent.closest(skipSelector));
  }
  function translateText(node) {
    if (!canTranslate(node.parentElement)) return;
    const original = node.nodeValue;
    const key = normalized(original);
    if (!key || !Object.prototype.hasOwnProperty.call(dictionary, key)) return;
    const candidate = dictionary[key];
    if (!candidate || original.trim() === candidate) return;
    const match = original.match(/^(\s*)([\s\S]*?)(\s*)$/);
    node.nodeValue = match ? match[1] + candidate + match[3] : candidate;
  }
  function translateAttrs(element) {
    if (!canTranslate(element)) return;
    for (const attr of attrs) {
      if (!element.hasAttribute(attr)) continue;
      const val = element.getAttribute(attr);
      const key = normalized(val);
      if (Object.prototype.hasOwnProperty.call(dictionary, key) && dictionary[key] !== val) element.setAttribute(attr, dictionary[key]);
    }
    if (element.tagName === 'INPUT' && /^(submit|reset|button)$/i.test(element.type)) {
      const key = normalized(element.value);
      if (Object.prototype.hasOwnProperty.call(dictionary, key) && dictionary[key] !== element.value) element.value = dictionary[key];
    }
  }
  function scan(root) {
    if (!root) return;
    if (root.nodeType === 3) { translateText(root); return; }
    if (root.nodeType !== 1 || !canTranslate(root)) return;
    translateAttrs(root);
    const walk = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT);
    let item;
    while ((item = walk.nextNode())) {
      if (item.nodeType === 3) translateText(item);
      else translateAttrs(item);
    }
  }
  function init() {
    if (!document.body || !window.MutationObserver) return;
    scan(document.body);
    const observer = new MutationObserver(function (records) {
      for (const record of records) {
        if (record.type === 'characterData') scan(record.target);
        else if (record.type === 'attributes') translateAttrs(record.target);
        else for (const node of record.addedNodes) scan(node);
      }
    });
    observer.observe(document.body, {
      subtree: true, childList: true, characterData: true,
      attributes: true, attributeFilter: attrs
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
