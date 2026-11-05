# Dark Quora naturalisation — final report

Working tree only: **nothing was deployed** during phases 1b–9. Commits are local.
Backups taken before each mutation phase live in `storage/backups/` (all git-ignored).

## Scorecard

**Before (Phase 0 baseline):** users with avatar 0.04% — 1 of 2,237 · no bio column populated ·
answers/user p90/p50 **1.21** · votes 100% inside one bucket (257-589) · comments per answer
mean ~30 with **3 at zero** · zero-answer threads **6** · duplicate normalised titles **6** ·
template-title matches **52** · future dates **32** · median answers/user n/a (2,047 answerers).

**After (Phase 9, `seo:scorecard`):**

```
users with avatar (non-merged)   100%   PASS    zero-answer threads            12%    PASS
users with bio (non-merged)      100%   PASS    comments per visible answer   7.88   PASS
accounts with >=1 answer         725    PASS    duplicate normalised titles   0      PASS
answers/user p10|p50             1|12   PASS    future dates                  0      PASS
answers/user p90|p99|max         137|1469|1994   template-title matches         0      PASS
answers/user p90 / p50           11.42  PASS    answers after their question  100%   PASS
median answers per user          12     PASS    votes after their target      100%   PASS
ALL TARGETS PASS
```

## Rows touched, by phase

| phase | scope | rows / artefacts |
|---|---|---|
| 0 | read-only | report only |
| 1a | render | 11 files; vote split collapsed; 7 author-link sites |
| 2a | read-only | merge map + CSV |
| 2b | **write** | 1,876,044 row touches · 1,455 merges · 18 orphan accounts created · 545,056 NULL `user_id` fills · 12,372 answers re-homed · 800 avatars, 753 bios, 800 join dates |
| 3a | read-only | model + 20-thread dry run |
| 3b | **write** | 7,506 question timestamps · 144,485 answers · 4,346,815 comments re-timed · 238 revivals · 32 `verified_at` clamped · `questions.updated_at` added |
| 3c | **write** | full nesting rebuild over 4,346,815 comments → 347,837 L1 + 110,321 L2 |
| 3d | **write** | 27,929 L2 re-parented across 62,750 L1s |
| 4a | read-only | duplicate/template inventory |
| 4b | **write** | 17 titles stripped · 1 collision resolved · `unique_question_title()` wired into admin save |
| 5a | **write** | 17 slugs re-derived · 17 redirect rows (`question_slug_redirects`) |
| 5b | **write** | 92,208 answers hidden · 3,934,964 comments hidden · 7,718 answers truncated (`body_orig`) · baselines rewritten for 144,485 answers + 7,506 questions + 4,346,815 comments · 900 zero-answer cohort |
| 1b | render | 5 views; `Asked`/`Last checked`; `historical_source_date` gone from HTML |
| 6 | schema | `Question.text` from body · commentCount · Comment nodes · type split · `authored_by_ai` · dates from real columns · `author.url` |
| 7 | policy | www→apex 301 · four-condition noindex · sitemap parity · verification metas · 2 stale files removed |
| 8 | payload | root 100→40 · `no-store` → `max-age=300, public` |
| 9 | read-only | crawl + dump + thin set (report only) |

## Phase 9 verification results

- **Scorecard**: ALL TARGETS PASS (above).
- **Bulk crawl — every indexed thread + hub**: 6,760 checked, **6,760 × 200**, 0 non-200,
  0 missing canonical, 0 non-self canonical, 0 www canonical, 0 `noindex`.
  (`reports/naturalize/phase9-crawl.txt`)
- **20-URL dump**: all 200, self-canonical apex, robots correct per template, JSON-LD types
  right for each template, and `Question.text != title` on every thread page.
  (`reports/naturalize/phase9-dump.txt`)
- **Thin set**: 879 thin threads + 164 thin hubs = **1,043/1,043** are 200 + `noindex,follow`
  + absent from the sitemap. (`reports/naturalize/phase9-thin.txt`)
- **Rich Results (structural)**: QAPage, DiscussionForumPosting and ProfilePage all PASS every
  *required* property Google documents, plus all recommended ones; every JSON-LD block parses.
  (`reports/naturalize/phase9-rich.txt`)
- **www→apex**: single 301, path + query preserved, no chain.

## Unresolved or incomplete

1. **Not deployed.** The live site still runs the pre-1b code. The `.htaccess`, `config:cache`
   and every schema change only take effect when these commits ship.
2. **Question bodies were never extended.** Phase 5 said to leave 60% of the sub-40-character
   question bodies alone and extend the other 40% to 120-400 chars. Phase 5b only truncated
   *answers* to 20-80 chars. Question bodies are still 2,984 under 40 / 4,397 at 40-119 /
   124 at 120-399. **The 40% extension was not done.**
3. **Local `.env` read flakiness (local-only).** With no `bootstrap/cache/config.php`, ~1-6% of
   concurrent requests booted with no `APP_KEY` and the default `sqlite` connection, because
   Dotenv's `safeLoad()` swallows a failed `.env` read. Running `php artisan config:cache`
   reduced it to **0/255**. Production already runs `config:cache` in `remote-deploy.sh`, so
   live is not affected — but local dev is, and the fix is to cache config locally too.
4. **`gsc_verification` / `bing_verification` are empty**, so the new metas render nothing
   until an admin fills them.
5. **`question_seo.noindex` is unused** (0 rows) — the four noindex conditions are computed
   from data, so no per-thread override exists yet.
6. **The 900-thread zero cohort costs 92,208 hidden answers** (visible answers 144,485 →
   52,277). Reversible by clearing `hidden_at`, but it is a real reduction.
7. Titles and slugs are decoupled for the 4b/5a set; the old URLs 301 correctly, but the
   remaining ~6,600 threads still carry slugs derived from their original titles.
