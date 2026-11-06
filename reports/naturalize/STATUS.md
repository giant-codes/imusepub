# Dark Quora — status

## Done and committed

- **Phases 1a–9** (naturalisation + indexing) are committed on `main`, latest `fb99eea`.
  Timeline: vocabulary strip → identity consolidation → temporal normalisation → nesting →
  titles/duplicates → engagement thinning → schema correctness → host/noindex policy →
  homepage payload → verification. Reports: `reports/naturalize/phase*-report.md`,
  `final-report.md`.
- **Codex's indexing fixes** are committed after `1c742a6` (reply pages canonicalise to their
  parent, reply URLs dropped from the sitemap, `robots.txt` gains Claude-SearchBot /
  Claude-User, sitemap `lastmod` follows `updated_at`).
- `seo:scorecard` passes every target locally.

## Reversible, on purpose

**92,208 answers are hidden, not deleted** (`answers.hidden_at`), which is what takes the
zero-answer share to 12%. Clearing `hidden_at` restores them. Truncated bodies keep their
original text in `answers.body_orig`. Visible answers 52,277 · visible comments 411,851.

## Marketplace media

Ad GIFs live in **`storage/app/private/marketplace-ads/`** (39 gif + 6 webp, ~93 MB) and are
**git-ignored** by `storage/app/private/.gitignore` (`*`). They are served by the app route
`marketplace-ad-media/{publicId}/{variant}`, not statically. Because git, the diff copy and a
plain rsync all skip `storage/`, they ship by an explicit step in `deploy/remote-deploy.sh`
(staging → live) after `Deploy-DarkQuora.ps1` uploads them to staging. `.htaccess` and
`public/.htaccess` are refreshed in the same block (they are in the script's protected list).

**Reduced-motion coverage is 6 of 45 creatives** — the six whose primary image is already a
static webp; `tools/attach-ad-fallbacks.php` attached their own file as `fallback_path`, so
their `<source>` renders and returns 200. The other 39 are animated GIFs whose fallback would
have to be a *generated* still webp (pointing it at the same animated gif changes nothing), so
**generating the remaining 39 webps is post-deploy work**; `tools/attach-ad-fallbacks.php --all`
flips them to self-referencing once those exist.

## Access

SSH key `~/.ssh/id_ed25519` (comment `darkquora-cline`) is **passphrase-protected**, and the
passphrase also sits in clear text in `tools/_askpass.cmd`, which is pointed at by `SSH_ASKPASS`
so `ssh-agent` can load the key non-interactively (needed because `ssh -o BatchMode=yes` cannot
prompt). Server: `u709919885@194.36.184.22:65002`, docroot `~/domains/darkquora.com/public_html`.

## Next

**Part B** — pull production's extras into local (question 7158, questions 7185–7202 with
their 332 answers, users 2471–2472, conversations/messages/notifications/telegram/sessions),
merge the prod twin into local's `7204–7221`, normalise only the imported rows, then prove
local is a superset before deploying. Production verdict at the audit: **DIVERGED** (both
sides have rows the other lacks; prod also has live activity).
