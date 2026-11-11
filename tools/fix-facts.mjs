import fs from 'node:fs';
const p = new URL('../data/facts.json', import.meta.url);
let s = fs.readFileSync(p, 'utf8');
s = s.replace(/,\s*"__MORE__":\s*\[\]\s*\}\s*$/, '\n}\n');
fs.writeFileSync(p, s);
const j = JSON.parse(fs.readFileSync(p, 'utf8'));
const ids = Object.keys(j);
console.log('keys', ids.length);
let min = 99;
let max = 0;
for (const k of ids) {
  min = Math.min(min, j[k].length);
  max = Math.max(max, j[k].length);
}
console.log('facts per item', min, '..', max);
for (let i = 1; i <= 79; i++) if (!j[String(i)]) console.log('MISSING', i);
