/**
 * Live parts of the landing boot line: the clock and the "reading now" count.
 *
 * The server renders both figures; this keeps them moving so the line reads like a busy terminal.
 * The clock counts up every second — seconds flipping upward, and the minutes and hours flipping
 * upward as they roll over — while the reader count walks randomly up and down. Both start only
 * once typing.js has finished the line, so nothing races the typewriter for the text.
 *
 * Progressive: the full sentence is already in the HTML, so crawlers, no-JS and reduced-motion
 * visitors read a complete and correct line.
 */
(() => {
  'use strict';

  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const TICK_MS = 2000;
  const CLOCK_MS = 1000;
  const BAND = 4;
  const FLOOR = 168;
  const CEILING = 389;
  const DAY = 86400;
  const TIME = /^(\d{2}):(\d{2}):(\d{2})/;
  const NUM = /(\d[\d,]*)( reading now)/;
  const STEPS = [-4, -3, -2, -1, 1, 2, 3, 4];

  let readerTimer = null;
  let clockTimer = null;
  let body = null;
  let host = null;
  let digits = null;
  let clock = null;
  let clockBase = 0; // seconds past midnight, taken from the server once
  let clockAt = 0;   // Date.now() when that figure was captured
  let clockShown = '';
  let value = 0;
  let server = 0;

  const clamp = (n, lo, hi) => Math.max(lo, Math.min(hi, n));
  const pad = (n) => String(n).padStart(2, '0');
  const digitsOf = (text) => text.replace(/\D/g, '');
  const secondsOf = (t) => (Number(t.slice(0, 2)) * 3600) + (Number(t.slice(3, 5)) * 60) + Number(t.slice(6, 8));
  const clockOf = (total) => {
    const t = ((total % DAY) + DAY) % DAY;
    return pad(Math.floor(t / 3600)) + ':' + pad(Math.floor((t % 3600) / 60)) + ':' + pad(t % 60);
  };

  /** Wrap a run of characters: digits become flippable boxes, anything else stays put. */
  const boxes = (text) => {
    const wrap = document.createElement('span');
    [...text].forEach((char) => {
      const box = document.createElement('span');
      if (/\d/.test(char)) {
        box.className = 'dq-pulse-digit';
        const glyph = document.createElement('span');
        glyph.textContent = char;
        box.append(glyph);
      } else {
        box.className = 'dq-clock-sep';
        box.textContent = char;
      }
      wrap.append(box);
    });

    return wrap;
  };

  /** Flip only the digits that actually changed; `up` drives the direction. */
  const setDigits = (container, from, to, up) => {
    const before = digitsOf(from);
    const after = digitsOf(to);
    container.querySelectorAll('.dq-pulse-digit').forEach((box, i) => {
      if (before[i] === after[i]) { return; }
      const glyph = box.firstElementChild;
      if (!glyph) { return; }
      glyph.textContent = after[i];
      box.classList.remove('is-up', 'is-down');
      void box.offsetWidth; // restart the animation even when the direction repeats
      box.classList.add(up ? 'is-up' : 'is-down');
    });
  };

  const syncLabel = () => {
    if (body && host) { body.setAttribute('aria-label', host.textContent); }
  };

  const arm = () => {
    if (!body || body.dataset.pulseReady === '1') { return; }
    host = body.querySelector('.dq-typed') || body;
    const text = host.textContent || '';
    const time = text.match(TIME);
    const num = text.match(NUM);
    if (!num) { return; }

    body.dataset.pulseReady = '1';

    // Build the replacements once, left to right, so commas and separators stay put.
    const parts = [];
    if (time) {
      clock = boxes(time[0]);
      clock.className = 'dq-clock';
      clockShown = time[0];
      clockBase = secondsOf(time[0]);
      clockAt = Date.now();
      parts.push([0, time[0].length, clock]);
    }

    value = parseInt(num[1].replace(/,/g, ''), 10);
    server = value;
    digits = boxes(num[1]);
    digits.className = 'dq-pulse';
    parts.push([num.index, num.index + num[1].length, digits]);

    parts.sort((a, b) => a[0] - b[0]);
    const nodes = [];
    let at = 0;
    parts.forEach(([start, end, node]) => {
      if (start > at) { nodes.push(document.createTextNode(text.slice(at, start))); }
      nodes.push(node);
      at = end;
    });
    if (at < text.length) { nodes.push(document.createTextNode(text.slice(at))); }

    host.textContent = '';
    host.append(...nodes);
    syncLabel();

    if (clock) { clockTimer = window.setInterval(tickClock, CLOCK_MS); }
    readerTimer = window.setInterval(tickReader, TICK_MS);
  };

  /** The clock only ever counts up, so every changed digit flips upward. Driven off Date.now()
   *  rather than a counter, so a throttled background tab still lands on the right time. */
  const tickClock = () => {
    if (!clock) { return; }
    const next = clockOf(clockBase + Math.floor((Date.now() - clockAt) / 1000));
    if (next === clockShown) { return; }
    setDigits(clock, clockShown, next, true);
    clockShown = next;
    syncLabel();
  };

  const tickReader = () => {
    if (document.hidden || !digits) { return; }
    const lo = Math.max(FLOOR, server - BAND);
    const hi = Math.min(CEILING, server + BAND);
    const next = clamp(value + STEPS[Math.floor(Math.random() * STEPS.length)], lo, hi);
    if (next === value) { return; }
    setDigits(digits, String(value), String(next), next > value);
    value = next;
    syncLabel();
  };

  const start = () => {
    const target = document.querySelector('.dq-terminal-body[data-typing]');
    if (!target || target.dataset.pulseReady === '1') { return; }
    if (readerTimer) { window.clearInterval(readerTimer); readerTimer = null; }
    if (clockTimer) { window.clearInterval(clockTimer); clockTimer = null; }
    clock = null;
    digits = null;
    body = target;
    if (reduced.matches || body.dataset.typingDone === '1') { arm(); return; }

    const onTyped = (event) => {
      if (event.detail && event.detail.el !== body) { return; }
      document.removeEventListener('dq:typed', onTyped);
      arm();
    };
    document.addEventListener('dq:typed', onTyped);
    window.setTimeout(arm, 4500); // belt and braces if the signal is ever missed
  };

  // Catch the clock up the moment the tab comes back.
  document.addEventListener('visibilitychange', () => { if (!document.hidden) { tickClock(); } });

  document.addEventListener('dq:content-swapped', start);

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start, { once: true });
  } else {
    start();
  }
})();
