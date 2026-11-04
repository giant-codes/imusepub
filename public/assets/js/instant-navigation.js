(() => {
  'use strict';

  const cache = new Map();
  const prefetchAttempts = new Set();
  const prefetchQueue = [];
  const maxAge = 45000;
  const maxCachedPages = 10;
  const maxPrefetchesPerPage = 12;
  const maxConcurrentPrefetches = 3;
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
  pagePreloader.setAttribute('role', 'status');
  pagePreloader.setAttribute('aria-label', 'Loading page');
  const preloaderHud = document.createElement('div');
  preloaderHud.className = 'dq-page-preloader__hud';
  preloaderHud.setAttribute('aria-hidden', 'true');
  const preloaderArc = document.createElement('span');
  preloaderArc.className = 'dq-page-preloader__arc';
  const preloaderLogo = document.createElement('img');
  preloaderLogo.className = 'dq-page-preloader__logo';
  preloaderLogo.alt = '';
  const applicationBase = document.querySelector('meta[name="application-base-url"]')?.content || `${location.origin}/`;
  preloaderLogo.src = new URL('assets/img/dark-quora-mark.png', applicationBase).href;
  preloaderHud.append(preloaderArc, preloaderLogo);
  pagePreloader.append(preloaderHud);
  document.body.append(pagePreloader);

  const pendingNativeLoadKey = 'dq-page-preloader-started-at';
  const preloaderFailsafeDuration = 12000;
  const preloaderDelay = () => {
    const connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    const connectionType = connection?.effectiveType || '';
    if (connection?.saveData || /^(?:slow-2g|2g)$/.test(connectionType) || (connection?.rtt || 0) > 500) return 850;
    if (connectionType === '3g') return 1300;
    return 1800;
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
    document.body.classList.add('dq-page-loading');
    requestAnimationFrame(() => {
      if (generation === preloaderGeneration && !pagePreloader.hidden) pagePreloader.classList.add('is-visible');
    });
    preloaderFailsafeTimer = window.setTimeout(hidePagePreloader, preloaderFailsafeDuration);
  };
  const hidePagePreloader = () => {
    preloaderGeneration++;
    window.clearTimeout(preloaderShowTimer);
    window.clearTimeout(preloaderFailsafeTimer);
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

  const fetchPage = (url) => {
    const key = new URL(url, location.href).href;
    const cached = cache.get(key);
    if (cached && Date.now() - cached.createdAt < maxAge) return cached.promise;
    cache.delete(key);

    const promise = fetch(key, {
      credentials: 'same-origin',
      cache: 'no-store',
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
      fetchPage(key)
        .catch(() => prefetchAttempts.delete(key))
        .finally(() => {
          activePrefetches--;
          drainPrefetchQueue();
        });
    }
  };

  const prefetchPage = (url) => {
    const key = new URL(url, location.href).href;
    const cached = cache.get(key);
    if (cached && Date.now() - cached.createdAt < maxAge) return;
    if (prefetchAttempts.has(key) || prefetchAttempts.size >= maxPrefetchesPerPage) return;
    prefetchAttempts.add(key);
    prefetchQueue.push(key);
    drainPrefetchQueue();
  };

  const renderPage = async (url, pushHistory, requestId) => {
    const page = await fetchPage(url);
    if (requestId !== activeNavigation) return;
    if (pushHistory) {
      history.replaceState({ ...(history.state || {}), sidebarNavigation: true }, '', location.href);
      history.pushState({ sidebarNavigation: true }, '', page.url);
    }
    // This navigation already fetched the destination in place. Clear the native
    // navigation marker before its scripts run, or the new document can recreate
    // a loading overlay after pageshow and leave mobile scrolling locked.
    clearNativeNavigationStart();
    document.open();
    document.write(page.html);
    document.close();
    hidePagePreloader();
  };

  const renderQuestionPage = async (url, pushHistory, requestId, preserveScroll = false) => {
    const scrollY = window.scrollY;
    const page = await fetchPage(url);
    if (requestId !== activeNavigation) return;
    const parsed = new DOMParser().parseFromString(page.html, 'text/html');
    const nextContent = parsed.querySelector('.dashboard-content');
    const currentContent = document.querySelector('.dashboard-content');
    if (!nextContent || !currentContent) {
      if (pushHistory) {
        history.replaceState({ ...(history.state || {}), questionNavigation: true }, '', location.href);
        history.pushState({ questionNavigation: true }, '', page.url);
      }
      clearNativeNavigationStart();
      document.open();
      document.write(page.html);
      document.close();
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
    syncRelatedDisclosure();
    document.title = parsed.title;
    const canonical = parsed.querySelector('link[rel="canonical"]');
    const currentCanonical = document.querySelector('link[rel="canonical"]');
    if (canonical && currentCanonical) currentCanonical.href = canonical.href;
    const description = parsed.querySelector('meta[name="description"]');
    const currentDescription = document.querySelector('meta[name="description"]');
    if (description && currentDescription) currentDescription.content = description.content;
    window.scrollTo(0, preserveScroll ? scrollY : 0);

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
    clearNativeNavigationStart();
    hidePagePreloader();
  };

  document.addEventListener('pointerover', (event) => {
    const link = event.target.closest?.(linkSelector);
    if (eligibleLink(link)) prefetchPage(link.href);
  });

  document.addEventListener('focusin', (event) => {
    const link = event.target.closest?.(linkSelector);
    if (eligibleLink(link)) prefetchPage(link.href);
  });

  document.addEventListener('pointerdown', (event) => {
    const link = event.target.closest?.(linkSelector);
    if (eligibleLink(link)) prefetchPage(link.href);
  });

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
