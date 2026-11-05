## A. Answers per thread

threads: 7,506

| metric | value |
|---|---|
| p0 | 0 |
| p1 | 13 |
| p10 | 14 |
| p25 | 16 |
| p50 | 19 |
| p75 | 23 |
| p90 | 24 |
| p95 | 25 |
| p99 | 26 |
| min | 0 |
| max | 46 |
| mean | 19.25 |

| threshold | threads |
|---|---|
| <= 0 answers | 6 |
| <= 1 answers | 7 |
| <= 3 answers | 9 |
| <= 5 answers | 9 |
| <= 10 answers | 9 |
| <= 20 answers | 4,434 |

exactly 0 answers: 6
7% of 7,506 = 525 zero-answer threads needed
threads at <=3 answers (all could go zero without touching a busy thread): 9

## B. Comments per answer

answers: 144,485 · mean comments per answer: 30.08

| bucket | answers |
|---|---|
| 0 | 3 |
| 1-2 | 1 |
| 3-9 | 2,463 |
| 10-40 | 142,018 |
| 40+ | 0 |

- answers over 5 comments: 144,161
- answers over 10 comments: 141,981
- answers over 15 comments: 141,857
- answers over 20 comments: 141,856
- answers over 25 comments: 121,571
- answers over 40 comments: 0
- answers over 60 comments: 0
- p50 30 · p90 36 · p99 37 · max 37

## C. Vote display and storage

LikeCount::questionExpr/answerExpr/commentExpr sums exactly three things:
  1. COUNT(*) of the native *_likes table (real clicks)
  2. SUM(like_count) of historical_*_like_baselines (the seeded floor)
  3. SUM(adjustment) of content_like_adjustments (moderator delta)

| shape | native rows | baseline rows | baseline sum | adjustment rows |
|---|---|---|---|---|
| question | 197 | 7,506 | 12,196,294 | 0 |
| answer | 153 | 144,485 | 55,547,106 | 0 |
| comment | 1 | 4,346,815 | 208,654,927 | 0 |

Like toggle target (QaInteractionController): questionLike -> question_likes, answerLike -> answer_likes,
commentLike -> comment_likes. It only insertOrIgnore/delete on *_likes and re-reads the collapsed scalar.
=> rewriting historical_*_like_baselines.like_count cannot double-count: the 351 native rows live in a
   different table and are summed by COUNT(*), not by the baseline.

## D. Answer body length

| bucket | answers |
|---|---|
| <40 | 3 |
| 40-119 | 5 |
| 120-399 | 128,003 |
| 400+ | 16,474 |

p10 198 · p50 292 · p90 404 · mean 299.8

## D2. Question body length (the sub-40 cohort the brief refers to)

| bucket | questions |
|---|---|
| 0 | 0 |
| 1-39 | 2,984 |
| 40-119 | 4,397 |
| 120-399 | 124 |
| 400+ | 1 |

questions under 40 chars total: 2,984 · p50 43 · mean 56.1
