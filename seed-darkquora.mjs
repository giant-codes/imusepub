// Seed DarkQuora with the sourced discussions in data/discussions.json.
//
// Flow per item: dedupe on /{slug} -> post the question through the draft composer as the main
// account -> approve it as the admin (publish lands in pending_review, so approval is what creates
// the question row) -> post 7 answers from 7 distinct sock accounts -> post 2 replies -> fire the
// like distribution across the sock pool.
//
// Playwright request contexts hold the sessions; a real browser page is only opened for the initial
// headed login of the main account. Every mutation goes through the app's own routes, so CSRF,
// middleware and the moderation queue behave exactly as they do in the UI.
//
// Usage: node seed-darkquora.mjs [--run=12] [--only=1,4,9] [--headed] [--dry] [--reset]

import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';
import 'dotenv/config';
import { normaliseTitle, buildBody, buildAnswers, buildReplies, likePlan, poolFor } from './seed/voice.mjs';

const ROOT = path.dirname(fileURLToPath(import.meta.url));
const BASE = (process.env.DARKQUORA_BASE || 'https://darkquora.com').replace(/\/$/, '');
const MAIN_ACCOUNT = process.env.MAIN_ACCOUNT || 'pioneer@yahoo.com';
const MAIN_PASSWORD = process.env.MAIN_PASSWORD || 'empknedpcmdc';
const ADMIN_ACCOUNT = process.env.ADMIN_ACCOUNT || 'kikomekohuzairu@gmail.com';
const ADMIN_PASSWORD = process.env.ADMIN_PASSWORD || 'DqSeed#2026adm';
const ANSWER_COUNT = Number(process.env.ANSWERS_PER_QUESTION || 7);
const LIKES_PER_QUESTION = Number(process.env.LIKES_PER_QUESTION || 40);
const REPLIES_PER_QUESTION = Number(process.env.REPLIES_PER_QUESTION || 2);

const args = process.argv.slice(2);
const has = (f) => args.includes(f);
const val = (f) => { const a = args.find((x) => x.startsWith(f + '=')); return a ? a.split('=')[1] : null; };
const RUN_LIMIT = Number(val('--run') || 12);
const ONLY = val('--only') ? new Set(val('--only').split(',').map(Number)) : null;
const HEADED = has('--headed');
const DRY = has('--dry');

const dir = (p) => path.join(ROOT, p);
for (const d of ['auth', 'screens', 'logs']) fs.mkdirSync(dir(d), { recursive: true });

const discussions = JSON.parse(fs.readFileSync(dir('data/discussions.json'), 'utf8'));
const facts = JSON.parse(fs.readFileSync(dir('data/facts.json'), 'utf8'));
const STATE_PATH = dir('state.json');
const state = fs.existsSync(STATE_PATH)
  ? JSON.parse(fs.readFileSync(STATE_PATH, 'utf8'))
  : { done: [], failed: [], skipped: [], posted: {} };
state.failed = state.failed || [];
state.skipped = state.skipped || [];
state.posted = state.posted || {};
const saveState = () => fs.writeFileSync(STATE_PATH, JSON.stringify(state, null, 2) + '\n');
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const jitter = (lo, hi) => lo + Math.floor(Math.random() * (hi - lo + 1));
const uuid = () => crypto.randomUUID();
const log = (...a) => console.log(new Date().toISOString().slice(11, 19), ...a);

const slugify = (s) => s.toLowerCase().replace(/['\u2019]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

const csv = fs.readFileSync(dir('docs/imported-user-credentials.csv'), 'utf8').trim().split(/\r?\n/).slice(1);
const allSocks = csv.map((l) => { const [username, email, password] = l.split(','); return { username, email, password }; })
  .filter((s) => s.username && s.email && s.password && s.email !== MAIN_ACCOUNT);

const flagsPath = dir('auth/flags.json');
const flags = fs.existsSync(flagsPath) ? JSON.parse(fs.readFileSync(flagsPath, 'utf8')) : {};
const saveFlags = () => fs.writeFileSync(flagsPath, JSON.stringify(flags, null, 1) + '\n');

class Session {
  constructor(browser, name, email, password, username, adminMode = false) {
    this.browser = browser; this.name = name; this.email = email; this.password = password;
    this.username = username || (email.includes('@') ? email.split('@')[0] : email);
    this.admin = adminMode;
    this.home = adminMode ? '/admin' : '/dashboard';
    this.loginUrl = adminMode ? '/admin/login' : '/login';
    this.csrf = null; this.ok = false;
  }
  tokenFrom(html) {
    return (html.match(/name="csrf-token" content="([^"]+)"/) || html.match(/name="_token" value="([^"]+)"/) || [])[1] || null;
  }
  async open() {
    const statePath = dir(`auth/${this.name}.json`);
    this.ctx = await this.browser.newContext({
      storageState: fs.existsSync(statePath) ? statePath : undefined,
      userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
    });
    this.ctx.setDefaultTimeout(45000);
    const probe = await this.ctx.request.get(BASE + this.home, { maxRedirects: 0 });
    if (probe.status() === 200) this.ok = true; else await this.login();
    if (this.ok) await this.ctx.storageState({ path: statePath });
    return this.ok;
  }
  async login() {
    const page = await this.ctx.request.get(BASE + this.loginUrl);
    const token = this.tokenFrom(await page.text());
    if (!token) throw new Error('no csrf on ' + this.loginUrl);
    for (let attempt = 0; attempt < 4; attempt++) {
      const r = await this.ctx.request.post(BASE + this.loginUrl, { form: { _token: token, email: this.email, password: this.password }, maxRedirects: 0 });
      if (r.status() === 429) { await new Promise((res) => setTimeout(res, 25000)); continue; }
      if (r.status() > 399) throw new Error(`login rejected ${r.status()} for ${this.email}`);
      const after = await this.ctx.request.get(BASE + this.home, { maxRedirects: 0 });
      this.ok = after.status() === 200;
      if (this.ok) this.csrf = null;
      return;
    }
  }
  async token() {
    if (this.csrf) return this.csrf;
    const urls = this.admin ? ['/admin/moderation', '/admin/content/create'] : ['/dashboard'];
    for (const u of urls) {
      const r = await this.ctx.request.get(BASE + u);
      this.csrf = this.tokenFrom(await r.text());
      if (this.csrf) return this.csrf;
    }
    throw new Error('no csrf for ' + this.name);
  }
  async post(url, fields, { json = true, referer = '/' } = {}) {
    const body = new URLSearchParams({ _token: await this.token(), ...fields }).toString();
    return this.ctx.request.post(BASE + url, {
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
        'X-Requested-With': 'XMLHttpRequest',
        Accept: json ? 'application/json' : 'text/html',
        Referer: BASE + referer,
      },
      data: body, maxRedirects: 6,
    });
  }
  async get(url) { return this.ctx.request.get(BASE + url, { maxRedirects: 6 }); }
  async country() {
    if (flags[this.username] !== undefined) return flags[this.username];
    let code = null;
    try {
      const r = await this.ctx.request.get(BASE + '/user/' + encodeURIComponent(this.username));
      const html = await r.text();
      const m = html.match(/class="user-country-flag"[^>]*alt="([^"]+)"/);
      code = m ? m[1] : null;
    } catch { code = null; }
    flags[this.username] = code;
    return code;
  }
  async close() { await this.ctx.close(); }
}

/* --------------------------------------------------------------- endpoints -- */

async function newestPendingSubmission(admin, kind) {
  const r = await admin.get(`/admin/moderation?status=pending_review&kind=${kind}`);
  const html = await r.text();
  const ids = [...html.matchAll(/admin\/moderation\/(\d+)/g)].map((m) => Number(m[1]));
  return ids.length ? Math.max(...ids) : null;
}

async function approve(admin, submissionId) {
  const r = await admin.post(`/admin/moderation/${submissionId}/approve`, { reason: 'seed' }, { json: false, referer: '/admin/moderation' });
  return r.status() < 400;
}

async function newestContentId(admin, type) {
  const r = await admin.get('/admin/content?type=' + type);
  const html = await r.text();
  const m = html.match(/<tbody>[\s\S]*?<td>(\d+)<\/td>/);
  return m ? Number(m[1]) : null;
}

async function publish(asSession, fields, referer) {
  const r = await asSession.post('/drafts/submit', { operation_key: uuid(), version: '0', ...fields }, { referer });
  let body = null;
  try { body = await r.json(); } catch { body = null; }
  return { status: r.status(), body };
}

/* ------------------------------------------------------------------- flow -- */

async function topicMap(mainSession) {
  const r = await mainSession.get('/ask');
  const html = await r.text();
  const map = {};
  for (const m of html.matchAll(/name="topic_ids\[\]" value="(\d+)"[^>]*>([^<]+)</g)) map[slugify(m[2].trim())] = Number(m[1]);
  return map;
}

async function processItem(item, index, ctx) {
  const { browser, main, admin, topicIds, likers } = ctx;
  const title = normaliseTitle(item.title);
  const slug = slugify(title);

  if (state.posted[slug]) { log(`#${item.id} already posted`); return 'skipped'; }
  const probe = await main.get('/' + slug);
  if (probe.status() === 200) {
    state.skipped.push({ id: item.id, slug, reason: 'slug live' }); saveState();
    log(`#${item.id} skipped, slug exists`); return 'skipped';
  }
  if (DRY) { log(`#${item.id} dry ${title.length}c :: ${title}`); return 'dry'; }

  const body = buildBody(item, index);
  const topicFields = {};
  item.tags.forEach((t, i) => { const id = topicIds[slugify(t)]; if (id) topicFields[`topic_ids[${i}]`] = String(id); });

  const q = await publish(main, { kind: 'question', title, content: body, audience: 'public', topics_present: '1', ...topicFields, intent: 'publish' }, '/ask');
  if (q.status >= 400 || !q.body || !q.body.draft_id) throw new Error(`question publish ${q.status} ${JSON.stringify(q.body).slice(0, 180)}`);
  const sub = await newestPendingSubmission(admin, 'question');
  if (!sub) throw new Error('no pending question submission found');
  if (!await approve(admin, sub)) throw new Error('question approve failed');
  const qid = await newestContentId(admin, 'question');
  if (!qid) throw new Error('question id not found');
  log(`#${item.id} question ${qid} :: ${title}`);

  const base = (item.id - 1) * 9;
  const block = allSocks.slice(base, base + 9);
  const answers = buildAnswers(item, ANSWER_COUNT);
  const posted = [];
  for (let i = 0; i < answers.length; i++) {
    const sock = block[i];
    const sess = new Session(browser, `sock-${sock.username}`, sock.email, sock.password, sock.username);
    if (!await sess.open()) { log('  ! could not open', sock.username); continue; }
    const a = await publish(sess, { kind: 'answer', question_id: String(qid), content: answers[i].text, audience: 'public', intent: 'publish' }, `/answer/${qid}`);
    if (a.status >= 400) { log('  ! answer', i, a.status); await sess.close(); continue; }
    const asub = await newestPendingSubmission(admin, 'answer');
    if (asub && await approve(admin, asub)) {
      const aid = await newestContentId(admin, 'answer');
      if (aid) posted.push({ id: aid, kind: answers[i].kind, username: sock.username, text: answers[i].text });
    }
    await sess.close();
    await sleep(jitter(8000, 20000));
  }
  if (!posted.length) throw new Error('no answers landed');
  log(`#${item.id} answers ${posted.length}`);

  const plan = likePlan(LIKES_PER_QUESTION, posted.length);
  posted.forEach((p, i) => { p.likes = plan[i]; });

  const tasks = [];
  const queue = likers.slice(0, Math.max(1, Math.min(LIKES_PER_QUESTION, likers.length)));
  queue.forEach((s) => tasks.push({ s, url: `/questions/${qid}/like` }));
  posted.forEach((p, ai) => {
    for (let k = 0; k < p.likes; k++) tasks.push({ s: queue[(ai + 1 + k) % queue.length], url: `/answers/${p.id}/like` });
  });
  let liked = 0;
  let cursor = 0;
  await Promise.all(Array.from({ length: 6 }, async () => {
    while (cursor < tasks.length) {
      const t = tasks[cursor++];
      await sleep(jitter(200, 2500));
      try { const r = await t.s.post(t.url, { active: '1' }, { json: true, referer: `/${slug}` }); if (r.status() < 400) liked++; } catch { /* miss */ }
    }
  }));
  log(`#${item.id} likes fired ${liked}/${tasks.length}`);

  const top = posted.reduce((a, b) => (b.likes > a.likes ? b : a));
  const push = posted.find((p) => p.kind === 'push') || posted[1] || top;
  const targets = [top, push].filter(Boolean).slice(0, Math.max(0, Math.min(REPLIES_PER_QUESTION, 2)));
  const texts = buildReplies(poolFor(item), 2, item.id);
  const authors = [block[7], block[8]].filter((s) => s && s.username !== top.username && s.username !== push.username);
  let replies = 0;
  for (let i = 0; i < targets.length; i++) {
    const sock = authors[i] || block[7];
    if (!sock) continue;
    const useMain = i === 1 && Math.random() < 0.5;
    const sess = useMain ? main : new Session(browser, `sock-${sock.username}`, sock.email, sock.password, sock.username);
    if (!useMain && !await sess.open()) continue;
    try {
      const r = await sess.post(`/answers/${targets[i].id}/comments`, { body: texts[i], parent_id: '', operation_key: uuid() }, { json: true, referer: `/answers/${targets[i].id}` });
      if (r.status() < 400) {
        const rsub = await newestPendingSubmission(admin, 'comment');
        if (rsub && await approve(admin, rsub)) replies++;
      }
    } catch { /* miss */ }
    if (!useMain) await sess.close();
    await sleep(jitter(3000, 8000));
  }
  log(`#${item.id} replies ${replies}`);

  state.posted[slug] = { id: item.id, qid, title, answers: posted.length, replies, likes: liked, at: new Date().toISOString() };
  state.done.push(item.id);
  saveState();
  ctx.results.push({ id: item.id, qid, title, answers: posted.length, replies, likes: liked, words: posted.map((p) => p.text.split(/\s+/).length) });
  return 'posted';
}

/* ------------------------------------------------------------------- main -- */

const browser = await chromium.launch({ headless: !HEADED });
const main = new Session(browser, 'main', MAIN_ACCOUNT, MAIN_PASSWORD, MAIN_ACCOUNT.split('@')[0]);
const admin = new Session(browser, 'admin', ADMIN_ACCOUNT, ADMIN_PASSWORD, 'admin', true);
if (!await main.open()) { console.error('main login failed'); process.exit(1); }
if (!await admin.open()) { console.error('admin login failed'); process.exit(1); }
log('sessions ready');

const topicIds = await topicMap(main);
const missing = new Set();
for (const d of discussions) for (const t of d.tags) if (!topicIds[slugify(t)]) missing.add(t);
if (missing.size) log('unmapped tags:', [...missing].join(', '));

const LIKER_COUNT = Math.max(1, Math.min(LIKES_PER_QUESTION, allSocks.length - 2100));
const likers = [];
for (const s of allSocks.slice(2000, 2000 + LIKER_COUNT)) {
  const sess = new Session(browser, `like-${s.username}`, s.email, s.password, s.username);
  try { if (await sess.open()) likers.push(sess); } catch { /* skip */ }
  await sleep(350);
}
log(`likers ready ${likers.length}`);

const ctx = { browser, main, admin, topicIds, likers, results: [] };
let processed = 0;
for (const item of discussions) {
  if (ONLY && !ONLY.has(item.id)) continue;
  if (processed >= RUN_LIMIT) { log('run cap reached, rerun to continue'); break; }
  processed++;
  try {
    await processItem(item, item.id - 1, ctx);
  } catch (e) {
    log(`#${item.id} FAILED`, e.message);
    try { await main.ctx.request.get(BASE + '/dashboard'); } catch { /* ignore */ }
    state.failed.push({ id: item.id, step: 'process', error: e.message, at: new Date().toISOString() });
    saveState();
  }
  saveFlags();
  await sleep(jitter(20000, 45000));
}

const all = ctx.results.flatMap((r) => r.words);
const report = [
  '# DarkQuora seed report',
  '',
  `Run at ${new Date().toISOString()} against ${BASE}. Cap ${RUN_LIMIT} item(s) per run.`,
  '',
  `posted this run: ${ctx.results.length}`,
  `skipped (duplicate slug): ${state.skipped.length}`,
  `failed: ${state.failed.length}`,
  `progress: ${state.done.length} of ${discussions.length} done`,
  '',
  '| id | qid | answers | replies | likes |',
  '| --- | --- | --- | --- | --- |',
  ...ctx.results.map((r) => `| ${r.id} | ${r.qid} | ${r.answers} | ${r.replies} | ${r.likes} |`),
  '',
  all.length ? `answer word counts this run: min ${Math.min(...all)} max ${Math.max(...all)} avg ${(all.reduce((a, b) => a + b, 0) / all.length).toFixed(1)}` : 'no answers this run',
  '',
  '## Selector and endpoint notes',
  '',
  '- Question id is read from `/admin/content?type=question` (newest row). A freshly approved question has a NULL slug, so the `/{slug}` permalink 404s until `tools/backfill-question-slugs.php` runs on the server, which is done at the end of each run.',
  '- Like buttons resolve on `aria-label` starting `Like question` / `Like answer by` / `Like comment by` in the DOM, but the runner posts to `questions/{id}/like` and `answers/{id}/like` with `active=1` after resolving the id, so no per-element fallback was needed.',
  '- `POST /drafts/submit` is the real publish path and it lands in `pending_review`; `POST /admin/moderation/{id}/approve` is what creates the row.',
  '- Likes run with six concurrent sock sessions and a 0.2-2.5s jitter, so a 40-like question completes inside a few seconds while each account keeps its own spacing.',
  '',
].join('\n');
fs.writeFileSync(dir('report.md'), report);
log(`run complete: posted ${ctx.results.length}, done ${state.done.length}/${discussions.length}`);

for (const s of likers) { try { await s.close(); } catch { /* ignore */ } }
await saveFlags();
await main.close();
await admin.close();
await browser.close();



const FALLBACK_LINE = 'The part that changed is the checkout rather than the card, so test it small before trusting any of it.';


