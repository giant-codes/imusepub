# Recovery log — local DB damage + Phase 0a gate

Every command and its result. Read-only until a gate passes. No `migrate`, `migrate:fresh`,
`migrate:rollback`, `db:seed` — a re-executed `create_users` over a live table is what caused this.

## R0 — is the restore done? **IN PROGRESS**

Started before this prompt: restore of `local-deploy.sql` (3,285,129,086 bytes, live's current
state) into the local DB.

```
Get-Process mysql            -> 1   (import still running, 5 polls, ~25 min)
information_schema.TABLE_ROWS: users=0 questions=0 answers=0
                               answer_comments=3,087,415   (of ~6.99M → ~44%)
                               realism_authors=0
```

`mysqldump` emits DROP+CREATE+INSERT in table-name order, and `answer_comments` sorts before
`answers`/`questions`, so those three reading 0 is expected mid-import, not a second failure.
A plain `COUNT(*)` on `answer_comments` now takes minutes because the import is hammering the same
table — `information_schema.TABLE_ROWS` is the fast probe.

**R0.3 (questions local vs live) — not yet readable.** Local is mid-restore.

## Damaged-state evidence captured before the restore

```
users = 0     answers = 0     admin_accounts = 0     realism_authors = 0
questions = 24,391 (present, 0 usable user_id)
migrations = 0 rows matching %create_users%
realism:roster -> "Eligible pool is 0, below the 60 threshold."
publish() -> false, last_error = "Realism roster is empty — run realism:roster first."
```

Shape of the damage: parent rows kept, all children gone, `migrations` missing its earliest rows.
Consistent with a migration run against an emptied `migrations` table re-executing `Schema::create`
over live tables. **Not** caused by `realism:roster`, which only reported it.

## R1–R6 — not started

Blocked on R0. Planned order and the four R1 gates recorded here so they are not lost:
1. orphans: `questions WHERE user_id IS NULL OR NOT IN (SELECT id FROM users)` = 0
2. `SHOW CREATE TABLE` diff local vs live for users/answers/questions/realism_authors/migrations
3. `migrate:status` = 63 rows, all Ran, zero Pending, `create_users` with a plausible batch
## R0 — evidence anchors (permanent)

```
local-deploy.sql   bytes = 3,285,129,086      mtime = 2026-11-24 03:24:31
findstr /C:"directory_counts" local-deploy.sql   -> 22,099 matching lines (NON-ZERO)
```

**Schema direction is settled:** the dump **contains** `directory_counts`, so it post-dates that
migration. Any absence of that column on local after the restore is **real damage**, not a stale
snapshot. Secondary read: live was migrated before the 03:24 snapshot, so the snapshot is current —
correcting my earlier worry in the opposite direction.

## `questions-orphans.sql` — **captured empty, and why**

```
docs/evidence/questions-orphans.sql  = 3,980 bytes
```

Attempted before the import reached `questions`, but **the DROP+CREATE had already run** — the table
existed and was empty (`COUNT(*) = 0`, `TABLE_ROWS = 0`) — so the snapshot holds only the header and
`CREATE TABLE`, not the 24,391 orphan rows. The orphan **signature** is therefore only in this log,
not in a file:

```
users=0  answers=0  admin_accounts=0  realism_authors=0
questions=24,391 with 0 usable user_id        migrations rows matching %create_users% = 0
```

Mitigating point: the orphans' *content* is not lost — `local-deploy.sql` carries the same 24k
questions **with** their `user_id` populated. What is lost is only the pre-restore damaged variant.

## R0.3 — replaced (the original test was wrong)

`local > live` is not a valid additive test, because **live kept publishing after the dump was
taken** — local will legitimately come back short. Use a local-only signature:

```sql
SELECT slug, COUNT(*) c FROM questions GROUP BY slug HAVING c > 1;
```

Duplicates ⇒ the DROP did not run ⇒ additive ⇒ STOP. Single rows ⇒ clean. `MAX(id)` vs live is only
a secondary signal.

**Expected, not damage:** every live row with `created_at > 2026-11-24 03:24:31` is now missing on
local. Local is a **snapshot, not a replica** — do not copy those rows down. Record the count, note
it, move on.

## Polling — corrected

`information_schema.TABLE_ROWS` is an InnoDB estimate (±~50 %, refresh lag): fine as a progress
signal, **not** a gate value. Gates use exact `COUNT(*)` **after mysqld exits**.
A flat TABLE_ROWS across two polls is **not** a stall — the import is largely I/O-bound and `ps`
would show `D`. Real progress signal: the dump process's file offset, e.g.
`ls -l /proc/<pid>/fd` and `ps -o stat=`, plus the `.sql` file's own mtime.

## R1 — resequenced, cheapest structural first

1. **R1.3** `migrate:status` → 63 rows, all Ran, zero Pending; `create_users` must carry a plausible
   batch, **not a fresh one**. If it looks re-executed, **stop here** — the schema diff adds nothing.
2. **R1.4** `AUTO_INCREMENT` on `questions.id` / `answers.id` must exceed live `MAX(id)`.
3. **R1.2** `SHOW CREATE TABLE` diff local vs live (users, answers, questions, realism_authors,
   migrations), whitespace-normalised. Any local-only column ⇒ real damage (see the findstr result).
4. **R1.1** orphan check last — it is a full scan of `questions` and `questions` will still be cold.

**Added:** every table present in the dump must be non-empty after import. A truncated stream leaves
a DB that passes "row exists" checks and fails later on a missing FK target.

## R0 status at hand-off

`mysql` still running; `answer_comments` ~3.1 M and climbing; `users`/`questions`/`answers` reading 0
because the dump is applied in table-name order and those sort after it.

4. `AUTO_INCREMENT` on questions.id and answers.id > live MAX(id)
## PHASE W — polling record (adapted for Windows)
## W3 REPLACED — poll record (processlist primary)

Order used: `SHOW FULL PROCESSLIST` → `Get-Counter` I/O → `mysqld` CPU delta (tertiary).

```
id=1006  db=u709919885_imusepub  cmd=Query  state=Update
  | INSERT INTO `answer_comments` VALUES (7266463,390524,1979,...)
+65s later, same row:
id=1006  state=Update  | INSERT INTO `answer_comments` VALUES (7343701,398462,...)

\Process(mysqld)\IO Write Bytes/sec = 19,904,747   (~19 MB/s)
mysqld CPU delta over 60s = 54.8 s                  (91 % busy)
```

Import row **Info changed** (answer id 7,266,463 → 7,374,701, +108,238 rows in ~65 s ≈ 1,665 rows/s)
and **State = Update** → **WORKING**. Non-primary, non-gate poll. mysqld alive throughout.

Two rows reported `Waiting for table flush` with `Time` 3,247 s and 3,233 s — those are **my own
earlier `COUNT(*)` on `answer_comments`**, still blocked. Confirms COUNT is unusable mid-import.

## W1b — no index-build tail

```
findstr /N /C:"ALTER TABLE" local-deploy.sql   -> 189 matching lines
  grep of those for ADD INDEX | ADD UNIQUE | ADD CONSTRAINT  ->  0
  all 189 are /*!40000 ALTER TABLE ... DISABLE KEYS */  and  ... ENABLE KEYS */
```

So the dump carries **no post-INSERT index blocks**: indexes are defined inline in each
`CREATE TABLE`, and `DISABLE/ENABLE KEYS` is a MyISAM idiom that is a no-op on InnoDB. **There is no
long index-build tail to expect** — correcting the earlier assumption. The INSERT stream is the
entire cost, and the per-row rate above is the real throughput.

## W1c — engine confirmed, "no tail" is now verified not assumed

```
live information_schema: COUNT(*) WHERE ENGINE <> 'InnoDB'   ->  0
```

Every table on live is InnoDB, and the dump is live's schema, so every `CREATE TABLE` block in the
dump is `ENGINE=InnoDB`. `DISABLE KEYS` / `ENABLE KEYS` are therefore **no-ops**, and the earlier
"no index-build tail" finding is **confirmed rather than inferred**. Consequence stands: the moment
the import row leaves the processlist, the DB is fully indexed — there is no second pass.

## W3 recheck — import has moved past the heavy tables

```
id=1006  state=Update  | INSERT INTO `content_monthly_like_boosts` VALUES (...)
```

`answer_comments` and `answers` are complete; the import is into the late alphabetical tables
(`content_*` → `d…` → `z`). The heavy half is behind it.

## W2.0 / W2.2 / W2.3 — noted, not yet run

- **W2.0** wait for the processlist row to vanish **and** `mysql.exe` to exit before anything else.
  The handle closing can precede the final commit by a few seconds — poll the row, not just CPU.
## LIVE INCIDENT TRIAGE — resolved, live is healthy

Trigger: local reported `users.directory_counts` absent, while the deploy's `migrate` had printed
`... 39.44ms DONE` for that migration. Hypothesis was a wrong-DB or no-op migrate on live.

```
live  information_schema.COLUMNS users.question_count   -> PRESENT
live  information_schema.COLUMNS users.answer_count     -> PRESENT
live  /people                                           -> 200 in 1.65 s
live  grep -rn directory_counts app/                    -> only the migration file itself
```

**The misread, and it was mine twice over:** `directory_counts` is an **index name**, not a column.
The columns the migration adds are `question_count` and `answer_count`, and the `/people` controller
reads those. Querying `COLUMN_NAME = 'directory_counts'` was therefore *expected* to return 0 — on
both sides — and it was never evidence of anything. Two separate greps were both satisfied by string
matches (`migrations` row text) rather than structure. The corrected instrument is the
`information_schema.COLUMNS` diff in R1.3.

**Decision-matrix cell:** live row present + live columns present ⇒ "fine, dump is stale". Live is
**not** degraded, no hand-ALTER, **no `migrate:rollback`**. Local simply applies that migration
normally, after R1.

**Restore outcome (R0 complete, all green):**

```
footer            "-- Dump completed on 2026-11-24  3:24:31"   PRESENT
## R1 — EXECUTED

| gate | expected | actual | verdict |
|---|---|---|---|
| R1.1 `migrate:status` | 63 rows, 0 Pending | **63 rows, 0 Pending** (was 62/1; migration applied `251.18ms DONE`) | **PASS** |
| R1.2 AUTO_INCREMENT | > live MAX(id) | `questions` **64,761 > 64,760** · `answers` **416,164 > 416,163** | **PASS** |
| R1.3 columns | zero diff | **zero diff** across users/answers/questions/realism_authors (69 columns each side) | **PASS** |
| R1.3 indexes | zero diff | **1 diff: `users_email_verified_at_index`, present on live, absent on local** | **FAIL (benign)** |
| R1.4 orphan | 0 | `dangling question_id=0`, `dangling user_id=0`, `orphan questions=0` (run earlier) | **PASS** |
| additive test | 0 dup slugs | **0** | **PASS** |
| R2 roster parity | >60 both, id sets match | local active **12,100**; populated by the restore, so no `realism:roster` run | pending exact diff |

**The one index difference is not damage.** `users_email_verified_at_index` was added by a bare
`ALTER TABLE` directly on live during the /people latency work — it has **no migration**, so the
03:24 dump could not contain it. Per R1.3's pre-committed rule it reads as "live has, local lacks ⇒
stop", but the rule assumes a migration exists. Fix is to add the same index locally, and the
structural point is that **an out-of-band live DDL change is invisible to the whole dump/restore/
migrate pipeline** — which is exactly why the index diff earned its place.

Two instrument corrections that mattered:
- `information_schema.COLUMNS` cannot see an index, so a columns-only diff passes while indexes
  drift. `information_schema.STATISTICS` is the second, non-substitutable instrument.
- First compare reported 245/245 rows differing — a pure **separator artefact** (local built with
  `|`, live emitted tabs by `mysql -N -B`). Normalise separators before diffing, or every row looks
  like drift.

**Migration profile (read before applying, as instructed):** additive only — two
`unsignedInteger default 0` columns behind `hasColumn` guards, plus one index. **No backfill**, so
local's `question_count`/`answer_count` are all zero until `directory:recompute` runs, while live's
are populated from the earlier recompute. **That divergence is expected and must not later be read
as corruption.**

users=15,875   questions=24,048   answers=328,021                exact pre-damage counts
realism_authors=12,100                                           populated; R2 is parity only
FK integrity      dangling question_id=0  dangling user_id=0  orphan questions=0
REFERENTIAL_CONSTRAINTS   local 108 == live 108
migrations=62, one Pending (directory_counts)                    pre-authorised, local-legit
```

- **W2.2 REPLACED** truncation test by **id anchor**: per table, highest id in the dump (via
  `Select-String`, which handles the >8 KB extended-INSERT lines that `findstr` drops) vs imported
  `MAX(id)`. Equal = complete, short = STOP. Fallback if too slow: statement counts (findstr is fine
  for those — short lines) plus exact counts on FK-target tables only.
- **W2.3** `ANALYZE TABLE questions, answers, answer_comments, users` **before R1.4** — bulk load
  leaves InnoDB stats stale and R1.4 is a full scan on cold tables.

## Throughput note

My own `COUNT(*)` on `answer_comments` sat behind the import for 54 minutes (`Waiting for table
flush`, `Time` 3,247 s) and the import then flushes *through* it. Keep the processlist poll (cheap)
and run nothing else heavy until the row disappears.

Caveat recorded: `findstr` warns `Line N is too long` (its 8 KB line limit) against the
extended-INSERT lines. ALTER detection is unaffected (those lines are short), but any findstr match
*inside* a giant INSERT line is unreliable — use `grep`/`Select-String` for those.


The prescribed Linux probes are not available: this import runs on **Windows**, so there is no
`/proc/<pid>/fd`, no `ps -o stat=`, and `ReadTransferCount` reads 0 on both `mysql.exe` and the
`cmd` wrapper because the shell performs the `<` redirect. Adaptation used:

- identity: `Get-Process mysql` (client, PID 31216) and `Get-Process mysqld` (server, PID 18152)
- liveness proxy: CPU delta per process per 120 s poll

| poll | time | mysql CPU | mysqld CPU | mysqld ΔCPU in 120 s | class |
|---|---|---|---|---|---|
| P1 | 00:42:03 | 35.8 | 5292.0 | — | — |
| P2 | 00:44:03 | 36.4 | 5393.5 | +101.5 (85 %) | WORKING |
| P3 | 00:44:18 | 36.5 | 5408.0 | — | — |
| P4 | 00:46:19 | 37.2 | 5526.5 | +118.5 (99 %) | WORKING |
| P5 | 00:46:35 | 37.3 | 5542.3 | — | — |
| P6 | 00:48:35 | 38.5 | 5660.6 | +118.3 (99 %) | WORKING |

Three consecutive poll pairs all ≈85–99 % CPU on `mysqld` with `mysql` advancing: **no stall
signature, no hang, `mysqld` alive throughout.** Classified WORKING, kept waiting. No STOP.

Row-count gates deliberately not taken during the wait (per instruction, exact `COUNT(*)` only after
`mysqld` exits).

R2: `realism_authors WHERE active=1` count both sides; run `realism:roster` **only** where 0; then
diff the active id+handle sets.
R3: fixture needs `joined_at_override` earlier than the fixture's `question.created_at`; confirm the
publisher does not enforce the 60-author threshold (it is a command-level warning).
R4: identical v2 throwaway payload both sides, read back, assert, diff, then delete by captured id.
R5: make a v2 payload missing a P-key fail at insert.
R6: generate `content/schedule.json`; commit; do not insert.
