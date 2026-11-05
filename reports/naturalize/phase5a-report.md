# Phase 5a report — engagement discovery (A–D) + slug re-derivation (E)

Read-only for A-D (no writes). E writes, and was committed.

## A. Answers per thread — the distribution is flat

| metric | value |
|---|---|
| threads | 7,506 |
| p1 | 13 |
| p10 | 14 |
| p25 | 16 |
| p50 | 19 |
| p75 | 23 |
| p90 | 24 |
| p99 | 26 |
| min | 0 |
| max | 46 |
| mean | 19.25 |

| threshold | threads |
|---|---|
| 0 answers | 6 |
| <= 1 | 7 |
| <= 3 | 9 |
| <= 5 | 9 |
| <= 10 | 9 |
| <= 20 | 4,434 |

7% of 7,506 = **525** zero-answer threads needed.

**Answer to the question asked: only 9 threads currently sit at <=3 answers.** So the
zero-answer cohort cannot be sourced from naturally thin threads — the corpus is close to
uniform, with essentially every thread holding 13-46 answers. Making 525 threads
zero-answer means unpublishing the answer sets of the 525 thinnest, which costs:

- thinnest 525 threads: every one is <=13 answers · unpublishing removes 6,702 answers (4.6% of 144,485)
- thinnest 750: <=14 answers · removes 9,839 answers (6.8%)

So a 525-thread cohort is affordable (4.6% of visible answers) and lands the metric at
7.0%. It also means the 7,506 "-answer distribution" is the single flattest thing left on
the site — p10 14 vs p90 24.

## B. Comments per answer — also flat, and nothing like the target

| bucket | answers |
|---|---|
| 0 | 3 |
| 1-2 | 1 |
| 3-9 | 2,463 |
| 10-40 | 142,018 |
| 40+ | 0 |

mean **30.08** · p50 30 · p90 36 · p99 37 · max **37**

- answers over 25 comments: 121,571
- answers over 40: 0
- answers over 60: 0

The brief's Phase 5 target (negative binomial, mean ≈ 8, ~25% at zero) is nowhere near
today's shape: comments were never re-drawn, only re-timed by 3b/3c. 144,482 of 144,485
answers have between 1 and 40 comments, so this needs a full baseline rewrite, not a nudge.
Note also that zero-comment answers are only 3, so "25% at zero" implies thinning
enormous numbers of comments, or accepting a much higher mean.

## C. Vote display and storage — rewrite is safe

`LikeCount` sums exactly three things, per shape:

1. `COUNT(*)` of the native `question_likes` / `answer_likes` / `comment_likes` row set
2. `SUM(like_count)` of `historical_*_like_baselines`
3. `SUM(adjustment)` of `content_like_adjustments`

| shape | native rows | baseline rows | baseline sum | adjustment rows |
|---|---|---|---|---|
| question | 197 | 7,506 | 12,196,294 | 0 |
| answer | 153 | 144,485 | 55,547,106 | 0 |
| comment | 1 | 4,346,815 | 208,654,927 | 0 |

The like toggle (`QaInteractionController::questionLike/answerLike/commentLike`) only
`insertOrIgnore`s and `delete`s on `*_likes`, then re-reads the collapsed scalar. It never
touches the baseline or the adjustment. **So rewriting `historical_*_like_baselines.like_count`
to a target distribution cannot double-count the 351 existing real rows** — they live in a
different table and are summed with `COUNT(*)`, additively. 0 adjustment rows exist, so
nothing is offsetting.

## D. Body length

Answers: `<40` **3** · `40-119` **5** · `120-399` 128,003 · `400+` 16,474 · p10 198 · p50 292 · p90 404 · mean 299.8.
So the answer side has no short-body problem at all; the bimodal spread the brief wants to
preserve is really about questions.

Questions: `1-39` **2,984** · `40-119` 4,397 · `120-399` 124 · `400+` 1 · p50 43 · mean 56.1.
This is the "2,984 under 40 characters" cohort — 39.7% of all threads.

## E. Slug re-derivation + 301s (written and committed)

Phase 4b changed 17 titles but deliberately left their slugs alone, so 17 permalinks no
longer described their thread. They are now re-derived and the old URLs are preserved.

- new migration `2026_11_04_050000_create_question_slug_redirects` (slug PK, question_id, created_at)
- `QuesviController::showBySlug()` falls back to the redirect table when a slug is not a live
  `questions.slug`, then `show()` issues the 301
- `tools/naturalize/phase5a_reslug.php` (dry-run by default) re-derived all 17, reserving the
  existing slug space so two rewrites cannot collide; 7924 needed a `-2` suffix because
  `what-are-the-best-carding-tools-and-checkers-right-now` is already taken by 7508

Verified: all 17 retired slugs return **301** to the new slug, all 17 new slugs return
**200**, the sitemap now carries only the new slugs, and the legacy `/q/{id}/{slug}` shape
still 301s.

Sample: `what-is-carding-explained-without-any-jargon` -> 301 -> `/what-is-carding` (200);
`is-carding-dead-in-2026` -> 301 -> `/is-carding-dead` (200).

## Implication for Phase 5b (not applied)

1. Zero-answer: unpublish the answer sets of the 525 thinnest threads (each <=13 answers,
   costing 4.6% of visible answers). Nothing in the data resists this.
2. Comments: this is the big one — mean 30 → target ~8 with a 25% zero bucket means
   rewriting the comment-count shape, and 4.3M comment rows are attached, so "keep the rows,
   change the counts" has to be decided explicitly (comments are separate rows: a count is
   how many rows point at an answer, so thinning means hiding/deleting rows).
3. Votes: safe to rewrite the baselines, per C.
4. Bodies: the 2,984 short ones are questions, not answers; the plan should target question
   bodies, not answers.
