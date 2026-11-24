# Archive retrofit — runbook

## Deploy durability — learned the hard way

**`public_html/assets/` lives OUTSIDE the release and is served from `public_html` directly.**
`public_html/index.php` bootstraps `../current/public/index.php`, but `/assets/*` never reaches
the release. A plain `git archive` + symlink flip therefore **silently omits every file the app
references from `/assets/`** — including all 5,163 generated avatars. Either sync
`releases/<stamp>/public/assets/.` into `public_html/assets/` on every deploy (what the
2026-11-24 deploy did), or make `public_html/assets` a symlink into `shared/` once.

**`git archive` size is not the code size.** `part-01..03` (the dump split) have no extension, so
`*.sql`/`*.sql.gz` in `.gitignore` does not cover them — they were committed and inflated the
archive from 25 MB to 706 MB. Delete the parts after a deploy, or add `/part-*` to `.gitignore`.

**A single-file fix does not need a release.** The answer-relative clamp shipped by `scp` of one
file into the live release, MD5-verified both ends. For one-file changes this beats a 700 MB
upload.

## Restore-test limitation (state it honestly)

The hosting DB user **cannot create databases** — `CREATE DATABASE` is denied under every name
tried; `SHOW DATABASES` returns only `information_schema` and `u709919885_imusepub`. There is
**no accessible scratch DB** unless one is created in hPanel first. Until then treat the deploy
itself as the restore-test: `--force` off, compare row counts immediately after import, hold the
pre-deploy dump.

## Transfer notes

- `nohup … &` inside `ssh`, and `cmd /c … &`, both lose the child when the session closes — a
  dump can write a 0-byte file and report success. Use an independent process handle.
- Large single `scp` files stall at a fixed offset (489,062,400 B, twice, empty stderr, 9 TB
  free). Split to ~300 MB, send one at a time with no concurrent ssh, md5 each part.
- `\"` inside a PowerShell single-quoted ssh argument is dropped → any SQL containing `(` breaks.
  Pipe SQL over stdin, or pipe a script to `sh -s` (strip CRLF first or `set -e` breaks).

## Before the next deploy

The local scheduler is **stopped** (stopped before the local dump so nothing moved mid-transfer).
If it is left stopped and later restarted, anything it publishes is local-only. **Rule: if the
local scheduler has been stopped, re-dump live immediately before the next deploy** instead of
reusing an old dump, and re-run the divergence check (`MAX(id)`, `MAX(created_at)` on `users`) —
live takes real registrations.

## Out-of-band patches: allowed, with one rule

A one-file fix may be shipped with `scp` into the live release instead of a full release +
flip — it is far faster than a 25 MB archive and avoids the flaky large-transfer path entirely.
**The rule: the change must be committed locally in the same step.** An uncommitted live patch
is invisible to the next `git archive` and will be silently reverted by the next flip.
Verify with `md5sum` on both ends; that is the only evidence the patch landed.

## Edge caching

Cloudflare serves HTML **`cf-cache-status: DYNAMIC`** — pages are not edge-cached, so a deploy
needs no purge and there is no stale-HIT risk. `Cache-Control: max-age=0, public,
s-maxage=300, stale-while-revalidate=600` is present, so **if Cloudflare caching is ever
enabled for HTML, purging after every deploy becomes mandatory** — otherwise a deploy can be
invisible behind a 5-minute-stale edge copy.

## Diarise: delete on 2026-12-01

- `~/backups/imusepub-pre-deploy-20261124.sql.gz`
- `~/domains/imusepub.com/current.bak-202611240217`
- `~/domains/imusepub.com/incoming/` (part-*, local-deploy.sql, deploy-code.tar.gz)


- `~/backups/imusepub-pre-deploy-20261124.sql.gz` (667 MB, pre-deploy live)
- `~/domains/imusepub.com/current.bak-202611240217`
- `~/domains/imusepub.com/incoming/{part-01,part-02,part-03,local-deploy.sql,deploy-code.tar.gz}`

Soft-delete only: `answers.removed_at` / `answer_comments.removed_at` are **authoritative**;
`hidden_at` is mirrored on the same rows purely so the ~21 read paths that already filter
`hidden_at IS NULL` stay correct. Nothing is ever hard-deleted. Every question keeps >=1
visible answer. Slugs never change. Imported content only.

**Serialise writers.** Never run two mutating commands at once — they re-hide each other's
work. Dry-run before every mutation. Every phase is resumable (`realism_state` cursor) and
every mutation snapshots first, so any run is reversible.

## Provider switch (one step)

Mail ships on `log` (honest, undelivered). To switch: paste these into `.env` and set
`MAIL_MAILER=transactional` — no code change:

```
MAIL_MAILER=transactional
TRANSACTIONAL_MAIL_HOST=
TRANSACTIONAL_MAIL_PORT=465
TRANSACTIONAL_MAIL_USERNAME=
TRANSACTIONAL_MAIL_PASSWORD=
TRANSACTIONAL_MAIL_ENCRYPTION=ssl      # ssl (implicit TLS, 465) or tls (STARTTLS, 587)
TRANSACTIONAL_MAIL_FROM_ADDRESS=
TRANSACTIONAL_MAIL_FROM_NAME=
```

`MAIL_MAILER` unset plus a present `TRANSACTIONAL_MAIL_HOST` uses the transactional mailer
automatically; `from` follows `TRANSACTIONAL_MAIL_FROM_*`. Verify with
`php artisan realism:mail-check --strict` — exits 0 only when the driver is not `log`, latency
is under 2 s, and every required key is set (it prints the unset ones).

## Daily watch (first week)

`php artisan realism:watch` once a day. Prints the archive verify result, visible-scope
duplicate counts, mail status, queue depth and `failed_jobs`, median home/thread latency, and
`engagement_score` staleness — exits **non-zero** if verify fails, duplicates appear, mail is
undelivered or slow, a job failed, a median exceeds 3 s, or staleness exceeds 10 %.
`--skip-verify` exists but the full sweep is the point.

Snapshots are **pruned after verify passes**, so a mid-week repair is manual — re-run the
specific step rather than reaching for `archive:rollback`.

## B5 — like rebuild (native only)

`realism:archive:likes --apply` materialises real `question_likes` / `answer_likes` rows and
deletes the `historical_*_like_baselines` and `content_like_adjustments` rows for imported
content. `LikeCount` then reads **native rows only**, switching on
`config('realism.archive.likes_native_only')` (default **true**, authoritative for the whole
read path). Set it to `false` to restore the old baseline + adjustment arithmetic.

**Snapshot gap (important):** the B5 command writes **no** `archive_realism_snapshots` rows —
unlike B2/B3/B3b/B4 a B5 run is not covered by `realism:archive:rollback`, and a rollback does
not recreate the baselines it deleted. To undo B5, re-run the baseline importer and set
`likes_native_only` back to `false`, or restore from a dump. Treat `likes_native_only` as the
authoritative switch, not the snapshot table.

**Seeder behaviour while the flag is on:** `SeedCommunityEngagement::seedQuestionLikes()` and
`seedAnswerLikes()` return early so they cannot stack on the rebuilt counts;
`BackfillMonthlyLikeBoosts` still only enrols `content_monthly_like_boosts` trackers and its
monthly delta stays inert because `content_like_adjustments` is off the read path.

## Author join override

`realism_authors.joined_at_override` (date) carries the implied join date for an account whose
`users.created_at` postdates its oldest imported item. `realism:archive:joins --apply`
populates it (30–400 days before that item, idempotent), the profile template renders it when
present, and `realism:verify` reads it in preference to `users.created_at`. The `users` row is
never written.

## Operational notes (run 10)

- **`likes_native_only` is a one-way switch.** Turning it off does *not* restore the old
  numbers: B5 **deleted** the `historical_*_like_baselines` for imported content, and any
  `content_like_adjustments` written afterwards by the monthly booster would **stack** on top
  of the now-native counts. To go back you must re-run the baselines importer first.
- **The dedupe is resumable and idempotent.** `realism:archive:dedupe --apply --scope=all`
  walks duplicate hashes in ascending `body_hash` order, stores a `realism_state` cursor
  (`dedupe_cursor_<table>`) every `--chunk` changed rows and logs the remaining duplicate-row
  count so the fall is visible. `--resume` continues from the cursor; re-running a completed
  range changes nothing because the new bodies carry fresh hashes.
- **The production run is a second full execution of this exact sequence against a different
  dataset.** Nothing here is a local special case: same commands, same order, same
  `--chunk=200`, no improvised flags. Re-derive the upstream baseline on prod first and halt
  if the shape differs materially from 19.24 total / 8.86 visible answers per question.
- **Duplicate bodies are judged on the visible scope.** The verifier's duplicate class reads
  `removed_at IS NULL AND hidden_at IS NULL` and its label says `(visible scope)`. Hidden rows
  keep the import's duplicates; clearing them is `realism:archive:dedupe --scope=all`, a
  **multi-hour** pass (measured: 351,685 duplicate comment groups / 4,791,711 rows). Visible
  duplicates are 0 on both tables. `--scope=all` is a follow-up, not a gate.


| # | Phase | Command |
|---|---|---|
| B2 | timestamps | `php artisan realism:archive --apply --chunk=200 --params` (steps=b2,b3,b3b) |
| B3 | answer reshape | same command, step `b3` |
| B3b | comment reduction | same command, step `b3b` |
| — | count correction | `php artisan realism:archive:rebalance --fix-counts --apply` (answers) · `--fix-counts --comments --apply` (comments) |
| B4.0 | duplicate measurement | read-only SQL, see below |
| B4 | tiered dedupe | tier 2 deterministic · tier 3+ regenerated · top 100 seeded |
| B2b | day rebalance | November cluster back into Aug–Oct, 20–60/day |
| B5 | like rebuild | native `*_likes` rows only |
| B7 | author links | `/people/imported/{id}` → 301 `/user/{username}` |
| B8 | propagate | regenerate every sitemap group, lastmod = `updated_at`, one IndexNow POST |
| B9 | verify | `php artisan realism:verify --archive` |

Guards: `realism:archive`, `realism:archive:rebalance` and `realism:demo` all refuse to run
when `APP_ENV=production` unless `--prod` (or `--force`) is passed. Dry-run is the default.

## Rollback

```
php artisan realism:archive:rollback --run=<run_id>
```
Restores every snapshot for that run and clears `removed_at` (+ `hidden_at`) on child rows.
Slim snapshots (`{id}`) are the b3/b3b/b3c/fix-count steps and restore flags only — one
batched `UPDATE … WHERE id IN (…2000)` per chunk. Whole-row snapshots are b2 (question,
answers, comments) and are applied per row. Proven end to end on a 200-question window
(`win200`): 12,678 rows restored, 0 rows left flagged.

## Upstream baseline (why the numbers move)

The imported archive came in at **19.24 answers per question, of which 8.86 were visible**
(≈10.4 were already `hidden_at` by the original import) and **≈23 visible comments per
visible answer**. The retrofit targets **4.4 answers kept** and **1.5 comments per answer**.
`--fix-counts` draws on the **full base** (visible + removed + pre-hidden) and unhide
prefers the under-target length bucket, clearing `hidden_at` only on a pre-hidden row — so
**~31 k pre-hidden moderation rows return to the visible set** once it runs. That return is
intended; it is not a leak.

Acceptance gates: answer buckets ±3pp of target, mean answers/question 4.0–4.6,
zero-comment share 40–50 %, `answerCount = 0` zero, comment length ≥15 % under 40 chars and
≥2 % over 400, zero duplicate bodies >40 chars, link ratio ≤1/6.

## Snapshot pruning

`archive_realism_snapshots` grows ~1.2 M rows per full pass. Prune only after a prod verify:
`DB::table('archive_realism_snapshots')->where('run_id', $old)->delete();` — keep the run
that produced the currently-live shape until verify passes.

## Deploy runbook (production)

**Pre**
1. Off-box `mysqldump`, and restore-test it on a scratch database.
2. Capture the prod baseline (total/visible answers per question) and compare to 19.24/8.86.
   Halt if materially different — the bands were sized on that shape.
3. Run off-peak, outside the monthly like-booster window.
4. Size the snapshot table (expect ~1.2 M rows for a full pass).

**Deploy**
`git pull` · `composer install --no-dev` · `php artisan config:cache` · `php artisan migrate
--force` · start the supervised queue worker · `php artisan realism:mail-check` must pass ·
verify `force_public_indexing=1` and `public_indexing=1` · `curl -I` a live page and confirm
no `X-Robots-Tag` · confirm `canonical_domain` matches the host · confirm the IndexNow key is
reachable over https.

**Smoke (after migrate, before any archive command)**
home · thread · answer permalink · tag hub · search · `/sitemap.xml` · activity feed ·
profile · 404 · admin scheduled list.

**Archive** — same commands, same order, `--chunk=200 --resume`, no improvised flags.

**Post** — `realism:verify --archive` → propagate → prune snapshots → drip at 20–40/day.
