(function () {
  'use strict';
  const script = document.currentScript;
  const avatar = new URL('images/profile.png', script ? script.src : location.href).href;
  const unavailable = 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" width="640" height="240" viewBox="0 0 640 240"><rect width="640" height="240" rx="12" fill="#102c48"/><path d="M275 68h90v68h-90z M284 126l23-24 17 17 12-12 21 23" fill="none" stroke="#69cfe8" stroke-width="4"/><text x="320" y="178" text-anchor="middle" font-family="Arial,sans-serif" font-size="18" fill="#d6efff">Image is currently unavailable</text></svg>'
  );
  const failed = (image) => {
    if (!(image instanceof HTMLImageElement)) return;
    if (image.dataset.mediaFallback) {
      // A missing default avatar must still leave a visible result, without loops.
      if (image.dataset.mediaFallback === 'true' && image.src === avatar) {
        image.dataset.mediaFallback = 'final';
        image.src = unavailable;
        image.alt = 'Profile image is currently unavailable';
        image.style.objectFit = 'contain';
      }
      return;
    }
    image.dataset.mediaFallback = 'true';
    const isAvatar = /avatar|profile/.test(image.className || '');
    image.src = isAvatar ? avatar : unavailable;
    if (!isAvatar) {
      image.alt = 'Image is currently unavailable';
      image.title = 'The original image could not be loaded. Please try again later.';
      image.style.objectFit = 'contain';
    }
  };
  document.addEventListener('error', (event) => failed(event.target), true);
  const inspect = (root) => {
    const images = root instanceof HTMLImageElement ? [root] : (root.querySelectorAll ? root.querySelectorAll('img') : []);
    images.forEach((image) => {
      if (image.complete && !image.naturalWidth) failed(image);
    });
  };
  inspect(document);
  new MutationObserver((records) => records.forEach((record) => record.addedNodes.forEach(inspect)))
    .observe(document.body, {childList: true, subtree: true});
}());
