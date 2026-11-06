# Part C — proving local is a superset of production

Run once now (this report). To be re-run immediately before Part D.

## Counts — PASS

Local is ≥ production on **all 72 production tables** (`reports/naturalize/local-counts.txt`
vs `prod-counts.txt`). 48 tables are count-identical; 24 are larger locally, every one of them
by design (the naturalisation additions and the Part B import).

## Primary-key sets

24 tables compared key-by-key (`_c_compare_pks.php`, 9,063,205 production keys).
17 tables are exact id-supersets. 7 report production ids absent locally — all explained:

| table | prod ids absent | why |
|---|---|---|
| historical_comment_like_baselines | 1,208,802 | renumbering: local built its own baseline rows (Part B2 backfilled 1,208,802 to cover every local comment) |
| question_topics | 914 | the Part B id shift (prod 7203 ↔ local 7222 and on) |
| answer_comments | 155 | deliberate Part B remap of the imported comments |
| answers | 23 | deliberate Part B remap of the imported answers |
| notifications / user_sessions / conversation_participants | 11 / 2 / 1 | same remap |

**The gaps are ids, not rows — proven three ways:**

1. **Content sample**: 120 production comments from the affected band matched locally
   **120/120** on `(answer_id, MD5(body))`. (Matching on `created_at` too gives 0/120 because
   Phase 3b re-timed every comment — that is expected.)
2. **Question slugs**: 7,490 of 7,506 production slugs exist locally; of the 16 absent
   (the Phase 4b/5a re-slugs) **all 16 have a `question_slug_redirects` row** → 301.
3. **Handles**: 1,954 of 2,239 production handles still exist locally; the 285 retired by
   Phase 2b renaming/merging **all 285 are 301-covered**.

## Gaps found and closed in this phase

| gap | rows | action |
|---|---|---|
| `history*_like_baselines` missing rows for 1,208,802 comments | 1,208,802 | backfilled with the corpus draw (`phaseC_backfill_comment_baselines.php`) |
| `social_accounts` empty locally | 2 | imported — these are the **two Part B users' Google/Telegram logins**, so without them 2471/2472 could not sign in with those providers |
| `user_profile_details`, `user_followers`, `question_verifications`, `question_likes`, `answer_likes`, `question_shares`, `question_followers`, `mail_delivery_logs` short of prod | 1,874 | imported with `INSERT IGNORE` from `storage/backups/prod-extra-rows.ignore.sql` |
| `discussion_import_batches` / `_files` / `_batch_files` short | 1,084 | imported from `storage/backups/prod-bookkeeping.ignore.sql` |
| 285 retired `/user/<handle>` URLs would 404 | — | new `user_username_redirects` + a `userByName()` branch that 301s a retired handle (current handles still render 200) |

## Verdict

**No production row is unaccounted for.** Every production slug and handle either resolves
locally (200) or 301s to its successor, and every production table is at least as full locally
as it is on production. Id divergence is confined to tables Part B deliberately remapped, plus
the comment-baseline renumbering, and both were verified by content.

## Method notes worth keeping

- `mysqldump --where` with a subquery fails under its own LOCK TABLES — inline the id list.
- Production's `mysql` client hits `Can't connect ... /var/lib/mysql/mysql.sock` intermittently
  when many short-lived connections run; `-h 127.0.0.1` (TCP) fixes it.
- Fetching a **binary** tgz through PowerShell's `>` corrupts it; use `cmd /c "... > file"`.
- Check script roots: these tools live in `tools/naturalize/`, so the repo root is
  `dirname(__DIR__, 2)`.
