(() => {
  'use strict';

  const installLink = document.querySelector('[data-android-install]');
  const installHelp = document.querySelector('[data-pwa-install-help]');
  const appBase = document.querySelector('meta[name="application-base-url"]')?.content;
  const scriptVersion = document.currentScript ? new URL(document.currentScript.src).searchParams.get('v') : null;
  let installPrompt = null;

  if ('serviceWorker' in navigator && appBase) {
    window.addEventListener('load', () => {
      const base = new URL(appBase, window.location.href);
      const worker = new URL('sw.js', base);
      if (scriptVersion) worker.searchParams.set('v', scriptVersion);
      navigator.serviceWorker.register(worker, { scope: base.pathname }).catch(() => {});
    }, { once: true });
  }

  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    installPrompt = event;
  });

  window.addEventListener('appinstalled', () => {
    installPrompt = null;
    if (installHelp) {
      installHelp.hidden = false;
      installHelp.textContent = 'Dark Quora is installed. Open it from your Home screen or app list.';
    }
  });

  if (installLink) {
    installLink.addEventListener('click', async (event) => {
      if (!/Android/i.test(navigator.userAgent || '')) return;
      if (!installPrompt) {
        event.preventDefault();
        if (installHelp) {
          installHelp.hidden = false;
          installHelp.textContent = 'In Chrome, open the menu and choose “Install app” or “Add to Home screen”.';
        }
        return;
      }

      event.preventDefault();
      const prompt = installPrompt;
      installPrompt = null;
      prompt.prompt();
      await prompt.userChoice.catch(() => null);
    });
  }

  if (new URLSearchParams(window.location.search).get('install') === 'android') {
    const menu = document.querySelector('.q-mobile-menu');
    if (menu) {
      menu.open = true;
      menu.querySelector('summary')?.setAttribute('aria-expanded', 'true');
    }
  }
})();
