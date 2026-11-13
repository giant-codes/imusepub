// Navigation check for the fetched payloads: thread -> thread -> a page with no ad slot.
// Records the /api/ request count per navigation and the popup element count, so a duplicate
// arm (or an arm on a page that should not fetch) shows up as a number.
// Usage: node tools/payload-navigation-check.mjs <threadA> <threadB> <no-slot-page>
import { chromium } from 'playwright';

const [threadA, threadB, bare] = process.argv.slice(2);

const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });

let bucket = [];
page.on('request', (r) => {
  if (r.url().includes('/api/')) bucket.push(r.url().split('/api/')[1]);
});

const settle = () => page.waitForTimeout(2500);
const settleUrl = async () => {
  let last = page.url();
  for (let i = 0; i < 12; i++) {
    await page.waitForTimeout(400);
    if (page.url() === last) return;
    last = page.url();
  }
};
const snapshot = async () => ({
  url: new URL(page.url()).pathname,
  api: [...bucket],
  popups: await page.locator('[data-community-activity-popup]').count(),
});

const steps = [];

await page.goto(threadA, { waitUntil: 'domcontentloaded', timeout: 60000 });
await settle();
steps.push({ step: 'load thread A', ...(await snapshot()) });

bucket = [];
const related = page.locator('.q-related-list a, a.q-related-more').first();
await Promise.all([page.waitForURL(/darkquora\.com\/(?!can-)[a-z0-9-]{12,}/, { timeout: 30000 }).catch(() => {}), related.click()]);
await page.waitForLoadState('domcontentloaded').catch(() => {});
await settle();
await settleUrl();
steps.push({ step: 'click through to thread B', ...(await snapshot()) });

bucket = [];
const bareLink = page.locator(`a[href="${bare}"]`).first();
if (await bareLink.count()) {
  await bareLink.click();
  await page.waitForLoadState('domcontentloaded').catch(() => {});
} else {
  await page.goto(bare, { waitUntil: 'domcontentloaded', timeout: 60000 });
}
await settle();
await settleUrl();
steps.push({ step: 'load no-slot page', ...(await snapshot()) });

await page.screenshot({ path: 'payload-navigation.png' });
await browser.close();

console.log(JSON.stringify(steps, null, 1));
