@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
  const error = document.getElementById('ideas-error');
  const showError = failure => window.Quesvi.showStatus(error, failure);
  const requestJson = (url, options = {}) => window.Quesvi.requestJson(url, options);
  document.addEventListener('submit', async event => {
    const form = event.target.closest('[data-idea-like], [data-idea-comment]');
    if (!form) return;
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    if (button?.disabled) return;
    if (button) button.disabled = true;
    form.setAttribute('aria-busy', 'true');
    if (error) error.hidden = true;
    try {
      const data = await requestJson(form.action, {method: 'POST', body: new FormData(form)});
      if (form.matches('[data-idea-like]')) {
        const count = form.querySelector('[data-like-count]');
        if (count) count.textContent = String(data.likes);
        button?.classList.toggle('is-active', Boolean(data.liked));
        button?.setAttribute('aria-pressed', String(Boolean(data.liked)));
      } else {
        const list = document.getElementById('idea-comment-list');
        list?.querySelector('[data-empty-comments]')?.remove();
        if (list && typeof data.html === 'string') list.insertAdjacentHTML('beforeend', data.html);
        document.querySelectorAll('[data-comment-count]').forEach(node => { node.textContent = String(data.comments); });
        const textarea = form.querySelector('textarea');
        if (textarea) textarea.value = '';
      }
    } catch (failure) { showError(failure); }
    finally { if (button) button.disabled = false; form.removeAttribute('aria-busy'); }
  });
  const more = document.getElementById('ideas-more');
  let loading = false;
  more?.addEventListener('click', async event => {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (loading || !more.dataset.nextUrl) return;
    loading = true; more.setAttribute('aria-disabled', 'true'); more.setAttribute('aria-busy', 'true');
    if (error) error.hidden = true;
    try {
      const data = await requestJson(more.dataset.nextUrl);
      const list = document.getElementById('ideas-list');
      if (list && typeof data.html === 'string') {
        const incoming = document.createElement('template'); incoming.innerHTML = data.html;
        incoming.content.querySelectorAll('[data-idea-id]').forEach(card => {
          if (![...list.querySelectorAll('[data-idea-id]')].some(existing => existing.dataset.ideaId === card.dataset.ideaId)) list.append(card);
        });
      }
      more.dataset.page = data.next_page ? String(data.next_page) : '';
      more.dataset.nextUrl = data.next_url || '';
      more.hidden = !data.has_more;
      if (data.next_page) { const fallback = new URL(more.href); fallback.searchParams.set('page', String(data.next_page)); more.href = fallback.href; }
      if (!data.has_more) { const status = document.createElement('a'); status.className = 'q-meta'; status.textContent = 'You have reached the end of these ideas.'; status.tabIndex = -1; more.after(status); status.focus(); }
    } catch (failure) { showError(failure); }
    finally { loading = false; more.removeAttribute('aria-disabled'); more.removeAttribute('aria-busy'); }
  });
});
</script>
@endpush
