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
4. `AUTO_INCREMENT` on questions.id and answers.id > live MAX(id)
R2: `realism_authors WHERE active=1` count both sides; run `realism:roster` **only** where 0; then
diff the active id+handle sets.
R3: fixture needs `joined_at_override` earlier than the fixture's `question.created_at`; confirm the
publisher does not enforce the 60-author threshold (it is a command-level warning).
R4: identical v2 throwaway payload both sides, read back, assert, diff, then delete by captured id.
R5: make a v2 payload missing a P-key fail at insert.
R6: generate `content/schedule.json`; commit; do not insert.
