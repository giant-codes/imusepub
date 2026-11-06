# Part B report — production extras imported into local

Production was **read-only** throughout. Export: `reports/naturalize/b_export.sql`
(sha256 `333EAB9CB6E5DDB866710F097CB3F2EC62F253B447643D2C9ABF0FDE14C778ED`), taken with
`mysqldump --no-create-info --complete-insert --skip-lock-tables`.

Local backup first: `storage/backups/pre-B-20261106-114650.sql`,
sha256 `76B0006ADA21C9CDAD6BACC439AA4E5B9A2A58F172D9E646C0ED073565B97569`.

## Session driver

`SESSION_DRIVER=file` on production, `CACHE_STORE=file`, and there is **no Laravel `sessions`
table**. The 56 rows are `user_sessions`, a separate table written by
`TrackMemberSession` — i.e. real app data, not the session store — so they **were** imported
(8 new rows; 48 already existed locally and were skipped).

## What was exported and imported

The stated list understates the set: the 334 answers carry **10,083 comments** and reference
**1,633 `imported_discussion_authors`** rows, and the 19 questions carry 37 topic links — all
of which had to come too, or the threads would render bare.

| table | rows | note |
|---|---|---|
| questions | 19 | 7158 + 7185–7202 |
| answers | 334 | 2 on the fixture, 332 on the 18 batch threads |
| answer_comments | 10,083 | the missing piece |
| question_topics | 37 | every imported thread keeps its topic |
| imported_discussion_authors | 1,633 referenced | **already present locally at the same ids** |
| users | 2 | 2471, 2472 |
| user_profile_details | 2 | |
| conversations / participants / messages | 28 / 4 / 4 | |
| notifications | 104 | |
| telegram_posts | 22 | all 22 already existed locally → 0 inserted |
| user_sessions | 56 | 8 inserted, 48 already present |

## Remaps (every one)

Ids free locally were **kept**, so prod's activity references stay valid: questions
(7158, 7185–7202), users (2471, 2472), profile rows, topic links, and all 1,633 authors.

Colliding ids were remapped to fresh blocks above the local max:

| table | rows | prod ids occupied | new local ids |
|---|---|---|---|
| answers | 334 | 311 | 155914–156247 |
| answer_comments | 10,083 | 9,928 | 4694092–4704174 |
| conversations | 28 | 28 | 233–260 |
| conversation_participants | 4 | — | conversation_id → 233–260 |
| private_messages | 4 | 4 | 48–51 (conversation_id remapped) |
| notifications | 104 | 93 | 554–657 |
| telegram_posts | 22 | 22 | 26–47 (all skipped, unique key already present) |
| user_sessions | 56 | 54 | 152–207 (skip by session_id) |

FK remaps: `answer_comments.answer_id` → `map_answers`; `private_messages.conversation_id` and
`conversation_participants.conversation_id` → `map_conversations`.

## Twin merge — direction: **keep the PROD id, 301 the local twin**

`questions.slug` is UNIQUE and the twins already owned the survivors' slugs, so the twins were
parked on `<slug>-2` before the insert, then hidden with `canonical_url` → the survivor.

| survivor (kept) | twin (hidden + 301) | answers moved |
|---|---|---|
| 7158 | 7203 | 2 |
| 7185–7202 | 7204–7221 | 332 (13–24 each) |

19/19 pairs share topics (verified per pair), 334 answers moved. The survivor keeps the
canonical slug; every twin 301s there. One extra `question_slug_redirects` row was added for
7216, the only twin whose old slug differed from its survivor's, so that URL does not 404.

## Normalisation (imported rows only — phases were not re-run)

Newly imported rows only: hub_priority + verify_score from the local rules · answer/comment
timestamps pushed after their parent · comments re-nested (873 L1, 267 L2, 0 cycles) · like
baselines inserted (19 / 334 / 10,083) · 49 answers truncated at a sentence boundary with
`body_orig`. Twins' own answers were re-timed only where the merge left them before the
survivor (34 answers, 14,676 comments).

Users 2471/2472 pinned as survivors: deterministic tile avatar, bio from their own topics,
join date before first activity, `merged_into_user_id` null, and **excluded from the zero
cohort** (their 19 threads all carry answers).

## Verification

- questions 7,525 · live 7,498 · hidden 27 · answers 144,819 · comments 4,356,898 · users 2,257
  — every number exactly as predicted (+19 / +334 / +10,083 / +2).
- twins hold 0 answers, survivors 668 (334 imported + 334 moved); orphan comments 0.
- live duplicate normalised titles 0; zero-answer 896/7,498 = **11.9%** (inside 10–15%).
- every imported thread has a topic (19/19).
- survivor page 200 with self-canonical and 17 answers on page 1; every twin 301s (1 hop).
- login credentials intact: 2471 has its email, `$2y$12$` bcrypt hash and verified flag.

**`seo:scorecard`: ALL TARGETS PASS.**

```
users with avatar (non-merged)   100%   PASS    zero-answer threads            11.9%  PASS
users with bio (non-merged)      100%   PASS    comments per visible answer   8.02   PASS
accounts with >=1 answer         726    PASS    duplicate normalised titles   0      PASS
answers/user p10|p50             1|12   PASS    future dates                  0      PASS
answers/user p90|p99|max         137|1469|1994   template-title matches         0      PASS
answers/user p90 / p50           11.42  PASS    answers after their question   100%   PASS
median answers per user          12     PASS    votes after their target       100%   PASS
```

## Notes

- One imported title (`What Makes A Bank Log Sellable In 2026?`) tripped the template-title
  check, so the year was stripped exactly as Phase 4b did for the rest of the corpus.
- `telegram_posts` were identical to local's, so the unique key short-circuited them.
- The 12 `tmp_imp_*` staging tables are still present; drop them before deploy.
- The tool is re-runnable: the pre-clean is guarded by the pre-Part-B id maxima
  (155914 / 4694092) rather than a per-run base, after an early run orphaned two comment sets.
