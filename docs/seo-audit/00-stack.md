# Phase 0 — Stack & topology discovery

Read-only audit. Every line is cited from the repo; anything not provable from files is
marked **UNVERIFIED**.

## 1. Framework & runtime

- **Laravel 12** — `composer.json` → `"laravel/framework": "^12.0"`, `"php": "^8.2"`.
- **PHP 8.2.12 (ZTS)** — `php -v` → `PHP 8.2.12 (cli) (built: Oct 24 2023) (ZTS Visual C++ 2019 x64)`.
- Runtime deps are only `laravel/framework` and `laravel/tinker`; everything else in
  `composer.json` is `require-dev` (`phpunit`, `pest-plugin`, `pint`, `pail`, `sail`,
  `collision`, `faker`).
- **No SEO package** (no `spatie/laravel-sitemap`, no `artesaos/seotools`): sitemap, meta
  and schema are hand-rolled in `app/Http/Controllers/QuesviController.php` and
  `resources/views/layouts/_head.blade.php`.

## 2. Bootstrapping & entry point

- `bootstrap/app.php:8-13` — `withRouting(web: routes/web.php, commands: routes/console.php, health: '/up')`.
- Document root is the **project root**: root `index.php` includes `public/index.php` and
  `.htaccess:2` sets `DirectoryIndex index.php`.
- `.htaccess:12-20` — `RewriteBase /darkquora/`; app directories
  (`app|bootstrap|config|database|resources|routes|storage|vendor|tools|node_modules`) are
  `R=404`-blocked, so only `public/` and clean URLs are reachable.
- Middleware aliases — `bootstrap/app.php:14-19`: `member.verified`, `member.session`,
  `member.writable`, `admin.auth`. CSRF exemption for `webhooks/telegram` at `bootstrap/app.php:20`.
- Guest redirect composed by hand — `bootstrap/app.php:14` (`redirectGuestsTo app_url('login')`).

## 3. Rendering strategy — server-side Blade (SSR), no SPA

- Blade templating, 90 `.blade.php` files under `resources/views`; compiled by
  `vendor/laravel/framework/src/Illuminate/View/Compilers/BladeCompiler.php`.
- No client framework: `package.json` deps are build-only (`vite`, `tailwindcss`,
  `laravel-vite-plugin`, `concurrently`, `axios`).
- **Build pipeline unused at runtime** — `node_modules` and `public/build` both absent
  (command → `False`/`False`), while views link `public/assets/*` directly
  (`resources/views/layouts/_head.blade.php:65-68`). No hashing, minification or
  tree-shaking is in force.
- Two skins coexist: public dark skin (`resources/views/layouts/public.blade.php`, used by
  `resources/views/quesvi/show.blade.php:1`) and legacy member skin
  (`resources/views/layouts/app.blade.php`, used by `dashboard/*`).

## 4. Router & route surface

- `routes/web.php` requires 8 sibling route files: `admin.php`, `quesvi.php`,
  `dashboard.php`, `content.php`, `communities.php`, `qa-write.php`, `qa-public.php`, plus
  inline auth routes (`routes/web.php:11-25`).
- Content routes (`routes/quesvi.php`): `discover`, `search`, `topics`, `topics/{slug}`,
  `q/{id}/{slug?}`, `people`, `user/{username}`, `people/imported/{id}`, `people/{id}`,
  `answers/{id}`, `answers/{id}/comments`, `comments/{id}`, `sitemap.xml`, and the new root
  catch-all `{slug}` (`routes/web.php:44-45`, name `questions.slug`).
- Interaction POSTs are throttled and member-gated — `routes/quesvi.php:22-31`
  (`throttle:90,1`, `member.writable`); 29 `throttle` rules across `routes/*.php`.

## 5. Data layer

- **MySQL** — `.env` → `DB_CONNECTION="mysql"`, database `u709919885_quesvi`.
- **Query builder, not ORM** — 520 `DB::table(` call sites under `app/`, against two
  Eloquent models only (`app/Models/User.php`, `app/Models/AdminAccount.php`).
- Consequence: URL and visibility logic lives in controller query strings, e.g.
  `app/Http/Controllers/QuesviController.php:22-41`.

## 6. Auth & session model

- `app/Http/Controllers/AuthController.php` — login by email *or* username, signup,
  sha256 reset tokens, email verification, logout.
- Sessions are DB-validated: `app/Http/Middleware/TrackMemberSession.php` checks the
  `user_sessions` row; `EnsureMemberVerified` gates writes; `EnsureMemberCanWrite`
  (`member.writable`) gates posting.
- `.env` → `SESSION_DRIVER="file"`, `CACHE_STORE="file"`, `QUEUE_CONNECTION="sync"`.
- Guest visibility is a **service, not policies**: `app/Services/ContentAccess.php`
  (`scopeQuestions`, `scopeAnswers`, `scopeComments`, `canQuestion/canAnswer/canComment`).

## 7. SEO-critical settings already in place

- `app/Services/AdminSettings.php:46-67` — `publicIndexingAllowed()`, with
  `force_public_indexing` override at `:52`.
- Live settings rows: `public_indexing=1`, `force_public_indexing=1`, `sitemap_enabled=1`.
- `resources/views/layouts/_head.blade.php` owns robots meta (`:17`), canonical (`:23`),
  OG/Twitter (`:24-33`), WebSite + SearchAction JSON-LD (`:36`) and BreadcrumbList (`:48`).

## 8. Surfaces that are client-only by default

| Surface | Mechanism | Evidence |
|---|---|---|
| Answer replies/comments | `fetch` on `<details>` toggle, injected via `innerHTML` | `public/assets/js/discussion.js:7`; trigger markup `resources/views/quesvi/show.blade.php:12` |
| Dashboard telegram feed | poll endpoint + timer | `routes/dashboard.php` (`feed_poll`), `public/telegram-posts.js` (8.3 KB) |
| Notifications | poll endpoint | `routes/dashboard.php` (`notifications_poll`) |
| Community channel history | poll endpoint | `routes/communities.php` (`communities/history`, `posts_poll`) |
| Question cards, pagination, likes | server-rendered | `resources/views/quesvi/_card.blade.php`, `components/pagination.blade.php` |

Public pages still ship three deferred scripts on every request —
`resources/views/layouts/public.blade.php:47-49` (`media.js`, `assets/js/app.js`,
`assets/js/dark-quora.js`), ~26 KB combined.

## 9. Hosting target / CDN

- `.env` → `APP_URL="http://localhost/darkquora"`, `APP_ENV="local"`, `APP_DEBUG="false"`.
- Windows + XAMPP (`C:/xampp/php/php.exe`, `C:/xampp/mysql/bin/mysql.exe` in tools).
- **No CDN config in-repo** — **UNVERIFIED** at server level.
- **No `HSTS`/`Strict-Transport-Security` anywhere** in `app/`, `public/`, `config/`
  (command → 0 hits) — **UNVERIFIED** whether the live server adds it.

## 10. Topology summary

```
Browser → /darkquora/* → .htaccess (RewriteBase /darkquora/, R=404 for app dirs)
        → public/index.php → bootstrap/app.php (aliases, CSRF exempt webhook)
        → routes/web.php → 8 route files → Controllers (DB::table, MySQL, Blade views)
        → resources/views/layouts/public.blade.php → _head.blade.php (SEO surface)
        → public/assets/* (hand-written CSS/JS, no build hash)
```

**Confidence: high** — all of the above is directly readable from the repo.
**Blocking: none.** Hosting/CDN/HSTS need external eyes (see `10-summary.md` §G).

