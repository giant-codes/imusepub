// Layout invariants for the flattened thread page, checked in a real browser.
// Usage: node _layout_check.mjs <url>
import { chromium } from 'playwright';

const url = process.argv[2];
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });

const errors = [];
page.on('pageerror', e => errors.push('pageerror: ' + e.message));
page.on('console', m => { if (m.type() === 'error') errors.push('console: ' + m.text()); });

await page.goto(url, { waitUntil: 'load' });
await page.waitForTimeout(1500);

const report = await page.evaluate(() => {
    const cards = [...document.querySelectorAll('.q-answer-card')];
    const row = (el) => { const r = el.getBoundingClientRect(); return { top: Math.round(r.top), left: Math.round(r.left), h: Math.round(r.height) }; };

    const cardChecks = cards.slice(0, 3).map(card => {
        const author = card.querySelector('.q-author');
        const avatar = card.querySelector('.q-avatar');
        const text = card.querySelector('.q-author-text');
        const body = card.querySelector('.rich-content');
        const actions = card.querySelector('.q-actions');
        const actionTops = actions ? [...actions.children].map(c => row(c).top) : [];
        return {
            cardHeight: row(card).h,
            authorIsLink: author ? author.tagName === 'A' : false,
            avatarLeftOfText: avatar && text ? row(avatar).left < row(text).left : null,
            avatarSameRowAsText: avatar && text ? Math.abs(row(avatar).top - row(text).top) < 20 : null,
            bodyHeight: body ? row(body).h : 0,
            actionsOnOneRow: actionTops.length > 0 ? Math.max(...actionTops) - Math.min(...actionTops) < 6 : null,
            singleRow: card.querySelectorAll(':scope > .q-author').length === 1,
        };
    });

    const ad = document.querySelector('[data-marketplace-ad]');
    const visibleCreative = [...document.querySelectorAll('[data-marketplace-ad] [data-ad-device]')].find(l => l.getClientRects().length > 0) || null;
    const img = visibleCreative ? visibleCreative.querySelector('[data-ad-image]') : null;

    return {
        answerCards: cards.length,
        cards: cardChecks,
        discussionPanels: document.querySelectorAll('[data-answer-discussion]').length,
        ads: document.querySelectorAll('[data-marketplace-ad]').length,
        visibleCreativeAds: document.querySelectorAll('[data-marketplace-ad] [data-ad-device]').length,
        adImageLoaded: img ? img.naturalWidth > 0 && img.getBoundingClientRect().height > 0 : null,
        adAnchorHref: visibleCreative ? (visibleCreative.getAttribute('href') || '').slice(0, 40) : null,
        adOptionRef: visibleCreative ? visibleCreative.getAttribute('data-ad-options') : null,
        paginationLinks: document.querySelectorAll('.pagination a, .pagination span').length,
        docHeight: document.documentElement.scrollHeight,
    };
});

await page.screenshot({ path: 'layout_after.png', fullPage: false });
await browser.close();

console.log(JSON.stringify({ url, report, errors }, null, 1));
