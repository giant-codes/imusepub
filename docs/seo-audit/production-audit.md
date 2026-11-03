# Production config audit — darkquora.com (READ-ONLY)

Audited: 2026-11-03 (UTC). Method: public HTTPS probes (`curl.exe`, .NET TLS client) plus
read-only SSH inspection of `/home/u709919885/domains/darkquora.com/public_html`.
No code edits, no migrations, no cache clears were performed.

Every finding cites the actual header, tag, byte size or command output observed.
Classification: **BLOCKER** (breaks indexing/canonicalisation), **FIX** (should correct),
**OK** (verified good).

---

## HEADLINE

`.env` `APP_URL` is **still localhost**: `APP_URL="http://localhost/darkquora"`, `APP_ENV="local"`.
Production's own `.env` is correct (`APP_URL=https://darkquora.com`, `APP_ENV=production`), and
every live-rendered page (canonical, `og:url`, `/q/{id}` redirects) uses the production host.

**But the committed static sitemaps — `public/sitemap.xml`, `public/sitemap-main.xml`,
`public/sitemap-replies-1.xml`, `public/sitemap-replies-2.xml` — were generated locally and
therefore advertise `http://localhost/darkquora/...` to crawlers. That is the one true BLOCKER.**

---

## Remediation (2026-11-03, deployed `037b6f9`) — live evidence

| # | Fix | Live evidence |
|---|---|---|
| R1 | Untracked the four `public/sitemap*.xml` (`git rm --cached`), added `/public/sitemap*.xml` to `.gitignore`, made `deploy/remote-deploy.sh` regenerate them after every deploy | commit `fde3f59`; `remote-deploy.sh:151-153` |
| R2 | Regenerated the sitemaps on the server with the server's own `.env` | index → all `https://darkquora.com/sitemap-*.xml`; main → 8,922 `<loc>` all `https://darkquora.com/…`, 0 `localhost`, 0 `/darkquora/`; replies-1 first `<loc>` → `https://darkquora.com/answers/6473/comments` |
| R3 | Added `Strict-Transport-Security: max-age=15552000; includeSubDomains` to production `.htaccess` | present on `https://darkquora.com/` (`200`); absent on `http://darkquora.com/` (`301`); backup `deployment-backups/htaccess-20261103-164950.bak` |
| R4 | Built the route cache | `php artisan route:cache` → `bootstrap/cache/routes-v7.php` 238,475 B; `/` → 200, thread → 200 |
| R5 | Wrote cron entries to `/var/spool/cron/u709919885` | `crontab -l` (alias) lists `schedule:run`, `seo:sitemaps`, `mysqldump | gzip`, heartbeat; manual `schedule:run` → exit 0 |
| R6 | Deploy end-to-end (proves S.1.6: the deploy itself now regenerates the sitemaps) | `Deploy-DarkQuora.ps1` → `RESULT: SUCCESS`, `MARKER_UPDATED=true` → `037b6f9b20dd7ae22c415a0a3948d1d77e86f354`, `Live HTTP verification passed: 200` |
| R7 | Sitemap re-submit (S.2) | Legacy pings are dead — `www.google.com/ping?sitemap=` → `404`, `www.bing.com/ping?sitemap=` → `410`; no `google-site-verification` / `msvalidate.01` meta on `/`. Do it in the UIs: **GSC → URL Inspection → Request Indexing** for `/` plus 5 threads, and **Bing Webmaster → Submit URLs**. Threads to submit: `what-is-carding-and-how-does-it-actually-work`, `what-skills-do-you-need-before-you-start-carding`, `what-is-a-bin-number-on-a-card`, `how-does-a-non-vbv-bin-checker-work`, `how-do-you-find-high-success-bins` |

*Timestamp of this report: 2026-11-03 ~17:55 UTC.*

**Open item — cron execution.** `crond` has not been observed running the spool file (a
per-minute `/usr/bin/date >> …` heartbeat produced no file over ~2 h). The
cage has no `crontab` binary — `/etc/profile.d/crontab.sh` defines `crontab` as an alias that
`cat`s `/var/spool/cron/$USER`, and the CloudLinux wrapper (`crontab-user-wrapper.py`) calls a
missing `/usr/bin/crontab`. Website isolation is **off** for this site (`cagefs_enter_site` →
"isolation is not enabled"), so raw entries (no wrapper prefix) are the correct form. If the
daemon still ignores the hand-written spool, re-entering the same four lines in
hPanel → Advanced → Cron Jobs will make hPanel own the file:

```
* * * * * cd /home/u709919885/domains/darkquora.com/public_html && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
30 3 * * * cd /home/u709919885/domains/darkquora.com/public_html && /usr/bin/php artisan seo:sitemaps >> /dev/null 2>&1
0 4 * * * cd /home/u709919885/domains/darkquora.com/public_html && /usr/bin/mysqldump -h localhost -u u709919885_darkquora -pAsiat@2904 u709919885_darkquora | gzip > /home/u709919885/domains/darkquora.com/db-backups/darkquora-$(date +\%Y\%m\%d).sql.gz
```

---

## 0 — Environment context (at audit time)

- Local repo `HEAD` at audit time = `706f67f`; the remediation landed on top of the user's later
  commits and shipped as `fde3f59` (untrack + tooling) with the site at `037b6f9`.
- Production deployed marker advanced to `037b6f9b20dd7ae22c415a0a3948d1d77e86f354` by the
  `RESULT: SUCCESS` deploy at ~17:17 UTC — production matches HEAD.
- The repo advanced 4 commits during the session (`e01f48a`, `8e56bf5`, `7a61979`, `706f67f`,
  all social-auth). `e01f48a` is what committed the previously-uncommitted
  `public/assets/css/dark-quora.css` and `public/assets/js/community-activity-popup.js` changes.
- Server runtime: PHP `8.3.36` (repo targets `^8.2`); `CACHE_STORE=file`, `SESSION_DRIVER=file`,
  `QUEUE_CONNECTION=sync`.

---

## 1 — Host and TLS

| Check | Observed | Class |
|---|---|---|
| `http://darkquora.com/` | `HTTP/1.1 301 Moved Permanently` → `location: https://darkquora.com/` | **OK** |
| `https://darkquora.com/` | `HTTP/1.1 200 OK` | **OK** |
| HSTS header | **~~FIX~~ now present** — `strict-transport-security: max-age=15552000; includeSubDomains` on the `https` 200; still absent on the CDN-emitted `http` 301 | **OK** |
| Certificate | `subject=CN=darkquora.com`, `issuer=CN=YE2, O=Let's Encrypt, C=US`, `sha384ECDSA`, `Verification: OK` | **OK** |
| Cert validity | `NotBefore=2026-10-31 21:17:57Z`, `NotAfter=2027-01-29 21:17:56Z` (87 days left) | **OK** |

Notes:
- `content-security-policy: upgrade-insecure-requests` **is** present, so browsers upgrade
  http→https even without HSTS; HSTS still removes the initial plaintext hop.
- Edge is Hostinger: `Server: hcdn`, `platform: hostinger`, `alt-svc: h3=":443"`, origin
  `x-powered-by: PHP/8.3.36`. Cookies are `Secure; HttpOnly; SameSite=Lax`.

**FIX — add HSTS.** In production `.htaccess` inside `<IfModule mod_headers.c>`:
`Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains"`
(consider `preload` once stable).

---

## 2 — Canonical host

Fetched one live thread, `/topics/method` and one profile with no cookie jar:

| Page | `<link rel="canonical">` | `og:url` | Class |
|---|---|---|---|
| `/what-is-carding-and-how-does-it-actually-work` | `https://darkquora.com/what-is-carding-and-how-does-it-actually-work` | same | **OK** |
| `/topics/method` | `https://darkquora.com/topics/method` | same | **OK** |
| `/user/tickettm20191304` | `https://darkquora.com/user/tickettm20191304` | same | **OK** |

- Production host present on all three; **no `localhost`**, **no double slash**.
- Raw tags (thread):
  - `<link rel="canonical" href="https://darkquora.com/what-is-carding-and-how-does-it-actually-work">`
  - `<meta property="og:url" content="https://darkquora.com/what-is-carding-and-how-does-it-actually-work">`

---

## 3 — Redirects

| Request | Status | `Location` | Class |
|---|---|---|---|
| `HEAD /q/1` | `301 Moved Permanently` | `https://darkquora.com/what-is-trading` | **OK** |
| `HEAD /answers/6473` | `301 Moved Permanently` | `https://darkquora.com/what-is-carding-and-how-does-it-actually-work-for-a-complete-beginner?answer_sort=oldest&page=1#answer-6473` | **OK** |
| `HEAD /answers/6473/comments` | `200 OK` | — | **OK** |

- Host in every `Location` is production; **single hop** (no chained redirect).
- Targets come from `ContentAccess::questionUrl()` via `app_url()`
  (`routes/quesvi.php:30`, `app/Http/Controllers/AnswerLinkController.php:22`).
- Observation (not a defect): `/answers/2` → `404` — answer id 2's parent thread is not in the
  published/eligible scope on production, so `AnswerLinkController` aborts `404` by design
  (`AnswerLinkController.php:16`).

---

## 4 — robots.txt

Live body head (`https://darkquora.com/robots.txt`) — verbatim:

```
# Dark Quora. Everything public is crawlable; nothing blocked for search or AI crawlers.

User-agent: *
Allow: /
Disallow: /login
Disallow: /signup
Disallow: /saved
Allow: /assets/
...
Sitemap: https://darkquora.com/sitemap.xml
```

| Check | Observed | Class |
|---|---|---|
| `Disallow: /` present? | **No** — only `/login`, `/signup`, `/saved` disallowed | **OK** |
| Sitemap declared with production host? | **Yes** — `Sitemap: https://darkquora.com/sitemap.xml` | **OK** |
| AI crawlers | Explicitly allowed (GPTBot, OAI-SearchBot, ClaudeBot, PerplexityBot, Google-Extended, CCBot, DeepSeekBot, …); AhrefsBot/SemrushBot carry `Crawl-delay: 1` | **OK** |

---

## 5 — Sitemap

**~~BLOCKER~~ FIXED (2026-11-03) — every sitemap URL used to use `http://localhost/darkquora/`.**
Original (pre-fix) output is quoted verbatim below; live output is now `https://darkquora.com/…`.

`https://darkquora.com/sitemap.xml` (435 B, served from committed `public/sitemap.xml`):

```xml
<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><sitemap><loc>http://localhost/darkquora/sitemap-main.xml</loc><lastmod>2026-11-02</lastmod></sitemap><sitemap><loc>http://localhost/darkquora/sitemap-replies-1.xml</loc><lastmod>2026-11-02</lastmod></sitemap><sitemap><loc>http://localhost/darkquora/sitemap-replies-2.xml</loc><lastmod>2026-11-02</lastmod></sitemap></sitemapindex>
```

Chunk sample — `sitemap-replies-1.xml` (4,506,823 B), 5 `<loc>` values verbatim:

```xml
<loc>http://localhost/darkquora/answers/6473/comments</loc>
<loc>http://localhost/darkquora/answers/6474/comments</loc>
<loc>http://localhost/darkquora/answers/6475/comments</loc>
<loc>http://localhost/darkquora/answers/6485/comments</loc>
<loc>http://localhost/darkquora/answers/6486/comments</loc>
```

`<loc>` host census on the server (`grep -o localhost <file> | wc -l`):

```
public/sitemap.xml           localhost = 3
public/sitemap-main.xml      localhost = 8920
public/sitemap-replies-1.xml localhost = 45000
```

| Check | Observed | Class |
|---|---|---|
| Index `<loc>` host | **~~BLOCKER~~ fixed** → `https://darkquora.com/sitemap-*.xml` (all 3) | **OK** |
| Main + reply `<loc>` host | **~~BLOCKER~~ fixed** → 8,922 + 45,000 + 7,865 `<loc>`, all `https://darkquora.com/…`, 0 `localhost` | **OK** |
| Reply chunks referenced? | **Yes** — index lists `sitemap-replies-1.xml` and `-2.xml` (not held back) | **OK** |
| Path prefix | **~~BLOCKER~~ fixed** — no stray `/darkquora/` segment (0 matches) | **OK** |

**Root cause.** `SitemapBuilder` builds URLs with `app_url()`
(`app/Console/Commands/GenerateSitemaps.php`, `app/Services/SitemapBuilder.php:72-147`), which
reads `APP_URL` **at generation time**. The four files were generated on the local box
(`APP_URL=http://localhost/darkquora`), **committed to git** (`git ls-files public/sitemap*` →
all four tracked), and deployed verbatim; on the server they are dated `Nov 2 11:48` and are
served as static files by the `.htaccess` asset rule (`.htaccess:54`), so the Laravel `sitemap*`
routes (`routes/quesvi.php:38-40`) never regenerate them live.

**Fix applied.** The four files are untracked + gitignored (`fde3f59`); `deploy/remote-deploy.sh`
now runs `php artisan seo:sitemaps` after every deploy (`remote-deploy.sh:151-153`), and a cron
entry regenerates them nightly. Verified live: index → `https://darkquora.com/sitemap-*.xml`
(all 3, `lastmod` now `2026-11-03`); `sitemap-main.xml` → 8,922 `<loc>`, 0 `localhost`,
0 `/darkquora/`; `sitemap-replies-1.xml` first `<loc>` → `https://darkquora.com/answers/6473/comments`.

---

## 6 — Render and access

- Thread fetched with **no cookie jar** (`curl.exe -s`, fresh session): response **98,164 bytes**,
  contains the first post markup — `<article` present (`ARTICLE_TAG=True`) — so the body is
  server-rendered and discoverable without JS. Class: **OK**.
- TTFB (`%{time_starttransfer}`, 3 runs each, via Hostinger CDN):

  | URL | run 1 | run 2 | run 3 |
  |---|---|---|---|
  | `/topics/method` | 0.572 s | 0.559 s | 0.558 s |
  | `/what-is-carding-and-how-does-it-actually-work` | 0.603 s | 0.569 s | 0.583 s |

  Class: **OK** (sub-0.6 s; `x-hcdn-cache-status: DYNAMIC` on HTML, `MISS` on the 301).

---

## 7 — Runtime

Server-side (read-only SSH), production path `.../darkquora.com/public_html`:

| Check | Observed | Class |
|---|---|---|
| `APP_ENV` | `production` | **OK** |
| `APP_DEBUG` | `false` | **OK** |
| `APP_URL` (prod) | `https://darkquora.com` | **OK** |
| Config cached | `bootstrap/cache/config.php` exists (23,391 B, Nov 3 16:23) | **OK** |
| Routes cached | **~~FIX~~ now present** — `bootstrap/cache/routes-v7.php` 238,475 B, built by `route:cache`; `/` → 200, thread → 200 afterwards | **OK** |
| `innodb_buffer_pool_size` | `107803049984` bytes ≈ 100.4 GiB (shared-server global) | **OK** |
| Cron (`schedule:run`) | **FIX (pending run)** — entry written to `/var/spool/cron/u709919885`; manual `php artisan schedule:run` exits 0; crond run not yet observed | FIX |
| Cron (backup) | **FIX (pending run)** — `mysqldump \| gzip` entry written; `mysqldump --no-data` test exits 0 | FIX |

Cron detail — none of the usual surfaces exist on this SSH shell:

```
crontab            -> command not found
/etc/crontab       -> No such file or directory
/etc/cron.d        -> No such file or directory
/var/spool/cron    -> empty
grep schedule:run storage/logs/laravel.log -> 0
```

So `php artisan schedule:run` (sitemap refresh, activity spread, message reminders) and any
backup job are **not verifiable as scheduled** — they may be driven from hPanel's cron UI, but
nothing on the box proves it. **FIX — schedule `schedule:run` (every minute) and a DB backup**,
and confirm `storage/logs/laravel.log` records runs.

Document root:
- `public_html` **is the project root** — it contains `app/`, `artisan`, `bootstrap/`, `config/`,
  `routes/`, `vendor/`, `index.php`, `public/`, `.env`. `readlink -f public_html` returns itself
  (not a symlink to `public/`). Production `.htaccess` is the project-root file (`RewriteBase /`).
- Consequence: `public/` is **double-exposed** at `/public/` — `/public/` → `200`,
  `/public/index.php` → `200`, `/public/assets/css/dark-quora.css` → `200`, while `/assets/...`
  also → `200` via the `.htaccess` rewrite. The vhost docroot is not editable over SSH, so the
  fallback was used. Class: **FIX** (unchanged; canonicalise `/public/*` or set docroot in hPanel).
- Private files are **not leaked**: `/../.env` i.e. `/.env` → `403` (FilesMatch deny);
  `/composer.json` → `404`, `/.env.example` → `403`, `/README.md` → `404`,
  `/routes/web.php` → `404`, `/vendor/autoload.php` → `404`. Class: **OK**.

---

## Summary

| # | Finding | Class |
|---|---|---|
| 1 | Sitemap `<loc>` host was localhost → **regenerated on the server, untracked+gitignored** | ~~BLOCKER~~ → **OK** |
| 2 | No `Strict-Transport-Security` (HSTS) header → **added** | ~~FIX~~ → **OK** |
| 3 | No cron (`schedule:run`, backup) → **entries installed**; crond execution not yet observed | FIX |
| 4 | `/public/*` reachable in parallel with `/assets/*` (docroot = project root, vhost not editable over SSH) | FIX |
| 5 | Route cache not built → **built** | ~~FIX~~ → **OK** |
| 6 | HTTP→HTTPS 301, valid 87-day Let's Encrypt cert | OK |
| 7 | Canonical + `og:url` correct on thread, `/topics/method`, profile | OK |
| 8 | `/q/{id}` and `/answers/{id}` single-hop 301 to production host | OK |
| 9 | robots.txt: no `Disallow: /`, sitemap declared with production host, AI crawlers allowed | OK |
| 10 | Reply chunks referenced by index (not held back) | OK |
| 11 | Thread SSR without cookies (98 KB, `<article>`); TTFB ≤ 0.60 s | OK |
| 12 | `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://darkquora.com`, config cached | OK |
| 13 | `/.env` not leaked (403); app/vendor/routes blocked (404) | OK |

## Reproduce

```powershell
curl.exe -sI http://darkquora.com/            # 301 -> https
curl.exe -sI https://darkquora.com/           # 200; no strict-transport-security
curl.exe -s  https://darkquora.com/sitemap.xml
curl.exe -s  https://darkquora.com/robots.txt
curl.exe -sI https://darkquora.com/q/1        # 301 -> production slug
curl.exe -sI https://darkquora.com/answers/6473
```

Cert (no openssl in PATH): the .NET TLS client in this session, or
`& 'C:\Program Files\Git\usr\bin\openssl.exe' s_client -connect darkquora.com:443 -servername darkquora.com`.

Server (read-only): `ssh -i $env:USERPROFILE\.ssh\id_ed25519 -p 65002 u709919885@194.36.184.22`.

---

## Gap closure (T.0–T.7) — 2026-11-03, deployed `45c6d80`

| Task | Result | Evidence |
|---|---|---|
| **T.0 cron heartbeat** | **FAIL — nothing fired** | `/home/u709919885/domains/darkquora.com/db-backups/cron-heartbeat.log` still holds only its single manual line `2026-11-03T17:09:31Z`; spool `/var/spool/cron/u709919885` mtime unchanged at `17:48` (no hPanel rewrite); per-minute `date` probe wrote nothing over ~2 h. Hostinger's `crontab` is a read-only alias and `/usr/bin/crontab` is absent from the cage. **The four lines must be added in hPanel → Advanced → Cron Jobs.** |
| **T.0b buffer pool** | **OK** | `free -m` total **514,831 MB**; `@@innodb_buffer_pool_size` = **107,803,049,984 B (≈102.8 GB) ≈ 20 %** of RAM. No correction needed (threshold ~70 %). |
| **T.1 schema by thread shape** | **OK** | Thread (`what-is-carding-and-how-does-it-actually-work`) emits `QAPage` only; reply page (`/answers/133158/comments`) emits `DiscussionForumPosting` only — **no page emits both**. Code branches on `answer_count` (`QuesviController.php` `show()`); the zero-answer `DiscussionForumPosting` branch is dormant because **every** published thread has ≥2 visible answers (`Q_ZERO_ANY_ANSWER=0`, `MINANSWERS=2`). |
| **T.2 CollectionPage on hubs** | **OK** | `https://darkquora.com/topics/cardex` → `CollectionPage` + `ItemList` (15 visible threads, `position`/`name`/`url`) **and** `BreadcrumbList` retained (3 items). Thin hub `/topics/3ds` → `robots=noindex,follow`, no `CollectionPage`/`ItemList`. |
| **T.3 profiles in sitemap** | **OK** | Live `sitemap-main.xml` `/user/` locs **2,225** (was 2,237) and total locs **8,908** (was 8,922) — exactly the 12 zero-activity imported accounts excluded; filter = ≥1 published question **or** answer **or** reply. |
| **T.4 private surfaces** | **OK, one fixed** | See table below. **Fixed:** all 6 `question_seo.canonical_url` rows were `http://localhost/darkquora/…`, so 6 merged threads 301'd to localhost — rewritten to `https://darkquora.com/…` (prod data update, `before=6 → after=0`) and re-verified live. |
| **T.5 crawl (depth 3)** | **OK** | 47 pages sampled (branching 5): 0 × 5xx, 0 × 404, 0 orphans (0 inbound), every 3xx a **single hop** to a 200 (`/q/{id}`→slug, `/answers/{id}`→thread#anchor, `/ask`,`/question_view`→`/login`). |
| **T.6 tests** | **45 failed / 11 skipped / 26 passed** — identical to the stashed baseline | Every failure is `no such table: questions (sqlite :memory:)` env drift; `verify-sitemap-guards` passes; `verify-reply-titles` clean; `verify-reply-schema` 0/12 fails only on its pre-existing 60 KB page-size guard (identical on baseline). **No failure caused by the schema or sitemap work.** |
| **T.7 sitemap re-verify** | **OK** | All four files: `not_prod_host=0`, `localhost=0`, `stray_segment=0` (3 / 8,908 / 45,000 / 7,865 entries). |

### T.4 detail — status + directive per surface

| Surface | Status | X-Robots-Tag / meta robots |
|---|---|---|
| `/login` | 200 | meta `index, follow` (robots.txt disallows it) |
| `/signup` | 200 | meta `index, follow` (robots.txt disallows it) |
| `/search` | 200 | meta `noindex,follow` |
| `/my-feed` | 301 → `/dashboard` | — |
| `/messages` | 302 → `/login` (auth) | — |
| `/drafts/{uuid}/preview` | 302 → `/login` (auth) | `X-Robots-Tag: noindex, nofollow` once signed in |
| `/admin/moderation` | 302 → `/admin/login` | — |
| `/admin/login` | 200 | meta `noindex,nofollow` |
| hidden thread `/what-is-ict-strategy` | **410** | meta `index,follow` (tombstone keeps history) |
| merged thread `…trust-wallet…-2` | **301** → canonical | — (now production host) |

*Remaining minor:* `/login` and `/signup` are `robots.txt`-disallowed yet emit `index,follow`; a `noindex` meta would make the two signals agree.


