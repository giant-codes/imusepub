(() => {
  'use strict';

  const popup = document.querySelector('[data-community-activity-popup]');
  const boot = (config, popup) => {
  if (!config || !popup || !Array.isArray(config.events) || config.events.length === 0) return;
  const options = config.options || {};
  const seenKey = 'darkQuoraActivityEventKeys';
  const storageKey = 'darkQuoraActivitySoundMuted';
  let seenEvents = [];
  try { seenEvents = JSON.parse(sessionStorage.getItem(seenKey) || '[]'); } catch (_) {}

  // An event already shown this session is skipped — but if the whole pool has been seen,
  // show it again rather than nothing at all (otherwise a page reload looks dead).
  const eligibleEvents = config.events.filter((entry) => entry && entry.key && entry.country && entry.flagUrl);
  const fresh = eligibleEvents.filter((entry) => !seenEvents.includes(entry.key));
  const events = fresh.length ? fresh : eligibleEvents;
  if (events.length === 0) return;

  const link = popup.querySelector('[data-activity-link]');
  const member = popup.querySelector('[data-activity-member]');
  const memberUsername = popup.querySelector('[data-activity-username]');
  const memberCountry = popup.querySelector('[data-activity-country]');
  const memberFrom = popup.querySelector('[data-activity-from]');
  const flag = popup.querySelector('[data-activity-flag]');
  const action = popup.querySelector('[data-activity-action]');
  const actionIcon = popup.querySelector('[data-activity-icon]');
  const title = popup.querySelector('[data-activity-title]');
  const time = popup.querySelector('[data-activity-time]');
  const soundButton = popup.querySelector('[data-activity-sound]');
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');

  // Unmuted by default. Browsers suspend AudioContext until a gesture, so arm it on the
  // first click or keypress rather than only on the speaker toggle.
  let muted = false;
  try { muted = localStorage.getItem(storageKey) === '1'; } catch (_) {}
  let audioContext = null;
  let gestureSeen = false;
  const armAudio = () => {
    if (gestureSeen) return;
    gestureSeen = true;
    try {
      const Ctor = window.AudioContext || window.webkitAudioContext;
      if (Ctor) audioContext = new Ctor();
      if (audioContext && audioContext.state === 'suspended') audioContext.resume();
    } catch (_) {}
  };
  document.addEventListener('click', armAudio, { once: true, capture: true });
  document.addEventListener('keydown', armAudio, { once: true, capture: true });

  const updateSoundControl = () => {
    if (!soundButton) return;
    const icon = soundButton.querySelector('i');
    if (icon) icon.className = muted ? 'bi bi-volume-mute-fill' : 'bi bi-volume-up-fill';
    soundButton.setAttribute('aria-label', muted ? 'Enable notification sound' : 'Mute notification sound');
  };

  /** Two-tone packet blip: short, quiet, unmistakably "something arrived". */
  const playSound = () => {
    if (!options.soundEnabled || muted) return;
    try {
      const Ctor = window.AudioContext || window.webkitAudioContext;
      if (!Ctor) return;
      const context = audioContext || new Ctor();
      audioContext = context;
      if (context.state === 'suspended') context.resume();
      const start = context.currentTime;
      [[680, 0], [1010, 0.075]].forEach(([hz, at]) => {
        const oscillator = context.createOscillator();
        const gain = context.createGain();
        oscillator.type = 'triangle';
        oscillator.frequency.setValueAtTime(hz, start + at);
        gain.gain.setValueAtTime(0.0001, start + at);
        gain.gain.exponentialRampToValueAtTime(0.05, start + at + 0.015);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + at + 0.11);
        oscillator.connect(gain).connect(context.destination);
        oscillator.start(start + at);
        oscillator.stop(start + at + 0.12);
      });
    } catch (_) {}
  };

  const soundAllowed = options.soundEnabled === true;
  if (soundButton) {
    updateSoundControl();
    soundButton.addEventListener('click', (event) => {
      event.preventDefault();
      event.stopPropagation();
      muted = !muted;
      try { localStorage.setItem(storageKey, muted ? '1' : '0'); } catch (_) {}
      updateSoundControl();
      if (!muted) playSound();
    });
  }

  if (!options.showMobile && matchMedia('(max-width: 700px)').matches) return;

  const displayMs = Math.max(4, Number(options.duration || 9)) * 1000;
  // How long it stays away before sliding back in. The hide takes 1s in CSS and the default
  // gap matches it, so the card leaves and returns in one motion. This gap is exact: the
  // next card is queued the moment the current one starts hiding, and nothing extends it.
  const reappearMs = Math.max(0, Math.min(120, Number(options.interval ?? 1))) * 1000;
  let cursor = 0;
  let displayTimer = null;
  let nextTimer = null;
  let initialTimer = null;
  let hovered = false;
  const phoneViewport = matchMedia('(max-width: 767px)');
  const isPhoneMenuOpen = () => phoneViewport.matches && (
    document.body.classList.contains('sidebar-open') ||
    document.body.classList.contains('q-public-menu-open') ||
    Boolean(document.querySelector('.q-mobile-menu[open]'))
  );
  let phoneMenuOpen = isPhoneMenuOpen();
  let paginationNearViewport = false;
  let paginationCheckFrame = 0;

  const samePath = (url) => {
    try { return new URL(url, location.href).pathname === location.pathname; } catch (_) { return false; }
  };

  const setOptional = (el, value) => {
    if (!el) return;
    el.hidden = !value;
    el.textContent = value || '';
  };

  const hide = () => {
    window.clearTimeout(initialTimer);
    window.clearTimeout(displayTimer);
    window.clearTimeout(nextTimer);
    initialTimer = null;
    popup.classList.remove('is-visible');
  };

  /** Queued the instant the current card starts hiding, so the gap never stretches. */
  const scheduleNext = () => {
    window.clearTimeout(nextTimer);
    if (paginationNearViewport) { nextTimer = null; return; }
    nextTimer = window.setTimeout(showNext, reappearMs);
  };

  /** Auto-hide that waits while the card is hovered or focused. */
  const hideAfterDisplay = () => {
    window.clearTimeout(displayTimer);
    displayTimer = window.setTimeout(() => {
      if (hovered) { hideAfterDisplay(); return; }
      popup.classList.remove('is-visible');
      scheduleNext();
    }, displayMs);
  };

  const showEvent = (entry) => {
    if (!entry || !entry.country || !entry.flagUrl || !link || !member || !memberUsername || !action || !time) return;
    link.href = entry.url;
    memberUsername.textContent = entry.username;
    if (memberCountry) memberCountry.textContent = entry.country || '';
    if (memberFrom) memberFrom.hidden = !entry.country;
    if (flag && entry.flagUrl) {
      try {
        const parsed = new URL(entry.flagUrl, location.href);
        // APP_URL may be localhost while the page is opened from a phone over LAN.
        // Country flags are local assets, so request the same path from this device's host.
        if (parsed.pathname.includes('/assets/img/country-flags/')) {
          flag.src = new URL(parsed.pathname + parsed.search, location.origin).href;
          flag.hidden = false;
        }
      } catch (_) {}
    } else if (flag) {
      flag.hidden = true;
    }
    action.textContent = entry.action;
    if (actionIcon) actionIcon.className = 'bi ' + (entry.actionIcon || 'bi-activity');
    setOptional(title, entry.title);
    setOptional(popup.querySelector('[data-activity-topic]'), entry.topic);
    time.textContent = entry.time;
    time.dateTime = entry.datetime;

    popup.classList.add('is-visible');
    seenEvents.push(entry.key);
    try { sessionStorage.setItem(seenKey, JSON.stringify(seenEvents.slice(-80))); } catch (_) {}
    if (options.soundEnabled) playSound();
    hideAfterDisplay();
  };

  function showNext() {
    if (phoneMenuOpen || paginationNearViewport) return;
    if (document.hidden) { nextTimer = window.setTimeout(showNext, reappearMs); return; }
    // Round-robin the pool for as long as the page is open — it never stops.
    let guard = 0;
    let entry = null;
    while (guard < events.length) {
      const candidate = events[cursor % events.length];
      cursor += 1;
      guard += 1;
      // Do not announce the thread the reader is already looking at.
      if (candidate && !(options.skipCurrentPage && samePath(candidate.url))) { entry = candidate; break; }
    }
    if (!entry) entry = events[cursor % events.length];
    if (entry) showEvent(entry);
  }

  const syncPhoneMenu = () => {
    const open = isPhoneMenuOpen();
    if (open === phoneMenuOpen) return;
    phoneMenuOpen = open;
    if (open) hide();
    else scheduleNext();
  };
  const syncPaginationVisibility = () => {
    paginationCheckFrame = 0;
    const near = Array.from(document.querySelectorAll('.q-pagination, .pagination, .member-feed-pagination, .q-answer-invite')).some((element) => {
      if (element.hidden || element.getClientRects().length === 0) return false;
      const bounds = element.getBoundingClientRect();
      if (bounds.width <= 0 || bounds.height <= 0) return false;
      return bounds.top <= window.innerHeight + 260 && bounds.bottom >= -260;
    });
    if (near === paginationNearViewport) return;
    paginationNearViewport = near;
    if (near) hide();
    else if (!phoneMenuOpen) scheduleNext();
  };
  const queuePaginationVisibilityCheck = () => {
    if (paginationCheckFrame) return;
    paginationCheckFrame = window.requestAnimationFrame(syncPaginationVisibility);
  };
  window.addEventListener('scroll', queuePaginationVisibilityCheck, { passive: true });
  window.addEventListener('resize', queuePaginationVisibilityCheck, { passive: true });
  document.addEventListener('dq:content-swapped', queuePaginationVisibilityCheck);
  queuePaginationVisibilityCheck();

  new MutationObserver(syncPhoneMenu).observe(document.body, { attributes: true, attributeFilter: ['class'] });
  document.querySelectorAll('.q-mobile-menu').forEach((menu) => menu.addEventListener('toggle', syncPhoneMenu));
  phoneViewport.addEventListener?.('change', syncPhoneMenu);

  popup.addEventListener('mouseenter', () => { hovered = true; window.clearTimeout(displayTimer); });
  popup.addEventListener('mouseleave', () => { hovered = false; hideAfterDisplay(); });
  popup.addEventListener('focusin', () => { hovered = true; window.clearTimeout(displayTimer); });
  popup.addEventListener('focusout', () => { hovered = false; });

  document.addEventListener('click', (event) => {
    if (!popup.classList.contains('is-visible') || popup.contains(event.target)) return;
    hide();
    scheduleNext();
  });

  document.addEventListener('visibilitychange', () => {
    if (document.hidden) { hide(); return; }
    // Resume on the same gap, never a longer one.
    window.clearTimeout(nextTimer);
    nextTimer = window.setTimeout(showNext, reappearMs);
  });

  initialTimer = window.setTimeout(() => {
    initialTimer = null;
    showNext();
  }, Math.max(1, Number(options.initialDelay || 6)) * 1000);
  if (reduced.matches) popup.dataset.reducedMotion = '1';
  };

  // The pool is fetched now, not inlined: the server-rendered card stays as the no-JS fallback.
  // Re-arming keys on the element, so a destination without one simply never fetches.
  const arm = () => {
    const element = document.querySelector('[data-community-activity-popup]');
    const popupUrl = element?.dataset.activityPopupUrl;
    if (!element || !popupUrl) return;
    fetch(popupUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then((response) => response.ok ? response.json() : null)
      .then((payload) => { if (payload) boot(payload, element); })
      .catch(() => {});
  };

  arm();
  document.addEventListener('dq:arm-activity-popup', arm);
})();
