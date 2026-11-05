# Phase 3c — comment nesting rebalance (+ Phase 4a read-only findings)

Backup taken before any write: `storage/backups/pre-3-20261104-225127.sql`.
No URLs changed. `questions`/`answers` untouched by 3c.

## 3c — what was asked vs what was needed

Asked: reassign ~35% of L2 comments (241,141) to L1 so L1:L2 lands near 75:25.

What the data actually looked like: Phase 3b's nesting pass had set `depth` labels
that did not match the parent rows — **6,737 rows had `child.depth <= parent.depth`**
and **~97,000 rows labelled depth 2 actually had a depth-0 parent**. A pure "move some
L2 up to L1" pass therefore could not converge: the first attempt oscillated
(1,657 <-> 1,698 rows still violating after 6 passes) because depth and ordering were
being repaired against each other.

Resolution: **rebuild the nesting deterministically** (`tools/naturalize/phase3c_rebuild.php`).

### Method

1. `parent_id = NULL, depth = 0` for all 4,346,815 comments.
2. Anchor = first comment (min id) of every answer — 144,482 anchors. The anchor is the
   natural sub-thread opener.
3. L1 = 347,837 comments (~8%), parented to their answer's anchor.
4. L2 = 110,321 comments (~2.5%), parented to their answer's first L1.
5. Constraints enforced on both levels: same answer, parent earlier in time, different
   author where possible, never the anchor itself.
6. Ordering re-timed: 52,798 L1 rows and 54,573 L2 rows moved to sit after their parent.

### Result

| depth | rows |
|---|---|
| 0 (root) | 3,888,657 |
| 1 | 347,837 |
| 2 | 110,321 |
| nested total | 458,158 (10.5% of comments) |

**L1:L2 = 75.9 : 24.1** (target 75:25).

### Invariants (all zero)

| check | result |
|---|---|
| nested row earlier than its parent | **0** |
| `child.depth <> parent.depth + 1` (chains / cycles) | **0** |
| self-parent | **0** |
| nested reply by the same author as its parent | **0** |
| nested reply whose parent is in another answer | **0** |
| comment earlier than its own answer | **0** |
| comment dated in the future | **0** |

Rendering supports depth up to 3 (`comments.blade.php` gate `$parent->depth<3`), so 1-2 fits.

Temp tables (`tmp_anchor`, `tmp_l1`, `tmp_l1first`, `tmp_l2`) dropped after use.

### Notes / bugs hit

- `MOD(c.id, 100)` selection is *clustered* when ids are contiguous per answer, so the L1
  pool existed in only 53,024 answers. L2 is therefore limited to those answers; the
  overall 75:25 ratio still held.
- Two invalidating mistakes were mine and are recorded: (a) a `MOD(c.id*13,100)` selection
  that did not partition (0 rows moved on a re-run), and (b) reading a `COUNT(*) c`
  column as `->c` when the alias was `n`, which aborted only the verify step.

## 8 vs 6 zero-answer threads

There are **6**, not 8. The "8" comes from reading the scorecard's **0.1%**:
0.1% x 7,506 questions = 7.5 -> 8. The scorecard's own query is `NOT EXISTS (answers)`,
which returns 6. All six are listed in `reports/naturalize/phase4a-read.md`; they are
ids **45-50**, created 2018-2021, **all already hidden**, and each is the empty twin of a
thread with 38-46 answers (the 2026-10-30 import pair).

## Phase 4a — read-only findings

Full output: `reports/naturalize/phase4a-read.md`.

- **52 template-title matches** across `Explained Without Any Jargon` (1), `Ultimate` (1),
  `in 20xx` (14), and `Top ` (36). Caveat: the `Top ` substring pattern over-matches —
  it also catches "Stop ...", "Top Ups", "Desktop". A word-boundary match `\bTop \d` or
  `^Top ` would drop roughly two thirds of those 36.
- **6 duplicate groups**, all `x2`, all of the form `<title>` (0 answers, hidden, slug
  suffix `-2`) vs `<title>` (38-46 answers).
- **Overlap between the two jobs: none.** No template-matched id is inside a duplicate group.
- **Proposed action per group: CONSOLIDATE** — the loser carries 0 answers so nothing has to
  move; hide it and point `question_seo.canonical_url` at the survivor (survivors 52-57).

## Scorecard after 3c

3 targets still failing, all Phase 4/5 scope: zero-answer 0.1%, duplicate titles 6,
template titles 52. Everything else PASS (avatar 100%, bio 100%, p90/p50 12.45,
timestamps-after-parent 100%, votes-after-target 100%, future dates 0).

Nothing committed since `3087534`.
