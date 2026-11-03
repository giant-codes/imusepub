(() => {
  const form = document.querySelector('[data-qa-composer]');
  if (!form) return;
  let dirty = false, submitting = false, needsTokenRefresh = false;
  const text = form.querySelector('#qa-text');
  const counter = form.querySelector('[data-character-count]');
  const updateCounter = () => { if (counter) counter.textContent = String(Array.from(text.value).length); };
  let richEditor, syncEditor = () => text?.value || '';
  const initial = form.querySelector('template[data-answer-initial]');
  const toolbar = form.querySelector('.q-format-toolbar');
  if (text?.matches('[data-answer-editor]') && initial?.content && toolbar && typeof document.execCommand === 'function') {
    richEditor = document.createElement('div');
    richEditor.id = 'qa-rich-text'; richEditor.className = 'q-rich-editor';
    richEditor.contentEditable = 'true'; richEditor.setAttribute('role', 'textbox');
    richEditor.setAttribute('aria-multiline', 'true'); richEditor.setAttribute('aria-required', 'true');
    richEditor.setAttribute('aria-labelledby', 'qa-text-label'); richEditor.setAttribute('aria-describedby', 'qa-answer-help');
    richEditor.dataset.placeholder = 'Write your answer…'; richEditor.spellcheck = true;
    // This inert template is sanitized by MediaService on the server. Never parse raw draft input as HTML.
    richEditor.append(initial.content.cloneNode(true)); text.before(richEditor);
    text.hidden = true; text.required = false; toolbar.hidden = false;
    form.querySelector('#qa-text-label')?.setAttribute('for', richEditor.id);
    let savedRange;
    const selectedRange = () => {
      const selection = window.getSelection();
      if (!selection?.rangeCount) return null;
      const range = selection.getRangeAt(0);
      return richEditor.contains(range.commonAncestorContainer) ? range : null;
    };
    const rememberSelection = () => { const range = selectedRange(); if (range) savedRange = range.cloneRange(); };
    const restoreSelection = () => {
      richEditor.focus(); const selection = window.getSelection();
      if (!selection) return;
      selection.removeAllRanges();
      if (savedRange && richEditor.contains(savedRange.commonAncestorContainer)) selection.addRange(savedRange);
      else { const range = document.createRange(); range.selectNodeContents(richEditor); range.collapse(false); selection.addRange(range); }
    };
    const safeLink = value => {
      try { const url = new URL(value); return ['https:', 'http:'].includes(url.protocol) && !url.username && !url.password ? url.href : null; } catch { return null; }
    };
    const serialize = () => {
      const copy = richEditor.cloneNode(true);
      const allowed = new Set(['P','BR','STRONG','B','EM','I','U','UL','OL','LI','H2','H3','H4','BLOCKQUOTE','CODE','PRE','A','IMG','VIDEO','SOURCE']);
      const clean = parent => Array.from(parent.childNodes).forEach(node => {
        if (node.nodeType === Node.COMMENT_NODE) { node.remove(); return; }
        if (node.nodeType !== Node.ELEMENT_NODE) return;
        if (['SCRIPT','STYLE','IFRAME','OBJECT','EMBED','SVG','MATH','TEMPLATE'].includes(node.tagName)) { node.remove(); return; }
        clean(node);
        if (node.tagName === 'DIV') { const paragraph = document.createElement('p'); paragraph.append(...node.childNodes); node.replaceWith(paragraph); return; }
        if (!allowed.has(node.tagName)) { node.replaceWith(...node.childNodes); return; }
        const href = node.tagName === 'A' ? safeLink(node.getAttribute('href')) : null;
        const source = ['IMG','VIDEO','SOURCE'].includes(node.tagName) ? node.getAttribute('src') : null;
        const alt = node.tagName === 'IMG' ? node.getAttribute('alt') || '' : '';
        Array.from(node.attributes).forEach(attribute => node.removeAttribute(attribute.name));
        if (href) { node.href = href; node.rel = 'noopener noreferrer'; node.target = '_blank'; }
        if (source) { try { const url = new URL(source, location.href); if (['http:','https:'].includes(url.protocol) && !url.username && !url.password) node.setAttribute('src', source); } catch {} }
        if (node.tagName === 'IMG') { node.alt = alt; node.loading = 'lazy'; }
        if (node.tagName === 'VIDEO') { node.controls = true; node.preload = 'metadata'; }
        if (['IMG','SOURCE'].includes(node.tagName) && !node.hasAttribute('src')) node.remove();
      });
      clean(copy);
      return copy.textContent.trim() || copy.querySelector('img,video') ? copy.innerHTML : '';
    };
    syncEditor = () => { text.value = serialize(); updateCounter(); return text.value; };
    const changed = () => { syncEditor(); dirty = true; richEditor.removeAttribute('aria-invalid'); rememberSelection(); };
    richEditor.addEventListener('input', changed);
    document.addEventListener('selectionchange', rememberSelection);
    richEditor.addEventListener('click', event => { if (event.target.closest('a')) event.preventDefault(); });
    const insertPlainText = value => {
      restoreSelection();
      // Native editing commands preserve the browser's undo history. Only fixed commands and plain text are accepted.
      if (!document.execCommand('insertText', false, value)) {
        const range = selectedRange(); if (!range) return;
        range.deleteContents(); const node = document.createTextNode(value); range.insertNode(node);
        range.setStartAfter(node); range.collapse(true); const selection = window.getSelection(); selection.removeAllRanges(); selection.addRange(range);
      }
      changed();
    };
    richEditor.addEventListener('paste', event => { event.preventDefault(); rememberSelection(); insertPlainText(event.clipboardData?.getData('text/plain') || ''); });
    richEditor.addEventListener('drop', event => { event.preventDefault(); rememberSelection(); const value = event.dataTransfer?.getData('text/plain'); if (value) insertPlainText(value); });
    toolbar.querySelectorAll('[data-format]').forEach(button => {
      button.addEventListener('pointerdown', event => { event.preventDefault(); rememberSelection(); });
      button.addEventListener('click', () => {
        const commands = { strong: 'bold', em: 'italic', list: 'insertUnorderedList', link: 'createLink' };
        const command = commands[button.dataset.format]; if (!command) return;
        restoreSelection();
        if (command === 'createLink') {
          const value = window.prompt('Paste a link', 'https://'); if (value === null) return;
          const url = safeLink(value.trim());
          if (!url) { form.querySelector('[data-composer-status]').textContent = 'Enter a valid HTTP or HTTPS link.'; return; }
          restoreSelection();
          if (selectedRange()?.collapsed) {
            const link = document.createElement('a'); link.href = url; link.textContent = url;
            document.execCommand('insertHTML', false, link.outerHTML);
          } else document.execCommand(command, false, url);
        } else document.execCommand(command, false, null);
        changed();
      });
    });
    form.addEventListener('formdata', event => event.formData.set(text.name, syncEditor()));
    syncEditor();
  }
  updateCounter(); text?.addEventListener('input', updateCounter);
  form.addEventListener('input', event => { if (!event.target.matches('[data-topic-search]')) dirty = true; });
  const topicPicker = form.querySelector('[data-topic-picker]');
  if (topicPicker) {
    const topicSearch = topicPicker.querySelector('[data-topic-search]');
    const topicOptions = topicPicker.querySelector('[data-topic-options]');
    const topicCount = topicPicker.querySelector('[data-topic-count]');
    const selectedTopics = topicPicker.querySelector('[data-topic-selected]');
    const noTopicResults = topicPicker.querySelector('[data-topic-no-results]');
    const topicCheckboxes = Array.from(topicPicker.querySelectorAll('input[name="topic_ids[]"]'));
    const refreshTopics = () => {
      const checked = topicCheckboxes.filter(input => input.checked);
      if (topicCount) topicCount.textContent = `${checked.length} of 3 selected`;
      if (selectedTopics) {
        selectedTopics.replaceChildren();
        if (!checked.length) selectedTopics.textContent = 'No topics selected — General will be used.';
        else checked.forEach(input => {
          const chip = document.createElement('span');
          chip.className = 'q-topic-picker-selected-chip';
          chip.textContent = input.closest('label')?.textContent.trim() || '';
          selectedTopics.append(chip);
        });
      }
      topicCheckboxes.forEach(input => {
        const locked = checked.length >= 3 && !input.checked;
        input.disabled = locked;
        input.closest('label')?.classList.toggle('is-limit-reached', locked);
      });
      const query = topicSearch?.value.trim().toLocaleLowerCase() || '';
      let visible = 0;
      topicOptions?.querySelectorAll('label').forEach(label => {
        const match = label.textContent.trim().toLocaleLowerCase().includes(query);
        label.hidden = !match;
        label.style.display = match ? '' : 'none';
        if (match) visible++;
      });
      if (noTopicResults) noTopicResults.hidden = visible > 0;
    };
    topicPicker.addEventListener('change', event => {
      if (event.target.matches('input[name="topic_ids[]"]')) refreshTopics();
    });
    topicSearch?.addEventListener('input', refreshTopics);
    topicSearch?.addEventListener('search', refreshTopics);
    topicSearch?.addEventListener('keyup', refreshTopics);
    refreshTopics();
  }
  window.addEventListener('beforeunload', event => { if (dirty && !submitting) { event.preventDefault(); event.returnValue = ''; } });
  form.addEventListener('submit', async event => {
    syncEditor();
    const status = form.querySelector('[data-composer-status]');
    if (richEditor && event.submitter?.value === 'publish' && !text.value) {
      event.preventDefault(); richEditor.setAttribute('aria-invalid', 'true'); richEditor.focus();
      if (status) status.textContent = 'Write an answer before publishing.'; return;
    }
    if (!form.querySelector('[name="kind"]') || !window.fetch) { submitting = true; if (status) status.textContent = 'Saving your input…'; return; }
    event.preventDefault(); if (submitting) return; submitting = true;
    const controls = document.querySelectorAll('[form="qa-composer"], #qa-composer button[type="submit"]');
    controls.forEach(button => { button.disabled = true; });
    const intent = event.submitter?.value || 'publish';
    if (status) { status.replaceChildren(); status.textContent = 'Saving your input…'; }
    const abort = new AbortController(), timer = setTimeout(() => abort.abort(), 30000);
    try {
      if (needsTokenRefresh) {
        if (status) status.textContent = 'Refreshing your sign-in session…';
        const root = new URL(form.action, location.href), draftsPath = root.pathname.indexOf('/drafts/');
        if (root.origin !== location.origin || draftsPath < 0) throw new Error('Unable to refresh this session. Your input and files remain here.');
        root.pathname = root.pathname.slice(0, draftsPath + 1); root.search = ''; root.hash = '';
        const refreshed = await fetch(root.href, { method: 'GET', credentials: 'same-origin', cache: 'no-store', redirect: 'error', headers: { Accept: 'text/html' }, signal: abort.signal });
        if (!refreshed.ok) throw new Error('We could not refresh your sign-in session. Your input and files remain here. Please retry when ready.');
        const page = new DOMParser().parseFromString(await refreshed.text(), 'text/html');
        const token = page.querySelector('meta[name="csrf-token"]')?.getAttribute('content')?.trim();
        const field = form.querySelector('[name="_token"]');
        if (!token || !field) throw new Error('We could not refresh your sign-in session. Your input and files remain here. Please retry when ready.');
        field.value = token; needsTokenRefresh = false;
      }
      const data = new FormData(form); data.set('intent', intent);
      if (status) status.textContent = 'Saving your input…';
      const response = await fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value }, signal: abort.signal });
      if (response.status === 401 || response.status === 419) needsTokenRefresh = true;
      const result = await response.json().catch(() => null);
      if (!response.ok || !result) {
        const details = result?.errors ? Object.values(result.errors).flat().join(' ') : '';
        const failure = new Error(details || result?.error || result?.message || 'Your input is still here. Please retry.');
        failure.recovery = result?.login_url || result?.draft_url;
        if (!failure.recovery && response.status === 419) failure.recovery = new URL('../login', form.action).href;
        throw failure;
      }
      dirty = false; window.location.assign(intent === 'preview' ? result.preview_url : result.url);
    } catch (failure) {
      submitting = false;
      if (status) {
        status.replaceChildren(); status.textContent = failure.name === 'AbortError' ? 'The response timed out. Your input and files remain here. Retry unchanged to recover the same operation safely.' : (failure.message || 'Unable to connect. Your input and files remain here. Retry when ready.');
        if (failure.recovery) { try { const url = new URL(failure.recovery, location.href), appRoot = new URL(form.action).pathname.split('/drafts/')[0] + '/'; if (url.origin === location.origin && url.pathname.startsWith(appRoot)) { const link = document.createElement('a'); link.href = url.href; link.target = '_blank'; link.rel = 'noopener'; link.textContent = ' Open recovery in a new tab'; status.append(' ', link); } } catch {} }
      }
      controls.forEach(button => { button.disabled = false; });
    } finally { clearTimeout(timer); }
  });
  const audience = form.querySelector('[data-audience-select]');
  const updateAudience = () => {
    if (!audience) return;
    const publicPost = audience.value === 'public';
    const kind = form.querySelector('[name="kind"]')?.value === 'answer' ? 'answer' : 'question';
    form.querySelector('[data-audience-explanation]').textContent = publicPost ? 'Posting publicly: your displayed name and this ' + kind + ' will be public when you publish.' : 'Posting members only: eligible signed-in members can read this ' + kind + '.';
    form.querySelector('[data-publish-label]').textContent = (kind === 'answer' ? 'Answer' : 'Ask') + (publicPost ? ' — Public' : ' — Members only');
  };
  audience?.addEventListener('change', updateAudience); updateAudience();
  let imageUrl;
  form.querySelector('[data-featured-picker]')?.addEventListener('change', event => {
    const preview = form.querySelector('[data-featured-preview]');
    if (imageUrl) URL.revokeObjectURL(imageUrl);
    const file = event.target.files[0]; preview.hidden = !file;
    if (file) { imageUrl = URL.createObjectURL(file); preview.src = imageUrl; }
  });
})();
