# Quesvi Admin Upgrade — Master Implementation Prompt

You are modifying the existing local Laravel project at `C:\xampp\htdocs\quesvi`. Treat this entire document as the implementation specification. Preserve all existing working Quesvi behavior and all current database records.

## Execution protocol (read before implementation)

1. **Audit first.** Inspect the Laravel version, routes, models, migrations, authorization, views, current database schema, and current local database. Produce a read-only inventory of users, questions, answers, replies, topics, native likes, imported like baselines, follows, and any existing messaging/moderation records. Do not infer current totals from the earlier 133-discussion import or from a prior report. The live database is authoritative.
2. **Back up and prove the backup.** Create a timestamped backup outside the public web root before schema/data changes. Verify that the backup is readable and record its location and size. Never overwrite the only backup.
3. **Plan additive changes.** Compare the live schema to the required schema. Propose additive, guarded migrations and a phased implementation plan. Do not run migrations or mutate data until the inventory and backup are complete. Never reset, truncate, blanket-reimport, or destructively seed the working database.
4. **Implement in phases with working flows.** Suggested order: (A) admin authentication, roles, audit and dashboard; (B) content moderation and user/content management; (C) country/profile/follow features; (D) email and notification system; (E) messaging and transparent moderation; (F) SEO/topics/analytics/system settings. Each phase must be functional and integrated before moving on; do not leave placeholder pages or pretend functionality is complete.
5. **Use a safe local admin bootstrap.** Create the requested Super Admin through an interactive one-time setup/Artisan command or a temporary environment variable. Hash the password with Laravel’s normal hasher. Never print it in logs, commit it, place it in source/templates/client files, or store it in plaintext. Require a password change on first login if practical, and support later password changes and optional 2FA.
6. **Keep local-only constraints.** Do not deploy externally. Keep the application at `http://localhost/quesvi/`. Ensure local/staging pages are noindex and never expose secrets through routes, diagnostics, logs, or rendered HTML.
7. **Test safely.** Use an isolated disposable database for tests that write or delete data. Do not run destructive tests against the working database. Test each phase and report only what was actually verified.
8. **Keep an implementation ledger.** Record files changed, migrations, commands, backup details, before/after aggregate counts, test results, and known limitations. If a requirement conflicts with the existing schema or cannot be completed safely, explain the exact blocker and preserve existing data rather than guessing.

## Additional recommendations to include

- Make first-admin creation idempotent and refuse to silently promote an existing ordinary account. Prevent accidental duplicate admin bootstrap.
- Require confirmation and a reason for high-impact actions such as banning users, bulk moderation, mass email, changing SMTP credentials, and changing indexation settings. Audit before/after values while redacting secrets.
- Add a retention policy and user controls for chat, reports, and account data; document what administrators can see. Keep truthful sender provenance for moderator interventions.
- Add account recovery protections, notification unsubscribe/preferences, and abuse reporting/rate limits. Never let an admin-authored message appear technically authored by a user.
- Use queues and idempotency keys for email and notifications; expose a safe local health check for queue/mail status without exposing configuration secrets.
- Keep the feature set modular. Implement each phase as a reviewable checkpoint and do not begin the next high-risk phase if the prior phase fails its preservation/security checks.

The full requirements follow. Treat every section as in scope, subject to the safeguards above.

---
Upgrade the existing local Quesvi Laravel application into a fully administered, moderated Q&A community with a complete admin dashboard, moderation workflow, email system, SEO controls, profiles, topics, notifications, analytics and private messaging.

PROJECT:

C:\xampp\htdocs\quesvi

Main site:

http://localhost/quesvi/

Admin:

http://localhost/quesvi/admin

IMPORTANT: This is an EXISTING WORKING APPLICATION with existing users, questions, answers, replies, imported historical discussions, likes, follows, topics and other data.

Additional discussions have also been added after the previous historical import using other development tools.

DO NOT assume the database contains only the previously imported 133 discussions.

Before changing anything, inspect the CURRENT database and application state and treat the current live local database as authoritative.

Do not delete, reset, truncate, replace or re-import existing data.

Do not run:

- migrate:fresh
- db:wipe
- destructive seeders
- destructive schema resets
- blanket reimports

Use additive, guarded migrations only.

Preserve existing:

- users
- questions
- answers
- replies/comments
- imported historical discussions
- Cline-added discussions
- historical like baselines
- native likes
- topics
- followers
- saved questions
- notifications
- media
- authentication
- current routes
- existing dark/light automatic theme
- current Quesvi design
- imported provenance
- Telegram/community functionality
- existing Quesvi functionality

Create a fresh protected backup before database/schema changes.

# 1. ADMIN SYSTEM

Create a dedicated Quesvi administration area:

http://localhost/quesvi/admin

Admin login:

Email:
kikomekohuzairu@gmail.com

Initial password:
[use the owner-provided initial password through the secure one-time bootstrap; do not store it in this prompt]

SECURITY REQUIREMENT:

Do NOT hardcode this password into:

- PHP source
- Blade templates
- JavaScript
- CSS
- config committed to source
- database migration files
- browser-accessible files

Create the admin account through a secure one-time local bootstrap/command/setup process and store the password using Laravel's normal secure password hashing.

After initial setup, the administrator must be able to change the password.

Create separate admin authentication/authorization so ordinary Quesvi users cannot access `/admin`.

Admin login should support:

- email
- password
- remember me
- logout
- forgotten password
- CSRF protection
- rate limiting
- session regeneration
- login audit
- session revocation

Add optional admin 2FA support and make the architecture ready for additional administrators later.

# 2. ADMIN ROLES

Design the role system so later I can create:

- Super Admin
- Moderator
- SEO Manager
- Support Admin

For now the initial account above should be Super Admin.

Super Admin has access to everything.

Do not automatically promote any existing ordinary Quesvi user.

# 3. ADMIN DASHBOARD

Create a professional responsive Quesvi admin dashboard.

It should visually match Quesvi's current dark/light system theme but clearly function as an administration interface.

Dashboard should show cards/statistics for:

- Total registered users
- Users registered today
- Users registered this week
- Users registered this month
- Verified users
- Unverified users
- Active users
- Suspended users
- Total questions
- Total answers
- Total replies
- Total published discussions
- Pending questions
- Pending answers
- Pending replies
- Rejected content
- Hidden content
- Total topics
- Total likes
- Total followers
- Total conversations/messages
- Reported content
- Email delivery failures
- Trending questions

Add charts for:

- registrations over time
- questions over time
- answers over time
- replies over time
- engagement
- moderation activity

Provide filters:

- Today
- Yesterday
- This Week
- Last Week
- This Month
- Custom Date Range

Do not fabricate analytics. Calculate from actual database records.

# 4. ADMIN GLOBAL SEARCH

Add a global admin search box.

Admin should be able to search:

- username
- email
- user ID
- question title
- answer content
- reply
- topic
- discussion ID

Results should be permission-aware and paginated.

# 5. USER MANAGEMENT

Admin page:

/admin/users

Admin must see every user who signs up.

Show:

- profile picture
- username
- email
- country
- flag
- email verification status
- signup date
- last active
- questions
- answers
- replies
- followers
- following
- account status

Statuses:

- Active
- Pending Verification
- Suspended
- Banned
- Restricted

Admin actions:

- View user
- Edit profile
- Suspend
- Unsuspend
- Ban
- Unban
- Restrict
- Reset verification
- Resend verification email
- Force logout sessions
- View content
- View moderation history
- Add private admin note

Never expose password hashes.

# 6. COUNTRY SYSTEM

The current site already displays country flags beside usernames.

Upgrade this properly.

Signup page must have a searchable COUNTRY dropdown containing all countries.

Store the ISO country code, for example:

UG
US
GB
ZA
NG

Do not store only emoji.

Derive the flag/display name from the country code.

Existing accounts that already have country information should be preserved.

If old accounts have no country, leave them unset rather than guessing.

Country should appear on:

- signup
- profile
- admin user page
- username presentation where currently supported

Users should be able to update country from Settings unless an administrator has locked the field.

# 7. PUBLIC USER PROFILES

When someone taps/clicks:

- username
- avatar
- profile picture

open that user's public profile.

Profile should show:

- avatar
- username
- country flag
- country/location
- bio
- joined date
- followers
- following
- number of questions
- number of answers
- number of replies
- top questions
- top answers
- topics they contribute to

Do not expose:

- email
- IP address
- exact login timestamp
- admin notes
- security information

Provide:

Follow
Message
Report User

buttons where appropriate.

# 8. LAST-SEEN SYSTEM

Implement privacy-preserving last-seen display.

Possible public values:

Online
Recently
2 min ago
8 min ago
27 min ago
1 hr ago

Never publicly show a value older than one hour.

Anything older should display:

Recently

or another neutral equivalent.

Do not display:

2 days ago
5 days ago
last month

to ordinary users.

Admin may see more precise internal activity information where necessary.

# 9. CONTENT MODERATION WORKFLOW

From now on, NEW user-created content must not immediately become public/published.

This applies to:

- questions
- answers
- replies/comments

Default workflow:

User submits
→ Pending Verification
→ Admin reviews
→ Approve / Reject / Request Changes
→ Published

User should immediately see their submitted content with a status such as:

Waiting for verification

Use statuses such as:

draft
pending_review
published
rejected
changes_requested
hidden
deleted

Existing already-published content must remain published.

Do NOT retroactively put all existing discussions back into pending review.

# 10. MODERATION QUEUE

Admin:

/admin/moderation

Tabs:

- All Pending
- Questions
- Answers
- Replies
- Reported
- Changes Requested
- Rejected
- Hidden

Each moderation card should show enough information for review.

Actions:

- Approve
- Reject
- Edit & Approve
- Request Changes
- Hide
- Restore
- View Author
- Assign Topic

Support bulk actions where safe:

- bulk approve
- bulk reject
- bulk assign topic

All moderation actions must be audited.

# 11. TRUSTED USER / AUTO-PUBLISH ARCHITECTURE

Initially:

ALL new user questions, answers and replies require admin approval.

However, design the database so later I can mark selected users as trusted.

Possible publishing permission:

requires_review
trusted_auto_publish

Do not enable automatic trust assignment now.

Admin chooses trusted users manually.

# 12. ADMIN CONTENT MANAGEMENT

Admin must be able to manage:

Questions
Answers
Replies

Admin can:

- view
- edit
- publish
- unpublish
- hide
- restore
- soft-delete
- assign topic
- change author attribution where permitted
- inspect moderation history

Editing should preserve version history.

Create content revision/history records containing:

- record type
- record ID
- old value
- new value
- administrator
- timestamp
- reason where applicable

Do not destroy original historical provenance.

# 13. ADMIN-CREATED QUESTIONS, ANSWERS AND REPLIES

Admin must be able to create:

- questions
- answers
- replies

Admin can choose attribution.

Allow:

1. Existing CURRENT usernames/accounts.
2. Existing imported/historical attribution labels where already supported.

IMPORTANT:

Create a snapshot/boundary for selectable historical/current usernames at the time this feature is implemented.

The requirement is that admin may attribute editorial/historical content to usernames/accounts that already exist NOW.

Do NOT automatically make future newly registered users available for historical attribution simply because their username later matches something.

Future normal accounts should not silently become owners of historical/admin-created content.

Internally store:

created_by_admin
attributed_author_id / attribution_label
created_by_admin_id

so there is always an audit trail.

Do not impersonate a user's account/session.

Admin attribution must not grant the admin access to that user's authentication/session.

# 14. LIKES MANAGEMENT

Admin must be able to adjust displayed likes for:

- questions
- answers
- replies

Do NOT overwrite or fabricate individual native voter records.

Maintain separate values such as:

native likes
historical imported baseline
admin adjustment

Displayed total can be calculated from those sources.

For example:

displayLikes =
nativeLikes
+ historicalBaseline
+ adminAdjustment

Keep an audit record whenever admin adjusts engagement.

Admin UI should show:

Native likes
Historical baseline
Admin adjustment
Displayed total

Do not let admin adjustment destroy historical/native reaction history.

# 15. FOLLOW QUESTION → FOLLOW ASKER

My requested behavior:

When a user follows a question, they should ALSO follow the person who asked that question.

Implement this visibly and consistently.

When the user clicks Follow Question:

- follow the question
- also follow its asker if the asker maps to a real followable Quesvi account

Show the user that this happened.

For historical/imported authors that do not correspond to a real native account, follow the question normally but do not fabricate a user account.

Prevent duplicate follower relationships.

If already following the asker, leave it unchanged.

# 16. FOLLOW SYSTEM

Support:

Follow Question
Follow User
Follow Topic

Question following controls notifications about that question.

User following controls notifications about new content from that user.

Topic following controls relevant topic notifications if enabled.

Add corresponding lists to profile/settings.

# 17. PRIVATE CHAT / MESSAGING

Add a complete private chat system.

User-facing route could be:

/messages

or

/chat

Features:

- conversation list
- direct messages
- unread count
- message timestamps
- user avatars
- usernames
- country flags
- last seen
- read/unread
- block user
- mute conversation
- report conversation
- delete conversation for self
- message pagination
- safe text messages
- optional attachments with strict MIME/size controls
- rate limiting
- spam protection

Do not allow arbitrary HTML/script execution.

# 18. ADMIN MESSAGE MODERATION

I want administrators to be able to monitor/moderate user-to-user messaging.

Implement this with transparent internal provenance and an audit trail.

Admin dashboard should provide:

/admin/messages

Admin can:

- see conversations where policy permits
- review reported/flagged conversations
- intervene in a conversation
- send a moderator/support message
- restrict messaging
- mute accounts
- block abusive users
- inspect message reports

IMPORTANT:

Do NOT create technically forged messages whose database author is falsely recorded as another user.

If admin sends an intervention on behalf of a conversation participant, internally record:

actual_sender_type = admin
actual_sender_admin_id
display_context
moderation_reason

The system must retain truthful provenance and audit history.

Do not alter another user's account/session or fabricate cryptographic/message ownership.

Where admin intervention appears inside a conversation, make the moderation/support nature clear enough that the system does not falsely claim the other user personally authored something they did not send.

# 19. CHAT LAST-SEEN

In chat show:

Online
Recently
2 min ago
15 min ago
1 hr ago

Anything beyond 1 hour becomes:

Recently

Do not publicly expose exact historical activity beyond that.

# 20. EMAIL SYSTEM

Create a professional application email system.

Admin page:

/admin/settings/email

Admin should configure:

- Sender name
- Sender email
- Reply-to email
- SMTP host
- SMTP port
- SMTP username
- SMTP password
- encryption
- timeout
- mail driver where appropriate

Passwords/secrets must be encrypted or stored securely and never rendered back in plaintext.

Provide:

Send Test Email

button.

Do not store SMTP passwords in JavaScript or HTML.

Prefer existing `.env` for immutable infrastructure secrets where appropriate, but allow a secure database-backed mail configuration layer if architecture permits it safely.

# 21. EMAIL VERIFICATION

New users must receive a verification email after signup.

Account should show:

Verify your email

until completed.

Provide:

- resend verification
- verification token expiry
- one-time token handling
- safe verification link
- email change re-verification

Do not expose verification tokens.

# 22. PASSWORD RESET / EMAIL ACCOUNT RECOVERY

Users must be able to:

- request password reset
- receive reset email
- set new password

If you meant “reset their email”, implement email-address change safely:

- user enters new email
- verify new address
- optionally notify old address
- only switch after verification

Do not allow unauthenticated arbitrary email-account replacement.

# 23. EMAIL NOTIFICATIONS

Implement email notifications for relevant activity.

Examples:

### Account emails

- Welcome to Quesvi
- Verify your email
- Password reset
- Email changed
- Security/login notice where appropriate

### Moderation

- Question approved
- Question rejected
- Answer approved
- Answer rejected
- Reply approved
- Reply rejected
- Changes requested

### Question following

If someone answers a question the user follows:

"Someone answered a question you follow"

Include:
- question title
- answer author
- safe excerpt
- link

If someone likes a followed question:

"Someone liked a question you follow"

Avoid emailing separately for every rapid like event.

Add aggregation/throttling so engagement emails do not become spam.

### Followed users

If a user follows another real Quesvi user and that user publishes a new question:

Email:

"@username asked a new question about [Topic]"

Include:
- username
- topic
- question title
- link

Only send AFTER the content becomes published/approved.

Do not email followers for pending/rejected posts.

# 24. EMAIL PREFERENCES

Users need:

Settings → Email Notifications

Controls such as:

- New answers on followed questions
- Replies
- Question activity
- Followed-user activity
- Topic activity
- New followers
- Moderation updates
- Product/community announcements

Security-critical emails cannot be disabled.

Allow:

Immediate
Digest
Off

where appropriate.

# 25. EMAIL QUEUE / DELIVERY LOGS

Create proper delivery tracking.

Admin:

/admin/email/logs

Show:

- queued
- sent
- failed
- retryable
- template
- recipient identifier
- date

Do not expose sensitive email bodies unnecessarily.

Support safe retries of failed mail.

Do not send duplicate email because a queue job retries.

# 26. EMAIL TEMPLATES

Admin should be able to edit branded templates for:

- Welcome
- Verification
- Password reset
- Email changed
- Content approved
- Content rejected
- Changes requested
- New answer
- New reply
- Followed question activity
- Followed user posted
- New follower
- Site announcement

Provide:

Subject
Heading
Body
CTA button text

Use safe variable placeholders.

Prevent executable Blade/PHP injection through admin-authored template text.

# 27. SEO ADMIN

Create:

/admin/seo

Global settings:

- Site name
- Site title template
- Default meta description
- Canonical domain
- default social image
- Open Graph defaults
- Twitter/X metadata defaults
- robots settings
- sitemap enable/disable
- indexation configuration
- Search Console verification
- Bing verification

Do not make localhost indexable.

Localhost/staging should remain noindex.

# 28. PER-QUESTION SEO

Admin can edit for each question:

- SEO title
- Meta description
- URL slug
- canonical URL
- index/noindex
- social title
- social description
- social image

When slug changes:

- preserve old URL
- create safe redirect
- avoid redirect loops

Generate canonical URLs correctly.

# 29. SEO HEALTH DASHBOARD

Admin should see:

- questions missing SEO titles
- questions missing descriptions
- duplicate titles
- duplicate meta descriptions
- overly long titles
- overly long descriptions
- orphan questions
- questions without topics
- broken internal links
- redirect issues
- noindex pages
- indexable pages
- sitemap state

Provide an SEO score as an internal diagnostic only.

Do not claim it guarantees Google ranking.

# 30. STRUCTURED DATA

Preserve/use appropriate QAPage structured data for genuine visible Q&A pages.

Structured data must match the content users can actually see.

Do not fabricate:

- acceptedAnswer
- ratings
- author data
- engagement counts

Members-only discussions must not accidentally become public/indexable through schema.

# 31. SITEMAP

Generate sitemap(s) from actually indexable public content.

Include:

- public questions
- topic pages
- eligible public profiles where desired

Exclude:

- members-only questions
- pending content
- rejected content
- hidden content
- admin routes
- messages
- account pages
- saved content

# 32. TOPICS MANAGEMENT

Admin page:

/admin/topics

Admin can:

- create topic
- edit
- merge
- hide
- restore
- assign icon
- assign description
- SEO title
- meta description
- slug
- featured status

Admin can assign one or multiple topics to questions depending on current schema/design.

Provide:

- question count
- follower count
- trending score

# 33. ASSIGN TOPIC FROM QUESTION ADMIN

Every question-management screen should allow admin to assign topics quickly.

Also allow topic assignment while approving a pending question.

# 34. TRENDING QUESTIONS

Admin dashboard should show trending questions.

Trending must use real measurable activity, such as an internally documented combination of:

- answers
- unique contributors
- likes
- follows
- recent activity

Use time decay.

Do not permanently let old high-count discussions dominate.

Document the actual formula.

Do not fabricate engagement.

# 35. REPORTING SYSTEM

Users should be able to report:

- question
- answer
- reply
- user
- private message

Reasons:

- Spam
- Harassment
- Scam
- Illegal content
- Hate/abuse
- Personal information
- Other

Admin:

/admin/reports

Actions:

- dismiss
- warn
- hide content
- suspend account
- ban
- resolve

Audit everything.

# 36. APPEALS / CHANGES REQUESTED

If admin rejects or requests changes to user content:

User should see:

- reason
- status
- edit/resubmit option

Do not simply delete their work.

Store revision history.

# 37. SPAM / ABUSE CONTROLS

Implement:

- posting rate limits
- message rate limits
- repeated-content detection
- duplicate-question detection
- link limits
- suspicious signup throttling
- moderation flags

Do not automatically ban users solely from a heuristic.

Flag for review where appropriate.

# 38. SOFT DELETE

Use soft deletion where appropriate for:

- questions
- answers
- replies
- conversations/messages where legally/architecturally appropriate

Admin should have Trash/Restore.

Do not immediately permanently destroy content unless explicitly chosen.

# 39. SITE ANNOUNCEMENTS

Admin can create:

- global announcement
- maintenance banner
- community notice

Controls:

- title
- message
- start date
- end date
- dismissible
- audience

# 40. FEATURE FLAGS

Admin settings should allow safe feature switches:

- New registrations
- New questions
- Answers
- Replies
- Chat
- Media uploads
- Email engagement notifications
- Public indexing
- Maintenance notice

Do not implement these by editing source files each time.

# 41. SITE SETTINGS

Admin:

/admin/settings

Manage appropriate configurable values such as:

- Site name
- Logo reference
- Tagline
- default language
- timezone display
- moderation behavior
- registration availability
- posting limits
- upload limits within server safety bounds
- profile settings
- notification settings

Do not expose application secrets.

# 42. ADMIN AUDIT LOG

Create:

/admin/audit

Audit actions such as:

- admin login
- admin logout
- user suspension
- user ban
- content edits
- approval
- rejection
- topic assignment
- SEO changes
- like adjustment
- email configuration changes
- admin-created attributed content
- moderation intervention
- feature-setting changes

Store:

admin
action
target type
target ID
before state where appropriate
after state where appropriate
timestamp

Protect audit logs from ordinary editing.

# 43. SYSTEM HEALTH

Admin page:

/admin/system

Show:

- database connectivity
- mail configuration
- queue status
- failed jobs
- storage usage
- cache status
- migration status
- application version/build identifier if available

Do not display secrets.

# 44. BACKUPS

Provide backup STATUS and documentation in admin.

Do NOT create a dangerous one-click "restore old database over current database" feature.

Backups should be protected outside the public web root.

# 45. ADMIN NOTIFICATIONS

Admin should receive internal alerts for:

- new pending content
- reports
- email failures
- suspicious signup spikes
- moderation events
- system failures

Provide badge counts in admin navigation.

# 46. SEARCH ANALYTICS

Record privacy-conscious aggregate search analytics:

- most searched terms
- zero-result queries
- popular topics
- popular questions from search

Admin:

/admin/analytics/search

Do not store unnecessary sensitive search histories tied permanently to user identities.

# 47. CONTENT ANALYTICS

Admin should see:

- most viewed questions
- most answered
- most liked
- most followed
- fastest-growing
- unanswered questions
- recently active discussions
- top contributors

Use real application data.

# 48. CONTENT VERSION HISTORY

Because admin can edit any discussion, implement revision history for:

questions
answers
replies

Admin should be able to view previous versions.

Do not expose private moderation notes publicly.

# 49. SECURITY

Protect the admin system carefully.

Require:

- authorization middleware
- CSRF
- rate limiting
- prepared/ORM queries
- output escaping
- XSS protection
- safe file validation
- session regeneration
- secure password hashing
- permission checks on every admin route
- no trust in hidden form fields
- IDOR protection

Never expose:

- `.env`
- SMTP password
- APP_KEY
- database password
- password hashes
- verification tokens
- reset tokens

# 50. CURRENT DATA AUDIT FIRST

Because additional discussions were added after the previous import, FIRST perform a CURRENT non-destructive inventory.

Record aggregate counts for:

- users
- questions
- answers
- replies
- topics
- likes
- historical baselines
- follows
- imported records
- non-imported/native records
- messages if already present

Do not assume prior counts remain current.

Do not treat all discussions as imported historical content.

Preserve their actual origin and status.

Take a backup before migrations.

# 51. MIGRATIONS

Use only additive/guarded migrations.

Before changing an existing table:

- inspect actual current columns/indexes
- avoid duplicate columns
- preserve foreign keys
- preserve existing rows
- test migration on isolated copy

Do not overwrite migration history.

# 52. TESTS

Build isolated tests covering at minimum:

Admin:
- login
- wrong credentials
- authorization
- logout
- admin-only routes

Moderation:
- pending question
- pending answer
- pending reply
- approve
- reject
- request changes
- old published content unchanged

Users:
- signup
- country selection
- email verification
- password reset
- email change
- suspension

Follows:
- question follow
- asker auto-follow
- duplicate prevention
- historical author without native account

Chat:
- send
- receive
- unread
- block
- report
- last seen privacy
- moderation provenance

Email:
- verification
- reset
- approval
- followed-question update
- followed-user question
- preferences
- duplicate suppression

SEO:
- canonical
- noindex local
- sitemap excludes private content
- QAPage schema matches visible content
- redirects

Likes:
- native likes preserved
- historical baseline preserved
- admin adjustment separate
- audit

Existing content:
- existing discussions remain
- imported provenance remains
- no duplicate discussions
- native likes unchanged
- historical likes unchanged

Use isolated disposable database/configuration for destructive tests.

Never run destructive tests against the working Quesvi database.

# 53. RESPONSIVE ADMIN UI

Admin must work well on:

320
390
430
768
1024
1440
1920 px

Provide:

desktop sidebar
mobile drawer
sticky/top navigation where appropriate
responsive tables/cards
search
filters
pagination

No horizontal page overflow.

# 54. PRESERVE QUESVI DESIGN

Keep Quesvi's existing typography/theme work.

Current desired typography should remain:

Main readable UI:
Inter, Arial, sans-serif

Questions/usernames/system text:
"JetBrains Mono", monospace

Terminal/admin section accents where appropriate:
"Share Tech Mono", monospace

Do not replace the current automatic device light/dark theme.

No manual theme switch unless one already exists and is intentionally retained.

# 55. FINAL ADMIN NAVIGATION

Recommended admin structure:

Dashboard

Content
- Questions
- Answers
- Replies
- Pending Review
- Topics
- Reports

Users
- All Users
- Suspended
- Banned
- Trusted Users

Community
- Messages
- Message Reports
- Follows
- Announcements

Marketing
- SEO
- Search Analytics
- Content Analytics

Communication
- Email Settings
- Email Templates
- Email Logs
- Notifications

System
- Site Settings
- Feature Flags
- Admin Accounts
- Security
- Audit Logs
- System Health
- Backup Status

# 56. FINAL IMPLEMENTATION REQUIREMENT

Do not stop after creating only database tables or placeholder pages.

Implement complete working flows.

Before completion verify:

- Admin login works at `/quesvi/admin`
- Current site content is preserved
- Current discussion count is determined from live database, not prior assumptions
- New signup appears in admin
- Country dropdown works
- Email verification works
- Password reset works
- New question goes pending
- New answer goes pending
- New reply goes pending
- User sees Waiting for verification
- Admin approval publishes content
- Admin rejection keeps user content available for correction
- Admin can edit questions/answers/replies
- Admin can manage like adjustments without destroying real likes
- Admin can assign topics
- Follow question also follows native asker
- Email notifications respect approval status/preferences
- User profiles work
- Last seen caps at 1 hour
- Chat works
- Chat moderation/provenance works
- SEO settings work
- Per-question SEO works
- sitemap respects visibility
- localhost remains noindex
- admin dashboard analytics use real data
- audit records work
- all old imported/native/Cline-added discussions remain intact

Provide a final report containing:

1. Current database counts BEFORE implementation.
2. Current database counts AFTER implementation.
3. Migrations applied.
4. Files changed.
5. Admin routes created.
6. User-facing routes added/changed.
7. Email functionality verified.
8. Moderation functionality verified.
9. Chat functionality verified.
10. SEO functionality verified.
11. Preservation verification.
12. Test results.
13. Any remaining limitations.

Do not claim a feature works unless it was actually verified.

The project must remain local at:

http://localhost/quesvi

Do not deploy externally.
## Recommended implementation checkpoints and acceptance gates

At each checkpoint, stop and report the completed work and evidence before continuing to the next phase:

- **Checkpoint 0 — Baseline:** live schema/data inventory, verified backup, route and feature map, preservation risks, implementation plan. No app or data mutation.
- **Checkpoint 1 — Admin foundation:** secure bootstrap, login/logout/recovery, role authorization, audit log, dashboard fed by real counts. Verify a normal user is denied admin access.
- **Checkpoint 2 — Moderation/content:** pending review for newly submitted content only; keep old published content published; review, edit, approve, reject, restore, revision history, topics, likes adjustment ledger.
- **Checkpoint 3 — Identity/community:** country selection, profiles, follow-question plus native asker behavior, user settings and last-seen privacy cap.
- **Checkpoint 4 — Email:** verification, reset/change-email, configurable mail, test email, preferences, approved-content notifications, queue/deduplication/logging.
- **Checkpoint 5 — Messaging:** private chat, reports/blocks/rate limits, truthful admin intervention provenance, retention/privacy behavior.
- **Checkpoint 6 — SEO/operations:** SEO controls, canonical/noindex, structured data, sitemap visibility filtering, analytics, system health, feature flags, announcements, backup status.
- **Final acceptance:** rerun preservation counts and all relevant isolated tests; compare counts against Checkpoint 0 and explain every expected difference. Verify representative existing discussions, including Cline-added/native records, remain intact and retain their original provenance/status.

Do not describe a checkpoint as complete based only on migrations, routes, or static pages. Show evidence of its working end-to-end behavior.

