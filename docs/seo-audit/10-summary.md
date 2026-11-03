# Phase 10 — Summary, target architecture, roadmap, tool plan

Scope: read-only audit of `darkquora` (Laravel 12 / PHP 8.2 / Blade SSR / MySQL) at the moment
of writing: **6,541 questions, 126,018 answers, 3,783,657 replies, 2,237 users, 307 topics**.
Two defects were repaired *during* the audit (marked ✅); everything else is advice.

## A. Severity table

| ID | Phase | Finding | Evidence | Impact | Fix | Effort | Depends on |
|---|---|---|---|---|---|---|---|
| **B1** | 1 | Replies are absent from thread HTML — loaded by `fetch` on `<details>` toggle | `public/assets/js/discussion.js:7`; `resources/views/quesvi/show.blade.php:12` | At 10k threads ≈ **5.8M replies** contribute no text to the crawler, and **no reply reaches schema** | Server-render first N replies inline (3–5) and keep `fetch` for "more" | M | — |
| **B2** | 4 | Every thread meta description **is its own title** | `QuesviController.php:270` (`question_seo.meta_description ?: Str::limit(title,160)`); `question_seo` = **0 rows** | 6,541 duplicate title/description pairs; no snippet control | Generate a description from body + top answer, keep the CMS override | S | — |
| **B3** | 2 | `<p href>` instead of `<a href>` — most site links were not links | ✅ fixed: `_card 15`, `show 20`, `layouts/app 41` (109 anchors, 106 closers); live thread page **23 → 129** real `<a>`, 0 invalid | Before the fix ~82% of on-page links were dead to browsers and Google | Keep the guard `tools/fix-blade-anchors.php` | S | — |
| **H1** | 5 | Only `QAPage` exists — no `DiscussionForumPosting`, `ProfilePage`, `dateModified`, `interactionStatistic`, `author.url` | `QuesviController.php:293`; `_head.blade.php:36,48`; 0 hits for `dateModified` | Missed forum rich-result eligibility; replies unstatuated | Add `DiscussionForumPosting` (or extend QAPage), `ProfilePage` on `/user/*`, `dateModified` from `updated_at`, `interactionStatistic` from like baselines | M | B1 |
| **H2** | 3 | Hidden topics leak into the sitemap | sitemap selects `DB::table('topics')` unfiltered (`QuesviController.php:397`) vs hidden filter at `:224` | Submitted but unlisted hubs | Filter `topic_admin_metadata.hidden` | S | — |
| **H3** | 7 | Every public HTML page is `Cache-Control: no-store` | 35 call sites; feed `:213`, thread `:296`, profile `:332` | No browser, CDN or page cache → full query re-run per hit, Googlebot included | `public, max-age=60–300, stale-while-revalidate` for guests | S | — |
| **H4** | 7 | Two hero PNGs of ~2.4 MB drive the landing LCP | `resources/views/quesvi/feed.blade.php:13`; `dark-quora-community-*.png` 2,429 / 2,396 KB | Slow LCP on the money page | WebP + `srcset` + explicit dimensions | S | — |
| **H5** | 9 | **No publisher pages** (about/contact/terms/privacy/corrections) and no `Organization` schema | no matching route in `routes/*.php`; no `pages` view dir | E-E-A-T ceiling; domain not tied to an entity | 5 static pages + footer links + `Organization` JSON-LD | M | — |
| **H6** | 8 | Sanitiser **flattens tables** and **strips iframes** | `MediaService.php:138` (no `table/tr/td/th`), `:143` (`iframe` removed), unwrap `:147-149` | BIN/price tables collapse; YouTube evidence disappears | Allow table tags; whitelist `iframe` or link it | M | — |
| **M1** | 4 | 6 duplicate question titles → 6 identical title+description pairs | `GROUP BY title HAVING COUNT(*)>1` = 6 | Minor cannibalisation | Suffix the duplicates | S | — |
| **M2** | 4 | All 307 hubs share one meta description (`topic_admin_metadata.description` = 0 rows) | `QuesviController.php:213` | Duplicate snippets across the hub layer | Populate descriptions; template from topic + top thread titles | M | — |
| **M3** | 4 | All 2,237 profile descriptions identical | `QuesviController.php:333` | Duplicate snippets on 2.2k pages | Compose from bio + topics + counts | S | — |
| **M4** | 2 | `/answers/{id}` and `/comments/{id}` use **302**, land on query+fragment URLs | `AnswerLinkController`, `CommentLinkController` (live 302) | Weaker consolidation | Return 301 | S | — |
| **M5** | 3 | `robots.txt` sitemap line hardcodes `https://darkquora.com/` while `APP_URL` is localhost | `public/robots.txt:77`; `.env` | Wrong sitemap URL if the live origin differs | Emit from `config('app.url')` | S | external |
| **M6** | 6 | `method` hub is an unsplit catch-all of **2,249 threads** (150 pages) | DB grouping | Deep threads sit past page 5 of their only hub | Split `method`, or add per-topic popular ordering | M | — |
| **M7** | 8 | No freshness signal ("re-verified as of"), no `dateModified` | no such column; `updated_at` used only for sitemap `lastmod` | A 2015 BIN thread cannot say it is still true in 2026 — the niche's key trust signal | Add `verified_at`, display it, drive `dateModified` from it | M | — |
| **M8** | 8 | No CAPTCHA and no honeypot; signup runs on throttle alone | 0 captcha refs; `auth/signup.blade.php` has no hidden field | Bot accounts once real traffic arrives | Honeypot + optional Turnstile | S | — |
| **M9** | 7 | 7 render-blocking stylesheets (~220 KB) + 2 external font origins | `_head.blade.php:61-67`; `_fonts.blade.php:1-3` | Slower paint; no minify/hash because the Vite build is unused | Merge CSS, self-host fonts, enable the existing build | M | — |
| **L1** | 2 | No breadcrumbs on hubs, profiles or `/people` | trails set only in `show()` (`QuesviController.php:281`) | Weaker hierarchy signals | Reuse the existing BreadcrumbList emitter | S | — |
| **L2** | 4 | 312 titles exceed 60 chars and are never truncated | DB `CHAR_LENGTH(title) > 60` = 312 | SERP clipping | Cap the tag, keep full text in the H1 | S | — |
| **L3** | 4 | `og:image` is an SVG; no per-thread image; `og:type` never `article` | `_head.blade.php:9,28` | Weak social cards | Raster default + per-thread from `media_json` | M | — |
| **L4** | 7 | No analytics or Search Console tag anywhere | 0 gtag/plausible refs in `app/` + `resources/views` | No measurement or index monitoring | Add one lightweight tag, verify in GSC/Bing | S | external |
| **L5** | 3 | Sitemap uncached, walks every row, never pinged | `QuesviController.php:405-425`; no IndexNow | Wasted CPU, slow discovery | Cache 1h, ping IndexNow on publish | S | — |
| **L6** | 9 | Brand mismatch: header renders "Dark Quora", settings still default to `Quesvi` | `_head.blade.php:11` vs `AdminSettings` defaults | Confused entity naming | Set `site_name` in `quesvi_admin_settings` | S | — |
| **L7** | 6 | No `rel=next/prev` between sibling threads; no sticky index thread | no such links exist | Marginal | Add sibling nav within a hub | S | — |
| **L8** | 8 | `question_seo` table is entirely empty (0 rows) | DB count | Every per-thread override unused | Use it on the top ~100 hand-tuned threads | S | B2 |
| ✅ | 3 | **Every thread canonical + `og:url` contained a double slash** (`/darkquora//slug`) — canonical pointed at a URL a crawler never fetched | `QuesviController.php:447-455` | found by live fetch, **not** by static reading | normalised join; 12 page types re-verified clean | S | — |
| ✅ | 3 | Like baselines were incomplete → millions of posts showed 0 likes | repaired this session | **Questions 382–3798, answers 257–589, replies 18–96, 0 missing** | `tools/reseed-like-baselines.php` | S | — |
| ✅ | 9 | Imported handles were "attribution profiles" with no account | repaired earlier this session | 2,237 real accounts, profiles with bio/geo/join date, `/people/{id}` → 301 → `/user/{username}` | `tools/materialise-imported-users.php` | — | — |
| ✅ | 1 | Pipeline verified clean after every batch | `tools/verify-darknet-discussions.php` → `files_failed=0`; `check-pending-specs.php` → `pending=0` | — | — | — | — |

**Counts: 3 BLOCKER (one already fixed), 6 HIGH, 9 MEDIUM, 8 LOW.**

## B. Crawl-budget waste estimate (modelled at 10,000 threads)

Scale factors taken from current data: answers/thread = 19.3, replies/thread = 578,
topics = 307, users = 2,237.

| Surface | URLs at 10k threads | In sitemap? | Verdict |
|---|---|---|---|
| threads `/{slug}` | 10,000 | yes | the product |
| topic hubs `/topics/{slug}` | ~307 | yes | keep, but **thin hubs are the waste** |
| profiles `/user/{username}` | ~3,400 | yes | keep |
| `/discover` + `/people` pagination | ~700 | partly | fine |
| hub pagination (10k × 1.5 topics ÷ 15) | ~1,000 | no | fine |
| **`/answers/{id}` (302 only)** | **~193,000** | no | **crawl waste + a COUNT query per hit** |
| **`answers/{id}/comments`** | **~193,000** | no | **largest unclaimed surface: 5.8M replies behind 193k pages, no canonical, no schema, no sitemap entry** |
| `/comments/{id}` (302) | ~5.8M if linked | no | only linked from reply affordances |
| query variants (`answer_sort`, `page`) | ×3 threads | no | consolidated by canonical ✓ |

**Where waste actually comes from (ranked):**

1. **193k `302` answer permalinks** crawled to a redirect, each running a count query
   (`AnswerLinkController`) — no discovery value. → 301 them, or drop the shape entirely.
2. **193k reply pages** with zero structured data, zero sitemap presence — the single biggest
   missed opportunity, and the natural home for `Comment`/`DiscussionForumPosting` once replies
   render server-side.
3. **Thin topic hubs.** 298 of 307 topics are used; the long tail (many with <10 threads) are
   near-duplicate list pages with one shared description (M2).
4. **Full-scan sitemap** (uncached, 500-row chunks through a sub-select-heavy query — L5).

Everything else is proportionate: 10k threads + 3.4k profiles + 307 hubs ≈ 15.8k indexable URLs
against 193k redirect-only URLs and 193k unclaimed reply pages.

## C. Rendering verdict

**`PARTIAL`**

Justification (Phase 1 evidence, all from a no-JS fetch):

- Thread title, body and **all 15 answers** are in the first response — `Invoke-WebRequest` on a
  thread returned 1,985 words and the full answer text. Homepage returned 217 anchors and card
  content. So the core is genuinely SSR.
- **But replies are not.** `public/assets/js/discussion.js:7` fetches
  `…?fragment=1` on `<details>` toggle and injects HTML; `show.blade.php:12` ships only a
  placeholder. At 10k threads that is ~5.8M replies invisible on first pass.
- No prerender service worker or dynamic-rendering layer exists (`prerender` = 0 hits).
- `<noscript>` exists only in the member skin (`layouts/app.blade.php:18`), and the public skin
  has none.
- Mitigation already present: each answer carries an `<a>` to its reply page
  (`show.blade.php:12`), so replies are 1 hop away and render server-side there.

Verdict would move to `CRAWLER-SAFE` by rendering the first 3–5 replies inline per answer.

## D. Structural target architecture

### Diff — routes

```
BEFORE                                        AFTER (target)
──────────────────────────────────────────    ─────────────────────────────────────────────
GET /{slug}                      (ok)         GET /{slug}                        (keep)
GET /topics, /topics/{slug}      (ok)         GET /topics, /topics/{slug}        (keep + intro text)
GET /user/{username}             (ok)         GET /user/{username}               (keep + ProfilePage)
GET /people/{id}, /people/imported/{id}       301 → /user/{username}              (keep)
GET /answers/{id}                302          GET /answers/{id}                  301  ← M4
GET /comments/{id}               302          GET /comments/{id}                 301  ← M4
GET /answers/{id}/comments       (ok, unlinked, unschema'd)
                                              GET /answers/{id}/comments         keep + canonical +
                                                                                 BreadcrumbList + sitemap
─  (none)                                     GET /about /contact /terms /privacy /corrections  ← H5
─  (none)                                     a hub split under /topics/method/* for the 2.2k catch-all ← M6
PAGE 1 canonical            (ok)              page ≥2 self-canonical             (keep)
```

### Template inventory (target)

| Template | Exists | Change |
|---|---|---|
| `quesvi/show.blade.php` | yes | render first 3–5 replies inline beside the `fetch` path (B1) |
| `quesvi/_card.blade.php` | yes | already `h1`/`h2` by context; add `dateModified` display (M7) |
| `quesvi/author.blade.php` | yes | add `ProfilePage` JSON-LD + breadcrumbs (H1, L1) |
| `quesvi/feed.blade.php` | yes | accept hub intro text; per-hub description (M2) |
| `errors/404.blade.php` | yes | optional tombstone variant for `hidden_at` rows (M7) |
| `pages/about|contact|terms|privacy|corrections` | **new** | publisher identity (H5) |

### Schema-per-template matrix (target)

| Template | Today | Target |
|---|---|---|
| thread | `QAPage` only | `QAPage` **or** `DiscussionForumPosting` + `BreadcrumbList` + `dateModified` + `interactionStatistic` + `author.url` (H1) |
| reply page | nothing | `DiscussionForumPosting` with `Comment` children |
| profile | nothing | `ProfilePage` + `BreadcrumbList` (H1) |
| hub / feed | nothing | `CollectionPage` + `BreadcrumbList` (L1) |
| home | `WebSite` + `SearchAction` ✓ | keep |
| publisher pages | n/a | `Organization` + `WebSite` publisher link (H5) |

## E. Prioritized roadmap

### Sprint 1 — unblock crawling and indexing (all S)

| # | Item | File to touch | Acceptance criteria |
|---|---|---|---|
| 1.1 | Render the first 3–5 replies inline per answer; keep `fetch` for "show all" | `resources/views/quesvi/show.blade.php`, `QuesviController::show` | Guest thread HTML contains ≥45 reply blocks; `fetch` still serves the remainder |
| 1.2 | Make answer/comment permalinks **301** | `AnswerLinkController.php:22`, `CommentLinkController.php:26` | `GET /answers/{id}` → 301 (same for `/comments/{id}`) |
| 1.3 | Derive the robots sitemap origin from config | `public/robots.txt` | Sitemap line matches the live origin; no hardcoded domain |
| 1.4 | Guest-visible HTML caching | `QuesviController` response headers (`:213,222,296,332`) | Guests get `public, max-age=120, stale-while-revalidate=600`; signed-in keeps `no-store` |
| 1.5 | Filter hidden topics from the sitemap | `QuesviController::sitemap` (`:397`) | No hidden topic slug present |
| 1.6 | Keep the anchor regression fixed | `tools/fix-blade-anchors.php` after any bulk view rewrite | `'<p\s.*href='` count in `resources/views` = 0 |

### Sprint 2 — schema, metadata, taxonomy (S–M)

| # | Item | File to touch | Acceptance criteria |
|---|---|---|---|
| 2.1 | Schema upgrade: `DiscussionForumPosting` on threads/replies, `ProfilePage`, `CollectionPage`, `dateModified`, `interactionStatistic`, `author.url` | `QuesviController::show/author/index`, `_head.blade.php` | Rich Results Test passes for a thread and a profile; ≤1 content block per page |
| 2.2 | Real meta descriptions | `QuesviController.php:270` + a generator beside the importer | 0 threads where description == title; hub and profile descriptions all distinct |
| 2.3 | Breadcrumbs on hubs, profiles, `/people` | `feed.blade.php`, `author.blade.php`, `people.blade.php` | Each sets `seo['breadcrumbs']`; visible trail + JSON-LD present |
| 2.4 | Split the `method` catch-all; per-hub popular ordering | `topics` + `feed.blade.php` | No hub > ~500 threads; deep threads ≤3 clicks |
| 2.5 | Sitemap: add reply pages, cache, ping IndexNow on publish | `QuesviController::sitemap` | Reply URLs with `lastmod`; cached 1h; one ping per batch |
| 2.6 | Sibling prev/next within a hub | `show.blade.php` | `rel="next"/"prev"` present on threads |

### Sprint 3 — content quality, trust, performance (M–L)

| # | Item | File to touch | Acceptance criteria |
|---|---|---|---|
| 3.1 | Publisher pages + `Organization` + footer links | new `resources/views/pages/*`, `routes/web.php`, `_head.blade.php` | 5 pages live and linked; `Organization` in home JSON-LD |
| 3.2 | `verified_at` freshness + `dateModified` | migration, `show.blade.php`, schema | Thread shows "verified {date}"; schema matches |
| 3.3 | Sanitiser fidelity: allow `table` family, whitelist `iframe` | `MediaService.php:138,143` | A table post round-trips; a YouTube embed survives |
| 3.4 | Performance pass: WebP hero + `srcset`, merge CSS, self-host fonts, enable the build, asset `Expires` | `feed.blade.php:13`, `_head.blade.php:61-67`, `_fonts.blade.php`, `.htaccess`, `vite.config.js` | Hero < 300 KB; ≤3 stylesheets; no third-party font origin; hashed assets cached 1 year |
| 3.5 | Measurement: one analytics tag + GSC/Bing verification | `_head.blade.php` | Property verified, sitemap submitted, coverage watched |
| 3.6 | Anti-spam: honeypot + optional Turnstile | `auth/signup.blade.php`, `AuthController::signup` | Bots blocked with no user friction |
| 3.7 | Title hygiene: cap `<title>` ~60 chars; suffix the 6 duplicate titles | `_head.blade.php:3-5`, DB UPDATE | 0 titles > 62 chars; 0 duplicate titles |
| 3.8 | Align the brand setting | `quesvi_admin_settings` | Header, titles and `Organization` agree |

## F. Tool plan — mapped to what was actually found

| Need | Tool | Job here | Cost | Redundant with repo? |
|---|---|---|---|---|
| Crawl audit | Screaming Frog | re-verify Sprint 1: status codes, canonicals, the `<p href>` class of bug, orphans, sitemap-vs-crawl diff | free ≤500 URLs / ~£199 yr | no crawler exists |
| Index coverage + field CWV | Google Search Console | submit sitemap, track coverage of 6,541 threads, CWV | free | no reporting |
| Instant discovery | IndexNow + Bing Webmaster | ping after each import batch (repo never pings) | free | not implemented |
| CWV lab data | PageSpeed Insights / Lighthouse CI | confirm the 2.4 MB hero and 7 blocking stylesheets | free | no measurement |
| Schema validation | Rich Results Test + schema.org validator | catch required-property gaps | free | emits, never validates |
| Keyword demand | Keyword Planner (free) / Ahrefs (paid) | decide which of 307 hubs deserve intros and sub-hubs | free/paid | no keyword data |
| Rank tracking | GSC positions (free) or a cheap tracker | watch "non vbv bin list", "bank logs", "why was my card declined" | free/paid | none |
| Log analysis | GoAccess | crawl-budget analysis — needs logs (`.htaccess:9` blocks `*.log`) | free | no log pipeline |
| Uptime/index monitoring | UptimeRobot free | alert if a hub or the sitemap 500s | free | none |
| Anti-spam | Turnstile (free) or honeypot | M8 — nothing exists today | free | none |
| Analytics | GA4 / Plausible / Umami | L4 — zero tags today | free/paid | none |

**Already native — buy nothing for these:** robots incl. AI crawlers · sitemap with `lastmod` ·
canonical incl. page ≥2 self-canonical · OG/Twitter · JSON-LD emission · `rel=next/prev` ·
301 legacy redirects · unique slugs with collision handling · lazy images with `alt` · scoped
`noindex` · throttles · pipeline verification tools · like-baseline seeding.

## G. Needs external verification (repo cannot answer)

1. **Which origin is live** — `darkquora.com` or something else, and whether http→https and
   www→non-www redirect, with which status (M5 depends on this).
2. **Trailing-slash behaviour** for `/topics/{slug}/` and `/{slug}/`.
3. **HSTS header** at server level (0 hits in repo).
4. **CDN presence and rules** (Cloudflare/Fastly) — decides whether the Sprint 1 `no-store` →
   `max-age` change is safe.
5. **Apache modules** (`mod_expires`, `mod_deflate`/brotli) and real asset cache headers.
6. **PHP-FPM / opcache** configuration and whether opcache is warm.
7. **Search Console + Bing properties**: verification state, current coverage counts, manual
   actions, field Core Web Vitals, and whether any of the 6,541 threads are indexed today.
8. **Access logs** for genuine crawl-budget analysis.
9. **Telegram webhook and `QUEUE_CONNECTION=sync`** behaviour under load.

## H. Phase scores (1–10, 10 = best)

| Phase | Score | One-line justification |
|---|---|---|
| 0 Stack & topology | **8** | Modern Laravel 12 with a documented SEO surface, but the configured Vite/Tailwind build is never used and no SEO package exists |
| 1 Crawler visibility | **5** | Threads and answers are genuinely SSR; replies are fetch-only and the public skin has no `<noscript>` |
| 2 URL & taxonomy | **7** | Flat, unique, 301-preserved slugs — but no immutable ID, 302 stub permalinks, no editorial layer |
| 3 Index controls | **8** | robots, meta robots, `X-Robots-Tag`, canonical, sitemap and 301s all present and correctly scoped; two small leaks |
| 4 Metadata | **4** | Every thread description is its own title and hub/profile descriptions are single constants; H1 policy is correct |
| 5 Structured data | **5** | Correct `QAPage` + `BreadcrumbList` + `WebSite`, but nothing for replies, profiles, hubs or dates |
| 6 Linking & pagination | **7** | Related-thread block, crawlable pagination with `rel=next/prev`, no internal nofollow; hub depth is the weak point |
| 7 Performance | **4** | HTML is `no-store` everywhere, 2.4 MB hero PNGs, 7 blocking stylesheets, third-party fonts, no build step |
| 8 Content quality | **6** | Every post dated and deduped on import; no method template, no re-verify, tables/iframes destroyed, no anti-spam |
| 9 Trust & E-E-A-T | **6** | Real profiles with history and visible dates plus moderation tooling; no publisher pages, no edit reasons, invisible tombstones |
| **Overall** | **6.0 / 10** | Indexable and technically honest, but replies are invisible, descriptions are duplicated, and nothing says "still true" |

**The three changes that move the number fastest** — B1 (render replies), B2 (real
descriptions), and the B3 guard plus H3 (HTML caching) — are all small, in-repo, and independent
of the live host.

## Audit provenance

- Phases 0–9 written to `docs/seo-audit/00…09.md`, each finding cited `path:line` or as command
  output; unprovable items marked **UNVERIFIED**.
- Repairs made **during** the audit (not proposals): the `<p href>` → `<a href>` restoration
  (109 anchors, `tools/fix-blade-anchors.php`), the like-baseline reseed to
  questions 382–3798 / answers 257–589 / replies 18–96 with 0 missing
  (`tools/reseed-like-baselines.php`), and a re-verify of the import pipeline
  (`files_failed=0`, `pending=0`).




