(() => {
  const setupInbox = (root) => {
    if (!root || root.dataset.adminInboxReady === '1') return;
    root.dataset.adminInboxReady = '1';
    markSelected(root);
  };

  const markSelected = (root = document) => {
    root.querySelectorAll('[data-admin-conversation-row]').forEach((row) => {
      const selected = new URL(row.href, location.href).pathname === location.pathname;
      row.classList.toggle('is-selected', selected);
      if (selected) row.setAttribute('aria-current', 'page');
      else row.removeAttribute('aria-current');
    });
  };

  const inbox = document.querySelector('[data-admin-inbox]');
  setupInbox(inbox);
  const workspace = document.querySelector('[data-admin-chat-workspace]');

  document.addEventListener('click', async (event) => {
    const button = event.target.closest?.('[data-load-more-conversations]');
    if (!button || button.disabled) return;
    const panel = button.closest('.dq-inbox-panel');
    const list = panel?.querySelector('[data-admin-conversation-list]');
    if (!list) return;
    event.preventDefault();
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    try {
      const url = new URL(button.dataset.loadMoreUrl, location.href);
      url.searchParams.set('page', button.dataset.nextPage || '2');
      const response = await fetch(url, { credentials:'same-origin', cache:'no-store', headers:{ Accept:'text/html', 'X-Requested-With':'XMLHttpRequest' } });
      if (!response.ok) throw new Error('Conversations could not be loaded.');
      const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
      const source = doc.querySelector('[data-admin-conversation-list]');
      if (!source) throw new Error('Conversation list is unavailable.');
      source.querySelectorAll('[data-admin-conversation-row]').forEach((row) => list.append(row));
      list.dataset.conversationPage = source.dataset.conversationPage || button.dataset.nextPage;
      const nextButton = doc.querySelector('[data-load-more-conversations]');
      if (nextButton) button.dataset.nextPage = nextButton.dataset.nextPage;
      else button.remove();
      markSelected(panel);
    } catch (_) {
      button.disabled = false;
    } finally {
      if (button.isConnected) {
        button.disabled = false;
        button.removeAttribute('aria-busy');
      }
    }
  });

  const populateInbox = async () => {
    if (!workspace || workspace.dataset.inboxLoaded === '1' || !matchMedia('(min-width: 901px)').matches) return;
    try {
      const response = await fetch(workspace.dataset.inboxUrl, { credentials:'same-origin', cache:'no-store', headers:{ Accept:'text/html', 'X-Requested-With':'XMLHttpRequest' } });
      if (!response.ok) return;
      const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
      const source = doc.querySelector('[data-admin-inbox] .dq-inbox-panel');
      const current = workspace.querySelector('[data-admin-sidebar]');
      if (!source || !current) return;
      const panel = source.cloneNode(true);
      panel.dataset.adminInbox = '';
      panel.dataset.adminSidebar = '';
      current.replaceWith(panel);
      workspace.dataset.inboxLoaded = '1';
      setupInbox(panel);
    } catch (_) {
      // The active conversation remains available if the inbox pane cannot load.
    }
  };
  populateInbox();
  window.matchMedia('(min-width: 901px)').addEventListener?.('change', (event) => { if (event.matches) populateInbox(); });

  const loadConversation = async (url) => {
    if (!workspace) return false;
    try {
      const response = await fetch(url, { credentials:'same-origin', cache:'no-store', headers:{ Accept:'text/html', 'X-Requested-With':'XMLHttpRequest' } });
      if (!response.ok) return false;
      const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
      const next = doc.querySelector('[data-admin-chat-view]');
      const current = workspace.querySelector('[data-admin-chat-view]');
      if (!next || !current) return false;
      current.replaceWith(next);
      if (doc.title) document.title = doc.title;
      history.pushState({}, '', url);
      markSelected(workspace);
      const thread = next.querySelector('[data-admin-thread]');
      if (thread) thread.scrollTop = thread.scrollHeight;
      return true;
    } catch (_) {
      return false;
    }
  };

  document.addEventListener('click', async (event) => {
    const link = event.target.closest?.('[data-admin-chat-workspace] [data-admin-conversation-row]');
    if (!link || event.defaultPrevented || event.button > 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (!matchMedia('(min-width: 901px)').matches) return;
    event.preventDefault();
    if (!(await loadConversation(link.href))) location.assign(link.href);
  });

  window.addEventListener('popstate', (event) => {
    if (event.state?.sidebarNavigation) return;
    if (!workspace) return;
    const inboxPath = new URL(workspace.dataset.inboxUrl, location.href).pathname;
    if (location.pathname === inboxPath) { location.assign(location.href); return; }
    loadConversation(location.href).then((loaded) => { if (!loaded) location.reload(); });
  });

  document.addEventListener('input', (event) => {
    const input = event.target.closest?.('[data-admin-reply-input]');
    if (!input) return;
    input.style.height = 'auto';
    input.style.height = `${Math.min(input.scrollHeight, 130)}px`;
  });
  document.addEventListener('keydown', (event) => {
    const input = event.target.closest?.('[data-admin-reply-input]');
    if (!input || event.key !== 'Enter' || event.shiftKey || event.isComposing) return;
    const form = input.closest('[data-admin-reply-composer]');
    if (!form || form.dataset.submitting === '1') return;
    event.preventDefault();
    if (typeof form.requestSubmit === 'function') form.requestSubmit();
    else form.querySelector('[type="submit"]')?.click();
  });
  document.addEventListener('submit', (event) => {
    const form = event.target.closest?.('[data-admin-reply-composer]');
    if (!form) return;
    if (form.dataset.submitting === '1') { event.preventDefault(); return; }
    form.dataset.submitting = '1';
    const button = form.querySelector('[type="submit"]');
    if (button) { button.disabled = true; button.setAttribute('aria-busy', 'true'); }
  });
})();
