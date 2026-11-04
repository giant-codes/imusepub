/**
 * Keep the server's "compact device" decision honest.
 *
 * iPhones, Android tablets and older iPads are caught by User-Agent, but iPadOS 13+ sends a
 * Macintosh UA, so the server cannot tell an iPad from a laptop. Here we look at the real
 * pointer type and, when it disagrees with what the server assumed, remember the answer in a
 * cookie and reload once. Laptops (primary pointer: fine) are left on 15-per-page paging.
 */
(() => {
  'use strict';

  const grid = document.querySelector('[data-feed-compact]');
  if (!grid) return;

  const readCookie = () => {
    const match = document.cookie.match(/(?:^|; )dq_compact=([^;]*)/);
    return match ? match[1] : '';
  };
  const writeCookie = (value) => {
    document.cookie = 'dq_compact=' + value + ';path=/;max-age=31536000;SameSite=Lax';
  };

  const coarsePointer = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
  const phoneish = /Android|iPhone|iPod|iPad|Mobile/i.test(navigator.userAgent);
  const desired = (coarsePointer || phoneish) ? '1' : '0';

  const server = grid.dataset.feedCompact === '1' ? '1' : '0';
  const stored = readCookie();

  // Server already agreed: just remember it for the next request, no reload needed.
  if (server === desired) {
    if (stored !== desired) writeCookie(desired);
    return;
  }

  // The cookie already carries the answer but the render still disagreed — avoid a loop.
  if (stored === desired) return;

  writeCookie(desired);
  window.location.reload();
})();
