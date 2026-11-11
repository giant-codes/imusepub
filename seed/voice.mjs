// Voice layer. Titles, bodies, answers and replies are composed here so the seeded threads read
// like the rest of the board: flat, concrete, opener-first, one idea per sentence.
//
// The bodies rotate the twelve openers and six closers from data/voice.md with no repeat until the
// pool is exhausted, and each answer carries at least one concrete fact (a number, a tool, a date)
// from data/facts.json.

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const voiceDir = path.dirname(fileURLToPath(import.meta.url));
const facts = JSON.parse(fs.readFileSync(path.join(voiceDir, '..', 'data', 'facts.json'), 'utf8'));

export const OPENERS = [
  'The basics are clear enough, it is the middle that gets vague.',
  'I have a rough instinct and want it confirmed or knocked down.',
  'Came back to this after a bad week and decided to ask properly.',
  'First post here, though I have been reading the board for a while.',
  'Started on throwaway money so a wrong answer does not cost me much.',
  'Two people gave me opposite answers and both sounded sure of themselves.',
  'It came up in a group chat and nobody could agree, so here we are.',
  'Trying to stop guessing and start writing things down.',
  'Every write up assumes a level of experience I do not have yet.',
  'I would rather hear this from people who actually run it than from a listing.',
  'I can follow the theory, it is the order of things that keeps catching me out.',
  'I have been running this small for a few months and it keeps biting me.',
];

export const CLOSERS = [
  'If you have been through it, the version you actually use beats the version that reads well.',
  'Curious whether the answers match what people are seeing this year.',
  'Happy to be corrected, especially on the parts that changed.',
  'Also interested in the mistakes people made on the way in.',
  'Concrete examples beat general advice here.',
  'Practical answers welcome, theory I can read anywhere.',
];

const THEME_RULES = [
  [/crypto|bitcoin|monero|mixer|usdt|off ramp/i, 'crypto'],
  [/osint|dork|reddit|archive|history|2600|phrack|glossary|beginners|scams/i, 'osint'],
  [/emv|atm|skimming|skimmer|nfc|jackpot|fascia|clone/i, 'hardware'],
  [/kyc|selfie|liveness|biometric|cpn|synthetic|fullz|bank|drop|document|counterfeit|deepfake|dataset/i, 'identity'],
  [/opsec|proxy|ja3|tls|kasada|incident|token|monitoring|ttp|bug bounty|compartment/i, 'opsec'],
  [/agent|labyrinth|cloudflare|rag/i, 'ai'],
  [/market|vendor|escrow|dnm/i, 'crypto'],
];

export const themeOf = (item) => {
  const hay = item.title + ' ' + item.tags.join(' ') + ' ' + item.angle;
  for (const [re, name] of THEME_RULES) if (re.test(hay)) return name;
  return 'method';
};

export const POOLS = {
  method: {
    open: ['It still works, the question is how long the window is.',
      'The method is fine and the merchants moved, which is the bit people never account for.',
      'Nothing in that doc is wrong and half of it is out of date.',
      'Sequencing beats method here and the doc gets the sequence back to front.',
      'It works on a small ticket and falls over on anything the review queue touches.',
      'The part that changed is the checkout, not the card.',
      'The doc overfits to one store and one month.',
      'What kills it is not the method, it is the first attempt being too big.'],
    close: ['Test it small before you trust any of it.',
      'The window is the thing worth tracking, not the success rate.',
      'A second merchant either confirms it or closes it.',
      'Two attempts and you know whether the range is alive.',
      'Keep the notes dated or the whole thing is folklore.',
      'Skip the test and you are guessing at scale.'],
    push: ['Pushback on the premise, the success rate is a story people tell rather than a number anyone measures.',
      'I do not buy that the method replaced anything, it sat alongside what was already there.',
      'The doc treats this as one thing when it is two, and they fail for different reasons.'],
    corr: ['The doc is out of date and the specific change is the checkout handing the decision to the issuer.',
      'Correction, this stopped holding when the approval window got shorter.',
      'That section was true in 2021 and the rail underneath it has moved twice since.'],
    short: 'Half of it is dead and the half that is not is still worth a small test.',
    reply: ['Only if the first attempt stays small, above that it changes.',
      'The window narrowed again this quarter.',
      'Did the same on two merchants, one held and one did not.',
      'Worth adding that the second attempt is the one that gets scored.'],
    mid: ['The order matters more than the settings.',
      'A second run either repeats it or explains it.',
      'Notes from two weeks ago are already suspect.',
      'Nobody tests the second attempt properly.',
      'The merchant moved the checkout, not the rail.',
      'Keep the amount small enough to learn from.'],
  },
  identity: {
    open: ['The document is directionally right and the failure points moved.',
      'It is a matching problem rather than a document problem.',
      'The checks are layered and the doc only describes the first layer.',
      'What decides it is consistency, nothing else.',
      'The number matters far less than the file behind it.',
      'It holds on the first attempt and breaks on the review.',
      'The doc assumes a clean file and most are not clean.',
      'Your own device is the variable nobody writes about.'],
    close: ['Consistency across the fields is what the bank actually checks.',
      'One gap and the whole application is read differently.',
      'Do a small one first, it tells you where the review sits.',
      'The file matters more than the score on it.',
      'Test the address and the device together, not separately.',
      'If the fields agree, the rest follows.'],
    mid: ['The file behind the number is what gets read.',
      'Consistency is the whole test, nothing else moves it.',
      'Bureaus match on two fields, not one.',
      'A gap in the history is read as instability.',
      'The device is the variable nobody writes about.',
      'Do a small one first and watch the review.'],
    push: ['Pushback, the score on the fullz barely moves the decision.',
      'I would argue the document matters least of everything in the chain.',
      'The premise that this is about the number is backwards.'],
    corr: ['That guide predates the change, bureaus now match on name and date of birth as well.',
      'Correction, the cross check moved from application to disbursement.',
      'Out of date section, the device check replaced the number check.'],
    short: 'It matches on the fields agreeing, nothing more clever than that.',
    reply: ['The device is the part people get wrong, not the document.',
      'Does it still hold if the address history has a gap?',
      'Two of the three bureaus behave the same, the third does not.',
      'Gaps in the history are what the review actually reads.'],
  },
  opsec: {
    open: ['The leak is always the same one and the doc never names it.',
      'It holds until you scale it, then the shared parts show.',
      'The stack is fine, the habits are what break.',
      'Consistency inside a profile and total separation between profiles, that is the whole game.',
      'Most of these guides describe the setup and skip the failure mode.',
      'It works if you keep the baseline rebuildable.',
      'The doc is right and it understates how boring this has to be.',
      'Separation is cheap, drift is what costs you.'],
    close: ['Keep one clean baseline you can rebuild in an hour.',
      'Assume the shared layer is what correlates you.',
      'Boring and repetitive beats clever here.',
      'Write down what you changed and when.',
      'The first thing that leaks is the thing you set up last.',
      'Test the separation rather than trusting it.'],
    mid: ['The shared layer is what correlates you.',
      'Boring and repetitive beats clever here.',
      'Rebuild the baseline before you change anything.',
      'Drift is the enemy, not the tooling.',
      'The cookie jar leaks before the fingerprint does.',
      'Write down what changed and when.'],
    push: ['Pushback, the tools matter less than people claim, it is the discipline.',
      'I disagree with the ranking, price is the wrong axis entirely.',
      'The premise that this needs money is wrong.'],
    corr: ['That advice predates WebRTC being on by default, which is the actual leak now.',
      'Correction, the handshake is scored before the request so the old advice misses a step.',
      'Out of date, the fingerprinting moved above the browser.'],
    short: 'It is the shared layer, not the spoofed one, that gets you linked.',
    reply: ['Disable WebRTC or nothing else you do matters.',
      'Same setup and the timezone was what caught me.',
      'Does it hold across two profiles on one machine?',
      'The cookie jar is the one people forget.'],
  },
  crypto: {
    open: ['The privacy argument is real and the cost is the spread.',
      'It trades one trace for a shorter one.',
      'The doc treats this as settled and it is not.',
      'Most of the older analysis is numerically wrong and directionally right.',
      'What it hides and what it does not is the whole conversation.',
      'It works until analytics matures against the specific shape you used.',
      'The accounting is what decides it, not the cryptography.',
      'The tooling has not followed the argument.'],
    close: ['The shape of the amounts is what leaks.',
      'Cost per unit of privacy is the only honest comparison.',
      'Read anything older than the parameter change as history.',
      'Round numbers are a leak on their own.',
      'The first deposit is where the trace stops.',
      'None of it is free, price the spread in.'],
    mid: ['The shape of the amount leaks before the address does.',
      'Timing clustering got good in the last two years.',
      'Round numbers are a leak on their own.',
      'The trace stops at the first deposit and restarts at the withdrawal.',
      'Read anything older than the parameter change as history.',
      'Cost per unit of privacy is the only honest comparison.'],
    push: ['Pushback on calling this private, it shortens a trace rather than removing it.',
      'The premise that the cryptography is the weak part is wrong, the amounts are.',
      'Disagree that it lost on security, it lost on latency.'],
    corr: ['Older paper, the decoy selection changed and the numbers in it no longer apply.',
      'Correction, the parameter moved twice since that was written.',
      'That analysis predates the change and should be read as history.'],
    short: 'It hides the sender and leaves the timing public.',
    reply: ['The amount is the leak, not the address.',
      'Timing clustering got good in the last two years.',
      'Does the swap break the graph on both sides?',
      'Reusing an address undoes most of it.'],
  },
  osint: {
    open: ['The list is a starting point and half of it is dead.',
      'It works until the target uses an alias, then the chain breaks at one link.',
      'The tooling is fine, the scope decision is the real work.',
      'Most of these guides are a link dump with no order to them.',
      'Automation loses on the second pivot, which is the one that matters.',
      'The frozen sources should come before the live ones.',
      'It is a note taking discipline more than a tooling one.',
      'The link that actually joins things is the identifier nobody changes.'],
    close: ['Start with the identifier that survives a rename.',
      'Write down what failed, it saves the next attempt.',
      'Frozen sources first, live ones after.',
      'The scope decision is the whole first hour.',
      'A convention for naming the notes is not optional.',
      'Order it by dependency rather than by topic.'],
    mid: ['Start with the identifier that survives a rename.',
      'Frozen sources before live ones.',
      'Write down what failed, it saves the next attempt.',
      'A naming convention for the notes is not optional.',
      'Scope the question before the first pivot.',
      'The second pivot is where automation loses.'],
    push: ['Pushback, this is a link dump rather than a reading order.',
      'The premise that automation scales here is wrong, the second pivot is manual.',
      'Disagree that the curated list is the useful part.'],
    corr: ['The operators changed, cache and info were retired into the normal page.',
      'Correction, the plus operator was removed and then restored, so the doc is wrong twice.',
      'Out of date section, the old mirrors are gone.'],
    short: 'Collect the stable identifier first, everything else hangs off it.',
    reply: ['The list has no dates on it, that is the problem.',
      'Half those operators still work, the indexing ones do not.',
      'Does the chain hold if the alias is per service?',
      'Comment deletion is soft, it is still there.'],
  },
  hardware: {
    open: ['The demo is real and the useful number is smaller than the headline.',
      'It is a physical access question more than an electronics one.',
      'The doc describes the device and skips the logistics.',
      'What decides it is the fascia, not the skimmer.',
      'Detection risk and capital pull in opposite directions here.',
      'It was never fully mitigated because the loss per case is small.',
      'The hardware is easy, placement and pickup are the craft.',
      'It ranks differently by capital than by how likely you are to get caught.'],
    close: ['The clearance behind the slot is what decides it.',
      'Look for the seam before you look for the electronics.',
      'Logistics decides this more than the gadget.',
      'Detection risk is the axis people forget.',
      'Capital and risk rank the opposite way.',
      'Nothing on this needs money to start.'],
    mid: ['The fascia decides it, not the electronics.',
      'Logistics beats hardware every time.',
      'Detection risk is the axis people forget.',
      'Look for the seam before the gadget.',
      'Clearance behind the slot is the whole constraint.',
      'Capital and risk rank in opposite directions.'],
    push: ['Pushback on the range figure, the demo number and the useful number are very different.',
      'The premise that the hardware is the hard part is wrong.',
      'Disagree with ranking by capital, detection risk is what costs you.'],
    corr: ['That write up is 2016 hardware, the fascia changed and most of it no longer fits.',
      'Correction, the fix shipped and the older cards in circulation were the window.',
      'Out of date, the models named in it are mostly retired.'],
    short: 'Fascia first, electronics last.',
    reply: ['The clearance is about a millimetre and a half, that is the whole constraint.',
      'Detection risk is lowest on blackbox.',
      'Does it still fit the newer NCR fascia?',
      'Tug the surround, there should be no seam.'],
  },
  ai: {
    open: ['The tradeoff is asymmetric and nobody prices it.',
      'It works on the layer it targets and leaks on the one under it.',
      'The doc is right about the intent and thin on the cost.',
      'Generation is cheap and detection is a licence per check.',
      'Passive checks fell first, active ones are still holding.',
      'The blast radius is decided before the model runs.',
      'It works until the other side retrains, which is weeks.',
      'The omission is the operational side, not the theory.'],
    close: ['The cost of the countermeasure is what decides adoption.',
      'Permissions matter more than the prompt.',
      'Anything that scales needs a kill switch per agent.',
      'Log the tool calls or the incident has no timeline.',
      'Neither side is ahead for long.',
      'Provisioning decides the blast radius.'],
    mid: ['The cost of the countermeasure decides adoption.',
      'Permissions matter more than the prompt.',
      'Passive checks fell first, active ones hold.',
      'Log the tool calls or the timeline is guesswork.',
      'Neither side stays ahead for long.',
      'A kill switch per agent, not per fleet.'],
    push: ['Pushback, generation and detection are not symmetric and treating them so misleads.',
      'The premise that automation replaces the human is wrong at the boundary.',
      'Disagree that this is a model problem, it is a permissions problem.'],
    corr: ['The report predates agent to agent traffic, which is the part that moved.',
      'Correction, the model supply chain section is named and never quantified.',
      'Out of date, the poisoning angle is missing entirely.'],
    short: 'The prompt is not the security boundary, the permissions are.',
    reply: ['The licence cost is what stops adoption, not the accuracy.',
      'Active challenges are still holding, passive ones are not.',
      'Does the agent get its own identity or a shared key?',
      'No approval step means no audit trail.'],
  },
  // POOLS_END
};

/* ------------------------------------------------------------- composition -- */

const BANNED = ['comprehensive', 'guide', 'overview', 'delve', 'leverage', 'crucial', 'landscape', 'robust', 'seamless'];
const capSentence = (s) => s.replace(/(^|[.!?]\s+)([a-z])/g, (m, p, q) => p + q.toUpperCase());
const tidy = (s) => s.replace(/\s{2,}/g, ' ').replace(/\s+([,?.])/g, '$1').trim();

/** Reduce the longest comma run in a sentence to its first (and optionally last) item. */
function reduceRun(s, keepLast = false) {
  return s.split(/(?<=[.?])\s+/).map((sent) => {
    const parts = sent.replace(/\?$/, '').split(', ');
    if (parts.length < 3) return sent;
    const keep = keepLast ? `${parts[0]}, ${parts[parts.length - 1]}` : parts[0];
    return capSentence(keep + (sent.endsWith('?') ? '?' : ''));
  }).join(' ');
}

/** Deterministic title normaliser: sentence case, under 110 chars, no banned words, no em dash. */
export function normaliseTitle(raw) {
  let t = raw.replace(/\s*[\u2014\u2013]\s*/g, ', ');
  // A colon before a lowercase clause reads better as a comma; before an uppercase one, as a stop.
  t = t.replace(/:\s+([a-z])/, ', $1').replace(/:\s+([A-Z])/, '. $1');
  t = t.replace(new RegExp(`\\b(${BANNED.join('|')})\\b`, 'gi'), '');
  t = capSentence(tidy(t));
  if (t.length > 110) t = tidy(reduceRun(t, true));
  if (t.length > 110) t = tidy(reduceRun(t, false));
  if (t.length > 110) {
    const parts = t.split(/(?<=[.?])\s+/);
    if (parts.length > 1) t = tidy(parts[parts.length - 1]);
  }
  if (t.length > 110) {
    const cut = t.slice(0, 107);
    t = tidy(cut.slice(0, cut.lastIndexOf(' ')));
  }
  t = tidy(t.replace(/[,;:]$/, ''));
  return t.endsWith('?') ? t : t + '?';
}


export function buildBody(item, index) {
  const opener = OPENERS[index % OPENERS.length];
  const closer = CLOSERS[Math.floor(index / OPENERS.length) % CLOSERS.length];
  const year = (item.source.match(/document\/(\d+)/) ? '2026' : '2026');
  return [
    opener + ' ' + closer,
    '',
    `Source I was reading: ${item.source} (dated ${year})`,
  ].join('\n');
}

const take = (arr, n, seed) => {
  const out = [];
  for (let i = 0; i < n; i++) out.push(arr[(seed + i) % arr.length]);
  return out;
};

export function buildAnswers(item, count = 7) {
  const pool = poolFor(item);
  const f = facts[String(item.id)] || [];
  const seed = item.id;
  const kinds = ['std', 'push', 'std', 'corr', 'short', 'std', 'std', 'std'].slice(0, count);
  const opens = take(pool.open, count, seed);
  const mids = take(pool.mid, count, seed + 5);
  const closes = take(pool.close, count, seed + 3);
  const answers = [];
  for (let i = 0; i < count; i++) {
    const kind = kinds[i];
    const f1 = f[(seed + i) % f.length];
    const f2 = f[(seed + i + 2) % f.length];
    if (kind === 'short') { answers.push({ kind, text: tidy(`${f1} ${mids[i]} ${f2}`) }); continue; }
    let lead = opens[i];
    if (kind === 'push') lead = pool.push[seed % pool.push.length];
    if (kind === 'corr') lead = pool.corr[seed % pool.corr.length];
    answers.push({ kind, text: tidy([lead, f1, mids[i], f2, closes[i]].filter(Boolean).join(' ')) });
  }
  return answers;
}

export function buildReplies(pool, count = 2, seed = 1) {
  return take(pool.reply, count, seed).map((t) => t);
}

/** Skewed like ladder for the answers: top 25-45%, second 15-25%, rest sliding, last is a zero. */
export function likePlan(total, n) {
  const ladder = [0.34, 0.20, 0.15, 0.11, 0.08, 0.06, 0.04, 0.02];
  const out = [];
  for (let i = 0; i < n; i++) out.push(Math.max(i === n - 1 ? 0 : 1, Math.round(total * ladder[Math.min(i, ladder.length - 1)])));
  for (let i = 1; i < out.length; i++) if (out[i] >= out[i - 1]) out[i] = Math.max(0, out[i - 1] - 1);
  return out;
}

export const words = (s) => s.split(/\s+/).filter(Boolean).length;

export const poolFor = (item) => POOLS[themeOf(item)] || POOLS.method;

