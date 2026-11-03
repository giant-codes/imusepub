# Phase 4 — Metadata & heading semantics

## 1. Title templates

- Builder: `app/Http/Controllers/QuesviController.php:431-441` — `seo($title, $description)`
  composes from the `site_title_template` setting (default `{page} · {site}`), with
  `site_name` (default `Quesvi`) and `default_meta_description` fallbacks.
- Final render: `resources/views/layouts/_head.blade.php:3-5` strips a trailing
  `| · Giant Pips | Quesvi | Dark Quora`, then `:22` appends ` | Dark Quora`. Live titles show
  the brand exactly once (verified: `What Is A Black Box Attack On An ATM? | Dark Quora`).
- **Per-template behaviour**

| Template | Title source | Evidence |
|---|---|---|
| thread | raw question title, CMS override first | `QuesviController.php:270` |
| topic hub | topic name (no `seo_title` set) | `QuesviController.php:213`, live → `carding | Dark Quora` |
| profile | username | `QuesviController.php:333`, live → `freshhawk146 | Dark Quora` |
| feed / landing | `$heading`, else layout default | live `/` → `Questions worth asking. | Dark Quora` |
| auth / admin | static strings | `resources/views/auth/*`, `admin/*` |

- **Finding (LOW): no title truncation on threads.** DB state: avg title 40 chars, max 85,
  **312 titles > 60 chars** (command → `MAX=85, AVG=40, over_60=312`). With a 14-char brand
  suffix, those 312 can be clipped in SERPs with no control.

## 2. Meta description generation — effectively absent

- Source line: `QuesviController.php:270` →
  `$questionSeo?->meta_description ?: Str::limit($question->title, 160)`.
- `question_seo` has **0 rows** (command → `question_seo_rows = 0`) → **every thread
  description is just its own title**. Live confirmation: thread page
  `desc = "What Is A Black Box Attack On An ATM?"` and `title = "What Is A Black Box Attack On
  An ATM? | Dark Quora"` → description duplicates the title.
- **HIGH finding:** 6 duplicated question titles become 6 fully identical title+description
  pairs (command → `dup_titles = 6`).
- Hub and profile descriptions are **constants**, so they are duplicated at scale:
  - all **307** topic pages → `Ask questions, explore topics and learn from people.`
    (`QuesviController.php:213`; `topic_admin_metadata.description` is 0 rows)
  - all **2,237** profile pages → `Public contributions on Quesvi` (`QuesviController.php:333`)

| Page type | Count | Distinct descriptions today |
|---|---|---|
| thread | 6,541 | ~6,535 (title-derived, 6 collisions) |
| topic hub | 307 | **1** |
| profile | 2,237 | **1** |
| feed/landing | 3 | 1 |

## 3. H1 policy — correct, one per page

- Verified live: `<h1` count = **1** on `/`, `/topics/carding`, a thread and a profile.
- Mechanism: the card swaps its own heading by context —
  `resources/views/quesvi/_card.blade.php:6`
  → `@if($detail ?? false)<h1 class="q-title">…@else<h2 class="q-title">…@endif`, and
  `resources/views/quesvi/feed.blade.php:15` carries the list hero `<h1>`. So list pages are
  `h1 → h2(card)` and thread pages are `h1(thread) → h2/h3(answers)`.
- Sanitised post bodies cannot introduce a second `h1`: the allow-list starts at `h2`
  (`app/Services/MediaService.php:138`).

## 4. Heading survival in post bodies

- Allowed and preserved in bodies: `h2, h3, h4, blockquote, code, pre, a, img, video, source,
  ul, ol, li, p, br, strong, em, i, u` (`MediaService.php:138`).
- **Finding (MEDIUM): tables are destroyed.** `table/thead/tbody/tr/td/th` are not on the
  allow-list, and unknown tags are *unwrapped* (`:147-149`), so a markdown-style table in a
  method post flattens into run-on text. `script/style/iframe/object/embed/svg/math/template`
  are removed outright (`:143`).
- Images keep `alt` and get `loading="lazy"` (`:157`); links get `target` + `rel` (`:155`).

## 5. Open Graph / Twitter cards

- Fully emitted on every page that has a canonical — `layouts/_head.blade.php:24-33`
  (`og:site_name`, `og:title`, `og:description`, `og:url`, `og:type`, `og:image`,
  `twitter:card=summary_large_image`, `twitter:title`, `twitter:description`, `twitter:image`).
- `og:type` is `website` everywhere except profiles, which set `profile`
  (`QuesviController.php:335`). **Finding (LOW): no `article`/thread-specific OG type and no
  per-thread `og:image`** — the default is the SVG mark (`_head.blade.php:9`), and SVG is not
  accepted by every social scraper.

## 6. Duplicate / empty title risk

- 6 duplicate question titles (historical ids 45–57 block) → identical titles+descriptions.
- Usernames are unique (`users.username` UNIQUE) and slugs are unique (6,541/6,541), so no
  empty or `?` titles were found on any sampled page.
- No empty `<title>` on any of the four sampled templates.

**Confidence: high** (live titles/descriptions + DB counts).
**Blocking: no blocker, but "description == title" for 100% of threads is the single highest
metadata win available.**
