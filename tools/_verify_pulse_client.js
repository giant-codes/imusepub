/* Runs reader-pulse.js against a tiny DOM shim so the flip logic is really exercised.
   node tools/_verify_pulse_client.js */

import fs from 'node:fs';
import vm from 'node:vm';

let pass = 0;
let fail = 0;
const ok = (cond, label) => {
  if (cond) { pass++; console.log('  PASS  ' + label); } else { fail++; console.log('  FAIL  ' + label); }
};

class ClassList {
  constructor() { this.set = new Set(); }
  add(...c) { c.forEach((x) => this.set.add(x)); }
  remove(...c) { c.forEach((x) => this.set.delete(x)); }
  contains(c) { return this.set.has(c); }
}

class El {
  constructor(tag) { this.tagName = tag; this.children = []; this.attrs = {}; this.dataset = {}; this.classList = new ClassList(); this._text = ''; this.offsetWidth = 0; }
  get textContent() { return this._text + this.children.map((c) => c.textContent || '').join(''); }
  set textContent(v) { this._text = String(v); this.children = []; }
  set className(v) { this.classList = new ClassList(); String(v).split(/\s+/).filter(Boolean).forEach((c) => this.classList.add(c)); }
  get className() { return [...this.classList.set].join(' '); }
  append(...nodes) { nodes.forEach((n) => this.children.push(n)); }
  setAttribute(k, v) { this.attrs[k] = String(v); }
  getAttribute(k) { return Object.prototype.hasOwnProperty.call(this.attrs, k) ? this.attrs[k] : null; }
  get firstElementChild() { return this.children.find((c) => c instanceof El) || null; }
  _all(out = []) { for (const c of this.children) { if (c instanceof El) { out.push(c); c._all(out); } } return out; }
  querySelectorAll(sel) {
    const cls = String(sel).replace(/^\./, '');
    return this._all().filter((e) => e.classList.contains(cls));
  }
  querySelector(sel) {
    if (sel === '.dq-typed') { return this._all().find((e) => e.classList.contains('dq-typed')) || null; }
    return this.querySelectorAll(sel)[0] || null;
  }
}

const LINE = '15:04:58 · link established · 6,534 threads indexed · 246 reading now · no paywall';

const body = new El('span');
body.className = 'dq-terminal-body';
body.dataset.typing = '';
body._text = LINE;
body.attrs['aria-label'] = LINE;

const document = {
  readyState: 'complete',
  hidden: false,
  listeners: {},
  createElement: (t) => new El(t),
  createTextNode: (v) => ({ textContent: String(v) }),
  querySelector: (sel) => (sel === '.dq-terminal-body[data-typing]' ? body : null),
  querySelectorAll: () => [],
  addEventListener: (name, fn) => { (document.listeners[name] = document.listeners[name] || []).push(fn); },
  removeEventListener: () => {},
  dispatchEvent: () => {},
};
const intervals = [];
let timeoutFn = null;
let fakeNow = 1750000000000;
const window = {
  setInterval: (fn) => { intervals.push(fn); return intervals.length; },
  clearInterval: () => {},
  setTimeout: (fn) => { timeoutFn = fn; return 2; },
};

vm.runInNewContext(fs.readFileSync('public/assets/js/reader-pulse.js', 'utf8'), {
  document,
  window,
  matchMedia: () => ({ matches: false, addEventListener() {} }),
  CustomEvent: function (n, o) { this.type = n; this.detail = (o || {}).detail; },
  Date: { now: () => fakeNow },
  Math,
});

ok(timeoutFn !== null, 'the module schedules arming after load');

console.log('\n== it waits for the typewriter, then takes only the number ==\n');
document.listeners['dq:typed'] && document.listeners['dq:typed'].forEach((fn) => fn({ detail: { el: body } }));
ok(body.dataset.pulseReady === '1', 'it arms once typing completes');

const clockEl = () => body._all().find((e) => e.classList.contains('dq-clock'));
const pulseEl = () => body._all().find((e) => e.classList.contains('dq-pulse'));
const clockIn = () => (clockEl() ? clockEl().textContent : '');
const digitsIn = () => (pulseEl() ? pulseEl().querySelectorAll('dq-pulse-digit').map((b) => b.textContent).join('') : '');
const dirCount = (cls) => body._all().filter((e) => e.classList.contains(cls)).length;
const flipped = (root, cls) => (root ? root.querySelectorAll('dq-pulse-digit').filter((b) => b.classList.contains(cls)).length : 0);

ok(intervals.length === 2, 'it arms exactly two timers: the clock and the reader count');
ok(!!pulseEl(), 'the reader figure is wrapped in a live element');
ok(digitsIn().length === 3, 'exactly the three digits of the reader figure are wrapped (' + digitsIn().length + ')');
ok(body.textContent.includes('6,534 threads indexed'), 'the thread count is left alone as plain text');
ok(body.textContent.includes(' reading now · no paywall'), 'the rest of the line is preserved verbatim');

console.log('\n== the clock counts up, one second at a time ==\n');
ok(!!clockEl(), 'the time is wrapped too');
ok(clockIn() === '15:04:58', 'it starts from the server-rendered time (' + clockIn() + ')');
ok(clockEl().querySelectorAll('dq-pulse-digit').length === 6, 'six flip boxes, one per clock digit');
ok(clockEl().querySelectorAll('dq-clock-sep').length === 2, 'the two colons stay static');

fakeNow += 1000;
intervals[0]();
ok(clockIn() === '15:04:59', 'the seconds advance (' + clockIn() + ')');
ok(flipped(clockEl(), 'is-up') > 0, 'the seconds flipped upward');
ok(flipped(clockEl(), 'is-down') === 0, 'nothing on the clock flips downward');

fakeNow += 1000;
intervals[0]();
ok(clockIn() === '15:05:00', 'the minute rolls over too (' + clockIn() + ')');
const minuteFlipped = clockEl().querySelectorAll('dq-pulse-digit').slice(3, 5).some((b) => b.classList.contains('is-up'));
ok(minuteFlipped, 'the minute digits flipped upward on the rollover');
ok(flipped(clockEl(), 'is-down') === 0, 'still nothing flips downward');

console.log('\n== the reader figure still flips both ways ==\n');
Math.random = () => 0.999; // always the largest step: +4
const beforeUp = digitsIn();
intervals[1]();
const afterUp = digitsIn();
ok(Number(afterUp) > Number(beforeUp), 'a random step upward raises the figure (' + beforeUp + ' -> ' + afterUp + ')');
ok(flipped(pulseEl(), 'is-up') > 0, 'the changed digits are marked is-up');

Math.random = () => 0; // always the smallest step: -4
const beforeDown = digitsIn();
intervals[1]();
const afterDown = digitsIn();
ok(Number(afterDown) < Number(beforeDown), 'a random step downward lowers it (' + beforeDown + ' -> ' + afterDown + ')');
ok(flipped(pulseEl(), 'is-down') > 0, 'the changed digits are marked is-down');

console.log('\n== it wanders but never escapes the band ==\n');
let lo = 9999;
let hi = 0;
let changed = 0;
let labelOk = true;
const seen = new Set();
for (let i = 0; i < 800; i++) {
  Math.random = () => (i % 2 ? 0.999 : 0);
  intervals[1]();
  const v = Number(digitsIn());
  lo = Math.min(lo, v);
  hi = Math.max(hi, v);
  seen.add(v);
  if (v !== 246) { changed++; }
  if (!/\d+ reading now/.test(body.getAttribute('aria-label') || '')) { labelOk = false; }
}
ok(lo >= 242 && hi <= 250, 'steps stay inside the wander band around 246 (' + lo + '..' + hi + ')');
ok(changed > 350, 'the figure really moves on a tick (' + changed + '/800)');
ok(seen.size > 1, 'it visits more than one value');
ok(labelOk, 'the aria-label keeps tracking the number for screen readers');
ok(/\d{2}:\d{2}:\d{2}/.test(body.getAttribute('aria-label') || ''), 'and the live clock stays in the label too');
console.log('\n' + pass + ' passed, ' + fail + ' failed');
process.exit(fail === 0 ? 0 : 1);
