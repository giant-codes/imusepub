(() => {
  'use strict';

  const cache = new Map();
  const maxAge = 300000;
  let activeNavigation = 0;
  const questionLinkSelector = '[data-question-link],.q-question-card .q-title a,.q-question-card .q-card-image > a,.q-question-card a.q-answer-count,.q-related-list a,.q-hub-top-list a,.question-card .q-question-title > a:not(.question-edit-link),a[href*="section=question&id="]';
  const linkSelector = `.member-dashboard-sidebar a[href],.q-admin-sidebar a[href],${questionLinkSelector}`;
  const isQuestionLink = (link) => Boolean(link?.matches(questionLinkSelector));
  const syncRelatedDisclosure = () => {
    const isPhone = matchMedia('(max-width: 767px)').matches;
    document.querySelectorAll('[data-mobile-collapsed]').forEach((details) => { details.open = !isPhone; });
  };
  const navigationLink = (link) => Boolean(link && (
    link.closest('.member-dashboard-sidebar,.q-admin-sidebar') ||
    link.matches('[data-question-link],.q-question-card .q-title a,.q-question-card .q-card-image > a,.q-question-card a.q-answer-count,.q-related-list a,.q-hub-top-list a,.question-card .q-question-title > a:not(.question-edit-link),a[href*="section=question&id="]')
  ));
  const eligibleLink = (link) => {
    if (!navigationLink(link) || link.target || link.hasAttribute('download')) return false;
    const url = new URL(link.href, location.href);
    return url.origin === location.origin && url.href !== location.href;
  };

  const fetchPage = (url) => {
    const key = new URL(url, location.href).href;
    const cached = cache.get(key);
    if (cached && Date.now() - cached.createdAt < maxAge) return cached.promise;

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
    return promise;
  };

  const renderPage = async (url, pushHistory, requestId) => {
    const page = await fetchPage(url);
    if (requestId !== activeNavigation) return;
    if (pushHistory) {
      history.replaceState({ ...(history.state || {}), sidebarNavigation: true }, '', location.href);
      history.pushState({ sidebarNavigation: true }, '', page.url);
    }
    document.open();
    document.write(page.html);
    document.close();
  };

  const renderQuestionPage = async (url, pushHistory, requestId) => {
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
    window.scrollTo(0, 0);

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
    if (eligibleLink(link)) fetchPage(link.href).catch(() => {});
  });

  document.addEventListener('focusin', (event) => {
    const link = event.target.closest?.(linkSelector);
    if (eligibleLink(link)) fetchPage(link.href).catch(() => {});
  });

  document.addEventListener('pointerdown', (event) => {
    if (event.pointerType !== 'touch') return;
    const link = event.target.closest?.(linkSelector);
    if (eligibleLink(link)) fetchPage(link.href).catch(() => {});
  });

  document.addEventListener('click', (event) => {
    const link = event.target.closest?.(linkSelector);
    if (!eligibleLink(link) || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    const requestId = ++activeNavigation;
    const navigation = isQuestionLink(link)
      ? renderQuestionPage(link.href, true, requestId)
      : renderPage(link.href, true, requestId);
    navigation.catch(() => {
      if (requestId === activeNavigation) location.assign(link.href);
    });
  });

  window.addEventListener('popstate', () => {
    const requestId = ++activeNavigation;
    renderPage(location.href, false, requestId).catch(() => {
      if (requestId === activeNavigation) location.reload();
    });
  });

  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        observer.unobserve(entry.target);
        if (eligibleLink(entry.target)) fetchPage(entry.target.href).catch(() => {});
      });
    }, { rootMargin: '650px 0px' });
    document.querySelectorAll(questionLinkSelector).forEach((link) => observer.observe(link));
  } else {
    [...document.querySelectorAll(questionLinkSelector)].slice(0, 8).forEach((link) => {
      if (eligibleLink(link)) fetchPage(link.href).catch(() => {});
    });
  }
  syncRelatedDisclosure();
  matchMedia('(max-width: 767px)').addEventListener?.('change', syncRelatedDisclosure);
})();
