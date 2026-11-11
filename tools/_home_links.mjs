#!/usr/bin/env node
// Print all href values from an HTML dump, plus a de-duplicated slug set.
import fs from 'fs';

const html = fs.readFileSync(process.argv[2], 'utf8');
const hrefs = [...html.matchAll(/href="([^"]+)"/g)].map((m) => m[1]);
const out = [];
out.push('hrefs=' + hrefs.length);
out.push('sample_hrefs:');
out.push(...hrefs.slice(0, 20).map((h) => '  ' + h));
out.push(...hrefs.filter((h) => /fullz|non-vbv/.test(h)).slice(0, 5).map((h) => '  MATCH ' + h));
fs.writeFileSync(process.argv[3] || '_links_out.txt', out.join('\n') + '\n');



