#!/usr/bin/env node
// Compare the question links on the local and live homepages.
import fs from 'fs';

function slugs(file) {
  const html = fs.readFileSync(file, 'utf8');
  const set = new Set();
  for (const m of html.matchAll(/href="https?:\/\/[^"]*?\/([a-z0-9][a-z0-9-]{9,})(?:#latest)?"/g)) {
    const s = m[1];
    if (['assets', 'dashboard', 'messages', 'topics', 'dashboard.css'].includes(s)) continue;
    set.add(s);
  }
  return set;
}

const local = slugs(process.argv[2]);
const prod = slugs(process.argv[3]);
const onlyLocal = [...local].filter((s) => !prod.has(s));
const onlyProd = [...prod].filter((s) => !local.has(s));
const shared = [...local].filter((s) => prod.has(s));
const lines = [
  'local_slugs=' + local.size,
  'prod_slugs=' + prod.size,
  'shared=' + shared.length,
  'only_local=' + onlyLocal.length,
  'only_prod=' + onlyProd.length,
  '--- only local ---', ...onlyLocal,
  '--- only prod ---', ...onlyProd,
];
fs.writeFileSync(process.argv[4] || '_cmp.txt', lines.join('\n') + '\n');
