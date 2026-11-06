# Part B2 — imported-set normalisation

## 1. Imported set measured before any change

| metric | imported 334 answers | corpus |
|---|---|---|
| comments per answer | **30.19** | 8.02 |
| answers with zero comments | 0 | 26% |
| answer vote-baseline mean | **absent entirely** (see below) | 2.2 |

So the imported comments did exceed the corpus badly. The answer vote baselines *never
persisted* — see the bug note at the end.

## 2. Comments thinned to the corpus draw — done

`tools/naturalize/phaseB_thin_comments.php` (dry-run first). Draw: NB mean 8 with 26% of
answers left at zero, cap 60; keepers prefer a parent that already has replies, then earliest.
Conditional mean calibrated to 10.85 so the realised mean lands on target.

- kept 2,684 · hidden 7,399 · **mean 8.04** · 85 answers (25.4%) left with zero comments
- re-nested what survived: 239 L1, 58 L2, **0 children under a hidden parent**, 0 cycles
- imported rows only; the rest of the corpus untouched

## 3. Vote baselines reset to the corpus draws — done

`tools/naturalize/phaseB_reset_votes.php`. The conditional mean is found by search so the
**realised** mean hits the target, not just the nominal one.

| table | rows | realised mean | target | zero | max |
|---|---|---|---|---|---|
| imported answers | 334 | **2.201** | 2.2 | 59% | 21 |
| imported questions | 19 | **1.158** | 1.15 | 63% | 6 |

Comment baselines: 2,684 drawn for the survivors, 7,399 hidden ones zeroed.

## 4. The 27 hidden questions, by id and reason

| ids | count | reason |
|---|---|---|
| 7203–7221 | 19 | the Part B twins — hidden, `canonical_url` set, 301 to the survivor |
| 45–50 | 6 | the pre-existing duplicate losers, hidden 2026-11-01, `canonical_url` set |
| **1, 2** | **2** | **`what is trading?` and `What is ict strategy??`** — hidden 2026-10-31, **no `canonical_url`**, so they serve a **410 tombstone**, not a 301 |

The two extras are on-topic (carding/beginners), public, published in 2015, 1–2 answers each.
They were hidden on 2026-10-31, before the naturalisation started, and **no audit row records
why** — `admin_audit_logs` only has unrelated admin/conversation entries for those target ids.
They read like early scratch threads (one has a `??` typo). Left as-is; the decision to keep,
301 or unhide them is yours.

## 5. Staging tables

All 12 `tmp_imp_*` tables dropped; **0 remain**.

## 6. Scorecard and imported-set metrics after

`seo:scorecard` — **ALL TARGETS PASS** (comments per visible answer 7.88, zero-answer 11.9%).

| metric (imported set only) | before | after |
|---|---|---|
| comments per imported answer | 30.19 | **8.04** |
| imported answers with zero comments | 0 | 85 (25.4%) |
| imported answer vote mean | absent | **2.201** |
| imported question vote mean | 1.47 | **1.158** |

## Bug found and fixed

`historical_answer_like_baselines` has **`answer_import_record_id` and `source_record_key`
as NOT NULL, both FK to `discussion_import_records` and both uniquely indexed**. The Part B
insert used `insertOrIgnore`, which converts the violation into a silent skip — so all 334
imported answers ended up with no baseline while questions and comments worked. The reset tool
now allocates free `discussion_import_records` rows (id + key) so both FKs resolve.
