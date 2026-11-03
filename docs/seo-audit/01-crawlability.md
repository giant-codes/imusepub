# Phase 1 — Crawler visibility

Method: fetched URLs with `Invoke-WebRequest` (no JS engine), so anything present in the
response is what a crawler sees on first pass.

## 1. First-response test — threads ARE server-rendered

- `GET /what-is-a-black-box-attack-on-an-atm` (no JS) → **200**, 1,985 words of text,
  1 `<h1>`, 129 `<a>`, 3 JSON-LD blocks (command → word/anchor counts). Question body and
  **answer bodies** are in the initial HTML.
- `GET /` (no JS) → 217 `<a>`, feed cards with titles, excerpts, topics, like counts
  (command → anchor count).
- Cause: Blade SSR (`resources/views/quesvi/show.blade.php`, `_card.blade.php`), no client
  framework in `package.json`.

**Verdict input: CRAWLER-SAFE for questions and answers.**

## 2. BLOCKER — replies are absent from the initial HTML

- Trigger markup: `resources/views/quesvi/show.blade.php:12` renders
  `<details data-answer-discussion data-comments-url="…/answers/{id}/comments?fragment=1">`
  with the placeholder text "Open comments and replies".
- Behaviour: `public/assets/js/discussion.js:7` →
  `await fetch(panel.dataset.commentsUrl, {headers:{'X-Requested-With':'XMLHttpRequest'}})` and
  `target.innerHTML = html` on `toggle`, once per panel (`panel.dataset.loaded` guard).
- Consequence: on a 15-answer page, **0 of ~450 replies** exist in the first response.
  Site-wide that is **3,783,657 replies** (command → `SELECT COUNT(*) FROM answer_comments`).
- Secondary effect: the thread's `QAPage` JSON-LD only emits `suggestedAnswer`
  (`app/Http/Controllers/QuesviController.php:280`) → Google has no reply text at all, and the
  reply-level long-tail ("non vbv bins 2026", "why did my drop get flagged") is invisible.
- Partial mitigation in place: replies ARE crawlable at `answers/{id}/comments`
  (`routes/quesvi.php:17`) and there **is** an anchor to it from each answer —
  `resources/views/quesvi/show.blade.php:12` (`<a href="…/answers/{id}/comments">Open comments
  and replies</a>`), so replies sit one hop from the thread. The `?fragment=1` fetch URL is a
  second, non-anchor path used by `discussion.js`.

## 3. `<noscript>` coverage is thin and member-only

- Only one `<noscript>` in the whole view tree: `resources/views/layouts/app.blade.php:18`
  (legacy member skin navigation). Command → `noscript` matched exactly one file.
- The **public** skin (`layouts/public.blade.php`) has no `<noscript>` fallback, so a
  JS-less crawler gets the server HTML but no reply affordance hint.
- No prerender service worker / prerender middleware anywhere (no `prerender` string in
  `app/`), i.e. no dynamic-rendering layer — just SSR.

## 4. Pagination: crawlable, no infinite scroll

- `resources/views/quesvi/feed.blade.php` uses server pagination (`paginate(15)`) rendered by
  `resources/views/components/pagination.blade.php`, which emits real `<a>` links plus
  `rel="prev"`/`rel="next"` (`:6`, `:22`).
- Threads paginate answers at 15 (`app/Http/Controllers/QuesviController.php` show()), same
  component. No "load more" JS path exists.
- Cap: `page` validated `min:1 max:10000` (`QuesviController.php:238`).

## 5. HTML weight risk inventory (not measured scores)

| Risk | Evidence | Note |
|---|---|---|
| 6 render-blocking stylesheets on every public page | `resources/views/layouts/_head.blade.php:65-70` (`app.css`, `dashboard.css`, `responsive.css`, `system.css`, `dark-quora.css` 116.7 KB, `seo-links.css`) | ~220 KB unminified, no `async`/`media` split |
| 2 external font origins, render-blocking | `resources/views/layouts/_fonts.blade.php` (`fonts.googleapis.com`, `fonts.gstatic.com`), plus `fonts.bunny.net` referenced elsewhere | third-party RTT before first paint |
| 9.11 MB of images, four giant PNGs | `public/assets/img` → `dark-quora-community-wide.png` 2,429 KB, `dark-quora-community-globe.png` 2,396 KB, `dark-quora-auth-mobile.png` 1,929 KB, `dark-quora-hero.png` 1,262 KB | no WebP/AVIF, no `srcset`; needs external PSI to confirm which are above the fold |
| No build hashing/minification | `node_modules` absent, `public/build` absent, `package.json` has vite/tailwind | cache busting only via `?v=filemtime()` (`_head.blade.php:68`) |
| 3 deferred scripts on public pages | `resources/views/layouts/public.blade.php:47-49` (`media.js`, `app.js` 15.7 KB, `dark-quora.js` 8.4 KB) | deferred, so not render-blocking |
| 2 MB truncation ceiling | page HTML ≈ 31–59 KB (command → `Content.Length`) | **not** at risk; the ceiling only matters if replies were inlined |

## 6. What this phase does **not** cover

- Real crawl-budget behaviour of Googlebot (no server log in repo) — **UNVERIFIED**.
- Whether Cloudflare/prerender sits in front of the origin — **UNVERIFIED**.

**Confidence: high** (all from live fetches + file reads).
**Blocking: 1 blocker (replies), 1 gap (`<noscript>` on the public skin).**
