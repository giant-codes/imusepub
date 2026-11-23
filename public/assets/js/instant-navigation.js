(() => {
  'use strict';

  const cache = new Map();
  const prefetchAttempts = new Set();
  const prefetchQueue = [];
  const maxAge = 45000;
  const maxCachedPages = 10;
  const maxPrefetchesPerPage = 6;
  const maxConcurrentPrefetches = 2;
  let activePrefetches = 0;
  let activeNavigation = 0;
  const questionLinkSelector = '[data-question-link],.q-question-card .q-title a,.q-question-card .q-card-image > a,.q-question-card a.q-answer-count,.q-related-list a,.q-hub-top-list a,.question-card .q-question-title > a:not(.question-edit-link),a[href*="section=question&id="]';
  const linkSelector = 'a[href]';
  const isQuestionLink = (link) => Boolean(link?.matches(questionLinkSelector));
  const syncRelatedDisclosure = () => {
    document.querySelectorAll('[data-mobile-collapsed]').forEach((details) => { details.open = true; });
  };

  const pagePreloader = document.createElement('div');
  pagePreloader.className = 'dq-page-preloader';
  pagePreloader.hidden = true;
  pagePreloader.setAttribute('aria-hidden', 'true');
  const preloaderPanel = document.createElement('div');
  preloaderPanel.className = 'dq-page-preloader__panel';
  const preloaderMatrix = document.createElement('canvas');
  preloaderMatrix.className = 'dq-page-preloader__matrix';
  preloaderMatrix.setAttribute('aria-hidden', 'true');
  const preloaderVisual = document.createElement('div');
  preloaderVisual.className = 'dq-page-preloader__visual';
  const preloaderHud = document.createElement('div');
  preloaderHud.className = 'dq-page-preloader__hud';
  preloaderHud.setAttribute('aria-hidden', 'true');
  const preloaderTicks = document.createElement('span');
  preloaderTicks.className = 'dq-page-preloader__ticks';
  const preloaderOuterOrbit = document.createElement('span');
  preloaderOuterOrbit.className = 'dq-page-preloader__orbit dq-page-preloader__orbit--outer';
  const preloaderInnerOrbit = document.createElement('span');
  preloaderInnerOrbit.className = 'dq-page-preloader__orbit dq-page-preloader__orbit--inner';
  const preloaderScan = document.createElement('span');
  preloaderScan.className = 'dq-page-preloader__scan';
  const preloaderLogo = document.createElement('img');
  preloaderLogo.className = 'dq-page-preloader__logo';
  preloaderLogo.alt = '';
  const applicationBase = document.querySelector('meta[name="application-base-url"]')?.content || `${location.origin}/`;
  preloaderLogo.src = new URL('assets/img/imusepub-mark-transparent.png?v=2', applicationBase).href;
  preloaderHud.append(preloaderTicks, preloaderOuterOrbit, preloaderInnerOrbit, preloaderScan, preloaderLogo);
  preloaderVisual.append(preloaderHud);
  const preloaderBrand = document.createElement('div');
  preloaderBrand.className = 'dq-page-preloader__brand';
  const preloaderBrandMuse = document.createElement('span');
  preloaderBrandMuse.textContent = 'iMuse';
  const preloaderBrandPub = document.createElement('span');
  preloaderBrandPub.textContent = 'Pub';
  preloaderBrand.append(preloaderBrandMuse, preloaderBrandPub);
  const preloaderStatus = document.createElement('div');
  preloaderStatus.className = 'dq-page-preloader__message';
  preloaderStatus.setAttribute('role', 'status');
  preloaderStatus.setAttribute('aria-live', 'polite');
  const preloaderStatusDot = document.createElement('span');
  preloaderStatusDot.className = 'dq-page-preloader__status-dot';
  preloaderStatusDot.setAttribute('aria-hidden', 'true');
  const preloaderStatusText = document.createElement('span');
  preloaderStatusText.textContent = 'Preparing your space';
  preloaderStatus.append(preloaderStatusDot, preloaderStatusText);
  const preloaderProgress = document.createElement('div');
  preloaderProgress.className = 'dq-page-preloader__progress-shell';
  preloaderProgress.setAttribute('role', 'progressbar');
  preloaderProgress.setAttribute('aria-label', 'Loading');
  preloaderProgress.setAttribute('aria-valuemin', '0');
  preloaderProgress.setAttribute('aria-valuemax', '100');
  const preloaderPercent = document.createElement('span');
  preloaderPercent.className = 'dq-page-preloader__percent';
  preloaderPercent.textContent = '0%';
  const preloaderTrack = document.createElement('div');
  preloaderTrack.className = 'dq-page-preloader__progress';
  const preloaderProgressBar = document.createElement('span');
  preloaderProgressBar.className = 'dq-page-preloader__progress-bar';
  preloaderTrack.append(preloaderProgressBar);
  preloaderProgress.append(preloaderPercent, preloaderTrack);
  preloaderPanel.append(preloaderMatrix, preloaderVisual, preloaderBrand, preloaderStatus, preloaderProgress);
  pagePreloader.append(preloaderPanel);
  document.body.append(pagePreloader);

  let preloaderProgressValue = 0;
  let preloaderProgressTimer = 0;
  let preloaderMatrixFrame = 0;
  let preloaderMatrixResizeObserver = null;
  const matrixContext = preloaderMatrix.getContext('2d', { alpha: true });
  const matrixGlyphs = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ{}<>[]';
  let matrixDrops = [];
  let matrixFontSize = 16;
  let matrixLastFrame = 0;
  const setPreloaderProgress = (value) => {
    preloaderProgressValue = Math.max(0, Math.min(100, Math.round(value)));
    preloaderPercent.textContent = `${preloaderProgressValue}%`;
    preloaderProgress.setAttribute('aria-valuenow', String(preloaderProgressValue));
    preloaderProgressBar.style.width = `${preloaderProgressValue}%`;
  };
  const sizePreloaderMatrix = () => {
    if (!matrixContext) return;
    const bounds = preloaderPanel.getBoundingClientRect();
    const ratio = Math.min(window.devicePixelRatio || 1, 1.5);
    preloaderMatrix.width = Math.max(1, Math.round(bounds.width * ratio));
    preloaderMatrix.height = Math.max(1, Math.round(bounds.height * ratio));
    matrixContext.setTransform(ratio, 0, 0, ratio, 0, 0);
    matrixFontSize = 16;
    matrixContext.font = `${matrixFontSize}px monospace`;
    matrixDrops = Array.from({ length: Math.ceil(bounds.width / matrixFontSize) }, () => Math.random() * (bounds.height / matrixFontSize));
  };
  const drawPreloaderMatrix = (timestamp = 0) => {
    if (!matrixContext || pagePreloader.hidden || !pagePreloader.classList.contains('is-visible')) {
      preloaderMatrixFrame = 0;
      return;
    }
    if (timestamp - matrixLastFrame >= 34) {
      matrixLastFrame = timestamp;
      const bounds = preloaderPanel.getBoundingClientRect();
      matrixContext.fillStyle = 'rgba(1, 9, 7, .18)';
      matrixContext.fillRect(0, 0, bounds.width, bounds.height);
      matrixDrops.forEach((drop, column) => {
        const glyph = matrixGlyphs[Math.floor(Math.random() * matrixGlyphs.length)];
        matrixContext.fillStyle = Math.random() > .985 ? 'rgba(72, 255, 160, .88)' : 'rgba(15, 196, 104, .38)';
        matrixContext.fillText(glyph, column * matrixFontSize, drop * matrixFontSize);
        if (drop * matrixFontSize > bounds.height && Math.random() > .975) matrixDrops[column] = 0;
        else matrixDrops[column] += Math.random() > .78 ? 1 : .42;
      });
    }
    preloaderMatrixFrame = window.requestAnimationFrame(drawPreloaderMatrix);
  };
  const startPreloaderEffects = () => {
    window.clearInterval(preloaderProgressTimer);
    setPreloaderProgress(8);
    preloaderProgressTimer = window.setInterval(() => {
      setPreloaderProgress(Math.min(94, preloaderProgressValue + Math.max(3, (94 - preloaderProgressValue) * .18)));
    }, 80);
    sizePreloaderMatrix();
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      if (matrixContext) {
        const bounds = preloaderPanel.getBoundingClientRect();
        matrixContext.font = `${matrixFontSize}px monospace`;
        matrixContext.fillStyle = 'rgba(1, 9, 7, .18)';
        matrixContext.fillRect(0, 0, bounds.width, bounds.height);
        matrixDrops.forEach((drop, column) => {
          const x = column * matrixFontSize;
          const startY = (drop * matrixFontSize) % bounds.height;
          for (let row = 0; row < 5; row++) {
            matrixContext.fillStyle = `rgba(15, 196, 104, ${Math.max(.08, .35 - row * .055)})`;
            matrixContext.fillText(matrixGlyphs[Math.floor(Math.random() * matrixGlyphs.length)], x, startY - row * matrixFontSize);
          }
        });
      }
      return;
    }
    if ('ResizeObserver' in window) {
      preloaderMatrixResizeObserver = new ResizeObserver(sizePreloaderMatrix);
      preloaderMatrixResizeObserver.observe(preloaderPanel);
    }
  };
  const stopPreloaderEffects = () => {
    window.clearInterval(preloaderProgressTimer);
    preloaderProgressTimer = 0;
    setPreloaderProgress(100);
    if (preloaderMatrixFrame) window.cancelAnimationFrame(preloaderMatrixFrame);
    preloaderMatrixFrame = 0;
    preloaderMatrixResizeObserver?.disconnect();
    preloaderMatrixResizeObserver = null;
  };

  const pendingNativeLoadKey = 'dq-page-preloader-started-at';
  const preloaderFailsafeDuration = 12000;
  const preloaderDelay = () => {
    const connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    const connectionType = connection?.effectiveType || '';
    if (connection?.saveData || /^(?:slow-2g|2g)$/.test(connectionType) || (connection?.rtt || 0) > 900) return 900;
    if (connectionType === '3g' || (connection?.rtt || 0) > 500) return 1800;
    return 4000;
  };
  let preloaderHideTimer = 0;
  let preloaderShowTimer = 0;
  let preloaderFailsafeTimer = 0;
  let preloaderGeneration = 0;
  const markNativeNavigationStart = () => {
    try { sessionStorage.setItem(pendingNativeLoadKey, String(Date.now())); } catch (_) { /* Private mode can block session storage. */ }
  };
  const clearNativeNavigationStart = () => {
    try { sessionStorage.removeItem(pendingNativeLoadKey); } catch (_) { /* Private mode can block session storage. */ }
  };
  const paginationScrollKey = 'dq-pagination-scroll-to-top';
  const forcePaginationScrollTop = () => {
    let pending = false;
    try { pending = sessionStorage.getItem(paginationScrollKey) === '1'; } catch (_) { /* Private mode can block session storage. */ }
    if (!pending) return;
    const scrollTop = () => {
      const root = document.documentElement;
      const previous = root.style.scrollBehavior;
      root.style.scrollBehavior = 'auto';
      window.scrollTo(0, 0);
      root.style.scrollBehavior = previous;
    };
    scrollTop();
    requestAnimationFrame(scrollTop);
    window.setTimeout(scrollTop, 80);
    window.setTimeout(() => {
      scrollTop();
      try { sessionStorage.removeItem(paginationScrollKey); } catch (_) { /* Private mode can block session storage. */ }
    }, 450);
  };
  forcePaginationScrollTop();
  document.addEventListener('DOMContentLoaded', forcePaginationScrollTop, { once: true });
  window.addEventListener('pageshow', forcePaginationScrollTop);

  // Pagination uses a full document request and always opens at the top. This also
  // bypasses dashboard fragment swapping, which otherwise keeps the old scroll offset.
  document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest?.('.q-pagination a[href]');
    if (!link || link.target || link.hasAttribute('download')) return;
    let destination;
    try { destination = new URL(link.href, location.href); } catch (_) { return; }
    if (destination.origin !== location.origin || destination.href === location.href) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    try { sessionStorage.setItem(paginationScrollKey, '1'); } catch (_) { /* Native navigation still opens at the top. */ }
    if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
    markNativeNavigationStart();
    window.scrollTo(0, 0);
    location.assign(destination.href);
  }, true);

  const schedulePagePreloader = (requestId = null) => {
    window.clearTimeout(preloaderShowTimer);
    preloaderShowTimer = window.setTimeout(() => {
      if (requestId !== null && requestId !== activeNavigation) return;
      showPagePreloader();
    }, preloaderDelay());
  };
  const showPagePreloader = () => {
    window.clearTimeout(preloaderHideTimer);
    window.clearTimeout(preloaderFailsafeTimer);
    const generation = ++preloaderGeneration;
    pagePreloader.hidden = false;
    pagePreloader.setAttribute('aria-hidden', 'false');
    startPreloaderEffects();
    document.body.classList.add('dq-page-loading');
    requestAnimationFrame(() => {
      if (generation === preloaderGeneration && !pagePreloader.hidden) {
        pagePreloader.classList.add('is-visible');
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
          preloaderMatrixFrame = window.requestAnimationFrame(drawPreloaderMatrix);
        }
      }
    });
    preloaderFailsafeTimer = window.setTimeout(hidePagePreloader, preloaderFailsafeDuration);
  };
  const hidePagePreloader = () => {
    preloaderGeneration++;
    window.clearTimeout(preloaderShowTimer);
    window.clearTimeout(preloaderFailsafeTimer);
    stopPreloaderEffects();
    pagePreloader.classList.remove('is-visible');
    pagePreloader.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('dq-page-loading');
    window.clearTimeout(preloaderHideTimer);
    preloaderHideTimer = window.setTimeout(() => { pagePreloader.hidden = true; }, 180);
  };
  window.addEventListener('pageshow', hidePagePreloader);
  window.addEventListener('load', hidePagePreloader, { once: true });
  document.addEventListener('DOMContentLoaded', hidePagePreloader, { once: true });
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) hidePagePreloader();
  });
  try {
    const startedAt = Number(sessionStorage.getItem(pendingNativeLoadKey));
    sessionStorage.removeItem(pendingNativeLoadKey);
    if (startedAt && Date.now() - startedAt >= preloaderDelay() && Date.now() - startedAt < 15000) showPagePreloader();
  } catch (_) { /* Private mode can block session storage. */ }

  const navigationLink = (link) => Boolean(link?.matches('a[href]'));
  const isStaticAssetPath = (path) => /\.(?:avif|css|csv|docx?|gif|ico|jpe?g|js|json|m3u8|mp3|mp4|pdf|png|svg|txt|webmanifest|webp|zip)$/i.test(path);
  const eligibleLink = (link) => {
    if (!navigationLink(link) || link.target || link.hasAttribute('download') || link.relList.contains('external')) return false;
    if (link.closest('[data-no-instant-navigation]') || link.matches('[data-no-instant-navigation],[data-report-modal],[data-open-answer-discussion]')) return false;
    const url = new URL(link.href, location.href);
    if (!['http:', 'https:'].includes(url.protocol) || url.origin !== location.origin || url.href === location.href) return false;
    if (url.hash && url.pathname === location.pathname && url.search === location.search) return false;
    if (isStaticAssetPath(url.pathname)) return false;
    if (/^(?:\/auth(?:\/|$)|\/verify(?:\/|$))/.test(url.pathname) || /\/(?:logout|reset)\/?$/.test(url.pathname)) return false;
    if (url.pathname.endsWith('/reset') && url.searchParams.has('token')) return false;
    return true;
  };

  const fetchPage = (url, priority = 'high') => {
    const key = new URL(url, location.href).href;
    const cached = cache.get(key);
    if (cached && Date.now() - cached.createdAt < maxAge) return cached.promise;
    cache.delete(key);

    const promise = fetch(key, {
      credentials: 'same-origin',
      cache: 'default',
      priority,
      headers: { Accept: 'text/html' },
    }).then(async (response) => {
      const type = response.headers.get('content-type') || '';
      if (!response.ok || !type.includes('text/html')) throw new Error('Page navigation failed.');
      return { html: await response.text(), url: response.url || key };
    }).catch((error) => {
      cache.delete(key);
      throw error;
    });

    cache.set(key, { createdAt: Date.now(), promise });
    while (cache.size > maxCachedPages) cache.delete(cache.keys().next().value);
    return promise;
  };

  const drainPrefetchQueue = () => {
    while (activePrefetches < maxConcurrentPrefetches && prefetchQueue.length) {
      const key = prefetchQueue.shift();
      const cached = cache.get(key);
      if (cached && Date.now() - cached.createdAt < maxAge) continue;
      activePrefetches++;
      fetchPage(key, 'low')
        .catch(() => prefetchAttempts.delete(key))
        .finally(() => {
          activePrefetches--;
          drainPrefetchQueue();
        });
    }
  };

  const prefetchPage = (url, userIntent = false) => {
    const connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    const connectionType = connection?.effectiveType || '';
    const avoidSpeculativeFetch = connection?.saveData || /^(?:slow-2g|2g|3g)$/.test(connectionType) || (connection?.rtt || 0) > 500;
    if (!userIntent && avoidSpeculativeFetch) return;
    const key = new URL(url, location.href).href;
    const cached = cache.get(key);
    if (cached && Date.now() - cached.createdAt < maxAge) return;
    if (prefetchAttempts.has(key) || prefetchAttempts.size >= maxPrefetchesPerPage) return;
    prefetchAttempts.add(key);
    prefetchQueue.push(key);
    drainPrefetchQueue();
  };

  /**
   * Re-arm whatever payload the destination carries. Presence decides: a page without a slot
   * never fetches, and a page with one refetches its pool instead of inheriting the old one.
   */
  const armPayloads = () => {
    if (document.querySelector('[data-activity-popup-url]')) document.dispatchEvent(new CustomEvent('dq:arm-activity-popup'));
    if (document.querySelector('[data-ad-rotations-url]')) document.dispatchEvent(new CustomEvent('dq:arm-ad-rotations'));
  };

  const renderPage = async (url, pushHistory, requestId) => {
    const page = await fetchPage(url);
    if (requestId !== activeNavigation) return;
    const parsed = new DOMParser().parseFromString(page.html, 'text/html');
    const currentContent = document.querySelector('.dashboard-content') || document.querySelector('.q-public-main');
    const contentSelector = currentContent?.matches('.dashboard-content') ? '.dashboard-content' : '.q-public-main';
    const nextContent = currentContent ? parsed.querySelector(contentSelector) : null;
    const shellClasses = ['member-dashboard-page', 'member-topbar-page', 'q-public-body', 'app-body'];
    const sameShell = shellClasses.every((name) => document.body.classList.contains(name) === parsed.body.classList.contains(name));
    const currentStyles = new Set([...document.head.querySelectorAll('link[rel="stylesheet"]')].map((link) => link.href));
    const hasNewStyles = [...parsed.head.querySelectorAll('link[rel="stylesheet"]')].some((link) => !currentStyles.has(link.href));
    const currentScripts = new Set([...document.scripts].map((script) => script.src).filter(Boolean));
    const hasNewScripts = [...parsed.querySelectorAll('script[src]')].some((script) => !currentScripts.has(script.src));
    // Inline blocks that already exist on this document (the chat widget bootstrap) are not a
    // reason to full-load; only a block the current page does not carry is. Payload elements
    // are shell-level and re-armed from the DOM, so they never decide this.
    const currentInline = new Set([...document.querySelectorAll('script:not([src])')].map((script) => (script.textContent || '').trim()));
    const hasNewInlineScripts = [...parsed.querySelectorAll('script:not([src])')].some((script) => {
      const type = (script.getAttribute('type') || '').toLowerCase();
      if (type && !['text/javascript', 'application/javascript', 'module'].includes(type)) return false;
      const code = (script.textContent || '').trim();

      return code !== '' && !currentInline.has(code);
    });
    // Keep the current frame on screen and replace only the page content when both
    // documents share the same shell and its global assets. Full document writes
    // clear the viewport before the destination can paint, which causes a black flash.
    if (currentContent && nextContent && sameShell && !hasNewStyles && !hasNewScripts && !hasNewInlineScripts) {
      if (pushHistory) {
        history.replaceState({ ...(history.state || {}), sidebarNavigation: true }, '', location.href);
        history.pushState({ sidebarNavigation: true }, '', page.url);
      }
      currentContent.innerHTML = nextContent.innerHTML;
      document.body.className = parsed.body.className;
      document.title = parsed.title;
      const canonical = parsed.querySelector('link[rel="canonical"]');
      const currentCanonical = document.querySelector('link[rel="canonical"]');
      if (canonical && currentCanonical) currentCanonical.href = canonical.href;
      const description = parsed.querySelector('meta[name="description"]');
      const currentDescription = document.querySelector('meta[name="description"]');
      if (description && currentDescription) currentDescription.content = description.content;
      const currentNavLinks = [...document.querySelectorAll('.sidebar-nav a[href]')];
      const nextNavLinks = [...parsed.querySelectorAll('.sidebar-nav a[href]')];
      currentNavLinks.forEach((link) => {
        const next = nextNavLinks.find((candidate) => candidate.href === link.href);
        if (!next) return;
        link.className = next.className;
        if (next.hasAttribute('aria-current')) link.setAttribute('aria-current', next.getAttribute('aria-current'));
        else link.removeAttribute('aria-current');
      });
      window.scrollTo(0, 0);
      document.dispatchEvent(new CustomEvent('dq:content-swapped'));
      armPayloads();
      syncRelatedDisclosure();
      clearNativeNavigationStart();
      hidePagePreloader();
      return;
    }
    // If the destination needs a different shell or new page scripts, leave the
    // current document intact and let the browser load the destination normally.
    // Clearing the document with document.open() creates an intermittent black flash.
    if (pushHistory) location.assign(page.url || url);
    else location.reload();
  };

  const renderQuestionPage = async (url, pushHistory, requestId, preserveScroll = false) => {
    const scrollY = window.scrollY;
    const page = await fetchPage(url);
    if (requestId !== activeNavigation) return;
    const parsed = new DOMParser().parseFromString(page.html, 'text/html');
    const nextContent = parsed.querySelector('.dashboard-content');
    const currentContent = document.querySelector('.dashboard-content');
    if (!nextContent || !currentContent) {
      if (pushHistory) location.assign(page.url || url);
      else location.reload();
      return;
    }
    if (pushHistory) {
      history.replaceState({ ...(history.state || {}), questionNavigation: true }, '', location.href);
      history.pushState({ questionNavigation: true }, '', page.url);
    }
    currentContent.innerHTML = nextContent.innerHTML;
    document.body.className = parsed.body.className;
    prefetchAttempts.clear();
    prefetchQueue.length = 0;
    // Swapped content does not re-run scripts, so anything that binds to the new DOM
    // (typing, tickers, counters) listens for this instead of running once at load.
    document.dispatchEvent(new CustomEvent('dq:content-swapped'));
    armPayloads();
    syncRelatedDisclosure();
    document.title = parsed.title;
    const canonical = parsed.querySelector('link[rel="canonical"]');
    const currentCanonical = document.querySelector('link[rel="canonical"]');
    if (canonical && currentCanonical) currentCanonical.href = canonical.href;
    const description = parsed.querySelector('meta[name="description"]');
    const currentDescription = document.querySelector('meta[name="description"]');
    if (description && currentDescription) currentDescription.content = description.content;
    window.scrollTo(0, preserveScroll ? scrollY : 0);
    // The destination content is already on screen. Do not keep the loader up while
    // optional page scripts download or initialize.
    clearNativeNavigationStart();
    hidePagePreloader();

    const loadedScripts = new Set([...document.scripts].map((script) => script.src).filter(Boolean));
    for (const source of parsed.querySelectorAll('script[src]')) {
      const scriptUrl = source.src;
      if (loadedScripts.has(scriptUrl)) continue;
      loadedScripts.add(scriptUrl);
      const script = document.createElement('script');
      for (const attribute of source.attributes) script.setAttribute(attribute.name, attribute.value);
      script.async = false;
      await new Promise((resolve) => {
        script.addEventListener('load', resolve, { once: true });
        script.addEventListener('error', resolve, { once: true });
        document.body.append(script);
      });
    }
  };

  document.addEventListener('pointerover', (event) => {
    const link = event.target.closest?.(linkSelector);
    if (eligibleLink(link)) prefetchPage(link.href);
  });

  document.addEventListener('focusin', (event) => {
    const link = event.target.closest?.(linkSelector);
    if (eligibleLink(link)) prefetchPage(link.href, true);
  });

  document.addEventListener('pointerdown', (event) => {
    const link = event.target.closest?.(linkSelector);
    if (eligibleLink(link)) prefetchPage(link.href, true);
  });

  document.addEventListener('touchstart', (event) => {
    const link = event.target.closest?.(linkSelector);
    if (eligibleLink(link)) prefetchPage(link.href, true);
  }, { passive: true });

  document.addEventListener('change', (event) => {
    const select = event.target;
    if (!(select instanceof HTMLSelectElement) || !select.matches('form[data-instant-answer-sort] select[name="answer_sort"]')) return;
    const destination = new URL(location.href);
    destination.searchParams.set('answer_sort', select.value);
    destination.searchParams.delete('page');
    destination.hash = '';
    if (destination.href === location.href) return;
    const requestId = ++activeNavigation;
    renderQuestionPage(destination.href, true, requestId, true).catch(() => {
      if (requestId === activeNavigation) location.assign(destination.href);
    });
  });

  document.addEventListener('click', (event) => {
    const link = event.target.closest?.(linkSelector);
    if (!eligibleLink(link) || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    const requestId = ++activeNavigation;
    markNativeNavigationStart();
    schedulePagePreloader(requestId);
    const navigation = isQuestionLink(link)
      ? renderQuestionPage(link.href, true, requestId)
      : renderPage(link.href, true, requestId);
    navigation.catch(() => {
      if (requestId === activeNavigation) location.assign(link.href);
    });
  });

  // Native same-site navigations (for example OAuth returns or verification links)
  // keep their normal browser behavior and still use the page loader.
  document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest?.('a[href]');
    if (!link || link.target || link.hasAttribute('download') || link.relList.contains('external')) return;
    if (link.closest('[data-no-instant-navigation]') || link.matches('[data-no-instant-navigation],[data-report-modal],[data-open-answer-discussion],[data-ios-profile-link],[data-android-install]')) return;
    let destination;
    try { destination = new URL(link.href, location.href); } catch (_) { return; }
    if (destination.origin !== location.origin || !['http:', 'https:'].includes(destination.protocol) || destination.href === location.href) return;
    if (isStaticAssetPath(destination.pathname)) return;
    if (destination.hash && destination.pathname === location.pathname && destination.search === location.search) return;
    event.preventDefault();
    markNativeNavigationStart();
    schedulePagePreloader();
    requestAnimationFrame(() => location.assign(destination.href));
  });

  window.addEventListener('popstate', () => {
    const requestId = ++activeNavigation;
    markNativeNavigationStart();
    schedulePagePreloader(requestId);
    renderPage(location.href, false, requestId).catch(() => {
      if (requestId === activeNavigation) location.reload();
    });
  });

  document.addEventListener('submit', (event) => {
    if (event.target instanceof HTMLFormElement && event.target.method.toLowerCase() !== 'get') {
      cache.clear();
      prefetchAttempts.clear();
      prefetchQueue.length = 0;
    }
  }, true);

  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement) || !['get', 'post'].includes(form.method.toLowerCase())) return;
    if (form.target === '_blank' || event.submitter?.formTarget === '_blank') return;
    let destination;
    try { destination = new URL(form.action || location.href, location.href); } catch (_) { return; }
    if (destination.origin === location.origin && !isStaticAssetPath(destination.pathname)) {
      markNativeNavigationStart();
      schedulePagePreloader();
    }
  });

  let linkObserver = null;
  const observeLinks = (root = document) => {
    if (!linkObserver) return;
    if (root.matches?.('a[href]')) {
      if (eligibleLink(root)) linkObserver.observe(root);
    }
    root.querySelectorAll?.('a[href]').forEach((link) => {
      if (eligibleLink(link)) linkObserver.observe(link);
    });
  };
  document.addEventListener('dq:content-swapped', () => observeLinks());

  if ('IntersectionObserver' in window) {
    linkObserver = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        linkObserver.unobserve(entry.target);
        if (eligibleLink(entry.target)) prefetchPage(entry.target.href);
      });
    }, { rootMargin: '500px 0px' });
    observeLinks();
  } else {
    [...document.querySelectorAll(linkSelector)].slice(0, maxPrefetchesPerPage).forEach((link) => {
      if (eligibleLink(link)) prefetchPage(link.href);
    });
  }
  syncRelatedDisclosure();
  matchMedia('(max-width: 767px)').addEventListener?.('change', syncRelatedDisclosure);
})();
