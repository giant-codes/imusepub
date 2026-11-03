/* Keeps the landing ticker reachable by keyboard.
   The marquee animates the track's transform, not the viewport's scroll, so a focused link can
   sit off-screen with no visual feedback. While focus is inside we freeze the marquee and shift
   the track; on blur we glide back to zero first so the animation never jumps. */
(() => {
  'use strict';

  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  let restore = null;

  const tickerFor = (node) => (node && node.closest ? node.closest('.dq-ticker') : null);

  document.addEventListener('focusin', (event) => {
    const ticker = tickerFor(event.target);
    if (!ticker || reduced.matches) return;
    const link = event.target.closest ? event.target.closest('.dq-ticker-track a') : null;
    const track = ticker.querySelector('.dq-ticker-track');
    const set = ticker.querySelector('.dq-ticker-set');
    const viewport = ticker.querySelector('.dq-ticker-viewport');
    if (!link || !track || !set || !viewport) return;

    const span = set.offsetWidth;
    const visible = viewport.clientWidth;
    if (span <= visible) return;

    // offsetLeft is measured from the ticker, because the track itself is static.
    const shift = Math.max(0, Math.min(span - visible, (link.offsetLeft - viewport.offsetLeft) - 10));
    if (restore) { window.clearTimeout(restore); restore = null; }
    track.style.setProperty('--dq-ticker-focus', '-' + shift + 'px');
    ticker.classList.add('is-focusing');
  });

  document.addEventListener('focusout', (event) => {
    const ticker = tickerFor(event.target);
    if (!ticker) return;
    window.setTimeout(() => {
      if (ticker.contains(document.activeElement)) return;
      const track = ticker.querySelector('.dq-ticker-track');
      if (track) track.style.setProperty('--dq-ticker-focus', '0px');
      if (restore) window.clearTimeout(restore);
      restore = window.setTimeout(() => ticker.classList.remove('is-focusing'), 280);
    }, 0);
  });
})();
