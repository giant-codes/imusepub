(() => {
  'use strict';
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const safeLink = value => {
    if (!value || typeof value !== 'string') return '';
    try { const url = new URL(value, location.href); return ['http:', 'https:'].includes(url.protocol) ? url.href : ''; }
    catch { return ''; }
  };
  const requestJson = async (url, options = {}) => {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 12000);
    try {
      const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store', ...options, signal: controller.signal,
        headers: {Accept: 'application/json', 'X-CSRF-TOKEN': csrf, ...(options.headers || {})}});
      const data = await response.json().catch(() => null);
      if (!response.ok || !data) {
        const error = new Error(data?.message || data?.error || (response.status === 419 ? 'Your session has expired. Keep your text, then log in again before submitting.' : 'Your request could not be completed. Please try again.'));
        error.status = response.status;
        error.loginUrl = safeLink(data?.login_url || data?.verification_url || ([401,419].includes(response.status) ? document.querySelector('meta[name="account-login-url"]')?.content : ''));
        throw error;
      }
      return data;
    } catch (error) {
      if (error.name === 'AbortError') throw new Error('The request timed out. Your current work is still here. Please try again.');
      throw error;
    } finally { clearTimeout(timer); }
  };
  const showStatus = (element, failure) => {
    if (!element) return;
    element.replaceChildren(document.createTextNode(typeof failure === 'string' ? failure : failure?.message || 'Please try again.'));
    if (failure?.loginUrl) { const link = document.createElement('a'); link.href = failure.loginUrl; link.textContent = ' Continue to your account'; element.append(link); }
    element.hidden = false;
  };
  const updateUnreadMessageBadges = count => {
    const fullCount = Math.max(0, Math.floor(Number(count) || 0));
    document.querySelectorAll('[data-unread-messages-link]').forEach(link => {
      const badge = link.querySelector('[data-unread-messages-badge]');
      if (!badge) return;
      link.dataset.fullUnreadCount = String(fullCount);
      badge.hidden = fullCount === 0;
      badge.textContent = fullCount > 99 ? '99+' : (fullCount > 0 ? String(fullCount) : '');
      if (fullCount > 0) badge.setAttribute('aria-label', `${fullCount} unread messages`);
      else badge.removeAttribute('aria-label');
      link.setAttribute('aria-label', fullCount > 0 ? `Messages, ${fullCount} unread` : 'Messages');
    });
  };
  window.Quesvi = {requestJson, showStatus, csrf};

  const sidebar = document.getElementById('dashboard-sidebar');
  const toggle = document.querySelector('[data-sidebar-toggle]');
  const backdrop = document.querySelector('.sidebar-backdrop');
  const main = document.querySelector('.dashboard-main');
  const pageMain = main || document.querySelector('.q-public-main');
  const mobile = matchMedia('(max-width: 767px)');
  const menuEnabled = () => mobile.matches || Boolean(sidebar?.classList.contains('member-public-sidebar'));
  const publicMenu = document.querySelector('.q-public-header .q-mobile-menu');
  const publicPhone = matchMedia('(max-width: 767px)');
  const syncPublicMenu = () => {
    if (!publicMenu) return;
    const open = publicMenu.open && publicPhone.matches;
    document.body.classList.toggle('q-public-menu-open', open);
    const summary = publicMenu.querySelector('summary');
    summary?.setAttribute('aria-expanded', String(open));
    summary?.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
  };
  publicMenu?.addEventListener('toggle', syncPublicMenu);
  if (publicPhone.addEventListener) publicPhone.addEventListener('change', syncPublicMenu); else publicPhone.addListener(syncPublicMenu);
  window.addEventListener('resize', syncPublicMenu);
  syncPublicMenu();
  let restoreFocus = null;
  const focusable = () => sidebar ? [...sidebar.querySelectorAll('a[href],button:not([disabled]),input:not([disabled])')].filter(el => el.offsetParent !== null) : [];
  const setMenu = (open, focus = true) => {
    if (!sidebar || !toggle) return;
    const enabled = menuEnabled();
    const visible = enabled && open;
    const previousFocus = document.activeElement;
    document.body.classList.toggle('sidebar-open', visible);
    toggle.setAttribute('aria-expanded', String(visible));
    toggle.setAttribute('aria-label', visible ? 'Close navigation' : 'Open navigation');
    sidebar.inert = enabled && !visible;
    if (pageMain) pageMain.inert = visible;
    if (enabled) sidebar.setAttribute('aria-hidden', String(!visible)); else sidebar.removeAttribute('aria-hidden');
    if (backdrop) backdrop.hidden = !visible;
    if (visible && focus) { restoreFocus = previousFocus; focusable()[0]?.focus(); }
    if (!visible && focus && restoreFocus) { restoreFocus.focus(); restoreFocus = null; }
  };
  toggle?.addEventListener('click', () => setMenu(toggle.getAttribute('aria-expanded') !== 'true'));
  document.querySelectorAll('[data-sidebar-close]').forEach(el => el.addEventListener('click', () => setMenu(false)));
  if (mobile.addEventListener) mobile.addEventListener('change', () => setMenu(false, false)); else mobile.addListener(() => setMenu(false, false));
  setMenu(false, false);
  document.addEventListener('keydown', event => {
    if (document.body.classList.contains('sidebar-open')) {
      if (event.key === 'Escape') { event.preventDefault(); setMenu(false); }
      if (event.key === 'Tab') {
        const elements = focusable(), first = elements[0], last = elements[elements.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
      }
    } else if (event.key === 'Escape') {
      document.querySelectorAll('.q-mobile-menu[open],.q-card-more[open],.q-share-menu[open]').forEach(details => { details.open = false; details.querySelector('summary')?.focus(); });
    }
  });
  document.addEventListener('click', event => {
    document.querySelectorAll('.q-mobile-menu[open],.q-card-more[open],.q-share-menu[open]').forEach(details => { if (!details.contains(event.target)) details.open = false; });
    const trigger = event.target.closest('[data-toggle-target]');
    if (!trigger) return;
    const panel = document.getElementById(trigger.dataset.toggleTarget);
    if (!panel) return;
    const expanded = panel.hidden;
    trigger.setAttribute('aria-expanded', String(expanded)); panel.hidden = !expanded; panel.classList.toggle('is-collapsed', !expanded);
    if (expanded) panel.querySelector('input:not([type="hidden"]),textarea,select')?.focus();
  });
  document.querySelectorAll('[data-toggle-target]').forEach(trigger => { const panel = document.getElementById(trigger.dataset.toggleTarget); if (panel) trigger.setAttribute('aria-expanded', String(!panel.hidden)); });
  const editing = element => element?.matches('input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]),textarea,select,[contenteditable="true"]');
  document.addEventListener('focusin', event => document.body.classList.toggle('q-keyboard-active', Boolean(editing(event.target))));
  document.addEventListener('focusout', () => setTimeout(() => document.body.classList.toggle('q-keyboard-active', Boolean(editing(document.activeElement))), 0));
  document.querySelector('[data-validation-summary]')?.focus();

  document.addEventListener('click', async event => {
    const button = event.target.closest('[data-copy-share-url]');
    if (!button || button.disabled) return;
    event.preventDefault();
    const url = safeLink(button.dataset.copyShareUrl); if (!url) return;
    const status = button.closest('article,section')?.querySelector('[data-share-status]');
    button.disabled = true;
    try {
      if (navigator.clipboard?.writeText && window.isSecureContext) await navigator.clipboard.writeText(url);
      else {
        const input = document.createElement('textarea'); input.value = url; input.className = 'q-copy-fallback'; input.setAttribute('aria-label', 'Link to copy'); input.readOnly = true;
        status?.replaceChildren(input); if (status) status.hidden = false; input.focus({ preventScroll: true }); input.select();
        if (!document.execCommand('copy')) { showStatus(status, `Copy this link: ${url}`); return; }
      }
      showStatus(status, 'Link copied.');
      const menu = button.closest('.q-share-menu'); if (menu) { menu.open = false; menu.querySelector('summary')?.focus(); }
    } catch { showStatus(status, 'The link could not be copied. Please copy it from your address bar.'); }
    finally { button.disabled = false; }
  });

  document.addEventListener('click', async event => {
    const button = event.target.closest('[data-share-url]');
    if (!button || button.disabled) return;
    const url = safeLink(button.dataset.shareUrl); if (!url) return;
    const status = button.closest('article,section')?.querySelector('[data-share-status]');
    button.disabled = true;
    try {
      if (navigator.share) { await navigator.share({title: button.dataset.shareTitle || document.title, url}); showStatus(status, 'Share options opened.'); }
      else if (navigator.clipboard?.writeText && window.isSecureContext) { await navigator.clipboard.writeText(url); showStatus(status, 'Link copied.'); }
      else {
        const input = document.createElement('textarea'); input.value = url; input.className = 'q-copy-fallback'; input.setAttribute('aria-label', 'Link to copy'); input.readOnly = true;
        status?.replaceChildren(input); if (status) status.hidden = false; input.focus({ preventScroll: true }); input.select();
        if (document.execCommand('copy')) { showStatus(status, 'Link copied.'); button.focus(); }
        else showStatus(status, `Copy this link: ${url}`);
      }
    } catch (error) { if (error.name !== 'AbortError') showStatus(status, 'The link could not be shared. Please copy it from your address bar.'); }
    finally { button.disabled = false; }
  });

  /**
   * Record that a thread was shared, so the activity popup can report "shared a thread".
   * Fire-and-forget: sendBeacon keeps it off the navigation path, and a signed-out visitor
   * is simply not named in the feed.
   */
  const shareToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
  const recordShare = (endpoint, channel) => {
    if (!endpoint) return;
    const body = new FormData();
    body.append('_token', shareToken);
    const target = endpoint + '?channel=' + encodeURIComponent(channel || 'link');
    try {
      if (navigator.sendBeacon) navigator.sendBeacon(target, body);
      else fetch(target, { method: 'POST', body, credentials: 'same-origin', keepalive: true });
    } catch (_) {}
  };

  document.addEventListener('click', event => {
    const item = event.target.closest('[data-share-channel]');
    if (!item) return;
    const menu = item.closest('[data-share-record]');
    if (menu) recordShare(menu.dataset.shareRecord, item.dataset.shareChannel);
  });


  const updateBadges = count => document.querySelectorAll('[data-notification-badge]').forEach(badge => { badge.hidden = count < 1; badge.textContent = count > 99 ? '99+' : String(count); });
  const notificationList = document.querySelector('[data-notifications-list]');
  const notificationStatus = document.getElementById('notifications-status');
  const renderNotifications = (items, preservePosition = false) => {
    if (!notificationList || !Array.isArray(items)) return;
    const fragment = document.createDocumentFragment();
    items.forEach(item => {
      const article = document.createElement('article'); article.className = 'notification-item'; article.dataset.notificationId = String(item.id); article.dataset.read = Number(item.is_read) ? 'true' : 'false';
      const icon = document.createElement('div'); icon.className = 'notification-symbol'; icon.setAttribute('aria-hidden', 'true');
      const symbol = document.createElement('i'); symbol.className = `bi ${item.display_icon || 'bi-bell'}`; icon.append(symbol);
      const content = document.createElement('div'); content.className = 'notification-content';
      const title = document.createElement('h2'), action = document.createElement('p'), body = document.createElement('p');
      title.textContent = item.display_actor || item.title || ''; action.className = 'notification-action'; action.textContent = item.display_action || 'Community activity'; body.className = 'notification-description'; body.textContent = item.body || ''; content.append(title, action, body);
      const footer = document.createElement('footer'); footer.className = 'notification-footer';
      if (item.created_at_label) { const time = document.createElement('time'); time.textContent = item.created_at_label; time.dateTime = item.created_at_iso || item.created_at || ''; footer.append(time); }
      const href = item.link ? safeLink(item.link) : '';
      if (href) { const link = document.createElement('a'); link.href = href; link.append(document.createTextNode('View update ')); const arrow = document.createElement('span'); arrow.setAttribute('aria-hidden', 'true'); arrow.textContent = '→'; link.append(arrow); footer.append(link); }
      article.append(icon, content, footer); fragment.append(article);
    });
    if (preservePosition) {
      const updates = new Map([...fragment.children].map(article => [article.dataset.notificationId, article]));
      notificationList.querySelectorAll('[data-notification-id]').forEach(article => {
        const update = updates.get(article.dataset.notificationId);
        if (update) article.replaceWith(update); else article.remove();
      });
    } else notificationList.replaceChildren(fragment);
    const count = notificationList.querySelectorAll('[data-notification-id]').length;
    notificationList.hidden = !count;
    const empty = document.getElementById('notifications-empty'); if (empty) empty.hidden = Boolean(count);
  };
  const notificationUrl = document.querySelector('meta[name="notification-poll-url"]')?.content;
  let notificationsBusy = false, notificationsExpired = false;
  const pollNotifications = async () => {
    if (!notificationUrl || document.hidden || notificationsBusy || notificationsExpired) return;
    notificationsBusy = true;
    try {
      let data = await requestJson(notificationUrl);
      // Historical pages retain their server-rendered position while new updates arrive.
      if (notificationList && Number(notificationList.dataset.page) === 1 && !notificationList.contains(document.activeElement)) {
        const listUrl = notificationList.dataset.pollUrl;
        const page = await requestJson(listUrl);
        if (!document.hidden && !notificationList.contains(document.activeElement)) {
          renderNotifications(page.items);
          const ids = (page.items || []).filter(item => !Number(item.is_read)).map(item => item.id);
          if (ids.length && !notificationList.contains(document.activeElement)) data = await requestJson(notificationUrl, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({action: 'mark_read', ids})});
        }
      } else if (notificationList && Number(notificationList.dataset.page) > 1 && !notificationList.contains(document.activeElement)) {
        const ids = [...notificationList.querySelectorAll('[data-notification-id]')].map(article => article.dataset.notificationId);
        if (ids.length) {
          const url = new URL(notificationList.dataset.pollUrl, location.href);
          ids.forEach((id, index) => url.searchParams.append(`ids[${index}]`, id));
          const history = await requestJson(url);
          if (!document.hidden && !notificationList.contains(document.activeElement)) renderNotifications(history.items, true);
        }
      }
      updateBadges(Number(data.unread || 0));
      if (Number.isFinite(Number(data.unread_messages))) updateUnreadMessageBadges(Number(data.unread_messages));
      if (notificationStatus) notificationStatus.hidden = true;
    } catch (error) {
      if ([401,403,419].includes(error.status)) notificationsExpired = true;
      showStatus(notificationStatus, error.status ? error : 'Notifications could not be refreshed. Your current updates are still displayed.');
    } finally { notificationsBusy = false; }
  };
  if (notificationUrl) setInterval(pollNotifications, 30000);
  const feed = document.querySelector('[data-feed-poll-url]');
  let feedBusy = false, feedExpired = false;
  const pollFeed = async () => {
    if (!feed || document.hidden || feedBusy || feedExpired || feed.contains(document.activeElement)) return;
    feedBusy = true;
    const status = document.getElementById('feed-status');
    try {
      const data = await requestJson(feed.dataset.feedPollUrl);
      if (typeof data.telegram_html === 'string' && window.quesviTelegramReconcile) window.quesviTelegramReconcile(feed, data.telegram_html, 'desc');
      if (status) status.hidden = true;
    } catch (error) { if ([401,403,419].includes(error.status)) feedExpired = true; showStatus(status, error.status ? error : 'Updates could not be refreshed. Your current feed is still displayed.'); }
    finally { feedBusy = false; }
  };
  if (feed) setInterval(pollFeed, 30000);
  const questions = document.querySelector('[data-questions-poll-url]');
  let questionsBusy = false;
  const pollQuestions = async () => {
    if (!questions || document.hidden || questionsBusy || questions.contains(document.activeElement)) return;
    questionsBusy = true;
    try { const data = await requestJson(questions.dataset.questionsPollUrl); if (!document.hidden && !questions.contains(document.activeElement) && typeof data.html === 'string') questions.innerHTML = data.html; }
    catch { /* Keep currently displayed suggestions on a failed refresh. */ }
    finally { questionsBusy = false; }
  };
  if (questions) setInterval(pollQuestions, 45000);

  // Switch dashboard question feeds in place. Keep the current cards visible while
  // a new feed is fetched, then cache each result for instant repeat visits.
  const feedTabs = document.querySelector('.member-feed-tabs');
  const dashboardFeed = feedTabs?.closest('.member-dashboard-main');
  if (feedTabs && dashboardFeed && location.pathname.replace(/\/$/, '').endsWith('/dashboard')) {
    const feedCache = new Map();
    let feedRequest = null;
    let feedRequestId = 0;
    const normalizedFeedUrl = (value) => {
      const url = new URL(value, location.href);
      url.hash = '';
      url.searchParams.delete('feed_fragment');
      if (!url.searchParams.has('tab')) url.searchParams.set('tab', 'for-you');
      return url;
    };
    const feedKey = value => `${normalizedFeedUrl(value).pathname}${normalizedFeedUrl(value).search}`;
    const currentGrid = () => dashboardFeed.querySelector('.member-question-grid');
    const currentNotice = () => dashboardFeed.querySelector('.member-feed-notice');
    const currentPagination = () => dashboardFeed.querySelector('.member-feed-pagination');
    const snapshotCurrent = () => `${currentNotice()?.outerHTML || ''}${currentGrid()?.outerHTML || ''}${currentPagination()?.outerHTML || ''}`;
    const setActiveTab = value => {
      const selectedTab = normalizedFeedUrl(value).searchParams.get('tab') || 'for-you';
      feedTabs.querySelectorAll('a[href]').forEach(link => {
        const linkTab = normalizedFeedUrl(link.href).searchParams.get('tab') || 'for-you';
        if (linkTab === selectedTab) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
      });
    };
    const applyFeed = html => {
      const parsed = new DOMParser().parseFromString(html, 'text/html');
      const incomingGrid = parsed.querySelector('.member-question-grid');
      const existingGrid = currentGrid();
      if (!incomingGrid || !existingGrid) return false;
      const incomingNotice = parsed.querySelector('.member-feed-notice');
      const existingNotice = currentNotice();
      if (incomingNotice) {
        if (existingNotice) existingNotice.replaceWith(incomingNotice);
        else existingGrid.before(incomingNotice);
      } else existingNotice?.remove();
      existingGrid.replaceWith(incomingGrid);
      const incomingPagination = parsed.querySelector('.member-feed-pagination');
      const existingPagination = currentPagination();
      if (incomingPagination) {
        if (existingPagination) existingPagination.replaceWith(incomingPagination);
        else incomingGrid.after(incomingPagination);
      } else existingPagination?.remove();
      return true;
    };
    feedCache.set(feedKey(location.href), snapshotCurrent());
    const loadFeed = async (value, {push = false} = {}) => {
      const url = normalizedFeedUrl(value);
      if (url.pathname !== location.pathname) return;
      const key = feedKey(url.href);
      const previousUrl = location.href;
      feedRequest?.abort();
      feedRequest = null;
      const requestId = ++feedRequestId;
      setActiveTab(url.href);
      if (push) history.pushState({dashboardFeed: true}, '', `${url.pathname}${url.search}`);
      if (feedCache.has(key)) {
        applyFeed(feedCache.get(key));
        return;
      }
      const controller = new AbortController();
      feedRequest = controller;
      const requestUrl = new URL(url.href);
      requestUrl.searchParams.set('feed_fragment', '1');
      try {
        const response = await fetch(requestUrl.href, {
          credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
          headers: {Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest'},
        });
        if (!response.ok) throw new Error('Feed request failed');
        const html = await response.text();
        if (requestId !== feedRequestId) return;
        const parsed = new DOMParser().parseFromString(html, 'text/html');
        if (!parsed.querySelector('.member-question-grid')) throw new Error('Feed response was incomplete');
        feedCache.set(key, html);
        applyFeed(html);
      } catch (error) {
        if (error.name === 'AbortError' || requestId !== feedRequestId) return;
        history.replaceState(history.state, '', previousUrl);
        setActiveTab(previousUrl);
      } finally {
        if (requestId === feedRequestId) feedRequest = null;
      }
    };
    document.addEventListener('click', event => {
      const link = event.target.closest('.member-feed-tabs a[href],.member-feed-pagination a[href]');
      if (!link || link.closest('[data-no-instant-navigation]') || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      const url = new URL(link.href, location.href);
      if (url.origin !== location.origin || url.pathname !== location.pathname) return;
      event.preventDefault();
      loadFeed(url.href, {push: true});
    });
    window.addEventListener('popstate', event => {
      if (event.state?.sidebarNavigation) return;
      if (location.pathname.replace(/\/$/, '').endsWith('/dashboard')) loadFeed(location.href);
    });
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden) { pollNotifications(); pollFeed(); pollQuestions(); } });
})();
