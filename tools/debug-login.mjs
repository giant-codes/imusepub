import { chromium } from 'playwright';
const BASE = process.env.DARKQUORA_BASE || 'https://darkquora.com';
const b = await chromium.launch({ headless: true });
const c = await b.newContext();
const r1 = await c.request.get(BASE + '/login');
const html = await r1.text();
const token = (html.match(/name="csrf-token" content="([^"]+)"/) || [])[1];
console.log('login page', r1.status(), 'token', token ? token.slice(0, 12) + '...' : 'NONE');
const r2 = await c.request.post(BASE + '/login', {
  form: { _token: token, email: 'pioneer@yahoo.com', password: 'empknedpcmdc' },
  maxRedirects: 0,
});
console.log('login post', r2.status(), 'location', r2.headers()['location'] || '-');
const r3 = await c.request.get(BASE + '/dashboard', { maxRedirects: 0 });
console.log('dashboard', r3.status(), 'location', r3.headers()['location'] || '-');
if (r3.status() !== 200) {
  const t = await r3.text();
  console.log(t.slice(0, 400));
}
await b.close();
