const loadDiscussion = async (panel) => {
  if (panel.dataset.loaded || panel.dataset.loading) return;
  // The panel is also the content node now (one element per answer instead of a wrapper plus
  // an inner target), so fall back to the panel itself.
  const target = panel.querySelector('[data-discussion-content]') || panel;
  if (!target) return;

  panel.dataset.loading = '1';
  target.setAttribute('aria-busy', 'true');
  try {
    const response = await fetch(panel.dataset.commentsUrl, {
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    });
    if (!response.ok) throw new Error('Replies could not be loaded. Click the comments count to try again.');
    target.innerHTML = await response.text();
    panel.dataset.loaded = '1';
  } catch (error) {
    target.textContent = error.message || 'The connection failed. Click the comments count to retry.';
  } finally {
    delete panel.dataset.loading;
    target.removeAttribute('aria-busy');
  }
};

const warmDiscussion = (link) => {
  const panel = link?.closest('.q-answer-card')?.querySelector('[data-answer-discussion]');
  if (panel) loadDiscussion(panel);
};

document.addEventListener('pointerover', (event) => {
  const link = event.target.closest?.('[data-open-answer-discussion]');
  if (link) warmDiscussion(link);
});

document.addEventListener('focusin', (event) => {
  const link = event.target.closest?.('[data-open-answer-discussion]');
  if (link) warmDiscussion(link);
});

document.addEventListener('click', (event) => {
  const link = event.target.closest?.('[data-open-answer-discussion]');
  if (!link) return;

  const panel = link.closest('.q-answer-card')?.querySelector('[data-answer-discussion]');
  if (!panel) return;

  event.preventDefault();
  panel.hidden = !panel.hidden;
  link.setAttribute('aria-expanded', String(!panel.hidden));
  if (!panel.hidden) loadDiscussion(panel);
});
