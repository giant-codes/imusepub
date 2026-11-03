(() => {
  const panel = document.querySelector('[data-telegram-proof]');
  if (!panel) return;
  const feedback = panel.querySelector('[data-proof-feedback]');
  const button = panel.querySelector('[data-proof-check]');
  let busy = false;
  let finished = false;
  const check = async () => {
    if (busy || finished || document.hidden) return;
    busy = true;
    button.disabled = true;
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 8000);
    try {
      const url = new URL(panel.dataset.proofStatus, location.href);
      if (url.origin !== location.origin) throw new Error('Invalid connection status address.');
      url.searchParams.set('proof_id', panel.dataset.telegramProof);
      const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store', headers: {Accept: 'application/json'}, signal: controller.signal});
      const data = await response.json().catch(() => null);
      if (!response.ok || !data) throw new Error(data?.error || 'Connection could not be checked. Retry or sign in again.');
      if (data.state === 'connected') {
        const target = new URL(data.url, location.href);
        if (target.origin !== location.origin) throw new Error('Invalid channel address.');
        feedback.textContent = 'Channel verified. ';
        const link = document.createElement('a');
        link.href = target.href;
        link.textContent = 'Open your channel';
        feedback.append(link);
        finished = true;
      } else if (data.state === 'expired') {
        feedback.textContent = 'This message expired. Create a new verification message below.';
        finished = true;
      } else if (data.state === 'unavailable') {
        feedback.textContent = 'This channel is already connected. Existing ownership was preserved; this challenge cannot be reused.';
        finished = true;
      } else {
        feedback.textContent = 'Waiting for your channel post. Check the bot permissions and callback configuration if it has not arrived.';
      }
    } catch (error) {
      feedback.textContent = error.name === 'AbortError' ? 'Checking took too long. Use Check connection to retry.' : error.message;
    } finally {
      clearTimeout(timer);
      busy = false;
      button.disabled = finished;
    }
  };
  button.addEventListener('click', check);
  setInterval(check, 10000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });
})();
