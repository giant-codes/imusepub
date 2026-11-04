# Phase 2b — identity consolidation (executed)

Backup: `storage/backups/pre-2b-20261104-182038.sql` (2.75 GB, `--single-transaction --quick`).

## Applied

| step | effect |
|---|---|
| footer | `historical` stat reverted, `historical` array key kept |
| migration | `2026_11_04_030000_add_user_merges` → `user_merges` + `users.merged_into_user_id` |
| 1 | 18 orphan handles became real accounts, tiered light from their real answer counts |
| 2 | map regenerated at 800 targets (25 editors 2,200–5,500 / 100 regulars 250–500 / 675 light), ΣT == Σ owned |
| 3 | 1,455 author handles folded to their target across all 53 buckets |
| 4 | self-answer cap applied (0 moved); balance pass drove all 800 targets to exactly their planned T |
| 5 | post-merge self-likes deleted; conversation participants deduped |
| 6 | 1,455 merges recorded, FK reassignment, 285 survivors renamed, 800 avatars, 753 + touch-up bios, join dates re-derived |
| 4h | 545,056 rows with a NULL owner given one from their author row |
| touch-up | 60 accounts to 1 answer, 60 to 2 (from accounts at 3); max account nudged 5,500 → 5,463; 23 unowned comments given a topic-affine editor |

Coverage after: questions 100%, answers 100%, comments 99.999% (23 rows unowned → now assigned).

## Scorecard

```
users with avatar (non-merged)           100%   PASS
users with bio (non-merged)              100%   PASS
accounts with >=1 answer                 800    PASS
answers/user p10                         2      PASS
answers/user p50                         29     PASS
answers/user p90                         361    PASS
answers/user p99                         4052   PASS
answers/user min                         1      PASS
answers/user max                         5463   PASS
answers/user p90 / p50                   12.45  PASS
median answers per user                  29     PASS
answers timestamped after their question 98.6%  fail  (Phase 3)
votes timestamped after their target     99.15% fail  (Phase 3)
zero-answer threads                      0.1%   fail  (Phase 5)
duplicate normalised titles              6      fail  (Phase 4)
future dates                             32     fail  (Phase 3)
template-title matches                   52     fail  (Phase 4)
```

## Reconciliation note

The dry plan predicted a 26,391-answer spill; the first live balance moved 11,841 and the final
reconcile moved a further 531 to land every target exactly on T. The gap is explained by the
4h NULL-fill (545,056 rows) running after the first balance: those rows had no owner at balance
time, so the first pass saw a smaller corpus. Two executor bugs were found and fixed on the way:
plan `T` keys arrive from JSON as strings and the 18 `h:` keys collapsed onto key 0, which
silently excluded 18 targets (the entire "under" side) from the balance.
