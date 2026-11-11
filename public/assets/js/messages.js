(() => {
  const setupInbox = (inbox) => {
    if (!inbox || inbox.dataset.inboxReady === '1') return;
    inbox.dataset.inboxReady = '1';
    const search = inbox.querySelector('[data-conversation-search]');
    const rows = () => [...inbox.querySelectorAll('[data-conversation-row]')];
    const filterButtons = [...inbox.querySelectorAll('[data-message-filter]')];
    const empty = inbox.querySelector('[data-search-empty]');
    let filter = 'all';
    const updateRows = () => {
      const query = (search?.value || '').trim().toLocaleLowerCase();
      let visible = 0;
      const currentRows = rows();
      currentRows.forEach((row) => {
        const matchesSearch = (row.dataset.search || '').includes(query);
        const matchesFilter = filter !== 'unread' || row.dataset.unread === '1';
        row.hidden = !(matchesSearch && matchesFilter);
        if (!row.hidden) visible += 1;
      });
      if (empty) empty.hidden = visible !== 0 || currentRows.length === 0;
    };
    const bindRow = (row) => row.addEventListener('click', async (event) => {
      if (matchMedia('(min-width: 901px)').matches || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button > 0) return;
      event.preventDefault();
      if (!(await openMobileChat(row.href))) window.location.assign(row.href);
    });
    search?.addEventListener('input', updateRows);
    filterButtons.forEach((button) => button.addEventListener('click', () => {
      const selectedFilter = button.dataset.messageFilter || 'unread';
      filter = filter === selectedFilter ? 'all' : selectedFilter;
      filterButtons.forEach((item) => {
        const selected = filter === item.dataset.messageFilter;
        item.classList.toggle('is-selected', selected);
        item.setAttribute('aria-pressed', selected ? 'true' : 'false');
      });
      updateRows();
    }));
    rows().forEach(bindRow);
    inbox.addEventListener('click', async (event) => {
      const button = event.target.closest?.('[data-load-more-conversations]');
      if (!button || !inbox.contains(button) || button.disabled) return;
      const list = inbox.querySelector('[data-conversation-list]');
      if (!list) return;
      event.preventDefault();
      button.disabled = true;
      button.setAttribute('aria-busy', 'true');
      try {
        const url = new URL(button.dataset.loadMoreUrl, window.location.href);
        url.searchParams.set('page', button.dataset.nextPage || '2');
        const response = await fetch(url, { credentials:'same-origin', cache:'no-store', headers:{ Accept:'text/html', 'X-Requested-With':'XMLHttpRequest' } });
        if (!response.ok) throw new Error('Conversations could not be loaded.');
        const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
        const source = doc.querySelector('[data-conversation-list]');
        if (!source) throw new Error('Conversation list is unavailable.');
        const added = [...source.querySelectorAll('[data-conversation-row]')];
        added.forEach((row) => { list.append(row); bindRow(row); });
        list.dataset.conversationPage = source.dataset.conversationPage || button.dataset.nextPage;
        const nextButton = doc.querySelector('[data-load-more-conversations]');
        if (nextButton) button.dataset.nextPage = nextButton.dataset.nextPage;
        else button.remove();
        updateRows();
        markSelected(inbox);
      } catch (_) {
        button.disabled = false;
      } finally {
        if (button.isConnected) {
          button.disabled = false;
          button.removeAttribute('aria-busy');
        }
      }
    });
    markSelected(inbox);
  };

  const markSelected = (scope = document) => {
    const currentPath = window.location.pathname;
    scope.querySelectorAll('[data-conversation-row]').forEach((row) => {
      const selected = new URL(row.href, window.location.href).pathname === currentPath;
      row.classList.toggle('is-selected', selected);
      if (selected) row.setAttribute('aria-current', 'page');
      else row.removeAttribute('aria-current');
      if (selected && row.dataset.unread === '1') {
        row.dataset.unread = '0';
        row.classList.remove('has-unread');
        row.querySelector('.dq-unread-badge')?.remove();
      }
    });
    const unreadTotal = [...scope.querySelectorAll('.dq-unread-badge')].reduce((sum, badge) => sum + (Number.parseInt(badge.textContent, 10) || 0), 0);
    scope.querySelectorAll('.dq-unread-total').forEach((badge) => { badge.textContent = String(unreadTotal); });
  };

  const replaceThread = (root, doc) => {
    const updated = doc.querySelector('[data-open-chat]');
    const current = root.querySelector('[data-open-chat]');
    if (!updated || !current) return false;
    current.replaceWith(updated);
    if (doc.title) document.title = doc.title;
    setupChat(root);
    markSelected(root);
    return true;
  };

  const setupChat = (root = document) => {
    const thread = root.querySelector('[data-chat-thread]');
    if (thread && !window.location.hash) thread.scrollTop = thread.scrollHeight;
  };

  const inbox = document.querySelector('[data-dq-inbox]');
  setupInbox(inbox);

  const workspace = document.querySelector('[data-chat-workspace]');
  let mobileInboxRoot = document.querySelector('.dq-inbox-page[data-dq-inbox]');
  let currentMobileWorkspace = null;
  let mobileOpenPending = false;
  const populateSidebar = async () => {
    if (!workspace || workspace.dataset.inboxLoaded === '1') return;
    const pane = matchMedia('(min-width: 901px)');
    if (!pane.matches) return;
    try {
      const response = await fetch(workspace.dataset.inboxUrl, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
      });
      if (!response.ok) return;
      const html = await response.text();
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const source = doc.querySelector('[data-dq-inbox] .dq-inbox-panel');
      if (!source) return;
      const freshPane = source.cloneNode(true);
      freshPane.dataset.dqInbox = '';
      freshPane.dataset.chatInbox = '';
      workspace.querySelector('[data-chat-inbox]')?.replaceWith(freshPane);
      workspace.dataset.inboxLoaded = '1';
      setupInbox(freshPane);
    } catch (_) {
      // Keep the current chat usable if the inbox pane cannot be fetched.
    }
  };
  populateSidebar();
  window.matchMedia('(min-width: 901px)').addEventListener?.('change', (event) => {
    if (event.matches) populateSidebar();
  });

  const loadConversation = async (url, updateHistory = false) => {
    if (!workspace) return false;
    try {
      const response = await fetch(url, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
      });
      if (!response.ok) return false;
      const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
      if (!replaceThread(workspace, doc)) return false;
      if (updateHistory) history.pushState({}, '', url);
      markSelected(workspace);
      return true;
    } catch (_) {
      return false;
    }
  };

  const fetchChatView = async (url) => {
    const response = await fetch(url, {
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
    });
    if (!response.ok) throw new Error('Conversation could not be opened.');
    const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
    const chat = doc.querySelector('.dq-chat-workspace');
    if (!chat) throw new Error('Conversation view is unavailable.');
    return { chat, title: doc.title };
  };

  const openMobileChat = async (url, pushState = true) => {
    if (!mobileInboxRoot || mobileOpenPending) return false;
    mobileOpenPending = true;
    try {
      const { chat, title } = await fetchChatView(url);
      if (mobileInboxRoot.isConnected) mobileInboxRoot.replaceWith(chat);
      else if (currentMobileWorkspace?.isConnected) currentMobileWorkspace.replaceWith(chat);
      currentMobileWorkspace = chat;
      if (pushState) history.pushState({}, '', url);
      if (title) document.title = title;
      setupChat(chat);
      markSelected(mobileInboxRoot);
      return true;
    } catch (_) {
      return false;
    } finally {
      mobileOpenPending = false;
    }
  };

  const restoreMobileInbox = () => {
    if (!mobileInboxRoot || !currentMobileWorkspace?.isConnected) return false;
    currentMobileWorkspace.replaceWith(mobileInboxRoot);
    currentMobileWorkspace = null;
    markSelected(mobileInboxRoot);
    return true;
  };

  document.addEventListener('click', async (event) => {
    const link = event.target.closest?.('[data-chat-workspace] [data-conversation-row]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (matchMedia('(min-width: 901px)').matches) {
      event.preventDefault();
      if (!(await loadConversation(link.href, true))) window.location.assign(link.href);
      return;
    }
  });

  document.addEventListener('click', async (event) => {
    const back = event.target.closest?.('[data-open-chat] .dq-chat-back');
    if (back && !matchMedia('(min-width: 901px)').matches && currentMobileWorkspace) {
      event.preventDefault();
      history.back();
    }
  });

  window.addEventListener('popstate', (event) => {
    if (event.state?.sidebarNavigation) return;
    if (mobileInboxRoot && !matchMedia('(min-width: 901px)').matches) {
      const inboxPath = new URL(workspace?.dataset.inboxUrl || mobileInboxRoot.querySelector('.dq-compose-link')?.href || '/messages', window.location.href);
      const basePath = inboxPath.pathname.replace(/\/start\/?$/, '');
      if (window.location.pathname.replace(/\/$/, '') === basePath.replace(/\/$/, '')) {
        restoreMobileInbox();
        document.title = 'Messages | Dark Quora';
        return;
      }
      if (mobileInboxRoot.isConnected || currentMobileWorkspace?.isConnected) {
        openMobileChat(window.location.href, false).then((loaded) => {
          if (!loaded) window.location.reload();
        });
      }
      return;
    }
    if (!workspace) return;
    const inboxPath = new URL(workspace.dataset.inboxUrl, window.location.href).pathname;
    if (window.location.pathname === inboxPath) { window.location.assign(window.location.href); return; }
    loadConversation(window.location.href, false).then((loaded) => {
      if (!loaded) window.location.reload();
    });
  });

  document.addEventListener('input', (event) => {
    const input = event.target.closest?.('[data-message-input]');
    if (!input) return;
    input.style.height = 'auto';
    input.style.height = `${Math.min(input.scrollHeight, 130)}px`;
  });

  document.addEventListener('submit', (event) => {
    const form = event.target.closest?.('[data-message-composer]');
    if (!form) return;
    if (form.dataset.submitting === 'true') {
      event.preventDefault();
      return;
    }
    form.dataset.submitting = 'true';
    const button = form.querySelector('button[type="submit"]');
    if (button) {
      button.disabled = true;
      button.setAttribute('aria-busy', 'true');
    }
  });
})();
