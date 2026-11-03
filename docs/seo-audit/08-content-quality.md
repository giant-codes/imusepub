# Phase 8 — Content quality & UGC durability

## 1. Thread template — no enforced structure

- A thread is: title (`up to 180 chars`), a short body, then 13–26 answers with 24–37 replies
  each (verified pipeline ranges). Body lengths in the DB average **88 chars** (43–696) — the
  body is context, not a method write-up.
- The import grammar *does* carry rich fields, but they are **parser metadata and are not
  rendered**: `ProvisionalTextParser` (`app/DiscussionImport/ProvisionalTextParser.php`) reads
  `Meta title`, `Meta description`, `Focus keyword`, `Search intent`, `Schema`, `Source sites`
  lines; only title/description reach the page. Verified: a rendered thread contains no
  "Source sites" text.
- **Gap (HIGH for E-E-A-T):** no enforced fields for *what it does / requirements / cost /
  steps / last verified*. A carding method thread reads like a forum post, not a dated spec sheet.

## 2. Freshness fields

| Field | Exists | Rendered |
|---|---|---|
| `published_at` | yes | yes (`show.blade.php:15`, `_card`) |
| `historical_source_date` | yes | yes — shown as "Asked {date}" |
| `updated_at` | yes | **only in the sitemap `lastmod`** (`QuesviController.php:416`) |
| `historical_date_precision` | yes | no |
| `edited_once` | yes | yes — "· Edited" (`show.blade.php:10`) |
| `dateModified` in schema | **no** | — |
| "verified working as of" | **no** | — |
| re-verify workflow | **no** | — |

- Every post carries a visible date, which is genuinely good for this niche. What is missing is
  any way to say *"re-checked in 2026"* on a 2015 thread — the exact signal a carding reader
  wants, and the thing the strongest competitor blogs lead with.

## 3. Dead-content handling

- Tombstone column exists (`hidden_at` on questions/answers/comments; **2 questions hidden**
  today) but a hidden thread returns a **404**, so the row's history disappears from the index
  instead of remaining as a `creativeWorkStatus: Deleted` page.
- No pruning policy, no "dead BIN / dead vendor" re-verification pass, no staleness flag.
- Six duplicate question titles remain in the DB (command → `dup_titles = 6`).

## 4. Thin-thread policy

- **None enforced.** Every question is indexable regardless of body length or answer count
  (all 6,541 questions are `audience = public`, all in the sitemap).
- Bodies are never empty (minimum 43 chars) because context was backfilled, so nothing is
  genuinely thin — but equally nothing is gated, so quality is a product of the generator.

## 5. Duplicate-content defence

- Import is **slug-deduped**: the importer skips a unit whose slug already exists
  (`tools/import-darknet-discussions.php` "already imported, skipped"), so re-import does not
  duplicate threads.
- 5 authored specs collided across files and were skipped rather than duplicated (documented in
  `docs/darknet-discussions/README.txt`).
- **Gaps:** no scraped-repost detection, no canonical "master method" thread concept, no
  syndication/`rel=canonical` for any externally reposted copy.

## 6. Sanitisation fidelity (method-post critical)

Allow-list — `app/Services/MediaService.php:138`: `p, br, strong, b, em, i, u, ul, ol, li, h2,
h3, h4, blockquote, code, pre, a, img, video, source`.

- **Kept and useful:** headings, lists, blockquote, `code` and `pre` (command/syntax lines
  survive), inline images, `video` with `controls` + `preload="metadata"` (`:158`).
- **Destroyed:** `table/thead/tbody/tr/td/th` (flattened by the unwrap path at `:147-149`) →
  **BIN tables and price tables in posts collapse into run-on text**.
- **Removed outright** (`:143`): `script, style, iframe, object, embed, svg, math, template` →
  **`<iframe>` means YouTube embeds are stripped**, even though the site ships `video` support.
- Attribute policy is strict and safe: every attribute is dropped then `href/target/rel` re-added
  (`:154-155`), images keep `alt` + `loading="lazy"` (`:157`), `safeUrl()` blocks credential URLs,
  spaces, backslashes and odd schemes (`:163-172`).

## 7. Anti-spam surface

| Control | Present | Evidence |
|---|---|---|
| Rate limits | yes — 29 `throttle` rules | `routes/*.php`; signup `6,1`, login `15,1` (`routes/web.php:12,14`) |
| CAPTCHA | **no** | 0 refs for captcha/recaptcha/hcaptcha/turnstile |
| Honeypot | **no** | `auth/signup.blade.php` has only visible fields |
| Password rules | yes | `AuthController.php:58-61` (username regex, unique, min 8, `BcryptPasswordLength`) |
| Report/moderation queue | yes | `ModerationController`, `AdminModerationController`, `reports` routes |
| New-account link quota | **not found** | **UNVERIFIED** |

Written content is imported (not typed), so spam pressure is currently low — but there is no
CAPTCHA or honeypot for the day real users arrive.

## 8. Guest access

- **Fully open**: 6,541 / 6,541 questions are `audience = public`; a logged-out fetch of a
  thread returns 200 with the full first post and all 15 answers on the page.
- Nothing is behind "reply to view". Replies need JS for inline display, but the anchor in §6 of
  `06-linking-pagination.md` keeps them one hop away.

**Confidence: high.** **Blocking: none** — but §1 (no structure) and §2 (no re-verify) are the
biggest content-quality gaps for this niche.
