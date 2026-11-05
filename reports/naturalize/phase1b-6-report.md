# Phase 1b + Phase 6 report — date rendering and schema correctness

Verified against rendered HTML on both branches. Scorecard still **ALL TARGETS PASS**.

## Phase 1b — dates

- Question pages now render `Asked <time datetime="…">14 Mar 2023</time>` from `created_at`,
  in the detail card (`quesvi/_card.blade.php`) and the dashboard card (`questions/_card.blade.php`).
- `Last checked <d M Y>` is appended from `verified_at` **only** when it is non-null.
- Answer and comment meta switched from the mixed `historical_date_label()` to plain
  `datetime_label()` off `published_at` / `created_at`.
- New helpers `short_date()` and `datetime_label()`; both are `historical_source_date`-free.

**`historical_source_date` in rendered HTML: 0 hits** on `/`, `/topics`, `/topics/method`,
`/about`, `/editorial-policy`, `/people`, a thread page and a profile page.

Still referenced in code (never rendered): the card column list, the profile-contribution
`min()` and the footer's `historical` count. Left deliberately.

## Phase 6 — schema

| # | item | result |
|---|---|---|
| 4 | `Question.text` = visible body, stripped/escaped — never the title | done; falls back to the title only when the body is empty |
| 5 | `answerCount` = visible answers; `commentCount` = visible comments incl. nested | emitted; **sum equals total visible replies** (checked 8 + 25 = 33 against the DB) |
| 6 | nested replies emit `Comment`, never `Answer` | yes — `suggestedAnswer[].comment[]` carries them |
| 7 | QAPage on every answered thread; DiscussionForumPosting only on zero-answer | measured: answered → QAPage (no DFP); zero-answer → DFP (no QAPage); never both |
| 8 | `authored_by_ai` boolean on questions and answers, default false | migration added; flipping one row to true emits `digitalSourceType: …TrainedAlgorithmicMediaDigitalSource`, false omits the key |
| 9 | `dateModified` := `updated_at`, `datePublished` := `published_at` | done; `verified_at` now appears only in comments, the staleness filter and the card column list |
| 10 | `author.url` on every Person node | 45 Person nodes on a sampled thread, 55 `url` keys — every Person carries one |
| 11 | zero-answer threads stay in the sitemap | confirmed present |

## Honest notes

- The branch condition now tests the **visible** answer count, so a thread whose answers were
  all hidden by Phase 5b correctly becomes a `DiscussionForumPosting` rather than an empty QAPage.
- One bug on the way: the shared `$questionText` / `$commentCount` were first computed inside the
  QAPage branch, so the zero-answer branch 500'd on an undefined variable. Moved above the branch.
- `CARD_COLUMNS` gained `q.created_at`, `q.updated_at` and `q.authored_by_ai`; without the first
  the card would have rendered an empty date on listing pages.
- `dateModified` is only emitted when it differs from `datePublished`, so most threads carry
  only `datePublished`.
