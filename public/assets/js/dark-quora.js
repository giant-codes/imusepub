(() => {
  'use strict';
  const enhancePasswordInputs = () => {
    document.querySelectorAll('input[type="password"]:not([data-password-visibility])').forEach((input) => {
      input.dataset.passwordVisibility = 'ready';
      const wrapper = document.createElement('span');
      wrapper.className = 'password-toggle-wrap';
      input.parentNode.insertBefore(wrapper, input);
      wrapper.append(input);

      const button = document.createElement('button');
      button.className = 'password-visibility-toggle';
      button.type = 'button';
      button.setAttribute('aria-label', 'Show password');
      button.setAttribute('aria-pressed', 'false');
      button.title = 'Show password';
      const eye = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2.1 12s3.6-6.5 9.9-6.5 9.9 6.5 9.9 6.5-3.6 6.5-9.9 6.5S2.1 12 2.1 12Z"></path><circle cx="12" cy="12" r="2.7"></circle></svg>';
      const eyeOff = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 3l18 18M10.6 5.7A10.8 10.8 0 0 1 12 5.5c6.3 0 9.9 6.5 9.9 6.5a17 17 0 0 1-3.1 3.8M6.2 6.7C3.6 8.4 2.1 12 2.1 12s3.6 6.5 9.9 6.5c1 0 1.9-.2 2.7-.5"></path><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"></path></svg>';
      button.innerHTML = eye;
      wrapper.append(button);

      button.addEventListener('click', () => {
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        button.innerHTML = visible ? eyeOff : eye;
        button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
        button.setAttribute('aria-pressed', visible ? 'true' : 'false');
        button.title = visible ? 'Hide password' : 'Show password';
      });
    });
  };
  enhancePasswordInputs();

  const reportLinks = document.querySelectorAll('.q-answer-card .q-report-action[data-report-modal]');
  if (reportLinks.length) {
    const reportDialog = document.createElement('dialog');
    reportDialog.className = 'q-report-dialog';
    reportDialog.setAttribute('aria-label', 'Report content');
    document.body.append(reportDialog);

    const closeReportDialog = () => reportDialog.close();
    reportDialog.addEventListener('click', (event) => {
      if (event.target === reportDialog) closeReportDialog();
    });

    const makeReportForm = (link) => {
      const url = new URL(link.href, window.location.href);
      const targetId = url.searchParams.get('target_id');
      const section = document.createElement('section');
      section.className = 'q-composer q-glass';
      const heading = document.createElement('h1');
      heading.textContent = 'Report content';
      const intro = document.createElement('p');
      intro.textContent = 'Your report is private. It helps the moderation team review this answer; it does not automatically hide anything.';

      const form = document.createElement('form');
      form.className = 'q-composer-form';
      form.method = 'post';
      form.action = url.pathname;
      const addHidden = (name, value) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.append(input);
      };
      addHidden('_token', document.querySelector('meta[name="csrf-token"]')?.content || '');
      addHidden('target_type', 'answer');
      addHidden('target_id', targetId || '');

      const reasonLabel = document.createElement('label');
      reasonLabel.htmlFor = 'report-reason';
      reasonLabel.textContent = 'Reason';
      const reason = document.createElement('select');
      reason.id = 'report-reason';
      reason.name = 'reason';
      reason.required = true;
      [['spam', 'Spam'], ['harassment', 'Harassment'], ['unsafe', 'Unsafe content'], ['misleading', 'Misleading'], ['privacy', 'Privacy concern'], ['other', 'Other']].forEach(([value, label]) => {
        const option = document.createElement('option');
        option.value = value;
        option.textContent = label;
        reason.append(option);
      });

      const noteLabel = document.createElement('label');
      noteLabel.htmlFor = 'report-note';
      noteLabel.textContent = 'Additional information (optional)';
      const note = document.createElement('textarea');
      note.id = 'report-note';
      note.name = 'note';
      note.maxLength = 2000;
      note.rows = 5;
      const submit = document.createElement('button');
      submit.className = 'q-button q-button-primary';
      submit.type = 'submit';
      submit.textContent = 'Send report privately';
      form.append(reasonLabel, reason, noteLabel, note, submit);
      section.append(heading, intro, form);
      return section;
    };

    reportLinks.forEach((link) => {
      link.addEventListener('click', (event) => {
        event.preventDefault();
        const reportSection = makeReportForm(link);
        reportDialog.replaceChildren(reportSection);
        reportDialog.showModal();

        const form = reportSection.querySelector('form');
        form?.addEventListener('submit', async (submitEvent) => {
            submitEvent.preventDefault();
            const submitButton = form.querySelector('[type="submit"]');
            if (submitButton) submitButton.disabled = true;
            const feedback = document.createElement('p');
            feedback.className = 'q-report-feedback';
            feedback.setAttribute('role', 'status');
            form.querySelector('.q-report-feedback')?.remove();

            try {
              const result = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
              });
              const payload = await result.json();
              if (!result.ok) {
                const messages = Object.values(payload.errors || {}).flat();
                throw new Error(messages.join(' ') || payload.message || 'Your report could not be sent.');
              }
              const confirmation = document.createElement('section');
              confirmation.className = 'q-composer q-report-confirmation';
              const heading = document.createElement('h2');
              heading.textContent = 'Report sent';
              const message = document.createElement('p');
              message.textContent = payload.message || 'Your report has been sent privately to the moderation team.';
              confirmation.append(heading, message);
              reportDialog.replaceChildren(confirmation);
              return;
            } catch (error) {
              feedback.textContent = error.message;
              form.prepend(feedback);
              if (submitButton) submitButton.disabled = false;
            }
          });
      });
    });
  }

  document.addEventListener('submit', async (event) => {
    const form = event.target.closest?.('form');
    const button = form?.querySelector('.q-like-action[aria-pressed]');
    if (!button || !/\/(?:questions|answers|comments)\/\d+\/like(?:[?#]|$)/.test(form.action)) return;

    event.preventDefault();
    if (form.dataset.likePending) return;
    const activeInput = form.querySelector('input[name="active"]');
    if (!activeInput) return;

    const wasActive = button.getAttribute('aria-pressed') === 'true';
    const nextActive = !wasActive;
    const label = button.getAttribute('aria-label') || '';
    const countNode = button.querySelector('span:not(.sr-only)');
    const oldCount = countNode ? Number(countNode.textContent.replace(/[^\d-]/g, '')) || 0 : null;
    const heart = button.querySelector('i');
    const setActive = (active) => {
      button.setAttribute('aria-pressed', String(active));
      button.setAttribute('aria-label', label.replace(/^(Like|Unlike)\b/, active ? 'Unlike' : 'Like'));
      if (heart) {
        heart.classList.toggle('bi-heart-fill', active);
        heart.classList.toggle('bi-heart', !active);
      }
      if (countNode && oldCount !== null) countNode.textContent = (oldCount + (active ? 1 : 0) - (wasActive ? 1 : 0)).toLocaleString();
      activeInput.value = active ? '1' : '0';
    };

    form.dataset.likePending = '1';
    button.setAttribute('aria-busy', 'true');
    setActive(nextActive);
    try {
      const response = await fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.message || 'Your like could not be saved.');
      button.setAttribute('aria-pressed', String(Boolean(result.active)));
      button.setAttribute('aria-label', label.replace(/^(Like|Unlike)\b/, result.active ? 'Unlike' : 'Like'));
      activeInput.value = result.active ? '0' : '1';
      if (heart) {
        heart.classList.toggle('bi-heart-fill', Boolean(result.active));
        heart.classList.toggle('bi-heart', !result.active);
      }
      if (countNode && Number.isFinite(Number(result.count))) countNode.textContent = Number(result.count).toLocaleString();
    } catch (error) {
      setActive(wasActive);
      const status = form.closest('article')?.querySelector('[data-like-status]') || document.createElement('span');
      status.className = 'sr-only';
      status.dataset.likeStatus = '1';
      status.setAttribute('role', 'status');
      status.textContent = error.message || 'Your like could not be saved.';
      if (!status.isConnected) form.closest('article')?.append(status);
    } finally {
      delete form.dataset.likePending;
      button.removeAttribute('aria-busy');
    }
  });

  // Keep follow controls responsive across profile, topic, question, and idea pages.
  // The form still posts to the existing endpoint; only the navigation is replaced
  // by fetch so the button can update immediately without reloading the page.
  document.addEventListener('submit', async (event) => {
    const form = event.target.closest?.('form');
    if (!form || form.method.toLowerCase() !== 'post') return;
    const actionPath = new URL(form.action, window.location.href).pathname.replace(/\/+$/, '');
    if (!/(?:\/people\/\d+\/follow|\/topics\/\d+\/follow|\/(?:questions|ideas)_follow|\/(?:questions|ideas)_unfollow)$/.test(actionPath)) return;

    const button = form.querySelector('button[type="submit"],button:not([type])');
    if (!button || form.dataset.followPending === '1') return;
    event.preventDefault();

    const previousText = button.textContent.trim();
    const wasFollowing = button.getAttribute('aria-pressed') === 'true' || /^following\b/i.test(previousText);
    const requestedState = !wasFollowing;
    const topicFollow = /\/topics\/\d+\/follow$/.test(actionPath);
    const ideaFollow = /\/ideas_(?:follow|unfollow)$/.test(actionPath);
    const idleLabel = button.dataset.followLabel || (topicFollow ? 'Follow topic' : (ideaFollow ? 'Follow author' : 'Follow'));
    const setButton = (following) => {
      button.textContent = following ? 'Following' : idleLabel;
      button.setAttribute('aria-pressed', String(following));
      if (button.hasAttribute('aria-label')) button.setAttribute('aria-label', following ? 'Following' : idleLabel);
      if (button.hasAttribute('title')) button.setAttribute('title', following ? 'Following' : idleLabel);
    };
    const activeInput = form.querySelector('input[name="active"]');
    const previousAction = form.action;
    const questionFollow = /\/questions_(?:follow|unfollow)$/.test(actionPath);
    const switchAction = (following) => {
      if (!questionFollow && !ideaFollow) return;
      const url = new URL(form.action, window.location.href);
      url.pathname = url.pathname.replace(/_(?:un)?follow$/, following ? '_follow' : '_unfollow');
      form.action = url.toString();
    };

    form.dataset.followPending = '1';
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    setButton(requestedState);
    if (activeInput) activeInput.value = requestedState ? '1' : '0';
    switchAction(requestedState);
    form.querySelector('[data-follow-status]')?.remove();

    try {
      const response = await fetch(previousAction, {
        method: 'POST',
        body: new FormData(form),
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      });
      if (!response.ok) {
        let message = 'Your follow could not be saved. Please try again.';
        try {
          const payload = await response.json();
          message = payload.message || Object.values(payload.errors || {}).flat().join(' ') || message;
        } catch (_) { /* A non-JSON error page still gets the generic message. */ }
        throw new Error(message);
      }

      let confirmedState = requestedState;
      if (response.headers.get('content-type')?.includes('application/json')) {
        const payload = await response.json();
        if (typeof payload.active === 'boolean') confirmedState = payload.active;
      }
      setButton(confirmedState);
      if (activeInput) activeInput.value = confirmedState ? '0' : '1';
      switchAction(confirmedState);
    } catch (error) {
      setButton(wasFollowing);
      if (activeInput) activeInput.value = wasFollowing ? '0' : '1';
      form.action = previousAction;
      const status = document.createElement('span');
      status.className = 'sr-only';
      status.dataset.followStatus = '1';
      status.setAttribute('role', 'status');
      status.textContent = error.message || 'Your follow could not be saved.';
      form.append(status);
    } finally {
      delete form.dataset.followPending;
      button.disabled = false;
      button.removeAttribute('aria-busy');
    }
  });

  const hubTopThreads = document.querySelector('.q-topic-hub .q-feed-heading .q-hub-top');
  if (hubTopThreads) {
    const closeHubTopThreads = () => {
      if (!hubTopThreads.open) return;
      hubTopThreads.open = false;
      hubTopThreads.querySelector('summary')?.focus();
    };
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') closeHubTopThreads();
    });
    document.addEventListener('click', (event) => {
      if (hubTopThreads.open && !hubTopThreads.contains(event.target)) closeHubTopThreads();
    });
  }

  const canvas = document.querySelector('[data-matrix]');
  const context = canvas?.getContext('2d', { alpha: true });
  if (!canvas || !context) return;

  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const glyphs = '01ABCDEFGHIJKLMNOPQRSTUVWXYZ{}[]<>/\\';
  let width = 0, height = 0, drops = [], frame = 0, raf = 0;

  const resize = () => {
    const bounds = canvas.getBoundingClientRect();
    const ratio = Math.min(devicePixelRatio || 1, innerWidth < 700 ? 1 : 1.5);
    width = bounds.width;
    height = bounds.height;
    canvas.width = Math.round(width * ratio);
    canvas.height = Math.round(height * ratio);
    context.setTransform(ratio, 0, 0, ratio, 0, 0);
    const step = innerWidth < 700 ? 23 : 17;
    drops = Array.from({ length: Math.ceil(width / step) }, () => ({
      // Spread the initial rain through the viewport so the matrix is visible immediately.
      y: Math.random() * height,
      speed: .45 + Math.random() * 1.45,
      length: 5 + Math.random() * 17,
      step,
      bright: Math.random() > .78,
    }));
  };

  const draw = () => {
    if (document.hidden || reduced.matches) { raf = 0; return; }
    if (++frame % 2 === 0) {
      context.clearRect(0, 0, width, height);
      drops.forEach((drop, column) => {
        const x = column * drop.step;
        for (let tail = 0; tail < drop.length; tail++) {
          const y = drop.y - tail * 15;
          if (y < -16 || y > height + 16) continue;
          const alpha = (1 - tail / drop.length) * (drop.bright ? .42 : .23);
          context.fillStyle = tail === 0 ? `rgba(168,255,208,${alpha + .15})` : `rgba(20,232,112,${alpha})`;
          context.font = `${drop.bright ? 13 : 11}px monospace`;
          context.fillText(glyphs[(Math.random() * glyphs.length) | 0], x, y);
        }
        drop.y += drop.speed;
        if (drop.y - drop.length * 15 > height && Math.random() > .985) drop.y = -Math.random() * 200;
      });
    }
    raf = requestAnimationFrame(draw);
  };
  const drawStatic = () => {
    context.clearRect(0, 0, width, height);
    drops.forEach((drop, column) => {
      const x = column * drop.step;
      const start = Math.random() * height;
      for (let tail = 0; tail < Math.min(drop.length, 9); tail++) {
        const y = (start - tail * 15 + height) % height;
        const alpha = (1 - tail / Math.min(drop.length, 9)) * (drop.bright ? .3 : .16);
        context.fillStyle = tail === 0 ? `rgba(168,255,208,${alpha + .1})` : `rgba(20,232,112,${alpha})`;
        context.font = `${drop.bright ? 13 : 11}px monospace`;
        context.fillText(glyphs[(Math.random() * glyphs.length) | 0], x, y);
      }
    });
  };
  const start = () => { if (!raf && !document.hidden && !reduced.matches) raf = requestAnimationFrame(draw); };
  const stop = () => { if (raf) cancelAnimationFrame(raf); raf = 0; };

  resize();
  if (reduced.matches) drawStatic();
  start();
  const resizeBackground = () => { resize(); if (reduced.matches) drawStatic(); };
  addEventListener('resize', resizeBackground, { passive: true });
  window.visualViewport?.addEventListener('resize', resizeBackground, { passive: true });
  document.addEventListener('visibilitychange', () => document.hidden ? stop() : start());
  reduced.addEventListener?.('change', () => { if (reduced.matches) { stop(); drawStatic(); } else start(); });
})();

// Add a localized animated Matrix layer over the landing artwork on all screens.
(() => {
  'use strict';
  const canvas = document.querySelector('[data-hero-matrix]');
  const context = canvas?.getContext('2d', { alpha: true });
  if (!canvas || !context) return;

  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const glyphs = '01ABCDEFGHIJKLMNOPQRSTUVWXYZ{}[]<>/\\';
  let width = 0, height = 0, drops = [], frame = 0, raf = 0, step = 8;

  // Keep the animated glyphs out of the hood and shoulders so the rain sits behind him.
  const behindFigure = (x, y) => {
    const nx = x / width, ny = y / height;
    const hood = ((nx - .69) / .25) ** 2 + ((ny - .3) / .33) ** 2 < 1;
    const shoulders = ((nx - .68) / .47) ** 2 + ((ny - .78) / .31) ** 2 < 1;
    return hood || shoulders;
  };

  const resize = () => {
    const bounds = canvas.getBoundingClientRect();
    const ratio = Math.min(devicePixelRatio || 1, 1.5);
    width = bounds.width;
    height = bounds.height;
    canvas.width = Math.round(width * ratio);
    canvas.height = Math.round(height * ratio);
    context.setTransform(ratio, 0, 0, ratio, 0, 0);
    step = innerWidth < 700 ? 8 : 13;
    drops = Array.from({ length: Math.ceil(width / step) }, () => ({
      y: Math.random() * height,
      speed: 2.2 + Math.random() * 3.6,
      length: 12 + Math.random() * 12,
      bright: Math.random() > .48,
    }));
  };

  const draw = () => {
    if (document.hidden || reduced.matches) { raf = 0; return; }
    if (++frame % 2 === 0) {
      context.clearRect(0, 0, width, height);
      drops.forEach((drop, column) => {
        const x = column * step;
        for (let tail = 0; tail < drop.length; tail++) {
          const y = drop.y - tail * 13;
          if (y < -15 || y > height + 15 || behindFigure(x, y)) continue;
          const alpha = (1 - tail / drop.length) * (drop.bright ? 1 : .9);
          context.fillStyle = tail === 0 ? `rgba(218,255,230,${Math.min(alpha + .1, 1)})` : `rgba(20,255,116,${alpha})`;
          context.font = `700 ${drop.bright ? 15 : 13}px monospace`;
          context.shadowColor = 'rgba(20,255,116,.8)';
          context.shadowBlur = drop.bright ? 6 : 4;
          context.fillText(glyphs[(Math.random() * glyphs.length) | 0], x, y);
        }
        context.shadowBlur = 0;
        drop.y += drop.speed;
        if (drop.y - drop.length * 13 > height) drop.y = -Math.random() * 220;
      });
    }
    raf = requestAnimationFrame(draw);
  };

  const drawStatic = () => {
    context.clearRect(0, 0, width, height);
    drops.forEach((drop, column) => {
      for (let tail = 0; tail < Math.min(drop.length, 8); tail++) {
        const y = (drop.y - tail * 13 + height) % height;
        if (behindFigure(column * step, y)) continue;
        context.fillStyle = `rgba(20,245,116,${(1 - tail / 8) * .28})`;
        context.font = '13px monospace';
        context.fillText(glyphs[(Math.random() * glyphs.length) | 0], column * step, y);
      }
    });
  };
  const start = () => { if (!raf && !document.hidden && !reduced.matches) raf = requestAnimationFrame(draw); };
  const stop = () => { if (raf) cancelAnimationFrame(raf); raf = 0; };

  resize();
  if (reduced.matches) drawStatic();
  start();
  addEventListener('resize', () => { resize(); if (reduced.matches) drawStatic(); else start(); }, { passive: true });
  document.addEventListener('visibilitychange', () => document.hidden ? stop() : start());
  reduced.addEventListener?.('change', () => { if (reduced.matches) { stop(); drawStatic(); } else start(); });
})();
