# Phase 3 — Index control surface

## 1. `robots.txt` — full contents

`public/robots.txt` (77 lines) is the served file. Verbatim structure:

```
User-agent: *   Allow: /   Disallow: /login  /signup  /saved   Allow: /assets/
User-agent: Googlebot … Googlebot-Image … Bingbot … Slurp … DuckDuckBot … YandexBot …
             Baiduspider … Applebot … PetalBot                          → Allow: /
User-agent: GPTBot, OAI-SearchBot, ChatGPT-User, ClaudeBot, Claude-Web, anthropic-ai,
             PerplexityBot, Perplexity-User, Google-Extended, Applebot-Extended,
             Bytespider, CCBot, cohere-ai, Meta-ExternalAgent, YouBot, Amazonbot → Allow: /
User-agent: AhrefsBot, SemrushBot → Allow: / + Crawl-delay: 1
Sitemap: https://darkquora.com/sitemap.xml
```

- **Googlebot is treated the same as `*`** — correct, and it means no Google-specific tuning exists today.
- AI crawlers are **explicitly welcomed**; that is the deliberate part of this file.
- **Finding (HIGH, external):** the sitemap line hardcodes `https://darkquora.com/` while
  `.env APP_URL=http://localhost/darkquora`. On the live host these must agree or the declared
  sitemap URL is wrong — **UNVERIFIED** which origin is live.
- No `Disallow` for `/answers/`, `/comments/`, `/search`; those are handled by meta/noindex.
- `/assets/` allowed but served by Apache, never by Laravel (`.htaccess` falls through to files).

## 2. `robots` meta and `X-Robots-Tag`

Default comes from `resources/views/layouts/_head.blade.php:17` → `index, follow`.
`noindex` is applied in exactly these places:

| Location | Applies to |
|---|---|
| `app/Http/Controllers/QuesviController.php:215` | `/search`, member / `personal` / `saved` feeds |
| `app/Http/Controllers/QuesviController.php:272-273` | signed-in viewer, non-public audience, or `question_seo.noindex` |
| `app/Http/Controllers/QuesviController.php:397` | empty sitemap when indexing is off |
| `app/Http/Controllers/DraftController.php:166` | drafts / composer previews |
| `app/Http/Controllers/AttachmentController.php:49` | attachment delivery |
| `app/Http/Controllers/MessagingController.php:69` | private conversations |
| `app/Http/Controllers/AdminSettingsController.php:36,46` | admin SEO screens |
| `resources/views/admin/layout.blade.php:5`, `admin/auth/*.blade.php:1`, `admin/settings/seo.blade.php:3` | admin chrome |

Hard-header equivalents exist for the three content controllers plus the sitemap — 4
`X-Robots-Tag` sites, all under `app/Http/Controllers`.

Coverage is **well scoped** (not blanket). Two notes: threads go `noindex` for *signed-in*
viewers only (`:272`) which is intentional; `/answers/{id}` and `/comments/{id}` are 302 so
they need no directive.

## 3. Sitemaps

- Hand-rolled in `app/Http/Controllers/QuesviController.php:389-431`, route
  `routes/quesvi.php:20`, gated by `sitemap_enabled` + `publicIndexingAllowed()`.
- Emits with `<lastmod>`: home (`:405`), `/topics` (`:406`), every topic (`:410`), every
  question via `questionUrl` (`:414-416`), `/people` (`:420`) and every `/user/{username}` (`:424`).
- Live size **9,086 URLs**, of which 2,237 are people URLs (command → `<loc>` count). Far under
  50k/50MB, so a single file is fine.
- **Finding (MEDIUM): hidden topics leak.** The sitemap selects `DB::table('topics')`
  unfiltered, while the public topics index hides rows via `topic_admin_metadata.hidden`
  (`QuesviController.php:224`) → a hidden hub is submitted but unlisted.
- **Finding (MEDIUM): full-scan cost.** Questions are walked through `questions()`, which
  builds `answer_count` / `like_count` / `engagement_score` sub-selects per row, in 500-row
  chunks, with no cache (`CACHE_STORE=file`, no `remember()`).
- No split strategy and no IndexNow/Bing ping (only 2 loose refs in `app/`).

## 4. Canonicals

- Self-referential by default — `layouts/_head.blade.php:23`, value
  `$pageSeo['canonical'] ?? url()->current()`, and `page>1` keeps its own URL (`:9-10`) so
  page 2 is self-canonical, **not** canonicalised to page 1. Correct.
- Thread canonical is explicit and honours the CMS override
  (`QuesviController.php:277-278`), and is omitted (rather than wrong) for hidden/noindex threads.
- List pages drop the query string, so `?sort=`, `?q=` variants consolidate to the base URL.
- The slug migration also nulled legacy `/q/` `canonical_url` rows.
- ✅ **FIXED (this session) — double slash in every thread canonical.** `QuesviController::canonicalUrl()`
  (`app/Http/Controllers/QuesviController.php:447-455`) joined `$base` and `$path` where `$path` already
  began with a slash, emitting `http://host/darkquora//what-is-a-drop`. Live before the fix:
  `rel="canonical"` = `http://localhost/darkquora//what-is-carding-and-how-does-it-actually-work`
  (also copied into `og:url`, `_head.blade.php:25,29`). Every thread canonical and `og:url` on the site
  was a URL that does **not** match the URL a crawler actually fetched — the strongest self-inflicted
  canonical mismatch available. Fixed by normalising both sides (`rtrim($base,'/').rtrim('/'.ltrim($path,'/'),'/')`);
  verified 12 page types incl. root, hubs, profiles, `/answers/{id}`, `/comments/{id}` now emit a clean
  single-slash canonical, and `sitemap.xml` had 0 affected `<loc>` values.

## 5. `hreflang`

**Zero hits** across `app/` + `resources/views` → single-locale (`en`), nothing declared.
Correct today; required only if locales ship.

## 6. Outbound user-link policy

- Applied centrally at `app/Services/MediaService.php:155` — `href` preserved, plus
  `target="_blank"` and `rel="noopener noreferrer"`.
- **No `nofollow`** on outbound UGC links, so they pass equity (a policy choice; the mix today
  points at cardexmarket.shop, wet-desert.com and cited sources).
- **Not bypassable by raw HTML:** `cleanChildren()` strips every attribute then re-adds only
  `href/target/rel` (`:154-155`); `safeUrl()` rejects `user:pass@`, spaces, backslashes and
  non-`http(s)` or non-relative schemes (`:163-172`).
- Internal links inside post bodies are allowed, since relative `/[^/]` passes `safeUrl:168`.

## 7. Host canonicalisation / HSTS

- www vs non-www and http vs https: decided at server level — **UNVERIFIED** in repo.
- Trailing-slash rule: absent from `.htaccess` and routes — **UNVERIFIED** behaviour.
- `Strict-Transport-Security`: **0 hits** in `app/`, `public/`, `config/` — **UNVERIFIED**
  whether the host adds it.
- `.htaccess:15-19` does 301/308 from legacy `*.php` paths to clean URLs — good link
  preservation for old bookmarks.

## 8. Soft 404 and tombstones

- Real `404` status (`QuesviController.php:235`, `showBySlug`, and a live `/answers/1` → 404).
  `resources/views/errors/404.blade.php` exists. No soft-404-to-home.
- Tombstoning exists in schema (`hidden_at` on questions/answers/comments) but a hidden thread
  returns a **404 page**, never a `creativeWorkStatus: Deleted` document — schema consequence
  carried into `05-structured-data.md`.

**Confidence: high.** **Blocking:** robots↔APP_URL origin mismatch (external), hidden-topic
sitemap leak (in-repo, small), sitemap cost (in-repo, small).

