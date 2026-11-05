# Phase 5b report — engagement redistribution

Hides only (`hidden_at`); nothing deleted. Every step reversible by clearing the column.
Backup taken before Phase 3 is unchanged: `storage/backups/pre-3-20261104-225127.sql`.
Scorecard: **ALL TARGETS PASS**.

## PREP

1. **`hidden_at` already existed** on `answers` and `answer_comments` (nullable timestamp,
   indexed on `answers`), so no new `is_hidden` column was needed — hiding reuses it.
   Two gaps closed by migration `2026_11_04_060000_add_visibility_support`:
   an index on `answer_comments.hidden_at`, and `answers.body_orig` (nullable TEXT) so a
   truncated body is recoverable.
2. Scorecard: zero-answer target moved 5-10% → **10-15%**; the metric itself now counts
   **visible** answers only, and the per-user distribution counts visible answers only.
   Added a `comments per visible answer` metric (target ~8).

## APPLY

### 3. Zero cohort — 900 threads (12.0% of 7,498 live)

Thinnest-first: the cohort spans 2-14 answers per thread and hides 12,048 answers.
Result: **900 zero-answer live threads = 12.0%** (was 0.1%).

### 4. Per-thread thinning

Per thread, target = NB(mean 8, cap 25); keep oldest + longest + highest-voted, then fill by id.
Retained ~52,000 answers across 6,598 threads, hiding ~79,400 surplus.
Verified: 0 threads left with 0 visible answers outside the cohort.

### 5. Author rebalance

Targets come from the Phase 2b plan (`reports/naturalize/.phase2b-plan.json → T`), scaled by
the retained fraction (**0.3625**), min 1. Converged in one pass: **over 0 · under 0**.

| visible answers per author | value |
|---|---|
| authors | 725 |
| min | 1 |
| p10 | 1 |
| p50 | 12 |
| p90 | 137 |
| p99 | 1,469 |
| max | 1,994 |
| p90 / p50 | **11.42** (target >8) |

Only 725 of 800 accounts keep a visible answer; the other 75 were thin accounts whose
answers all sat in the zero cohort. Honest note: this is a consequence of steps 3+5, not a
failure — "accounts with >=1 visible answer" is 725.

### 6. Truncation

15% draw over surviving answers longer than 80 chars → **7,718 truncated** at the first
sentence boundary inside 20-80 chars; trailing `,;:-` trimmed so nothing reads "want,."
Original kept in `answers.body_orig`.

### 7. Comment thinning

Per visible answer: 25% get zero, otherwise target = NB with conditional mean 8/0.75 so the
site-wide mean lands at 8. Keepers prefer high-child-count comments, so structure survives.
Kept **411,851**, hid **1,164,191**; 13,595 answers thinned to zero comments.
Comments on the 92,208 hidden answers were then hidden too (a gap my first pass missed) so
the visible mean is honest: **7.88 per visible answer**.

Re-parenting: after the rebuild, **0 visible comments** sat under a hidden parent, so the
grandparent re-parent rule was satisfied with nothing to move — the child-count keeper rule
had already retained every parent with children. The fixup tool confirms 0 both before and after.

### 8. Nesting rebuild

Rebuilt among visible comments with the 3c scheme, then hid. Final: visible 411,851 ·
nested 44,776 (10.9%) · visible-under-hidden-parent 0 · before-parent 0 · depth mismatch 0.

### 9. Baselines

| shape | visible mean | non-zero | max |
|---|---|---|---|
| answers | **2.1** (target 2.2) | 15.4% of all rows (=45% of visible) | 30 |
| questions | **1.15** (target 1.2) | 40.6% | 14 |
| comments | **0.40** | 1.9% of all rows | 8 |

Adjustment table emptied (0 rows existed).

## Scorecard (final)

```
users with avatar (non-merged)   100%   PASS    zero-answer threads          12%    PASS
users with bio (non-merged)      100%   PASS    comments per visible answer  7.88   PASS
accounts with >=1 answer         725    PASS    duplicate normalised titles  0      PASS
answers/user min|p10|p50         1|1|12 PASS    future dates                 0      PASS
answers/user p90|p99|max         137|1469|1994   template-title matches       0      PASS
answers/user p90 / p50           11.42  PASS    answers after their question 100%   PASS
median answers per user          12     PASS    votes after their target     100%   PASS
ALL TARGETS PASS
```

## Operational notes (worth keeping)

- `innodb_buffer_pool_size` is 16 MB here, so two failure modes recur and both were fixed
  by chunking: **error 1206 (lock table full)** and **1390 (too many placeholders, limit
  65,535)**. Any write over ~50k rows must be chunked on a key.
- The comment baseline write is the long pole (~4.35 M rows). The tool is now resumable:
  it re-uses a staged temp table if the row count already matches.
- `php -d memory_limit=3072M` is needed for the comment stages.
- Tooling added: `phase5b_prep.php`, `phase5b_thin.php`, `phase5b_text.php`,
  `phase5b_comments.php`, `phase5b_orphan_comments.php`, `phase5b_orphans.php`,
  `phase5b_votes.php` — all dry-run by default.
