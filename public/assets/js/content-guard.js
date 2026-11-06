(() => {
  'use strict';

  // Full document writes used by instant navigation can execute this script again.
  window.darkQuoraContentGuard?.destroy();
  const listeners = new AbortController();
  const originalAttributes = new WeakMap();
  const editableSelector = 'input,textarea,select,[contenteditable]:not([contenteditable="false"]),[data-copyable="true"]';
  const mediaSelector = 'img,video,audio,picture,canvas,svg';
  const enabled = () => document.body?.classList.contains('dq-content-protected') === true;
  const elementFor = (node) => node?.nodeType === 1 ? node : node?.parentElement;
  const editable = (node) => elementFor(node)?.closest(editableSelector);
  const block = (event) => { event.preventDefault(); event.stopImmediatePropagation(); };
  const listen = (type, handler) => document.addEventListener(type, handler, { capture: true, signal: listeners.signal });

  function selectionIsEditable(event) {
    const selection = window.getSelection();
    if (selection && !selection.isCollapsed && selection.rangeCount) {
      // Every selected range must fit inside one explicitly editable/copyable region.
      for (let i = 0; i < selection.rangeCount; i++) {
        if (!editable(selection.getRangeAt(i).commonAncestorContainer)) return false;
      }
      return true;
    }
    return Boolean(editable(event.target));
  }

  function protectMedia(element) {
    if (originalAttributes.has(element)) return;
    const attributes = ['draggable', 'controlslist', 'data-dq-media-protected'];
    originalAttributes.set(element, attributes.map((name) => [name, element.getAttribute(name)]));
    element.setAttribute('draggable', 'false');
    element.setAttribute('data-dq-media-protected', 'true');
    if (element.matches('video,audio')) {
      const controls = new Set((element.getAttribute('controlslist') || '').split(/\s+/).filter(Boolean));
      controls.add('nodownload');
      element.setAttribute('controlslist', [...controls].join(' '));
    }
  }

  function protectTree(root) {
    if (!enabled()) return;
    if (root.matches?.(mediaSelector)) protectMedia(root);
    root.querySelectorAll?.(mediaSelector).forEach(protectMedia);
  }

  function sync() {
    if (enabled()) {
      protectTree(document);
    } else {
      document.querySelectorAll('[data-dq-media-protected]').forEach((element) => {
        for (const [name, value] of originalAttributes.get(element) || []) {
          if (value === null) element.removeAttribute(name);
          else element.setAttribute(name, value);
        }
        originalAttributes.delete(element);
      });
    }
  }

  listen('contextmenu', (event) => {
    if (enabled() && !editable(event.target)) block(event);
  });
  for (const type of ['copy', 'cut']) {
    listen(type, (event) => {
      if (enabled() && !selectionIsEditable(event)) block(event);
    });
  }
  listen('selectstart', (event) => {
    if (enabled() && !editable(event.target)) block(event);
  });
  listen('dragstart', (event) => {
    if (enabled() && !editable(event.target)) block(event);
  });
  listen('keydown', (event) => {
    if (!enabled()) return;
    const key = String(event.key || '').toLowerCase();
    const modifier = event.ctrlKey || event.metaKey;
    const inspection = key === 'f12'
      || (modifier && event.shiftKey && ['c', 'i', 'j', 'k'].includes(key))
      || (event.metaKey && event.altKey && ['c', 'i', 'j', 'u'].includes(key))
      || (modifier && ['s', 'u', 'p'].includes(key));
    const copying = modifier && ['a', 'c', 'x'].includes(key) && !selectionIsEditable(event);
    if (inspection || copying) block(event);
  });

  // Stop explicit download links and links that open the displayed media file itself.
  function guardMediaLink(event) {
    if (!enabled()) return;
    const link = elementFor(event.target)?.closest('a[href]');
    if (!link) return;
    const directlyLinkedMedia = [...link.querySelectorAll('img,video,audio,source')]
      .some((media) => link.href === (media.currentSrc || media.src));
    if (link.hasAttribute('download') || directlyLinkedMedia) block(event);
  }
  listen('click', guardMediaLink);
  listen('auxclick', guardMediaLink);
  listen('dq:content-swapped', sync);
  const observer = new MutationObserver((mutations) => {
    if (!enabled()) return;
    for (const mutation of mutations) {
      for (const node of mutation.addedNodes) if (node.nodeType === 1) protectTree(node);
    }
  });
  observer.observe(document.documentElement, { childList: true, subtree: true });
  window.darkQuoraContentGuard = {
    destroy() { listeners.abort(); observer.disconnect(); }
  };
  sync();
})();
