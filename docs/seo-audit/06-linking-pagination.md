# Phase 6 — Internal linking & pagination

## 1. How a newly published thread gets linked (auto, not manual)

- `/discover` orders by `q.published_at DESC` (`app/Http/Controllers/QuesviController.php:209`)
  → a new thread lands on page 1 immediately.
- Every thread is attached to **1–3 topics** which are assigned at import; state verified:
  `threads_without_topic = 0`, `topics_used = 298 / 307`.
- Its topic hubs list it newest-first, and each card links the hub back (`_card.blade.php`
  topic chips) → thread → hub → sibling threads is a 2-click path.
- So no thread is orphaned by publication flow. **The weak link is discovery depth, not
  existence** (see §3).

## 2. Related-thread logic — exists

- Built in `QuesviController.php:287-295`: threads sharing a topic, excluding self, ordered by
  `engagement_score` then recency, `limit(8)`, using a `whereExists` sub-select.
- Rendered in `resources/views/quesvi/show.blade.php:16` as a "Related discussions" list with
  the question title as anchor text, plus a "More in {topic}" link.
- **Gap (LOW): no `rel="next"/"prev"` between siblings inside a category, and no sticky/index
  thread concept** — "sticky master method" threads do not exist as a feature.

## 3. Orphan / depth analysis at current size

| Hub | Threads | Pages (15/page) |
|---|---|---|
| `method` | 2,249 | 150 |
| `crypto` | 693 | 47 |
| `glossary` | 306 | 21 |
| `carding` | 280 | 19 |
| `banks` | 272 | 19 |
| `/discover` (all) | 6,541 | 437 |

- Any single thread is ≤2 clicks from `Home → /topics → hub`, and the related block gives
  lateral entry, so depth is not the risk.
- The risk is **breadth**: the `method` hub is a 2,249-thread catch-all with no sub-split,
  which is where "reachable only past page 5 of its hub" threads live.
- At 10k threads the same maths doubles; see `10-summary.md` §B.

## 4. Pagination implementation — crawlable and correct

- All public lists use `->links()`; `resources/views/vendor/pagination/bootstrap-5.blade.php:1`
  is a one-line shim to `<x-pagination :paginator="$paginator" />`, so the custom component
  (real `<a href>` + `rel="prev"`/`rel="next"` at `components/pagination.blade.php:6,22`) is
  what actually renders site-wide.
- Live verification on page 2 of a feed and a hub: `rel_prev_next = 2`, `robots = index,follow`,
  canonical = **self** (`/discover?page=2`, `/topics/carding?page=2`) — i.e. page 2 is
  self-canonical, not folded into page 1.
- No JS "load more" path exists; `page` is validated `min:1 max:10000`
  (`QuesviController.php:238`).

## 5. Anchor text quality

- Good: card titles are the anchor (`_card.blade.php:6` — `<a href="$question->canonical">`
  wrapping the title), topic chips are topic names, breadcrumb segments are labels,
  related-thread anchors are titles.
- **Generic anchors (LOW):** "Open comments and replies" (`show.blade.php:12`),
  "Explore more questions" (`show.blade.php:16` aside), "Back to feed".
- Inherited/permalinks: `/answers/{id}` and `/comments/{id}` anchors are used for like/comment
  affordances.

## 6. Replies ARE one click from the thread — via an anchor

- `resources/views/quesvi/show.blade.php:12` renders
  `<a href="{{ app_url('answers/'.$answer->id.'/comments') }}">Open comments and replies</a>`
  inside each answer's `<details>` placeholder.
- So replies are crawlable **one hop** from the thread (15 anchors per page), which softens the
  Phase 1 blocker: the reply text is not *in* the thread HTML, but it is linkable and the
  target renders server-side.
- The `data-comments-url="…?fragment=1"` fetch URL is separate and is not an `<a>`.

## 7. Nofollow on internal links

- **0 `nofollow` in `resources/views/quesvi`** — correct, all internal links pass equity.
- The 9 `nofollow` hits are admin chrome/views and three controllers (attachment, draft,
  messaging) where it is appropriate.

**Confidence: high** (live page-2 fetch + file reads + DB counts).
**Blocking: none in this phase.** The actionable items are hub splitting (`method`) and
per-thread `rel=next/prev`.
