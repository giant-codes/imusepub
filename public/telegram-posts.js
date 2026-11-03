(() => {
  if (window.quesviTelegramInstalled) return;
  window.quesviTelegramInstalled = true;
  window.addEventListener('message', (event) => {
    if (event.origin !== 'https://t.me') return;
    let data = event.data;
    if (typeof data === 'string') { try { data = JSON.parse(data); } catch { return; } }
    if (!data || data.event !== 'resize') return;
    const height = Number(data.height);
    if (!Number.isFinite(height) || height < 100 || height > 3000) return;
    for (const frame of document.querySelectorAll('iframe.telegram-post-frame')) {
      if (event.source === frame.contentWindow) { frame.style.height = `${Math.ceil(height)}px`; break; }
    }
  });

  // Keep persistent media/focus nodes when their source is unchanged. In particular,
  // Telegram's client-added iframe height must not cause an otherwise identical
  // server fragment to replace a playing official embed.
  const source = (node) => node?.getAttribute?.('src') || node?.querySelector?.('source')?.getAttribute('src') || '';
  const morph = (oldNode, nextNode) => {
    if (oldNode.nodeType !== nextNode.nodeType || oldNode.nodeName !== nextNode.nodeName) { oldNode.replaceWith(nextNode.cloneNode(true)); return; }
    if (oldNode.nodeType === Node.TEXT_NODE) { if (oldNode.data !== nextNode.data) oldNode.data = nextNode.data; return; }
    if (oldNode.nodeType !== Node.ELEMENT_NODE) return;
    if (['VIDEO', 'AUDIO', 'IFRAME'].includes(oldNode.tagName) && source(oldNode) === source(nextNode)) return;
    for (const attribute of [...oldNode.attributes]) if (!nextNode.hasAttribute(attribute.name)) oldNode.removeAttribute(attribute.name);
    for (const attribute of [...nextNode.attributes]) if (oldNode.getAttribute(attribute.name) !== attribute.value) oldNode.setAttribute(attribute.name, attribute.value);
    const oldChildren = [...oldNode.childNodes];
    const nextChildren = [...nextNode.childNodes];
    for (let i = 0; i < Math.max(oldChildren.length, nextChildren.length); i++) {
      if (!nextChildren[i]) oldChildren[i].remove();
      else if (!oldChildren[i]) oldNode.append(nextChildren[i].cloneNode(true));
      else morph(oldChildren[i], nextChildren[i]);
    }
  };
  const reconcile = (feed, articles, direction = 'asc') => {
    const anchor = [...feed.querySelectorAll('[data-telegram-post-id]')].find(node => node.getBoundingClientRect().bottom >= 0);
    const top = anchor?.getBoundingClientRect().top;
    let added = 0;
    let changed = 0;
    for (const article of articles) {
      const id = Number(article.dataset.telegramPostId);
      if (!Number.isSafeInteger(id) || id < 1) throw new Error('A channel update has an invalid identity.');
      let current = feed.querySelector(`[data-telegram-post-id="${id}"]`);
      if (current) {
        const regions = [...article.querySelectorAll('[data-telegram-region]')];
        for (const nextRegion of regions) {
          const oldRegion = current.querySelector(`[data-telegram-region="${nextRegion.dataset.telegramRegion}"]`);
          if (!oldRegion) { current.append(nextRegion.cloneNode(true)); changed++; }
          else if (oldRegion.dataset.telegramKey !== nextRegion.dataset.telegramKey) { morph(oldRegion, nextRegion); changed++; }
        }
        current.dataset.telegramVersion = article.dataset.telegramVersion || '0';
        current.dataset.telegramOrder = article.dataset.telegramOrder || String(id).padStart(20, '0');
      } else { current = article; added++; }
      const key = current.dataset.telegramOrder || String(id).padStart(20, '0');
      const before = [...feed.querySelectorAll(':scope > [data-telegram-post-id]')].find(node => node !== current && (direction === 'desc' ? (node.dataset.telegramOrder || '').localeCompare(key) < 0 : (node.dataset.telegramOrder || '').localeCompare(key) > 0));
      if (before) { if (current.nextElementSibling !== before) feed.insertBefore(current, before); }
      else if (current.parentNode !== feed || current.nextElementSibling) feed.append(current);
    }
    if (anchor?.isConnected && typeof top === 'number') {
      const delta = anchor.getBoundingClientRect().top - top;
      if (Math.abs(delta) > 1) window.scrollBy(0, delta);
    }
    return {added, changed};
  };
  window.quesviTelegramReconcile = (feed, html, direction = 'asc') => {
    const template = document.createElement('template');
    template.innerHTML = html.trim();
    return reconcile(feed, [...template.content.querySelectorAll('article[data-telegram-post-id]')], direction);
  };

  document.querySelectorAll('[data-telegram-live-channel]').forEach((container) => {
    if (container.dataset.telegramLiveBound) return;
    container.dataset.telegramLiveBound = 'true';
    const feed = container.querySelector('[data-telegram-live-posts]');
    const message = container.querySelector('[data-telegram-live-message]');
    const retry = container.querySelector('[data-telegram-live-retry]');
    const channelId = Number(container.dataset.telegramLiveChannel);
    let after = Number(container.dataset.telegramAfter || 0);
    let cursor = Number(container.dataset.telegramCursor || 0);
    if (!feed || !Number.isSafeInteger(channelId) || channelId < 1 || !Number.isSafeInteger(after) || !Number.isSafeInteger(cursor)) return;
    let endpoint;
    try { endpoint = new URL(container.dataset.telegramPoll, location.href); } catch { return; }
    if (endpoint.origin !== location.origin) return;
    let timer; let inFlight = false;
    const schedule = delay => { clearTimeout(timer); timer = setTimeout(poll, delay); };
    const poll = async () => {
      if (inFlight) return;
      if (!container.isConnected) { clearTimeout(timer); return; }
      if (document.hidden) { schedule(15000); return; }
      clearTimeout(timer); inFlight = true;
      if (retry) retry.disabled = true;
      const controller = new AbortController();
      const timeout = setTimeout(() => controller.abort(), 12000);
      let nextDelay = 15000;
      try {
        const url = new URL(endpoint);
        url.searchParams.set('channel_id', String(channelId));
        url.searchParams.set('after', String(after));
        url.searchParams.set('since', String(cursor));
        const response = await fetch(url, {credentials: 'same-origin', headers: {Accept: 'application/json'}, cache: 'no-store', signal: controller.signal});
        const data = await response.json().catch(() => null);
        if (!response.ok || !data || data.error) throw new Error(data?.error || 'Channel updates could not be checked. Sign in again if your session expired.');
        if (!Array.isArray(data.posts) || data.posts.length > 20 || !Number.isSafeInteger(Number(data.next_cursor)) || Number(data.next_cursor) < cursor) throw new Error('Channel updates could not be read. Retry updates.');
        const articles = [];
        for (const post of data.posts) {
          const template = document.createElement('template');
          template.innerHTML = typeof post.html === 'string' ? post.html.trim() : '';
          const article = template.content.firstElementChild;
          if (!article || article.tagName !== 'ARTICLE' || Number(article.dataset.telegramPostId) !== Number(post.id)) throw new Error('A channel update has an invalid identity.');
          articles.push(article);
          after = Math.max(after, Number(post.id));
        }
        const previous = cursor;
        const result = reconcile(feed, articles);
        cursor = Number(data.next_cursor);
        container.dataset.telegramAfter = String(after);
        container.dataset.telegramCursor = String(cursor);
        if (result.added) container.querySelectorAll('[data-telegram-empty]').forEach(node => node.remove());
        if (message) message.textContent = result.added || result.changed ? 'Channel posts updated.' : '';
        if (retry) retry.hidden = true;
        if (data.has_more === true && cursor > previous) nextDelay = 250;
      } catch (error) {
        if (message) message.textContent = error.name === 'AbortError' ? 'Checking channel updates took too long. Retry updates.' : error.message;
        if (retry) retry.hidden = false;
      } finally { clearTimeout(timeout); inFlight = false; if (retry) retry.disabled = false; schedule(nextDelay); }
    };
    if (retry) retry.addEventListener('click', poll);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
    window.addEventListener('online', poll);
    poll();
  });
})();
