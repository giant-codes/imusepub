# Phase 5 — Structured data

## 1. Inventory — everything that is emitted today

All JSON-LD, all inline `<script type="application/ld+json">`. No microdata, no RDFa.

| # | Type | Emitter | Condition | Notes |
|---|---|---|---|---|
| 1 | `WebSite` + `SearchAction` | `resources/views/layouts/_head.blade.php:36-46` | always | `target` → `/discover?q={search_term_string}` |
| 2 | `BreadcrumbList` | `resources/views/layouts/_head.blade.php:48-58` | only when `$pageSeo['breadcrumbs']` is set | set **only** inside `show()` (`QuesviController.php:281-286`) → threads only |
| 3 | `QAPage` | `app/Http/Controllers/QuesviController.php` via `$seo['structured_data']`, rendered at `_head.blade.php:68` | guest **and** `audience=public` **and** indexing allowed **and** not `noindex` **and** answers not empty | the only content schema |
| 4 | *(nothing else)* | — | — | no `Organization`, no `ProfilePage`, no `DiscussionForumPosting`, no `Article` |

Live confirmation: a thread page emits exactly **3** JSON-LD blocks in this order
(WebSite, BreadcrumbList, QAPage) — command → `jsonld: 3`.

## 2. Required-property audit of the `QAPage`

- `mainEntity` → `Question` with `name`, `text`, `answerCount`, `datePublished`, `author.name`
  — present. **Gap:** `author` is a bare `Person` name with no `url` to the profile page, even
  though `/user/{username}` now exists.
- `suggestedAnswer[]` with `text`, `url`, `upvoteCount`, `author.name` — present.
  **Gap:** `text` is `strip_tags(sanitizeHtml($a->body))`, i.e. **full answer bodies are
  duplicated into JSON-LD**. Google's forum guidance prefers microdata/RDFA here precisely to
  avoid doubling documents; here every thread pays for its answers twice (HTML + JSON-LD).
- **Gap:** only the **15 answers of the current page** are described, and **no replies at all**
  (`answer_comments` never appears in schema) — consistent with the Phase 1 blocker, but it
  means the 3.78M replies contribute zero structured data.
- **Gap:** no `acceptedAnswer`. The product has no accept-answer feature and never emits the
  field, so Google cannot show the "accepted" treatment on any thread.
- **Gap:** `datePublished` is derived from `strtotime($question->published_at)` but no
  `dateModified` is emitted anywhere (verified: 0 hits for `dateModified` in `app/`).

## 3. Type choice vs Google's forum guidance

- `QAPage` is **appropriate and correct** for these threads (one question, many answers) — the
  repo is on the right side of that rule.
- `DiscussionForumPosting` is the alternative the spec allows; given the community framing
  (carding/crypto veterans, 6,541 threads, 3.78M replies) it is worth A/B testing because it
  accepts `Comment` children and `interactionStatistic`, which this UI already renders.
- **`Article` is unused and currently has nothing to attach to** — there is no editorial/wiki
  layer (see `02-urls-taxonomy.md` §3). Any hand-written "master method" page would need a new
  model + route before `Article` becomes possible.
- `ProfilePage` should be on `/user/{username}`; today profiles carry only WebSite +
  SearchAction.
- `Organization` is absent, matching the absent about/contact/editorial pages
  (`09-trust-eeat.md`).

## 4. Recommended-property gaps (all missing)

| Property | Status | Where it would attach |
|---|---|---|
| `dateModified` | **missing** (0 hits) | `Question`, `Answer`, `Comment` |
| `interactionStatistic` | **missing** | the UI already renders like counts — the question like baseline is seeded 382–3798, answer 257–589, reply 18–96 (verified ranges), so the numbers exist to describe |
| `creativeWorkStatus: Deleted` | **missing** | `hidden_at` exists on questions/answers/comments, but hidden rows 404 instead of rendering a tombstone |
| `isPartOf` | **missing** | would tie an answer to its `Question` and a thread to its topic hub |
| `sharedContent` | **missing** | thread → topic `/topics/{slug}` and profile mapping |
| `digitalSourceType` | **missing** | relevant because most content is imported/seed-generated |
| `author.url` | **missing** | `/user/{username}` exists and is 200, so this is a one-line win |
| `image` on `Question` | **missing** | `media_json` exists on questions (`questions.media_json`) but no `/`-hosted image is referenced in schema |

## 5. Schema on non-eligible pages

- `WebSite` + `SearchAction` are emitted globally, including on noindexed and 404 pages
  (`_head.blade.php:36`), which is harmless.
- `BreadcrumbList` fires only on threads, so `/topics/{slug}` — where a breadcrumb would matter
  most — has none.
- No forum schema is attached to publisher-written content, because there is none; the flip side
  is that every one of the 6,541 threads is presented as pure UGC, which is accurate today.

**Confidence: high.** **Blocking: replies absent from schema (ties to the Phase 1 blocker) and
full-body duplication into JSON-LD.**
