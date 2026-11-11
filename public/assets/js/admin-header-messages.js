(() => {
  const link = document.querySelector('[data-admin-unread-messages]');
  if (!link) return;

  const badge = link.querySelector('[data-unread-messages-badge]');
  const url = link.dataset.unreadUrl;
  if (!badge || !url) return;

  const refresh = async () => {
    if (document.hidden) return;
    try {
      const response = await fetch(url, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {Accept: 'application/json'},
      });
      if (!response.ok) return;
      const data = await response.json();
      const count = Math.max(0, Math.floor(Number(data.count) || 0));
      badge.hidden = count === 0;
      badge.textContent = count > 99 ? '99+' : (count > 0 ? String(count) : '');
      if (count > 0) badge.setAttribute('aria-label', `${count} conversations awaiting a reply`);
      else badge.removeAttribute('aria-label');
      link.dataset.fullUnreadCount = String(count);
      link.setAttribute('aria-label', count > 0
        ? `Admin messages, ${count} conversations awaiting a reply`
        : 'Admin messages');
    } catch (_) {
      // Keep the server-rendered badge if a background refresh is unavailable.
    }
  };

  window.setInterval(refresh, 30000);
  document.addEventListener('visibilitychange', refresh);
})();
