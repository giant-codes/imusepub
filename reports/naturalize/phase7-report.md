# Phase 7 report — canonical host and indexing policy

Full verification output: `reports/naturalize/phase7-verify.txt`.

## 1. www → apex, one hop

Added to **both** `public/.htaccess` (the production docroot) and the repo `.htaccess`
(local dev), ahead of every other rewrite:

```apache
RewriteCond %{HTTP_HOST} ^www\.(.+)$ [NC]
RewriteRule ^ https://%1%{REQUEST_URI} [R=301,L,NE]
```

`%{REQUEST_URI}` already carries path **and** query string, and the apex host cannot match
the condition again, so there is never a chain. Measured with a spoofed `Host:
www.darkquora.com`: `/`, `/topics/method`, `/what-is-carding` and `/about?x=1&y=2` all
return **301** to the apex URL with the path and query intact, and a second request repeats
no redirect.

## 2. Apex everywhere

New `apex_url()` helper; `app_url()` now runs the request origin through it, and
`_head.blade.php` builds the default canonical through it too. So canonical, OG, Twitter,
`<time datetime>`, sitemap `<loc>`, robots' `Sitemap:` line and every generated link emit
the apex host even if a www request reaches PHP. `www.darkquora.com` appears **nowhere** in
`app/`, `config/`, `resources/`, `routes/` or the generated sitemaps.

## 3. noindex,follow — exactly four conditions

| condition | state |
|---|---|
| visible answers = 0 **and** question body < 120 chars | 879 threads |
| topics with < 20 threads | 164 topics |
| `/search` | yes |
| `/login`, `/signup` | yes |

Verified by rendering: three sampled thin threads → `noindex,follow`; three sampled
zero-answer threads with body ≥ 120 → `index,follow`; `/search?q=bin`, `/login`, `/signup`
→ `noindex`; `/` and `/about` → `index`. (Pre-existing viewer/signed-in noindex on thread
pages is unchanged.)

## 4. Sitemap

`SitemapBuilder` now mirrors the controller predicate exactly: it excludes noindexed
threads (the same 0-answers-AND-short-body conjunction), anything with
`question_seo.noindex`, and tags below the 20-thread floor counted on the **same**
audience-scoped basis the hub page uses.

Measured: 122 sampled sitemap URLs → **0 not-200, 0 noindexed, 0 non-apex canonical**. The
879 thin threads are out; the 21 long zero-answer threads are in.

## 5. Verification fields wired

`_head.blade.php` now renders `<meta name="google-site-verification">` from
`gsc_verification` and `<meta name="msvalidate.01">` from `bing_verification`, each only
when set. Both settings are currently NULL, so nothing renders until an admin fills them.

## 6. Stale verification files removed

`public/google4c000fcb90b43798.html` and `public/googlea778d3c42654f7d2.html` both returned
**404** locally (they sit outside the root `.htaccess` asset whitelist, so the request fell
through to the `{slug}` catch-all). Both removed; the meta tag is now the single mechanism.

## Bugs found and fixed while verifying

1. **Stale reply sitemap.** `sitemap-replies-2.xml` was a leftover from before Phase 5b —
   the generator broke out of its chunk loop when the set shrank and never deleted the old
   file, so it advertised 15,789 reply URLs for answers that had since been hidden (404s).
   `GenerateSitemaps` now removes any `sitemap-replies-*.xml` it did not write.
2. **Hub thin-threshold was measured on the wrong number.** `$topicCount` used the
   paginator's total, which excludes the index-block threads; a 33-thread hub with a
   20-thread block looked like 13 and was needlessly noindexed while sitting in the
   sitemap. It now uses the real hub size (`$hubTotal`), so hub and sitemap agree.

## Not done / notes

- No deploy was part of this phase, so the live `.htaccess` change only takes effect when
  the files ship.
- `robots.txt` already pointed at the apex sitemap; unchanged.
