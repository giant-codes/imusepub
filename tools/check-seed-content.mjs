import { normaliseTitle, buildBody, buildAnswers, likePlan } from '../seed/voice.mjs';
import fs from 'node:fs';
const d = JSON.parse(fs.readFileSync(new URL('../data/discussions.json', import.meta.url), 'utf8'));
let bad = 0;
const BANNED = ['comprehensive', 'guide', 'overview', 'delve', 'leverage', 'crucial', 'landscape', 'robust', 'seamless'];
for (const item of d) {
  const t = normaliseTitle(item.title);
  const hits = BANNED.filter((b) => new RegExp(`\\b${b}\\b`, 'i').test(t));
  if (t.length > 110 || hits.length || /[\u2014\u2013]/.test(t)) { bad++; console.log('BAD', item.id, t.length, hits.join(','), '::', t); }
}
console.log('titles checked', d.length, 'bad', bad);
const sample = d[3];
console.log('\n--- sample body (id 4) ---');
console.log(buildBody(sample, 3));
console.log('\n--- sample answers (id 4) ---');
for (const a of buildAnswers(sample, 7)) console.log(`[${a.kind}] (${a.text.split(/\s+/).length}w) ${a.text}\n`);
console.log('plan', likePlan(40, 7).join(','));
const w = d.flatMap((i) => buildAnswers(i, 7).map((a) => a.text.split(/\s+/).length));
console.log('all answers', w.length, 'min', Math.min(...w), 'max', Math.max(...w), 'avg', (w.reduce((a, b) => a + b, 0) / w.length).toFixed(1));
