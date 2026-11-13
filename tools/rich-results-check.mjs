// Reads Google's Rich Results Test verdict for a URL (the page is a JS app, so a plain fetch
// returns nothing useful).
import { chromium } from 'playwright';

const target = process.argv[2];
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1280, height: 1400 } });

await page.goto('https://search.google.com/test/rich-results?url=' + encodeURIComponent(target), { waitUntil: 'domcontentloaded', timeout: 90000 });

// Kick the test if it has not started, then wait for a verdict line.
await page.waitForTimeout(3000);
const testButton = page.getByRole('button', { name: /test url/i });
if (await testButton.count()) {
    await testButton.first().click().catch(() => {});
}

const text = await page.waitForFunction(() => {
    const body = document.body ? document.body.innerText : '';
    return /items? detected|No items detected|Page is eligible|Q&A Page|Valid items|Detected items/i.test(body) ? body : false;
}, null, { timeout: 120000 }).then(h => h.jsonValue()).catch(() => page.evaluate(() => document.body.innerText));

await page.screenshot({ path: 'rich_results.png', fullPage: true });
await browser.close();

const lines = String(text).split('\n').map(l => l.trim()).filter(Boolean);
console.log(lines.filter(l => /detected|eligible|Q&A|QAPage|page|answer|error|valid|item/i.test(l)).slice(0, 25).join('\n'));
