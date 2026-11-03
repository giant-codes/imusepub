# Phase 7 — Performance & CWV risk inventory

Not measured scores — PageSpeed Insights must be run externally (§7).

## 1. Asset inventory (repo sizes)

| Asset | Size | Loaded on |
|---|---|---|
| `public/assets/css/dark-quora.css` | 116.7 KB | every page (`_head.blade.php:66`) |
| `public/assets/css/system.css` | 40.8 KB | every page (`:65`) |
| `public/dashboard.css` | 33.0 KB | every page (`:63`) |
| `public/assets/css/auth.css` | 30.6 KB | auth views |
| `public/assets/css/responsive.css` | 20.1 KB | every page (`:64`) |
| `public/assets/css/admin.css` | 7.8 KB | admin |
| `public/assets/css/seo-links.css` | 0.8 KB | every page (`:67`) |
| `public/assets/vendor/bootstrap-icons/*` | icon font + CSS | every page (`:61`) |
| `public/assets/js/app.js` | 15.7 KB | every page, defer (`layouts/public.blade.php:48`) |
| `public/assets/js/qa-composer.js` | 13.1 KB | composer pages |
| `public/assets/js/country-selector.js` | 13.0 KB | forms with country select |
| `public/assets/js/dark-quora.js` | 8.4 KB | every page, defer (`:49`) |
| `public/telegram-posts.js` | 8.3 KB | dashboard |
| `public/media.js` | 2.0 KB | every page, defer (`:47`) |
| `public/assets/js/discussion.js` | 0.9 KB | thread pages (`show.blade.php:17`) |

## 2. Render-blocking chain (HIGH)

- **7 stylesheets** are requested in the head, in order, with no preload and no `media` split —
  `resources/views/layouts/_head.blade.php:61-67`. Roughly **220 KB of unminified CSS** before
  first paint, of which ~190 KB is on every page.
- **Two external font origins, render-blocking** —
  `resources/views/layouts/_fonts.blade.php` (lines 1-3):
  `preconnect` to `fonts.googleapis.com` + `fonts.gstatic.com`, then a blocking
  `fonts.googleapis.com/css2?…&display=swap` request. `display=swap` is present (good: no FOIT).
- No `@font-face` with `font-display` for a self-hosted copy → the site depends on a
  third-party origin before text can paint with the intended face.
- Because `node_modules`/`public/build` are absent, none of this is minified, hashed or
  purged by the configured Tailwind/Vite pipeline.

## 3. Images (HIGH) — the likely LCP element

- `public/assets/img` total **9.11 MB**; four oversized PNGs:
  `dark-quora-community-wide.png` 2,429 KB · `dark-quora-community-globe.png` 2,396 KB ·
  `dark-quora-auth-mobile.png` 1,929 KB · `dark-quora-hero.png` 1,262 KB.
- Both community PNGs are referenced from `resources/views/quesvi/feed.blade.php:13` — i.e. the
  **landing hero**, the most likely LCP element, is a 2.4 MB PNG with no WebP/AVIF variant and
  no `srcset`.
- Markup hygiene is otherwise decent: on `/`, 20 `<img>`, **15 with `loading="lazy"`**, only
  **2 without `width`/`height`** → modest CLS exposure; the logo is an inline-sized SVG
  (`width="36" height="36"`).
- Sanitised post images get `alt` + `loading="lazy"` but no dimensions
  (`app/Services/MediaService.php:153,157`).

## 4. HTML caching — the biggest back-end risk (HIGH)

- Every public HTML response is `no-store`:

| Route | Header | Evidence |
|---|---|---|
| feed / discover / topics | `no-store, private` | `QuesviController.php:213,222` |
| thread | `private, no-store` | `QuesviController.php:296` |
| profile | `private, no-store` | `QuesviController.php:332` |
| redirects only | `public, max-age=3600` | `QuesviController.php:316,359` |

- 35 `Cache-Control` call sites in `app/` (command), so the pattern is deliberate, not a
  slip. Consequence: no browser cache, no CDN cache, and **no full-page cache** — a thread page
  re-runs the composed `questions()` query (with `answer_count` / `like_count` /
  `engagement_score` sub-selects, `QuesviController.php:34-41`) plus the paginated answers query
  on every single request, including for Googlebot.
- The sitemap is also uncached and walks every question and user row (`:405-425`).
- `CACHE_STORE=file` (`.env`) with **no `Cache::remember` call anywhere** in the controllers.
- Static assets in `public/` have no `Expires`/`Cache-Control` rules in `.htaccess` (only
  rewrites) → browser caching of CSS/JS depends entirely on Apache defaults — **UNVERIFIED**.

## 5. Layout-shift and INP risk

- **CLS (LOW):** images are mostly sized; `display=swap` can cause a font swap shift; the
  `<details data-answer-discussion>` panel expands client-side when replies load
  (`discussion.js`), which pushes content down if a crawler/user opens several.
- **INP (MEDIUM):** `qa-composer.js` (13.1 KB) runs draft preview/attachment handling on the
  composing screens; `country-selector.js` (13.0 KB) builds a flag dropdown on signup/settings.
  Both run without `requestIdleCallback`-style deferral and no debounce was found.
- **Third-party count is low (GOOD):** only `fonts.googleapis.com`, `fonts.gstatic.com`,
  plus link-only references to `t.me` (share intent, `_card.blade.php:16`) and
  `daveromarkets.com` (4 views). No analytics/tag-manager script exists in the repo → **no
  GA/GSC tag is loaded at all** (see `10-summary.md` §G).

## 6. Report-only items (need external measurement)

- Real LCP/CLS/INP and TTFB — **UNVERIFIED** (no Lighthouse/CrUX data in repo).
- Whether a CDN or Apache `mod_expires`/`mod_deflate` sits in front of this origin — **UNVERIFIED**.
- Server PHP-FPM/opcache configuration — **UNVERIFIED** (XAMPP defaults locally).

## 7. Highest-leverage fixes found (no scores needed)

1. Convert the two hero PNGs to WebP + `srcset` (2.4 MB → tens of KB each).
2. Allow HTML caching on public pages (`public, max-age=…, stale-while-revalidate`) or add a
   page cache; today `no-store` on all 6,541 threads is pure repeated work.
3. Merge/prune the 7 global stylesheets and self-host the two font families.
4. Add long-lived `Cache-Control`/`Expires` for `public/assets/*` in `.htaccess`.
