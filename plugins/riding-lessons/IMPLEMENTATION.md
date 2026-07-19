# Riding Lessons Plugin — Implementation Status & Plan

Plugin for Gäld: lesson planning, per-lesson Swiss QR-bill invoicing, and a daily
Duolingo-style swipe-review PWA for a riding instructor who hates accounting.

Full plan file (local machine): `~/.claude/plans/i-want-to-create-curious-cocoa.md`

## Decisions (already made)

- **Gäld plugin** in `plugins/riding-lessons/`, now living in this fork (fizzers123/Gaeld).
  Core changes are kept tiny and generic (upstream-friendly): root `.gitignore` line,
  `app/Support/PluginNav.php` (new static nav registry any plugin can use),
  `pluginNav` shared prop in `HandleInertiaRequests`, and a plugin-links block at the
  bottom of `Sidebar.vue` (plain `<a>` tags — plugin pages live outside Inertia).
  The plugin registers "🐴 Reitstunde → /lessons/app" in its provider boot; the SPA
  header links back to Gäld ("← Gäld"). Changing `Sidebar.vue` requires a core rebuild:
  `docker compose exec -T laravel.test pnpm run build`.
- In-app lesson calendar with **two-way Google Calendar sync** (Phase 4).
- Daily reminder via **Web Push + installable PWA** (Phase 2), friendly de-CH tone
  ("Hoi! 🐴 3 Lektione hüt — 2 Minute, denn bisch fertig"), streak counter.
- **One draft invoice per confirmed lesson** (draft-only; one-tap "finalize & send" in the UI).
- WhatsApp: extension point only (`src/Contracts/LessonMessenger.php` + events), built later.

## How the plugin works

`app/Providers/PluginServiceProvider.php` (core, untouched) auto-discovers
`plugin.json`, PSR-4-autoloads `src/` as `Plugins\RidingLessons\`, and loads the
plugin's own `vendor/autoload.php` if present. The provider registers routes,
migrations, views and scheduled jobs. Core services (invoicing, reconciliation)
are called in-process — no API tokens needed.

The frontend is a **self-contained Vue 3 SPA** (plugins can't join the core
Inertia/Vite build): its own Vite build emits to `public/plugins/riding-lessons/`
(never `public/build/` — that's owned by the core build), served by a Blade shell
at `/lessons/app`.

## DONE so far (Phase 1 COMPLETE — verified 2026-07-19)

### Skeleton
- `plugin.json` — slug `riding-lessons`, provider `Plugins\RidingLessons\RidingLessonsServiceProvider`
- `src/RidingLessonsServiceProvider.php` — routes/migrations/views + schedules `MarkElapsedLessonsJob` every 30 min
- `config/riding-lessons.php` — timezone (Europe/Zurich), invoice due days, VAPID + Google env placeholders
- `.gitignore` — vendor/, node_modules/, dist/

### Data model
- `migrations/2026_07_15_000001_create_rl_lesson_types_table.php`
- `migrations/2026_07_15_000002_create_rl_lessons_table.php`
  (contacts.id is bigint, invoices.id is uuid — FKs match; org FK cascade, price decimal(12,2), CHF)
- `src/Models/LessonType.php`, `src/Models/Lesson.php` — use core `BelongsToOrganization`
  + `HasPublicUuid` traits (org auto-scoping, uuid route binding)
- `src/Enums/LessonStatus.php` — planned | awaiting_review | confirmed | cancelled | no_show

### Business logic
- `src/Actions/ConfirmLessonAction.php` — guard reviewable → confirmed, queues invoice job, fires `LessonConfirmed`
- `src/Actions/CancelLessonAction.php` — cancelled / no_show
- `src/Jobs/CreateLessonInvoiceJob.php` — drafts invoice via core `CreateInvoiceAction` +
  `InvoiceNumberGenerator`, with the same retry-on-number-unique-race loop as core
  `InvoiceController::store`. Queue context pitfall handled: `withoutGlobalScope('organization')`,
  explicit organization_id, `saveQuietly()` for invoice_id (future Google observer must not re-fire).
- `src/Jobs/MarkElapsedLessonsJob.php` — planned + ended → awaiting_review
- `src/Events/{LessonScheduled,LessonConfirmed}.php`, `src/Contracts/LessonMessenger.php` (WhatsApp hook)
- `src/Exceptions/InvalidLessonStateException.php`

### HTTP layer
- `routes/web.php` — everything under `/lessons`, middleware `['web','auth','verified','org','org-2fa','subscription']`
  (plugin routes get NO middleware by default — this stack is mandatory).
  JSON API under `/lessons/api/...`: today, confirm/cancel/finalize-invoice, lessons CRUD,
  lesson-types CRUD, contact lookup. PWA shell catch-all at `/lessons/app/{any?}`.
- Controllers: `LessonController` (CRUD, org-scoped validation via `Rule::exists(...)->where('organization_id', ...)`),
  `LessonTypeController` (deactivates instead of deleting), `ReviewController`
  (today / confirm / cancel / finalize-invoice — finalize uses core `FinalizeInvoiceAction`
  then `InvoiceMailerService::sendInvoice`; returns 409 while the queued draft job hasn't run yet),
  `ContactLookupController`, `LessonAppController` (reads the plugin Vite manifest from
  `public/plugins/riding-lessons/.vite/manifest.json`, entry `resources/js/main.js`),
  shared `Concerns/PresentsLessons` payload trait.
- `resources/views/app.blade.php` — SPA shell (CSRF meta, bootstrap JSON, hint when build missing)
- `vite.config.js` — base `/plugins/riding-lessons/`, outDir `../../public/plugins/riding-lessons`, manifest on

### Frontend SPA (Phase 1 finish)
- `package.json` — vue ^3.5; vite ^8, `@vitejs/plugin-vue`, `tailwindcss ^4` (same majors as core)
- `resources/js/`: `main.js` (createApp + `#rl-bootstrap` JSON via provide), `app.css`,
  `api.js` (fetch wrapper: CSRF meta header, 401/419 → `/login`, `ApiError` w/ validation errors),
  `format.js` (Intl de-CH date/time/money in the configured timezone), `App.vue` (tab shell),
  `views/TodayView.vue` (**Hüt**: confirm/cancel/no-show buttons, 409-retry hint for the queued
  draft, "Rechnig schicke" for confirmed+draft), `views/PlanView.vue` (**Plane**: upcoming 60d list,
  edit + delete per card), `components/LessonForm.vue` (create AND edit mode — payload exposes
  `raw_title` so the display fallback never gets persisted; contact/type pickers each with an
  inline "+ Neu" quick-add form; price auto-fill from type; ends_at = starts_at + type duration),
  `components/LessonTypeManager.vue` (create/deactivate)
- `POST /lessons/api/contacts` — quick-add customer (name/email/phone subset of core
  `ContactValidationRules::store()`, type `individual`, org-scoped via trait)
- Built output verified served at `/plugins/riding-lessons/assets/*` (200), shell `/lessons/app`
  redirects to login unauthenticated (302 — middleware stack active)
- Root `.gitignore` now ignores `/public/plugins/riding-lessons/`

### Tests (all passing: 17 tests, 56 assertions)
`tests/Feature/Plugins/RidingLessons/`:
- `RidingLessonsTestCase` — **phpunit.xml sets `PLUGINS_ENABLED=false`**, so the base class
  registers the `Plugins\RidingLessons\` SPL autoloader itself (core loader normally provides it),
  registers the provider, and runs plugin migrations via `migrate --path` inside the
  RefreshDatabase transaction (Postgres DDL rolls back cleanly per test). Seeds ledger
  accounts 1100/3000/1020/2200/3900 needed by core invoicing actions.
- `LessonReviewFlowTest` — today-list filtering, confirm → draft invoice (line description
  contains type name + `d.m.Y` date, unit_price/total), no-contact → no invoice, cancel/no-show,
  double-confirm 422, finalize 409 (no draft yet) / marks `sent`, cross-org 404
- `LessonCrudTest` — price+duration from type, foreign-contact 422, reviewed-edit 422,
  invoiced-delete 422, soft delete, cross-org 404, type deactivation hides from picker

## Dev environment notes (this machine, WSL2)

- Host has only Node 18 + npm; **no pnpm, no PHP, no composer**. Everything PHP runs in
  the docker compose stack (`./gaeld setup --demo`, then `docker compose exec -T laravel.test ...`).
  Docker Desktop WSL integration must be running.
- Frontend build needs Node ≥20 (Vite 8 / Tailwind 4). A standalone Node 22 + corepack pnpm
  works; **run `pnpm install --ignore-workspace` inside the plugin dir** — plain `pnpm install`
  walks up to the repo root lockfile and installs the core deps instead. Keep the plugin's own
  `pnpm-lock.yaml` committed.
- Do NOT leave a host-created root `node_modules/` behind: the container entrypoint's
  `pnpm install --frozen-lockfile` aborts without a TTY when it wants to purge a
  foreign-layout modules dir.
- **Run tests with the real DB password**: phpunit.xml hardcodes `DB_PASSWORD=password` but the
  compose Postgres uses `secret`; PHPUnit `<env>` doesn't override real env vars, so:
  `docker compose exec -T -e DB_PASSWORD=secret laravel.test php artisan test tests/Feature/Plugins/RidingLessons`

## NOT DONE — next steps (in order)

### Phase 1 leftovers (manual QA only)
- Click-through in the browser: login (demo data), create lesson type + lesson at
  `/lessons/app`, confirm from Hüt tab, check draft invoice in the Gäld UI,
  finalize+send → Mailpit (localhost:8025) shows the QR-bill PDF.

### Phase 2 — Review PWA + push + streaks — DONE (verified 2026-07-19)
All 31 plugin tests pass (108 assertions). Implemented:
- **Swipe deck** (`components/LessonCard.vue`): pointer events + CSS transforms, right=confirm
  (SUPER ✓ badge), left=cancel (ABGSAIT ✕), long-press (550ms) or "⚙ Aapasse" opens
  `AdjustSheet.vue` (price adjust → PATCH before confirm; no-show; cancel). Fallback buttons
  drive the same fly-out animation (`defineExpose({fly})`). `touch-pan-y` keeps vertical scroll native.
  Done screen with CSS confetti (`Confetti.vue` + `rl-confetti-fall` keyframes), streak banner,
  "Grad erledigt" list for invoice follow-ups.
- **Streaks**: `rl_review_streaks` (one row per org), `StreakService` — increments once per
  Europe/Zurich day on first review, days with no lessons ending are a free pass, days WITH
  lessons and no review reset to 1 (and `current()` reports 0 for stale streaks).
  Wired into Confirm/CancelLessonAction; `/lessons/api/today` returns `streak`.
- **Web push**: `rl_push_subscriptions` (endpoint_hash sha256 unique), `PushService`
  (minishlink/web-push v9, prunes expired subs), `rl:vapid-keys`, POST `/lessons/api/push/
  {subscribe,unsubscribe}`, `SendDailyReminderJob` daily 19:00 Europe/Zurich (skips orgs with
  nothing to review), `ReminderCopywriter` de-CH one-liners + 🔥 streak suffix.
  VAPID keys are in this dev .env; SPA gets the public key via the shell bootstrap; 🔔 toggle
  in the app header. `sw.js` shows notifications + focuses/opens `/lessons/app` on click.
- **PWA**: `/lessons/sw.js`, `/lessons/manifest.webmanifest`, `/lessons/icon.svg` served by
  `PwaController` from `resources/pwa/` on a **`web`-only (no auth) route group**; manifest
  scope `/lessons/`, standalone, de-CH. Blade shell links manifest + icons; `main.js`
  registers the SW.
- Still TODO from Phase 2: README `SESSION_LIFETIME=43200` deployment note; real PNG icons
  (current icon is an emoji SVG — fine for Android/desktop, iOS prefers PNG apple-touch-icon).

### Phase 3 — Bank-transaction swiping
- `today` endpoint: add ≤20 unreconciled `BankTransaction`s (`is_reconciled=false`;
  no organization_id column — scope through `bankAccount`, authorize on BankAccount policy)
  decorated via core `SuggestionService::generateSuggestionsForTransactions()` +
  `PersonalPatternService::isLikelyPersonal()`
- `POST /lessons/api/transactions/{tx}/categorize` mirroring core `ReconciliationController`:
  actions invoice/expense/contra/personal/confirm_match → `ReconciliationService` methods;
  `confirmMatch(BankMatch)` reconciles + records invoice payment (closes the lesson loop)
- TransactionCard: right=accept suggestion, left=personal, tap=full picker

### Phase 4 — Google Calendar two-way sync + in-app calendar — DONE (verified 2026-07-19)
All 42 plugin tests pass (147 assertions). Implemented **without google/apiclient** —
plain REST via Laravel `Http` (avoids pitfall 8 vendor shadowing entirely, fully
`Http::fake`-testable). Structure:
- `rl_google_connections` (one per org; access/refresh tokens `encrypted` casts,
  calendar_id, sync_token) + `GoogleConnection` model
- `Services/Google/`: `GoogleAuthService` (OAuth URLs + code exchange + refresh,
  `prompt=consent access_type=offline`), `GoogleCalendarApi` (thin v3 REST wrapper,
  auto-refreshes tokens 5 min before expiry, saveQuietly), `GoogleSyncService`
  (ensureCalendar find-or-create "Reitstunde"; pushLesson insert/patch, delete on
  cancelled/no_show/trashed; pull with syncToken → 410 → full −30d resync,
  etag echo suppression, never mutates final/invoiced lessons, cancelled events
  deleteQuietly planned lessons, foreign events import with contact_id=null)
- OAuth flow: `/lessons/google/connect` (full org stack; org+user travel in an
  encrypted `state` with 10-min expiry) → `/lessons/google/callback`
  (`['web','auth']` ONLY — no org context after Google redirect; validates state
  user, keeps old refresh_token when Google omits it on re-consent).
  API: GET `/lessons/api/google/status`, POST `/lessons/api/google/disconnect`.
- `LessonObserver` (created/updated/deleted → `PushLessonToGoogleJob` only when a
  connection exists; all sync writes are saveQuietly/deleteQuietly so no loops),
  `PullGoogleCalendarJob` every 15 min for all connections (per-connection try/catch).
- **SPA "📅 Kaländer" tab**: Monday-first month grid, status dots + day detail list
  with status chips (Planed/Z beurteile/Bestätigt/Abgsait/No-Show) and prices — shows
  ALL lessons past + upcoming (lessons index API with from/to). Google connect card
  at the bottom (connect link, connected-as email, disconnect, not-configured hint,
  `?google=connected|denied|error` flash). `AdjustSheet` now offers a customer picker
  for contact-less lessons (Google imports) — picked customer is PATCHed before confirm.
- **Setup needed by the user** (Google Cloud Console): create project → OAuth consent
  screen (External, Testing mode, add her Google account as test user) → create OAuth
  client (Web application) with redirect URI `<APP_URL>/lessons/google/callback` →
  put client id/secret into .env as `RIDING_LESSONS_GOOGLE_CLIENT_ID` / `_SECRET`.
  Scope used: `https://www.googleapis.com/auth/calendar` + `email`.

### Phase 5 (later) — WhatsApp plugin via `LessonMessenger` + events; calendar grid polish

## Key pitfalls (re-read before continuing)

1. Queue/console context: org global scope silently no-ops — every job needs
   `withoutGlobalScope('organization')` + explicit organization_id.
2. Plugin routes have no default middleware.
3. Vite output dir + `base` must stay `/plugins/riding-lessons/`.
4. sw.js unauthenticated and served from `/lessons/` scope.
5. Invoice-number unique race — retry loop already in `CreateLessonInvoiceJob`, keep it.
6. Web Push needs secure context (localhost or HTTPS).
7. **NEVER `php artisan config:cache` in this dev setup.** Cached config overrides
   phpunit.xml's env — tests then run against the DEV database and `RefreshDatabase`
   wipes it (happened once; demo data reseeded via the three seeders +
   `User::whereNull('email_verified_at')->update(...)` because `DemoDataSeeder`
   doesn't verify emails).
8. **Plugin-local vendor shadows host packages** (its composer loader registers
   prepended). Any dep the host app also ships MUST be in the plugin composer.json
   `replace` block (brick/math 0.17 vs host 0.14 broke money handling). When adding
   the Google client in Phase 4, re-check overlap (`ls plugins/riding-lessons/vendor`
   vs host `vendor/`) and extend `replace`.
9. Test-base bootstrapping: the plugin autoloader + vendor require happen at
   **file-load time** in `RidingLessonsTestCase.php` (not setUp) so test files can
   `extends` plugin classes; `$_ENV['APP_BASE_PATH']` is pinned there because the
   plugin's prepended composer loader would break `Application::inferBasePath()`.
