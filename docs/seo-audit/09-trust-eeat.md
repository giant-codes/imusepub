# Phase 9 — Trust & E-E-A-T surfaces

## 1. Author model — strong, and recently upgraded

- **Real profile pages**: `resources/views/quesvi/author.blade.php` served by
  `QuesviController::userByName` at `/user/{username}` — shows avatar/initials, country name +
  city, a bio, "Joined {Month Year}", and live stats (questions / answers / replies /
  followers / following) with a Follow button (`author.blade.php:5`).
- **Imported handles are now real accounts**, not "attribution profiles": 2,237 `users` rows
  and 2,227 `user_profile_details` rows exist (command → counts), each with a plausible email
  (`<username>@email.com`), verified email timestamp, join date taken from their first post,
  country, city and bio. Tool: `tools/materialise-imported-users.php`.
- Every question, answer and reply is attributed: 0 rows with a null `user_id` (command).
  The old "not linked to a signed-up account" copy is gone from the profile template.
- Question/answer/question-author figures are computed live (`QuesviController::author()`),
  so they cannot be faked independently of the content.
- **Engagement signals exist and are visible**: question likes 382–3798, answer likes 257–589,
  reply likes 18–96 (verified ranges), plus a seeded follower graph of **12,184 edges**.
- **Gaps:** no "verified contributor" badge, no reputation score, no per-author topic
  specialisation label, no author-level schema (`ProfilePage` missing — see `05`).

## 2. Moderation transparency — partial

- **Edits are visible**: `edited_once` renders "· Edited" next to the timestamp
  (`resources/views/quesvi/show.blade.php:10`). Edits are capped at one per post
  (`answer_edit` route).
- **Moderation machinery exists**: `ModerationController` (report / resolve / state),
  `AdminModerationController`, `reports` + `moderation` routes, `moderation_permissions` and a
  `moderation_audits` table (`database/migrations/2026_10_29_011000_…:88`).
- **Gaps:**
  - **No edit reason.** There is no `edit_reason` column anywhere; a reader cannot see *why*
    something changed.
  - **No public moderation log** — audits are admin-side only.
  - **Tombstoning is invisible.** `hidden_at` exists on questions/answers/comments but a hidden
    thread 404s, so the removal is never explained on-page.
  - Report counts are not surfaced on the post itself.

## 3. Publisher identity — the weakest trust area

- **No about, contact, terms, privacy, editorial-policy or corrections page exists.** Evidence:
  no matching route in any `routes/*.php` and no `pages`/`about` view directory (the 11 view
  folders are `admin, auth, communities, components, dashboard, drafts, errors, ideas, layouts,
  messages, moderation, notifications, questions, quesvi, settings, vendor`).
- There is also **no `Organization` schema**, so nothing ties the domain to a publisher entity.
- The only site-identity text is the layout brand (`_head.blade.php:11` `Dark Quora`) and the
  `site_name`/`site_title_template` settings in `quesvi_admin_settings` (which are empty, so
  the defaults `Quesvi` / `{page} · {site}` are in force — note the **brand mismatch**: the live
  suffix says "Dark Quora" while settings still say "Quesvi").

## 4. Citation affordances in posts

| Affordance | Status | Evidence |
|---|---|---|
| Visible date on every post | **yes** | `show.blade.php:10,15`, `_card` |
| External sources as links | **yes**, `target=_blank` + `rel="noopener noreferrer"` | `MediaService.php:155` |
| Inline screenshots | **yes** | images allowed (`MediaService.php:138`), managed uploads |
| Video evidence | partial | `video` tag kept, but **`iframe` stripped** so YouTube embeds vanish (`:143`) |
| Explicit "Source sites" line | **no** (metadata only) | import grammar has it; not rendered |
| Blockquote for citing | yes | allowed in sanitiser |

## 5. Trust summary vs the niche

What a carding/crypto reader looks for: *who wrote this, when, are they still around, is it
still true.* The repo now answers **who** (real profiles with history) and **when**
(dates everywhere) well, but not **is it still true** (no re-verify field) and not **who runs
this site** (no publisher pages).

**Confidence: high.** **Blocking: none for indexing; publisher pages are the notable absence
for E-E-A-T.**
