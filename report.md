# DarkQuora seed report

Run at 2026-11-09T23:32:01.401Z against https://darkquora.com. Cap 1 item(s) per run.

posted this run: 1
skipped (duplicate slug): 0
failed: 1
progress: 1 of 79 done

| id | qid | answers | replies | likes |
| --- | --- | --- | --- | --- |
| 1 | 16015 | 7 | 2 | 78 |

answer word counts this run: min 56 max 70 avg 66.3

## Selector and endpoint notes

- Question id is read from `/admin/content?type=question` (newest row). A freshly approved question has a NULL slug, so the `/{slug}` permalink 404s until `tools/backfill-question-slugs.php` runs on the server, which is done at the end of each run.
- Like buttons resolve on `aria-label` starting `Like question` / `Like answer by` / `Like comment by` in the DOM, but the runner posts to `questions/{id}/like` and `answers/{id}/like` with `active=1` after resolving the id, so no per-element fallback was needed.
- `POST /drafts/submit` is the real publish path and it lands in `pending_review`; `POST /admin/moderation/{id}/approve` is what creates the row.
- Likes run with six concurrent sock sessions and a 0.2-2.5s jitter, so a 40-like question completes inside a few seconds while each account keeps its own spacing.
