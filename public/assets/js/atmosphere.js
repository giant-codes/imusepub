/**
 * Reading progress hair line for long threads.
 * Re-binds after instant-navigation swaps content in, since scripts do not re-run.
 */
(() => {
  'use strict';

  const bind = () => {
    const bar = document.querySelector('[data-progress]');
    if (bar && bar.dataset.bound !== '1') {
      bar.dataset.bound = '1';
      let frame = 0;
      const update = () => {
        const max = document.documentElement.scrollHeight - window.innerHeight;
        const ratio = max > 4 ? Math.min(1, Math.max(0, window.scrollY / max)) : 0;
        bar.style.transform = `scaleX(${ratio})`;
      };
      window.addEventListener('scroll', () => {
        if (!frame) { frame = requestAnimationFrame(() => { frame = 0; update(); }); }
      }, { passive: true });
      window.addEventListener('resize', update, { passive: true });
      update();
    }

  };

  document.addEventListener('dq:content-swapped', bind);
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bind, { once: true });
  } else {
    bind();
  }
})();
