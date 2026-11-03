(() => {
  'use strict';
  const normalize = (text) => text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase().trim();

  document.querySelectorAll('[data-country-picker]').forEach((picker) => {
    const select = picker.querySelector('[data-country-select]');
    if (!select?.form) return;
    const trigger = picker.querySelector('[data-country-trigger]');
    const ui = picker.querySelector('[data-country-ui]');
    const native = picker.querySelector('[data-country-native]');
    const label = picker.querySelector('[data-country-label]');
    const value = picker.querySelector('[data-country-value]');
    const symbol = picker.querySelector('[data-country-symbol]');
    const error = picker.querySelector('[data-country-error]');
    const panel = picker.querySelector('[data-country-panel]');
    const search = panel.querySelector('[data-country-search]');
    const header = panel.querySelector('[data-country-header]');
    const list = panel.querySelector('[data-country-list]');
    const empty = panel.querySelector('[data-country-empty]');
    const clear = panel.querySelector('[data-country-clear]');
    const status = panel.querySelector('[data-country-status]');
    const placeholder = select.options[0].textContent;
    const countries = [...select.options].filter((option) => option.value).map((option) => ({
      code: option.value, name: option.textContent, flag: option.dataset.flag, key: normalize(option.textContent),
    }));
    const byCode = new Map(countries.map((country) => [country.code, country]));
    let results = countries;
    let active = -1;
    let opened = false;
    let frame = 0;

    const flag = (country, className) => {
      const image = document.createElement('img');
      image.className = className;
      image.alt = '';
      image.width = 34;
      image.height = 25;
      image.loading = 'lazy';
      image.decoding = 'async';
      image.src = country.flag;
      image.addEventListener('error', () => {
        const fallback = document.createElement('span');
        fallback.className = className;
        fallback.textContent = String.fromCodePoint(...[...country.code].map((letter) => 0x1F1E6 + letter.charCodeAt(0) - 65));
        image.replaceWith(fallback);
      }, { once: true });
      return image;
    };

    const rows = new Map(countries.map((country) => {
      const row = document.createElement('div');
      row.className = 'dq-country-option';
      row.id = `${select.id}-option-${country.code}`;
      row.dataset.countryCode = country.code;
      row.setAttribute('role', 'option');
      row.setAttribute('aria-selected', 'false');
      const name = document.createElement('span');
      name.className = 'dq-country-name';
      name.textContent = country.name;
      const check = document.createElement('i');
      check.className = 'bi bi-check-lg dq-country-check';
      check.setAttribute('aria-hidden', 'true');
      row.append(flag(country, 'dq-country-flag'), name, check);
      return [country.code, row];
    }));

    const clearError = () => {
      error.hidden = true;
      error.textContent = '';
      select.removeAttribute('aria-invalid');
      select.removeAttribute('aria-describedby');
      trigger.removeAttribute('aria-invalid');
      trigger.removeAttribute('aria-describedby');
    };

    const sync = () => {
      const country = byCode.get(select.value);
      value.textContent = country?.name || placeholder;
      trigger.classList.toggle('has-value', !!country);
      clear.hidden = !country;
      if (country) {
        symbol.replaceChildren(flag(country, 'dq-country-flag'));
        clearError();
      } else {
        const globe = document.createElement('i');
        globe.className = 'bi bi-globe2';
        symbol.replaceChildren(globe);
      }
      rows.forEach((row, code) => row.setAttribute('aria-selected', String(code === select.value)));
    };

    const setActive = (index, scroll = true) => {
      rows.forEach((row) => row.classList.remove('is-active'));
      active = results.length ? Math.max(0, Math.min(index, results.length - 1)) : -1;
      const row = active >= 0 ? rows.get(results[active].code) : null;
      [trigger, search].forEach((control) => {
        if (row && opened) control.setAttribute('aria-activedescendant', row.id);
        else control.removeAttribute('aria-activedescendant');
      });
      if (row) {
        row.classList.add('is-active');
        if (scroll) {
          const rowTop = row.getBoundingClientRect().top - list.getBoundingClientRect().top + list.scrollTop;
          if (rowTop < list.scrollTop) list.scrollTop = rowTop;
          else if (rowTop + row.offsetHeight > list.scrollTop + list.clientHeight) list.scrollTop = rowTop + row.offsetHeight - list.clientHeight;
        }
      }
    };

    const position = () => {
      if (!opened) return;
      const rect = trigger.getBoundingClientRect();
      const viewport = window.visualViewport;
      const topEdge = viewport?.offsetTop || 0;
      const leftEdge = viewport?.offsetLeft || 0;
      const height = viewport?.height || window.innerHeight;
      const width = viewport?.width || document.documentElement.clientWidth;
      const bottomEdge = topEdge + height;
      const margin = 8;
      const gap = 6;
      const panelWidth = Math.min(rect.width, width - margin * 2);
      panel.style.width = `${panelWidth}px`;
      panel.style.left = `${Math.max(leftEdge + margin, Math.min(rect.left, leftEdge + width - margin - panelWidth))}px`;
      const contentHeight = results.length ? results.length * 48 : empty.offsetHeight;
      const desired = Math.min(420, header.offsetHeight + contentHeight + 10);
      const below = Math.max(0, bottomEdge - Math.max(topEdge, rect.bottom) - margin - gap);
      const above = Math.max(0, Math.min(bottomEdge, rect.top) - topEdge - margin - gap);
      const upward = below < Math.min(desired, 220) && above > below;
      const available = upward ? above : below;
      const floating = available < 150 || rect.bottom < topEdge || rect.top > bottomEdge;
      const maximum = Math.max(0, Math.min(desired, floating ? height - margin * 2 : available));
      panel.style.maxHeight = `${maximum}px`;
      list.style.maxHeight = `${Math.max(0, maximum - header.offsetHeight - 10)}px`;
      const actual = panel.getBoundingClientRect().height;
      const targetTop = floating ? topEdge + margin : (upward ? rect.top - gap - actual : rect.bottom + gap);
      panel.style.top = `${Math.max(topEdge + margin, Math.min(targetTop, bottomEdge - margin - actual))}px`;
      panel.dataset.placement = floating ? 'floating' : (upward ? 'above' : 'below');
    };

    const schedulePosition = () => {
      if (!opened || frame) return;
      frame = requestAnimationFrame(() => { frame = 0; position(); setActive(active); });
    };

    const filter = () => {
      const query = normalize(search.value);
      // ISO matches add results; NE (Niger) must not hide Nepal or Netherlands.
      results = countries
        .filter((country) => !query || country.key.includes(query) || country.code.toLowerCase() === query)
        .map((country) => ({
          country,
          rank: country.key.startsWith(query) ? 0
            : country.code.toLowerCase() === query ? 1
              : country.key.split(/\s+/).some((word) => word.startsWith(query)) ? 2 : 3,
        }))
        .sort((left, right) => left.rank - right.rank)
        .map((match) => match.country);
      if (!query && byCode.has(select.value)) results = [byCode.get(select.value), ...results.filter((country) => country.code !== select.value)];
      list.replaceChildren(...results.map((country) => rows.get(country.code)));
      list.scrollTop = 0;
      empty.hidden = results.length > 0;
      status.textContent = results.length === 1 ? '1 country available.' : `${results.length} countries available.`;
      position();
      setActive(0);
    };

    const close = (restoreFocus = false) => {
      opened = false;
      panel.hidden = true;
      trigger.setAttribute('aria-expanded', 'false');
      search.setAttribute('aria-expanded', 'false');
      trigger.removeAttribute('aria-activedescendant');
      search.removeAttribute('aria-activedescendant');
      if (restoreFocus) trigger.focus({ preventScroll: true });
    };

    const open = (initialQuery = '', last = false) => {
      document.dispatchEvent(new CustomEvent('dq:country-open', { detail: picker }));
      opened = true;
      panel.hidden = false;
      trigger.setAttribute('aria-expanded', 'true');
      search.setAttribute('aria-expanded', 'true');
      search.value = initialQuery;
      filter();
      if (last && !select.value) setActive(results.length - 1);
      search.focus({ preventScroll: true });
    };

    const choose = (code) => {
      select.value = code;
      select.dispatchEvent(new Event('input', { bubbles: true }));
      select.dispatchEvent(new Event('change', { bubbles: true }));
      close(true);
    };

    const leave = (backward = false) => {
      close();
      if (backward) { trigger.focus({ preventScroll: true }); return; }
      const controls = [...select.form.querySelectorAll('a[href],button,input,select,textarea,[tabindex]')]
        .filter((control) => !control.disabled && control.tabIndex >= 0 && control.getClientRects().length > 0);
      const next = controls[controls.indexOf(trigger) + 1];
      (next || trigger).focus();
    };

    trigger.addEventListener('click', () => opened ? close(true) : open());
    trigger.addEventListener('keydown', (event) => {
      if (['Enter', ' ', 'ArrowDown', 'ArrowUp'].includes(event.key)) {
        event.preventDefault();
        open('', event.key === 'ArrowUp');
      } else if (event.key === 'Escape') close(true);
      else if (['Delete', 'Backspace'].includes(event.key) && select.value) { event.preventDefault(); choose(''); }
      else if (event.key.length === 1 && !event.ctrlKey && !event.metaKey && !event.altKey) { event.preventDefault(); open(event.key); }
    });
    search.addEventListener('input', filter);
    search.addEventListener('keydown', (event) => {
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        setActive(active + (event.key === 'ArrowDown' ? 1 : -1));
      } else if ((event.key === 'Home' || event.key === 'End') && !search.value) {
        event.preventDefault(); setActive(event.key === 'Home' ? 0 : results.length - 1);
      } else if (event.key === 'Enter') {
        event.preventDefault(); if (active >= 0) choose(results[active].code);
      } else if (event.key === 'Escape') {
        event.preventDefault(); close(true);
      } else if (event.key === 'Tab' && (event.shiftKey || clear.hidden)) {
        event.preventDefault(); leave(event.shiftKey);
      }
    });
    clear.addEventListener('click', () => choose(''));
    clear.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') { event.preventDefault(); close(true); }
      if (event.key === 'Tab') { event.preventDefault(); event.shiftKey ? search.focus() : leave(); }
    });
    list.addEventListener('pointerdown', (event) => {
      if (event.pointerType === 'mouse' && event.target.closest('[data-country-code]')) event.preventDefault();
    });
    list.addEventListener('click', (event) => {
      const row = event.target.closest('[data-country-code]');
      if (row && byCode.has(row.dataset.countryCode)) choose(row.dataset.countryCode);
    });
    select.addEventListener('change', sync);
    select.addEventListener('invalid', (event) => {
      event.preventDefault();
      error.textContent = 'Please select your country.';
      error.hidden = false;
      trigger.setAttribute('aria-invalid', 'true');
      trigger.setAttribute('aria-describedby', error.id);
      const firstInvalid = [...select.form.elements].find((control) => control.willValidate && !control.validity.valid);
      if (firstInvalid === select) trigger.focus();
    });
    select.form.addEventListener('reset', () => { close(); requestAnimationFrame(sync); });
    document.addEventListener('pointerdown', (event) => {
      if (opened && !picker.contains(event.target) && !panel.contains(event.target)) close();
    });
    document.addEventListener('focusin', (event) => {
      if (opened && !picker.contains(event.target) && !panel.contains(event.target)) close();
    });
    document.addEventListener('dq:country-open', (event) => { if (event.detail !== picker) close(); });
    window.addEventListener('resize', schedulePosition, { passive: true });
    window.addEventListener('scroll', (event) => { if (!(event.target instanceof Node) || !panel.contains(event.target)) schedulePosition(); }, { passive: true, capture: true });
    window.visualViewport?.addEventListener('resize', schedulePosition, { passive: true });
    window.visualViewport?.addEventListener('scroll', schedulePosition, { passive: true });

    // A body-level popover avoids the glass card's clipping and containing block.
    document.body.append(panel);
    native.hidden = true;
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    ui.hidden = false;
    label.htmlFor = trigger.id;
    sync();
  });
})();
