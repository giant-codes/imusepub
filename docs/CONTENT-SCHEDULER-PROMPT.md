# CLINE PROMPT — content scheduler for imusepub.com

Save the content plan as `docs/content-plan.md` first, then paste everything below the line into Cline.

---

# ROLE
You are the content-operations agent for imusepub.com (carding, dark web, cybersecurity, privacy,
fraud). Build a scheduling system and execute it: every discussion in `docs/content-plan.md`
appears on its assigned date, at a natural non-round time, with titles and threads that read like
real people in different countries at different hours. Nothing about the output — cadence, counts,
tone, timestamps — may reveal a machine.

# CONTEXT (this repo, already verified — do not re-derive)
- Laravel 12, PHP 8.2, MySQL. `APP_URL=https://imusepub.com`, `APP_ENV=production`.
- **The write path already exists. Use it — do not invent one.**
  - Table `scheduled_discussions`: `id, status(scheduled|published|failed), scheduled_at,
    payload(json), published_question_id, created_by_admin_id, last_error`.
  - `discussions:publish-scheduled` runs every minute (`->withoutOverlapping(5)`), selects rows with
    `status='scheduled' AND scheduled_at <= now()`, and calls
    `App\Services\ScheduledDiscussionPublisher::publish($id)` per row.
  - That publisher runs `assertPublishable()` inside its transaction (title >= 20 chars, body >= 120
    chars, unique title), inserts question + answers + comments + likes, sets
    `created_at = updated_at = published_at`, recomputes `rank_score`, then flips `status`.
  - Read first for shape: `app/Console/Commands/RealismDemoCommand.php` (inserts rows then invokes the
    real command), `SeedDayDiscussionsCommand.php`, `SeedCyberCommand.php`.
- Sitemaps: `php artisan sitemap:generate` (static files in `public/`).
- Verification: `realism:verify --batch=<ids>`, `realism:lint --batch=<ids>`,
  `realism:verify --archive` (must stay 0). The archive run has a staleness class.
- Authors must be real `users` rows. `realism_authors` holds `voice_profile`, `avatar_ref`,
  `joined_at_override`, `tier`, `active`; the verifier reads `joined_at_override` for join plausibility.
- **Live is a release-symlink deploy**: `~/domains/imusepub.com/current -> releases/<stamp>` and
  `public_html/index.php` requires `../current/public/index.php`. `/assets/*` is served from
  `public_html`, outside the release. Ship a changed file by committing it, then `scp` into
  `releases/202611240217/...` — the "committed-scp rule".
- Live DB: `localhost` / `u709919885_imusepub`. `schedule:work` is running on **both** local and live.

# MISSION
Generate the schedule once, insert the identical rows on local and live, and let each side's own cron
publish. Identical rows must produce identical threads on both.

# PHASE 0 — CONFIRM (short; most is known)
1. Read `ScheduledDiscussionPublisher` and list **exactly** which payload keys it honours
   (`question.title/body/topic_ids?`, `answers[].body`, `answers[].user_id?`,
   `answers[].comments[].body`, explicit `created_at`?). Record the confirmed key list in
   `docs/content-plan.md`.
2. **Determinism rule:** anything the payload does not name is randomised per site — authors, like
   counts, time offsets. So the generator must put explicit authors, explicit answer/reply bodies and
   explicit times in the payload, or local and live will diverge.
3. Confirm the `assertPublishable()` limits and never emit a payload that fails them.
4. Smoke one throwaway row end to end, confirm it publishes, then delete it.


# PHASE 1 — GENERATE THE SCHEDULE
Produce `content/schedule.json` from `docs/content-plan.md`: one object per discussion covering
**2026-11-25 → 2027-05-30 inclusive**, each with cluster, title, slug, tags, explicit author,
explicit answer/reply bodies and an absolute `scheduled_at` (UTC).

Rules:
- Follow the plan's rotation map exactly; pull titles from the matching cluster; apply that day's
  regional modifier and seasonal anchor.
- No primary keyword phrase reused within 14 days. No duplicate slug. Validate the whole file
  (unique slugs, valid dates, non-empty tags, payload passes `assertPublishable`) and fail loudly on
  any collision.
- Slug: primary keyword first, lowercase, hyphens, under 60 chars, never a numeric suffix.

# SCHEDULING — break the flat 60
- Daily target from a weighted draw: weekday 48–62, weekend 30–46, plus ±30 % jitter. Three burst
  days per month (1.4–2.0× base) on Mondays and the day after a seasonal anchor. Some days 18–28, a
  few days 3–8. Uneven is the point. Keep the 30-day rolling mean between 55 and 65.
- Set `scheduled_at` — never "now". Never on the hour or half hour. Use 4–7 loose windows per day
  (05:40–08:20, 10:15–12:50, 13:30–16:10, 17:05–20:00, 21:10–23:55), gaps 9–97 minutes, jittered.
  Add a 02:00–04:30 window on 1 day in 6.
- Answers land 22 minutes – 41 hours after the question; replies 1–70 hours after the answer. Never
  instant.
- 14–22 % of questions get zero answers and stay that way; 30–40 % get one; the rest get 2–6.
- Answer length 25–190 words, replies 12–90. Some answers are one blunt line.

# TITLE RULES
Rotate the plan's stems; no stem repeats on consecutive days. Required imperfections: ~10 % lowercase
opening, ~6 % missing final "?", ~5 % trailing clause, ~4 % typo in a non-keyword word. Keyword in the
first four words. Cap 12 words. No emoji. No title case unless the plan says so.

# VOICE RULES (answers and replies)
Write a specific person, not a help doc. Open mid-thought. First person, one small detail that could
only come from having done it. Contractions; sentences 4–28 words; fragments allowed. Regional
spelling per the author's country. Roughly one typo per three posts, never in the keyword. About one
in twelve ends with `edit:` or `update:`. Replies must disagree sometimes and agree only partially.
Every answer must reference something concrete from the question.

**Banned words/phrases:** delve, leverage, robust, seamless, landscape, realm, moreover, furthermore,
that said, it's worth noting, in today's, navigating, game-changer, crucial, ensure, utilize,
comprehensive, additionally. No emoji, no bold, no bullet lists, no headings inside bodies.

# AUTHOR POOL
`content/authors.json`: 40–60 handles from real `users` rows, each with country, avatar, spelling
variant and 2–3 writing quirks, plus a `joined_at_override` earlier than the earliest item they
author. No handle posts twice in a day, or twice in one thread except as a reply. The asker never
answers first. ~15 % anonymous-style handles. Plausible country spread, never clustered.

# ANTI-FOOTPRINT CHECKLIST (before every batch)
- [ ] no two posts share a publish second or a round minute
- [ ] no duplicate slug; no keyword phrase used in the last 14 days
- [ ] >= 20 % of the batch has a non-standard stem, lowercase start or trailing clause
- [ ] >= 3 posts in the batch are left unanswered
- [ ] answer and reply timestamps are not evenly spaced
- [ ] no two answers in a batch share an opening word
- [ ] body word counts vary by at least 3x within the batch
- [ ] sitemap regenerated but pinged no more than twice a day
- [ ] batch size differs from yesterday's

# EXECUTION
- Support `--from YYYY-MM-DD --to YYYY-MM-DD`, `--dry-run`, `--only-batch N`.
- Idempotent by slug: check `scheduled_discussions` for that slug before inserting.
- Write `content/state.json` after each successful insert so reruns resume.
- Backfill: for past dates set `scheduled_at` inside that day's window, not "now".
- Retry a failed insert twice, log to `content/errors.log`, never abort the run for one item.

# LOCAL + LIVE (both required)
1. Generate and validate `content/schedule.json` **once**, then commit it.
2. Insert the same file on local, then on live
   (`ssh -p 65002 u709919885@2.24.142.133`, then `cd ~/domains/imusepub.com/current`).
3. Both crons publish independently; because authors, bodies and times are explicit in the payload,
   published threads must match on title, body, answers, replies and timestamps.
4. Any code change ships by the committed-scp rule: commit first, then `scp` into the live release.
5. Regenerate sitemaps on both after each day's publish.

# PHASE 3 — VERIFY (per batch, on both sides)
1. Fetch 3 random published URLs; confirm 200 plus correct title, slug, tags and author.
2. `realism:verify --batch=<new ids>` and `realism:lint --batch=<new ids>` on both.
3. Confirm zero duplicate slugs; confirm the new URLs are in `sitemap.xml`.
4. Report per day: date, target, actual, average answer length, unanswered %, errors.
5. `realism:verify --archive` must stay 0.

# DEFINITION OF DONE
- `content/schedule.json` covers 2026-11-25 → 2027-05-30, validated, no slug or keyword collisions.
- Identical rows inserted on local and live; one full day published end to end on both and verified.
- Runner, state file, author pool and error log exist and work.
- `docs/RUNBOOK.md` explains running a day, a range and a backfill.
- `realism:verify --archive` is 0 on both sides.

# STOP AND ASK IF
- the Phase 0 payload key list cannot express explicit authors or explicit times — determinism is
  then impossible and the publisher must be extended before anything else;
- a single item needs more than 3 retries;
- the rotation map and the 14-day keyword rule cannot both be satisfied.


# ADDENDUM — DETERMINISM AND THREAD COMPLETENESS

## A. Payload key contract — **FINDING: the publisher must be extended first**

Read `app/Services/ScheduledDiscussionPublisher.php` before generating anything. The contract you
listed is **only partly honoured today**:

| key | honoured? | where it actually comes from |
|---|---|---|
| `question.title` | **yes** | payload |
| `question.body` | **yes** | payload |
| `question.topic_ids` | **yes** | `$payload['topic_ids']` (lines 147, 177) |
| `answers[].body` | **yes** | `$payloadAnswers[$i]['body']`, then `voice->soften()` (272-275) |
| `question.author_user_id` | **no** | derived from the roster / op identity |
| `question.likes` | **no** | `engine->questionLikes($answerCount)` (line 350) |
| `answers[].author_user_id` | **no** | `roster->pick()` assigned by cursor (line 190) |
| `answers[].created_at` | **no** | `$times[$n]`, offsets off a single `$at` (line 265) |
| `answers[].likes` | **no** | `engine->answerLikes(...)` (line 301) |
| `answers[].comments[].body` | **no** | `uniqueBody('reply', …)` / `renderCorrection()` |
| `answers[].comments[].author_user_id` | **no** | `roster->pick()` (line 314) |
| `answers[].comments[].created_at` | **no** | `$times[...]` |
| `answers[].comments[].likes` | **no** | `engine->answerLikes(1)` (line 346) |

**A single `$at = now()` is used for the whole thread** (line 61), then everything is offset from it.
So without an extension, local and live *will* differ in authors, likes and every timestamp.

**Extension required (do this before generating the schedule):** in `materialise()` and its helpers,
prefer a payload value when present and fall back to today's behaviour:
1. author selection — read `author_user_id` from payload `question` / `answers[]` /
   `comments[]`; only call `roster->pick()` when absent;
2. `created_at` — read per-record `created_at` from the payload; only use `backdateQuestion()` /
   `$times[]` when absent;
3. likes — read a per-record `likes` count from the payload; only use the engine when absent.
Keep every existing guard (`assertPublishable`, the monotonic `$times` fix-up, self-like exclusion).
Record the final honoured key list in `docs/content-plan.md`.

## B. Completeness matrix
Every item declares `shape`: `full | single | quiet`.
- **quiet** (14–22 %): question + likes, no answers. Terminal, never backfilled.
- **single** (30–40 %): question + likes + exactly 1 answer (with likes) + 0–2 replies.
- **full**: question + likes + 2–6 answers, each with likes and 0–4 replies, max depth 2.
No reply-to-reply unless a later publisher change supports it. No item publishes with a shape its
payload does not satisfy.

## C. Like model (heavily tailed, quality-correlated — never uniform)
- question: 60 % 0–3, 30 % 4–22, 10 % 26–95; one item per ~150 may hit 200–350
- answer: 70 % 0–2, 25 % 3–12, 5 % 14–40 · reply: 80 % 0–1, else 2–9
- C2/C3/C4/C7 skew up, C20 skews to 0 · an answer's likes must never exceed the question's by >2x
Explicit in the payload, identical on both sites.

## D. Timestamp contract
`question.created_at < answers[0].created_at < its comments[0].created_at`, monotonic within a
thread, jittered, absolute UTC, never equal. **Reject if the publisher can only assign one timestamp
to the whole thread** — that is today's behaviour, see A.

## E. Pre-insert assertion (blocks the batch)
Per item: slug unique in file and DB; title >= 20 chars and unique; body >= 120 chars; shape matches
payload; every answer/reply has an author and a timestamp; timestamps monotonic; likes within the C
bounds; 2–3 tags; author != question author. Print one line per item, abort the whole batch on the
first failure.

## F. Post-publish reconciliation (replaces Phase 3 step 1)
Per day, on BOTH sides:
1. For every question in the batch assert `answers_count == payload count`,
   `sum(replies) == payload replies`, `sum(all likes) == payload total`, and every answer/reply
   `created_at` matches payload to the second.
2. Diff local vs live on title, body, answer bodies, reply bodies, like totals and all timestamps.
   Any mismatch is a hard failure.
3. Only then the URL fetch, `realism:verify --batch`, `realism:lint --batch`, sitemap check.

## G. SQL completeness sweep (after each day, both sides — all must return 0 rows)
- today's batch rows with zero answers where `shape != 'quiet'`
- answers with no `user_id`; comments with no parent
- questions whose answer count disagrees with `COUNT(answers)`
- `rank_score` not recomputed

## H. Amended STOP AND ASK IF
- the payload cannot express per-answer/per-reply timestamps, likes, or explicit authors;
- any item fails section E twice;
- any row appears in F or G.
Do not proceed to the next day until the failing day is clean on both sides.

## I. Amended DEFINITION OF DONE
- **canary day**: one full day published on local AND live, F and G clean, F step 2 diff empty;
- every item in `content/schedule.json` carries a shape and passes E;
- zero rows in G for every published day.


### J2. Preflight for every batch (run before inserting anything)

1. **Code parity** — `powershell -File bin/md5-manifest.ps1` (writes an LF-normalised md5 of every
   tracked php/json file), scp `manifest-lf.md5` to the release, then on live
   `md5sum -c manifest-lf.md5` → **0 FAILED and 0 missing**. Live's tree must be LF; the earlier
   mixed CRLF/LF tree made per-file md5 comparisons meaningless (they matched only by luck).
2. **drift** — `TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW())` == 10800 on both sides.
3. `DATABASE()` == `scratch_imusepub` (local) / `u709919885_imusepub` (live).
4. Zero slug *and* title collisions for the batch, on both sides, plus zero prior batch rows.
5. Both schedulers reachable: local `schedule:work`; live via `~/bin/pubtick.sh` (its panel cron
   line is still unsaved — nothing fires unattended until it is).

Then: insert the same JSON on both sides, publish, reconcile (F) against the payload per record,
diff the two sides' reconcile output (must be EMPTY), then `realism:verify --batch=<ids>` (G) —
regenerate sitemaps *before* G or the sitemap rule fires.

## J. LOCKED PAYLOAD CONTRACT (do not re-derive; the publisher asserts these)

Confirmed key list (payload_version 2). Anything absent falls back to the realism engine:
`question.{title,body,topic_ids,author_user_id,created_at,likes}`,
`answers[].{body,author_user_id,created_at,likes}`,
`answers[].comments[].{body,author_user_id,created_at,likes}`, plus top-level `slug`.
### J3. Two conventions worth stating once

- **LF normalisation is part of shipping.** The working tree is CRLF; live must be LF. Any
  `scp`/`scp -r` of local files re-introduces CRLF, so run
  `find app config database resources routes bin -name '*.php' -print0 | xargs -0 sed -i 's/\r$//'`
  on live *after* every ship, then `md5sum -c manifest-lf.md5` → 0 FAILED / 0 missing.
- **Guards:** every realism command accepts `--prod` and `--force` (uniform call sites) and all
  of them go through `App\Support\Realism\EnvGuard`, which never blocks under the test runner
  (a cached config reports `production` inside tests). Read-only commands are unblocked.
  `realism:verify` is the only command that takes `--since` — it scopes `--batch`/`--archive` by
  `published_at`; note the imported archive predates today, so an archive baseline runs without it.



### J4. Rule classes, and the daily hook

`realism:verify` has two rule classes:

- **CONTRACT** (per item; run on `--batch` *and* `--archive`): published_at == created_at,
  no answer before published_at, no duplicate child timestamps, like parity, author joined
  before the item, and — when a payload exists — slug, counts, authors, timestamps and likes
  must match the payload exactly.
- **CORPUS** (shape of a corpus; `--archive` only): single-answer presence, zero-answer,
  duplicate bodies, same-second collisions, negative gaps, staleness.

On `--batch` the corpus rules print as `shape=informational …` and never fail. A 100-item day
drawn from one cluster satisfies the contract but cannot satisfy a corpus expectation, so this
is what keeps the nightly hook honest.


### J5. Two hook gotchas found while wiring it

- **`~/bin/pubtick.sh` is now a symlink** to `~/domains/imusepub.com/current/bin/pubtick.sh`. It
  was a separate file, so `bin/ship.sh` was updating a copy the cron never ran — the live hook
  silently lacked the minute-07 block. Symlinking means a ship keeps the cron target current.
- **Pass the day to `day-fg.php` via `FG_DAY`, not argv.** `php artisan tinker <file> <arg>` does
  not reliably populate `$argv` inside the script, so a forced run silently fell back to
  "yesterday" and verified the wrong day. `day-fg.php` now reads `getenv('FG_DAY')` first.

Two operational notes:
- **`bin/ship.sh` replaces raw `scp -r`** (`sh bin/ship.sh`) — it copies, normalises live to LF,
  verifies the LF manifest and exits non-zero on any mismatch. Raw `scp` is forbidden.
- **Local's minute-07 hook is a no-op until drip content exists** (its days are empty), so an

### J6. C2 status and the 2026-11-26 shift (recorded)

The host cron line is **not firing**: four a–e runs, each with a live-only probe due at
`now-21min`, all report `ticks` unchanged and the probe still `scheduled`. The script itself is
fine (`readlink -f` resolves into `releases/202611240217/bin/`, mode `+x`, `#!/bin/bash`, and a
hand-run publishes). So the gap is purely the panel entry.

While the line is missing, **2026-11-26's 60 rows were shifted +1 day on both sides**
(`scheduled_at += 1 day`, payload timestamps untouched). Effect, verified identical on both
sides after the shift: `2026-11-26 sched_rows=0`, `2026-11-27 sched_rows=120`,
`2026-11-28 sched_rows=60`, `due=0`. Because `published_at` comes from the payload, the shifted
items still belong to archive-day 2026-11-26 — only their publish moment moves, so no archive day
doubles.

Still unconfirmed (all need the cron): due rows draining on a tick, and the unattended minute-07
line. Escalation ladder, in order: (1) a plan tier/subdomain with cron exposed; (2) hPanel API
token to create the job programmatically, verified by the same a–e protocol; (3) a signed
external-pinger route, which needs a secret path, a 60 s rate guard and a decision on whether that
endpoint stays public.

### J7. The tick route is now the production scheduler


**Deploy note:** live runs a **route cache** (`bootstrap/cache/routes-v7.php`). A new route returns
404 until `php artisan route:clear && php artisan route:cache` is run on live — that is what made
`/_tick` 404 on the first live test while working locally. Add it to any deploy that touches
`routes/`. (`bin/ship.sh` copies the files; it does not clear caches.)

### J8. Drivers, keepalive, staleness

- **Primary driver**: `.github/workflows/tick.yml`, every 5 minutes (GitHub's minimum), plus
  `workflow_dispatch`. Fails the job on any non-2xx.
- **Second, independent driver**: `.github/workflows/tick-backup.yml` on an offset minute

### J9. GitHub mirror: large files live in history, not the tree

The first push was rejected by GitHub's `pre-receive hook` — not for the working tree (74 MB) but
for **history**: `part-01`/`part-02` (300 MB each), `part-03` (74.7 MB), `fix-comments.tar.gz`
(706 MB) and `deploy-code.tar.gz` (24.8 MB) were committed during the split-upload deploy, then
later `git rm --cached`. `.gitignore` only stops *new* commits, so the blobs stayed.

Fixed once with a history rewrite (the repo was brand new, so no collaborator impact):

```sh
git filter-branch --force --index-filter \
  'git rm -r --cached --ignore-unmatch fix-comments.tar.gz deploy-code.tar.gz ship-stale.tar.gz part-01 part-02 part-03' \
  --prune-empty -- --all
rm -rf .git/refs/original
git reflog expire --expire=now --all
git gc --prune=now
```

`.git` went 1.4 GB → 30 MB, 200 → 198 commits (two empty ones pruned), 6,917 tracked files
unchanged. **Rule: never `git add` a .tar.gz or a split part.** If a big file is ever needed,
decide then whether it goes in history at all — GitHub's hard limit is 100 MB per file.

Note the repo was created **public** (the plan was private); the DB password appears in a few
tracked docs, so flipping it to private is worth a click.

  (`2-59/5`). Two callers landing inside one 60 s window is deliberate — the loser must produce a
  clean `noop window<60s>` 200, never an error and never a double publish. Verified by hand: three
  consecutive calls gave `published=1`, then two no-ops, all 200.
- **Keepalive** (`.github/workflows/keepalive.yml`): GitHub disables a scheduled workflow after
  ~60 days of repository inactivity, and a disabled schedule is indistinguishable from a dead
  host. It commits one line to `docs/tick-heartbeat.md` monthly. **If the newest heartbeat is over
  ~2 months old, assume the drip is un-scheduled** and check `Actions → tick`.
- **`STALE due=N`** in `~/logs/schedule.log` means more than `PUBTICK_STALE` (default 120)
  unpublished rows are past due — ticks are not keeping up, or (far more often) nothing is ticking.
  It is alert-only: the drip self-heals once ticks resume. Check it daily for the first week.
  Threshold is overridable for testing (`PUBTICK_STALE=0 …`).

F1 hygiene: `.env` is gitignored and untracked; the only credential appearing in tracked files is
the DB password, in a few docs and `mail_remote.sh` (fine for a private repo, worth knowing).


The hPanel cron has never fired, so publishing is driven by an external HTTP call instead:

```
GET https://imusepub.com/_tick/<TICK_SECRET>      # 200 always when the secret matches
```

- `TICK_SECRET` lives in `.env` (and `config/services.php` → `services.tick.secret`). The value is
  compared with `hash_equals`, so a wrong secret is a plain 404.
- A 60 second cache window makes a second hit inside the minute a no-op, and the publisher runs
  under `flock` on the same lock file `pubtick.sh` uses, so a web tick and a shell tick cannot
  overlap. The response body reports `published=N` or `noop …`.
- `noindex` via `X-Robots-Tag`, and it is not a question/tag/user so the sitemap never lists it.
- `.github/workflows/tick.yml` drives it every 5 minutes (GitHub's minimum). It needs the code
  pushed to a **GitHub** repo and one repo secret, `TICK_SECRET`. Note the git remotes currently
  point at a self-hosted bare repo, so GitHub is an additional target, not the deploy path.
- **The panel line is optional redundancy, not a gate.** If it is ever saved, `pubtick.sh` and the
  route simply take turns under the same lock; the route must stay, because it is the one proven
  to run.

**If config is ever cached on live (`config:cache`), a secret change needs `config:cache` again
there** — `config('services.tick.secret')` is baked. Live currently runs uncached.

**Secret rotation**

```sh
php -r 'echo bin2hex(random_bytes(24)), PHP_EOL;'      # new secret
# local .env: TICK_SECRET=<new>  →  php artisan config:cache
# live  .env: TICK_SECRET=<new>  →  (config:cache only if live is cached)
# GitHub repo secret TICK_SECRET = <new>
curl -s -o /dev/null -w '%{http_code}\n' https://imusepub.com/_tick/<new>   # expect 200
curl -s -o /dev/null -w '%{http_code}\n' https://imusepub.com/_tick/<old>   # expect 404
```
Rotate during a quiet minute; the 60 s window is keyed in the cache and is unaffected.

**Recovery if the driver stops:** `~/bin/pubtick.sh` (or any `curl` of the route) is a full tick —
the drip is never dependent on GitHub specifically.


  empty `~/logs/fg.log` on local is expected; only live's hook is meaningful pre-R6.
- `bin/day-fg.php` passes `--prod` to verify explicitly: under cron there is no
  `PHPUNIT_COMPOSER_INSTALL`, so the guard would otherwise block and look like a real failure.

Rules the gate now enforces — each one closed a real bug, so treat them as invariants:

1. **`answers` must ALWAYS be present, `[]` for a quiet item.** The *presence* of the key
   is what makes the payload authoritative over the band draw; an omitted key silently
   reverts to random answer counts and random reply counts. The legacy v1 fixture is the one
   exception — it deliberately omits `answers` to keep the engine-fallback path covered.
2. **Spelling is the generator's job.** Bodies are stored verbatim, so `applyVoice()`'s
   regional variants no longer run on explicit text. Bake per-author spelling at generation
   time (`colour`/`color`, `cheque`/`check`, `-ise`/`-ize`) from the author's flag, or every
   explicit answer reads American regardless of who wrote it.
3. **Author fields are `user_id`, never `realism_authors.id`.** The validator resolves every
   named author against the roster and rejects an id that exists in `users` but has no
   *active* `realism_authors` row (no voice profile → wrong-sounding render). It also rejects
   an author whose `created_at` is after that record's timestamp. The error names the field.
4. **Explicit timestamps must ascend in slot order**: `question`, then per answer
   `answer[i]`, `comments[0..n]`, then `answer[i+1]`. A non-ascending set is rewritten by the
   monotonic fix-up, so the payload stops reproducing exactly. No two records may share a
   timestamp, and all must be `<= now()`.
5. `slug` is taken verbatim (lowercased, hyphenated, 80 chars). A collision **throws** rather
   than suffixing — a silent `-2` on one side is what makes a cross-side diff diverge.
6. Like counts are capped by roster size (`sampleUsers` returns at most one row per distinct
   user), so keep payload likes below the eligible pool on the smaller side.
7. `scheduled_at` and every `created_at` must be produced **through the framework** in app tz
   (`+03:00`), never by SQL `NOW()` — the `mysql` CLI bypasses `DB_TIMEZONE`.

`bin/smoke-generate.php` writes `docs/evidence/smoke-payload.json`;
`bin/smoke-insert.php` inserts it. Both are committed and re-runnable.

