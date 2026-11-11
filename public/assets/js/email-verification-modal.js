(() => {
    const modal = document.querySelector('[data-email-verification-modal]');
    if (!modal) return;

    const closeButton = modal.querySelector('[data-email-verification-close]');
    const open = () => {
        modal.hidden = false;
        closeButton?.focus();
    };
    const close = () => {
        modal.hidden = true;
    };

    closeButton?.addEventListener('click', close);
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !modal.hidden) close();
    });

    // Keep the reader on the dashboard until the address is confirmed. If they
    // dismiss the reminder, the next same-site navigation opens it again.
    document.addEventListener('click', event => {
        const link = event.target.closest?.('a[href]');
        if (!link || link.closest('[data-email-verification-modal]') || link.hasAttribute('data-email-verification-allow')) return;
        if (link.target === '_blank' || link.hasAttribute('download')) return;

        let destination;
        try {
            destination = new URL(link.href, window.location.href);
        } catch (_) {
            return;
        }
        if (destination.origin !== window.location.origin) return;
        if (destination.pathname === window.location.pathname && destination.search === window.location.search) return;

        event.preventDefault();
        event.stopImmediatePropagation();
        open();
    }, true);
})();
