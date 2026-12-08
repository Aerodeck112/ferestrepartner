/* VITIM language selector for WordPress / Elementor navigation menus.
 * Local only: no remote requests, cookies, external fonts or tracking.
 */
(function () {
  'use strict';
  function closeAll(except) {
    document.querySelectorAll('.vfm-menu-item.vfm-open').forEach(function (item) {
      if (item === except) return;
      item.classList.remove('vfm-open');
      var trigger = item.querySelector('.vfm-menu-trigger');
      if (trigger) trigger.setAttribute('aria-expanded', 'false');
    });
  }
  document.addEventListener('click', function (event) {
    var trigger = event.target.closest && event.target.closest('.vfm-menu-trigger');
    if (trigger) {
      event.preventDefault();
      event.stopPropagation();
      var container = trigger.closest('.vfm-menu-item');
      if (!container) return;
      var willOpen = !container.classList.contains('vfm-open');
      closeAll(container);
      container.classList.toggle('vfm-open', willOpen);
      trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      return;
    }
    if (!(event.target.closest && event.target.closest('.vfm-menu-item'))) closeAll();
  }, true);
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      var open = document.querySelector('.vfm-menu-item.vfm-open');
      if (open) {
        var trigger = open.querySelector('.vfm-menu-trigger');
        closeAll();
        if (trigger) trigger.focus();
      }
    }
    if ((event.key === ' ' || event.key === 'Enter') && event.target.matches && event.target.matches('.vfm-menu-trigger')) {
      event.preventDefault();
      event.target.click();
    }
  });
})();
