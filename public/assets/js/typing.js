/**
 * Typewriter for short labels — hero straplines, the search placeholder, terminal
 * boot lines, dead-end headings.
 *
 * Progressive by design: the phrase is already in the HTML, so crawlers, no-JS and
 * reduced-motion visitors all read the finished sentence. This only takes over when
 * the browser can animate it.
 *
 * Conventions mirror dark-quora.js: IIFE, strict, feature-detected, paused while the
 * tab is hidden, and re-armed after instant-navigation swaps the DOM.
 *
 * Markup:
 *   <em data-typing data-typing-phrases='["First.","Second."]'>First.</em>
 *   <input data-typing data-typing-mode="placeholder" data-typing-phrases='[…]'>
 */
(() => {
  'use strict';

  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const TYPE_MS = 26;
  const DELETE_MS = 13;
  const HOLD_MS = 5200;
  const GAP_MS = 360;
  const CARET = '\u258c'; // ▌ for placeholder mode, which cannot hold an element

  const wait = (ms) => new Promise((resolve) => window.setTimeout(resolve, ms));
  const phrases = (el) => {
    try {
      const list = JSON.parse(el.dataset.typingPhrases || '[]');

      return Array.isArray(list) ? list.filter((p) => typeof p === 'string' && p.trim() !== '') : [];
    } catch (_) {
      return [];
    }
  };

  const terminalSegments = (text) => {
    const time = text.match(/^(\d{2}:\d{2}:\d{2})/);
    const readers = text.match(/(\d[\d,]*)( reading now)/);
    if (!time || !readers) return null;

    const colored = [
      { start: time.index, end: time.index + time[0].length, className: 'dq-clock' },
      { start: readers.index, end: readers.index + readers[1].length, className: 'dq-pulse' },
    ].sort((a, b) => a.start - b.start);
    const segments = [];
    let offset = 0;
    colored.forEach((part) => {
      if (part.start > offset) segments.push({ start: offset, end: part.start, className: 'dq-typed-fragment' });
      segments.push(part);
      offset = part.end;
    });
    if (offset < text.length) segments.push({ start: offset, end: text.length, className: 'dq-typed-fragment' });

    return segments;
  };

  const typeInto = async (el, text, i, per) => {
    const terminal = el.closest('.dq-terminal-body') ? terminalSegments(text) : null;
    if (terminal) {
      const segments = terminal.map((part) => {
        const node = document.createElement('span');
        node.className = part.className;
        return { ...part, node };
      });
      el.textContent = '';
      el.append(...segments.map((part) => part.node));
      for (let index = i; index < text.length; index += 1) {
        const part = segments.find((candidate) => index >= candidate.start && index < candidate.end);
        if (part) part.node.textContent += text[index];
        await wait(per);
      }

      return;
    }

    for (; i < text.length; i += 1) {
      el.textContent = text.slice(0, i + 1);
      await wait(per);
    }
  };

  const runText = async (el, list, startDelay) => {
    const caret = document.createElement('i');
    caret.className = 'dq-caret';
    caret.setAttribute('aria-hidden', 'true');

    const typed = document.createElement('span');
    typed.className = 'dq-typed';
    el.textContent = '';
    el.append(typed, caret);
    if (!el.getAttribute('aria-label')) el.setAttribute('aria-label', list[0]);

    await wait(startDelay);
    let index = 0;

    while (true) {
      await typeInto(typed, list[index], 0, TYPE_MS);
      // Signal completion so late modules (the live reader counter) can take the text over
      // without racing the typewriter for it.
      el.dataset.typingDone = '1';
      document.dispatchEvent(new CustomEvent('dq:typed', { detail: { el } }));
      await wait(HOLD_MS);
      if (list.length < 2) { return; }
      for (let i = list[index].length; i >= 0; i -= 1) {
        typed.textContent = list[index].slice(0, i);
        await wait(DELETE_MS);
      }
      await wait(GAP_MS);
      index = (index + 1) % list.length;
    }
  };

  const runPlaceholder = async (el, list, startDelay) => {
    const base = el.getAttribute('placeholder') || '';
    await wait(startDelay);
    let index = 0;

    while (true) {
      const phrase = list[index];
      for (let i = 1; i <= phrase.length; i += 1) {
        el.setAttribute('placeholder', phrase.slice(0, i) + CARET);
        await wait(TYPE_MS);
      }
      el.setAttribute('placeholder', phrase);
      await wait(HOLD_MS);
      if (list.length < 2) { return; }
      for (let i = phrase.length; i >= 1; i -= 1) {
        el.setAttribute('placeholder', phrase.slice(0, i) + CARET);
        await wait(DELETE_MS);
      }
      el.setAttribute('placeholder', base);
      await wait(GAP_MS);
      index = (index + 1) % list.length;
    }
  };

  let running = false;

  const start = async () => {
    if (running || reduced.matches) { return; }
    running = true;
    await wait(120);
    if (document.fonts && document.fonts.ready) {
      try { await document.fonts.ready; } catch (_) { /* older browsers */ }
    }

    let delay = 90;
    document.querySelectorAll('[data-typing]:not([data-typing-ready])').forEach(async (el) => {
      el.dataset.typingReady = '1';
      const list = phrases(el);
      if (list.length === 0) { return; }
      const order = Number(el.dataset.typingDelay || delay);
      delay += 260;
      if (list.length === 1 && el.dataset.typingHold !== '1') {
        el.dataset.typingReady = '1';
      }
      if (el.dataset.typingMode === 'placeholder') {
        await runPlaceholder(el, list, order);
      } else {
        await runText(el, list, order);
      }
    });
  };

  // A tab switch mid-animation would otherwise finish typing while unseen.
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) { running = false; }
  });

  document.addEventListener('dq:content-swapped', () => {
    running = false;
    start();
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start, { once: true });
  } else {
    start();
  }
})();
