# Phase 2 — URL & taxonomy architecture

## 1. Route inventory and indexability classification

Sources: `routes/web.php`, `routes/quesvi.php`, `routes/content.php`, `routes/dashboard.php`,
`routes/communities.php`, `routes/qa-public.php`, `routes/qa-write.php`, `routes/admin.php`.

| Route | File:line | Indexable by design | Notes |
|---|---|---|---|
| `/` | `routes/web.php:7` | **yes** | landing feed |
| `/{slug}` | `routes/web.php:44-45` | **yes** | canonical thread permalink, registered last |
| `/q/{id}/{slug?}` | `routes/quesvi.php:13` | no (301 → `/{slug}`) | legacy shape, kept for indexed URLs |
| `/my-feed` | `routes/quesvi.php` | no (301 → `/dashboard`) | legacy route retained only to send old links to the dashboard |
| `/discover`, `/search` | `routes/quesvi.php:9-10` | `/discover` yes, `/search` **noindex** | `QuesviController.php:215` |
| `/topics` | `routes/quesvi.php:11` | yes | hub index |
| `/topics/{slug}` | `routes/quesvi.php:12` | yes | 307 hubs, all indexable |
| `/user/{username}` | `routes/quesvi.php:15` | yes | canonical profile |
| `/people`, `/people/{id}`, `/people/imported/{id}` | `routes/quesvi.php:14,16,17` | `/people` yes; the other two 301 | redirects at `QuesviController.php:320-322`, `:357-360` |
| `/answers/{id}` | `routes/quesvi.php:18` | no (**302**) | `AnswerLinkController` → thread URL + `?answer_sort&page#anchor` |
| `/comments/{id}` | `routes/quesvi.php:19` | no (**302**) | `CommentLinkController` → `answers/{id}/comments?page#anchor` |
| `/answers/{id}/comments` | `routes/quesvi.php:17` | **yes in practice, unlinked** | the only reply-bearing HTML URL |
| `/sitemap.xml` | `routes/quesvi.php:20` | n/a | single file |
| `/saved`, `/questions`, `/question_view`, `/dashboard`, `/feed*`, `/settings`, `/notifications*`, `/messages*`, `/communities*`, `/drafts*`, `/moderation*`, `/reports`, `/admin/*` | `routes/{dashboard,content,communities,qa-write,admin}.php` | **member/admin feeds → noindex** | see `03-index-controls.md` |
| `/login`, `/signup`, `/forgot`, `/reset`, `/verify`, `/logout` | `routes/web.php:11-25` | only `/reset`,`/verify` matter | auth pages carry `noindex` |

## 2. Thread URLs — flat, slug-only, no ID

- Canonical shape is **root-level and flat**: `/{slug}` (`ContentAccess::questionUrl()` → `app_url($slug)`).
- Slugs are real, unique and backfilled by
  `database/migrations/2026_11_01_000000_add_question_slugs.php`; verified state:
  `SELECT COUNT(*), COUNT(DISTINCT slug) FROM questions` → **6,541 / 6,541**, 0 collisions,
  0 collisions with reserved route words (migration appends `-discussion` for those).
- Trade-off found: the URL contains **no immutable ID**, so a title edit that changes the
  slug breaks the old URL unless a redirect row is kept (today `questions.slug` is written
  once; `question_seo.canonical_url` is the only override and it was nulled for `/q/` shapes).
- Legacy `/q/{id}/{slug?}` is a **301** into `/{slug}` with validated query preserved
  (`QuesviController.php:239-245`), and `/{slug}` is registered last so every named route wins.

## 3. Taxonomy: one model, no editorial layer

- Only one taxonomy model exists: `topics` (**307 rows**) plus `topic_admin_metadata`
  (hidden/icon/featured/description). There is **no separate tag model** — so "category" and
  "tag" are the same thing here.
- `topic_admin_metadata.description` is **0 rows** (command → `topics_with_desc = 0`), so every
  `/topics/*` page falls back to the same generic meta line
  ("Ask questions, explore topics and learn from people." — rendered on `/topics/carding`).
- Hub pages are **bare lists**: `resources/views/quesvi/feed.blade.php:35` renders the card
  grid; there is no intro text, no curated ordering, no "sticky index thread" concept.
- **No editorial/wiki layer at all** — every page is UGC. The `data/schema` tables hold only
  cards/logs/crypto/crypto history; there is no `pages`/`guides` table and no route for one.

## 4. Duplicate-URL risk register

| Risk | Evidence | Severity |
|---|---|---|
| Two live URLs per answer-based page | `/answers/{id}` 302 → `/{slug}?answer_sort=…&page=…#answer-{id}` (`AnswerLinkController`) | MEDIUM — 302, not 301, and the target carries query + fragment |
| Query-param variants of threads | `answer_sort=newest|oldest|liked`, `page` (`routes/quesvi.php:13`, `QuesviController.php:238`) | LOW — canonical drops the query for page 1 and self-canonicals for page ≥2 (`layouts/_head.blade.php:9-10`) |
| `/q/{id}`, `/q/{id}/wrong-slug`, `/q/{id}/right-slug` | all 301 to the same canonical | LOW — clean |
| `/people/{id}` and `/people/imported/{id}` | 301 → `/user/{username}` (verified live) | LOW |
| Case handling | `/user/{username}` resolves case-insensitively (`QuesviController.php:343`), slugs are lower-case | LOW |
| Trailing slash | no explicit rule in `.htaccess` or routes | **UNVERIFIED** (`/topics/carding/` behaviour not tested) |
| Session IDs in URLs | `SESSION_DRIVER=file` (`.env`) | LOW — no `?PHPSESSID` |
| Reply anchors | `#comment-{id}` created by `CommentLinkController` | LOW — fragment only |

## 5. Breadcrumbs

- Visible trail exists on threads only — `resources/views/quesvi/show.blade.php:4`
  (`Home › {topic} › Question`).
- Matching `BreadcrumbList` JSON-LD is emitted when `seo['breadcrumbs']` is set
  (`QuesviController.php:281-286` → `layouts/_head.blade.php:48-58`).
- **Missing** on `/topics`, `/topics/{slug}`, `/user/{username}`, `/people` and `/discover`.

## 6. Soft-404 behaviour

- Real 404s, not soft: `abort_unless($question, 404)` (`QuesviController.php:235`),
  `abort_unless($id > 0, 404)` in `showBySlug`, and `/answers/1` returned **404** when the id
  did not exist (command → `ERR 404`). No redirect-to-home trap.
- `404.blade.php` exists (`resources/views/errors/404.blade.php`).

**Confidence: high.** **Blocking: no blocker in this phase**, but the flat slug-without-ID
model plus two 302 permalink shapes need a decision in Sprint 2.
