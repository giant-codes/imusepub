(() => {
  'use strict';

  const rotationPlacement = document.querySelector('[data-rotation-placement-select]');
  const rotationPanels = [...document.querySelectorAll('[data-rotation-placement-panel]')];
  const showRotationPanel = () => {
    if (!rotationPlacement) return;
    rotationPanels.forEach((panel) => {
      panel.hidden = panel.dataset.rotationPlacementPanel !== rotationPlacement.value;
    });
  };
  rotationPlacement?.addEventListener('change', showRotationPanel);
  showRotationPanel();

  document.querySelectorAll('[data-ad-upload-form], [data-ad-quick-upload]').forEach((form) => {
    const gifInput = form.querySelector('[data-ad-gif-input]');
    const image = form.querySelector('[data-ad-upload-image]');
    const preview = form.querySelector('[data-ad-upload-preview]');
    const info = form.querySelector('[data-ad-upload-info]');
    let objectUrl = null;
    const placementSelect = form.querySelector('[data-ad-placement-select]');
    if (placementSelect && window.location.hash.startsWith('#placement-')) {
      const keyFromHash = window.location.hash.slice('#placement-'.length);
      if ([...placementSelect.options].some((option) => option.value === keyFromHash)) {
        placementSelect.value = keyFromHash;
      }
    }
    const updatePlacementAction = () => {
      const option = placementSelect?.selectedOptions?.[0];
      if (option?.dataset.uploadUrl) form.action = option.dataset.uploadUrl;
    };
    placementSelect?.addEventListener('change', updatePlacementAction);
    updatePlacementAction();
    gifInput?.addEventListener('change', () => {
      const file = gifInput.files?.[0];
      if (objectUrl) URL.revokeObjectURL(objectUrl);
      objectUrl = null;
      if (!file) {
        preview.hidden = true;
        image.removeAttribute('src');
        return;
      }
      objectUrl = URL.createObjectURL(file);
      image.src = objectUrl;
      preview.hidden = false;
      info.textContent = `${file.name} · ${(file.size / 1024).toFixed(0)} KB`;
    });
  });

  document.querySelectorAll('[data-preview-frame]').forEach((frame) => {
    const creative = frame.closest('.dq-ads-creative');
    creative?.querySelectorAll('[data-preview-width]').forEach((button) => {
      button.addEventListener('click', () => {
        frame.style.setProperty('--dq-preview-width', `${button.dataset.previewWidth}px`);
      });
    });
  });
})();
