(() => {
  'use strict';
  document.querySelectorAll('form[data-loading-label]').forEach((form) => {
    form.addEventListener('submit', () => {
      const button = form.querySelector('button[type="submit"]');
      if (!button || button.disabled) return;
      const label = button.querySelector('span') || button;
      const message = form.dataset.loadingLabel || 'Please wait...';
      button.disabled = true;
      button.setAttribute('aria-busy', 'true');
      label.textContent = message;
      if (label !== button) {
        const spinner = document.createElement('span');
        spinner.className = 'dq-spinner';
        spinner.setAttribute('aria-hidden', 'true');
        button.prepend(spinner);
      }
    }, { once: true });
  });

})();
