(() => {
    const historyKey = 'dq-marketplace-ad-history-v1';
    const historyLimit = 12;
    // Rotation payloads, emitted once per page instead of inline on every anchor.
    let processSlotsRef = null;
    let slotObserver = null;
    const boot = (adRotations) => {
    let history = [];

    try {
        const stored = JSON.parse(window.localStorage.getItem(historyKey) || '[]');
        if (Array.isArray(stored)) history = stored.filter(value => typeof value === 'string').slice(-historyLimit);
    } catch (_) {
        // Storage can be unavailable in private browsing; the page still avoids repeats.
    }

    const pageCampaigns = new Set();
    const processedLinks = new WeakSet();
    const recordedCampaigns = new Set();
    let previousWasShort = false;

    const isShort = option => Number(option.height) / Math.max(1, Number(option.width)) < 0.18;
    const recordSeenAd = slot => {
        const campaign = slot.dataset.adCampaign;
        if (!campaign || recordedCampaigns.has(campaign)) return;
        recordedCampaigns.add(campaign);
        history = [...history, campaign].slice(-historyLimit);
        try {
            window.localStorage.setItem(historyKey, JSON.stringify(history));
        } catch (_) {}
    };

    const observer = 'IntersectionObserver' in window ? new IntersectionObserver(entries => entries.forEach(entry => {
            if (entry.isIntersecting && entry.intersectionRatio >= 0.5) {
                recordSeenAd(entry.target);
                observer.unobserve(entry.target);
            }
        }), { threshold: 0.5 }) : null;

    const processSlots = slots => {
        slots.sort((a, b) => a === b ? 0 : (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1));
        slots.forEach(slot => {
            const link = Array.from(slot.querySelectorAll('[data-ad-device]')).find(candidate => candidate.getClientRects().length > 0);
            if (!link || processedLinks.has(link)) return;
            processedLinks.add(link);

            let options = [];
            const raw = link.dataset.adOptions || '[]';
            try {
                // `ref:<pool>:<offset>` is the current shape: one shared pool in the page, an
                // offset per slot. A raw array is the older, fully inlined shape.
                if (raw.startsWith('ref:')) {
                    const [ref, offset] = raw.slice(4).split(':');
                    const pool = adRotations[ref] || [];
                    const at = pool.length ? (parseInt(offset, 10) || 0) % pool.length : 0;
                    options = at ? pool.slice(at).concat(pool.slice(0, at)) : pool.slice();
                } else {
                    options = JSON.parse(raw);
                }
            } catch (_) {}
            if (!Array.isArray(options) || !options.length) return;

            const unique = options.filter((option, index) => option && option.campaign
                && options.findIndex(candidate => candidate && candidate.campaign === option.campaign) === index);
            if (!unique.length) return;

            const fresh = unique.filter(option => !pageCampaigns.has(option.campaign));
            const notRecent = fresh.filter(option => !history.includes(option.campaign));
            const candidates = notRecent.length ? notRecent : (fresh.length ? fresh : unique);
            const preferredHeight = candidates.filter(option => !previousWasShort || !isShort(option));
            const selected = (preferredHeight.length ? preferredHeight : candidates)[0];
            const needsHeightBalance = previousWasShort && isShort(selected);

            link.href = selected.destination;
            link.setAttribute('aria-label', `Marketplace promotion: ${selected.name}`);
            const picture = link.querySelector('picture');
            const image = picture && picture.querySelector('[data-ad-image]');
            if (!picture || !image) return;
            picture.style.setProperty('--dq-ad-ratio', `${selected.width} / ${selected.height}`);
            image.src = selected.gif;
            image.alt = selected.alt;
            image.width = selected.width;
            image.height = selected.height;
            const stillSource = picture.querySelector('[data-ad-still]');
            const webpSource = picture.querySelector('[data-ad-webp]');
            if (stillSource) {
                if (selected.still || selected.fallback) stillSource.srcset = selected.still || selected.fallback;
                else stillSource.removeAttribute('srcset');
            }
            if (webpSource) {
                if (selected.webp) webpSource.srcset = selected.webp;
                else webpSource.removeAttribute('srcset');
            }

            pageCampaigns.add(selected.campaign);
            slot.dataset.adCampaign = selected.campaign;
            slot.classList.toggle('dq-marketplace-ad--balanced-height', needsHeightBalance);
            previousWasShort = isShort(selected);
            if (observer) observer.observe(slot);
            else {
            const bounds = slot.getBoundingClientRect();
            if (bounds.bottom > 0 && bounds.top < window.innerHeight) recordSeenAd(slot);
            }
        });
    };

    processSlotsRef = processSlots;

    processSlots(Array.from(document.querySelectorAll('[data-marketplace-ad]')));
    let resizeTimer;
    window.addEventListener('resize', () => {
        window.clearTimeout(resizeTimer);
        resizeTimer = window.setTimeout(() => processSlots(Array.from(document.querySelectorAll('[data-marketplace-ad]'))), 120);
    });
    new MutationObserver(records => {
        const added = [];
        records.forEach(record => record.addedNodes.forEach(node => {
            if (!(node instanceof Element)) return;
            if (node.matches('[data-marketplace-ad]')) added.push(node);
            added.push(...node.querySelectorAll('[data-marketplace-ad]'));
        }));
        if (added.length) processSlots([...new Set(added)]);
    }).observe(document.body, { childList: true, subtree: true });
    };

    // The pools are fetched now, not inlined; an empty registry leaves the server-picked creative.
    // Re-arming only happens when the destination carries a different pool URL.
    let rotationsUrl = '';
    const rotations = {};
    let armed = false;

    const arm = () => {
        const url = document.querySelector('[data-ad-rotations-url]')?.dataset.adRotationsUrl || '';
        if (armed && url === rotationsUrl) return;
        if (!url) {
            if (!armed) { armed = true; boot(rotations); }
            return;
        }
        rotationsUrl = url;
        const started = armed;
        armed = true;
        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then((response) => response.ok ? response.json() : {})
            .then((payload) => {
                Object.assign(rotations, payload || {});
                if (started) processSlotsRef?.([...document.querySelectorAll('[data-marketplace-ad]')]);
                else boot(rotations);
            })
            .catch(() => { if (!started) boot(rotations); });
    };

    document.addEventListener('dq:arm-ad-rotations', arm);
    arm();
})();
