# SEO audit — folder contents

## Present

- `sprint1-done.md` — the Sprint 1 remediation log (findings, fixes, evidence, deferred list).
  Self-contained: every finding carries its own `path:line` or command output.
- `screenshots/` — `auth-{375,768,1440}.png`, captured with headless Chrome.
- `method-clusters.md` + `method-titles.csv` — hub-clustering proposal.

## Phase files `00…10` — RESTORED

They went missing for a period, then the user restored them. All eleven are present and their
byte sizes match the last-known values exactly:

```
00-stack.md 6757 · 01-crawlability.md 4943 · 02-urls-taxonomy.md 5971 ·
03-index-controls.md 7288 · 04-metadata.md 4985 · 05-structured-data.md 5003 ·
06-linking-pagination.md 4155 · 07-performance.md 5902 · 08-content-quality.md 5368 ·
09-trust-eeat.md 4363 · 10-summary.md 22784
```

Cause of the disappearance was never established: `git` is not installed and there is no
`.git`, so `git log` could not be consulted. `c:\xampp\htdocs\quesvi` is a near-empty leftover
holding one `README-location.txt`, not a second copy.

## Reproduce

```bash
php -l <files>                       # every touched file
php tools/seo-description-audit.php  # 99-item description sample
php tools/seo-padding-count.php      # full-DB thread floor scan
php tools/profile-floor-count.php    # full-DB profile floor scan
php tools/verify-reply-schema.php    # schema required-property validation
php tools/verify-reply-titles.php    # title excerpt behaviour
php tools/verify-sitemap-guards.php  # thin/hidden guard fixtures
php artisan seo:sitemaps             # regenerate static sitemaps (~150s)
```
