(() => {
  'use strict';

  const grid = document.querySelector('[data-feed-infinite]');
  if (!grid) return;

  const batchSize = 100;
  const triggerAfter = 90;
  const sentinel = document.createElement('button');
  sentinel.type = 'button';
  sentinel.className = 'dq-feed-load-more q-button q-button-secondary';
  sentinel.textContent = 'Load more discussions';
  sentinel.setAttribute('aria-label', 'Load more discussions');

  let page = Number.parseInt(grid.dataset.feedPage || '1', 10);
  const initialFeedOffset = Number.parseInt(grid.dataset.feedOffset || '0', 10);
  const lastPage = Number.parseInt(grid.dataset.feedLastPage || '1', 10);
  const seed = grid.dataset.feedSeed;
  let loading = false;

  const cards = () => Array.from(grid.querySelectorAll(':scope > .q-question-card'));
  const placeSentinelAfter = (count) => {
    const items = cards();
    if (!items.length) return;
    const target = items[Math.min(count, items.length) - 1];
    if (target) {
      let anchor = target;
      while (anchor.nextElementSibling?.matches('[data-marketplace-ad]')) anchor = anchor.nextElementSibling;
      anchor.after(sentinel);
    }
  };

  const loadNextBatch = async () => {
    if (loading || page >= lastPage) return;
    loading = true;
    sentinel.disabled = true;
    sentinel.textContent = 'Loading discussions…';
    grid.setAttribute('aria-busy', 'true');

    const beforeCount = cards().length;
    const nextPage = page + 1;
    const url = new URL(grid.dataset.feedUrl, window.location.href);
    url.searchParams.set('page', String(nextPage));
    url.searchParams.set('feed_seed', seed);
    url.searchParams.set('feed_fragment', '1');
    url.searchParams.set('feed_offset', String(initialFeedOffset + beforeCount));

    try {
      const response = await fetch(url, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
      });
      if (!response.ok || !(response.headers.get('content-type') || '').includes('text/html')) {
        throw new Error('The next discussions could not be loaded.');
      }

      const template = document.createElement('template');
      template.innerHTML = await response.text();
      const incoming = Array.from(template.content.querySelectorAll('.q-question-card'));
      if (!incoming.length) {
        sentinel.remove();
        return;
      }

      const fragmentNodes = Array.from(template.content.children).filter((node) => node.matches('.q-question-card, [data-marketplace-ad]'));
      grid.append(...fragmentNodes);
      page = nextPage;
      grid.dataset.feedPage = String(page);
      document.dispatchEvent(new CustomEvent('dq:feed-appended', { detail: { cards: incoming } }));

      if (page >= lastPage || response.headers.get('X-Feed-Has-More') === '0') {
        sentinel.remove();
      } else {
        placeSentinelAfter(beforeCount + Math.min(triggerAfter, incoming.length));
        sentinel.disabled = false;
        sentinel.textContent = 'Load more discussions';
      }
    } catch (error) {
      sentinel.disabled = false;
      sentinel.textContent = 'Could not load more · tap to retry';
      sentinel.setAttribute('aria-label', 'Loading failed. Tap to retry.');
    } finally {
      loading = false;
      grid.removeAttribute('aria-busy');
    }
  };

  sentinel.addEventListener('click', loadNextBatch);
  if (cards().length > triggerAfter && page < lastPage) {
    placeSentinelAfter(triggerAfter);
    if ('IntersectionObserver' in window) {
      const observer = new IntersectionObserver((entries) => {
        if (entries.some((entry) => entry.isIntersecting)) loadNextBatch();
      }, { rootMargin: '0px 0px 450px 0px' });
      observer.observe(sentinel);
    }
  }
})();
