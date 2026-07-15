# Riding Lessons Plugin — Implementation Status & Plan

Plugin for Gäld: lesson planning, per-lesson Swiss QR-bill invoicing, and a daily
Duolingo-style swipe-review PWA for a riding instructor who hates accounting.

Full plan file (local machine): `~/.claude/plans/i-want-to-create-curious-cocoa.md`

## Decisions (already made)

- **Gäld plugin** in `plugins/riding-lessons/`, now living in this fork (fizzers123/Gaeld).
  No core files are modified, so upstream merges stay trivial.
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

## DONE so far (Phase 1, ~80%)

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

## NOT DONE — next steps (in order)

### Finish Phase 1
1. **`package.json`** (write was interrupted): deps `vue ^3.5`; devDeps `vite ^8`,
   `@vitejs/plugin-vue`, `tailwindcss ^4`, `@tailwindcss/vite`; scripts
   `build: vite build`, `dev: vite build --watch`. Then `pnpm install && pnpm build`
   inside the plugin dir.
2. **SPA source** `resources/js/`: `main.js` (createApp, reads `#rl-bootstrap` JSON),
   `app.css` (`@import "tailwindcss"`), `api.js` (fetch wrapper adding `X-CSRF-TOKEN`
   from the meta tag, JSON, 401/419 → redirect to `/login`), `App.vue` with two tabs:
   - **Hüt**: GET `/lessons/api/today` → list of lessons awaiting review with
     Bestätige (POST confirm) / Absäge (POST cancel, optional no_show) /
     "Rechnung schicke" (POST finalize-invoice) buttons; show invoice status.
   - **Plane**: GET `/lessons/api/lessons?from=&to=` upcoming list + create form
     (contact picker from `/lessons/api/contacts`, lesson type from `/lessons/api/lesson-types`,
     datetime, price auto-filled from type). Minimal lesson-type management form.
3. **Gitignore build output in fork root `.gitignore`**: add `/public/plugins/riding-lessons/`
   (one-line fork change, acceptable).
4. **Tests** in root `tests/Feature/Plugins/RidingLessons/` (dir doesn't need phpunit.xml changes),
   using `tests/Traits/WithAuthenticatedOrganization` + `WithActiveSubscription`:
   - confirm lesson → draft invoice created with correct line description/price (run queue sync)
   - cancel/no_show → no invoice; reviewed lesson can't be edited; invoiced lesson can't be deleted
   - cross-org isolation (404 on foreign uuid)
5. **Verify**: `php artisan migrate` (plugin migrations auto-load), `php artisan schedule:list`
   (MarkElapsedLessonsJob), create lesson → confirm → check draft invoice in Gäld UI,
   finalize+send → check Mailpit for QR-bill PDF.

### Phase 2 — Review PWA + push + streaks (THE main feature)
- Swipe deck UI (LessonCard: right=confirm, left=cancel, long-press=adjust; pointer events + CSS transforms)
- `rl_push_subscriptions` + `rl_review_streaks` migrations; `StreakService`
  (increment on consecutive-day review, Europe/Zurich; empty days = free pass)
- `minishlink/web-push` via **plugin-local** `composer.json` (`composer install` inside plugin dir;
  loader picks up `vendor/autoload.php`; add `Google\Task\Composer::cleanup` keeping only "Calendar"
  when the Google client is added in Phase 4)
- `PushService`, subscribe/unsubscribe endpoints, `php artisan rl:vapid-keys` generator
- `SendDailyReminderJob` daily 19:00 Europe/Zurich, `ReminderCopywriter` (de-CH, friendly, streaks)
- `manifest.webmanifest` + `sw.js` — MUST be served via routes `/lessons/sw.js` +
  `/lessons/manifest.webmanifest` **without auth** (SW update fetches must never 302;
  serving from `/lessons/` gives the SW the right scope). Done screen with confetti.
- README note: set `SESSION_LIFETIME=43200` in deployment .env so daily use rarely hits login.

### Phase 3 — Bank-transaction swiping
- `today` endpoint: add ≤20 unreconciled `BankTransaction`s (`is_reconciled=false`;
  no organization_id column — scope through `bankAccount`, authorize on BankAccount policy)
  decorated via core `SuggestionService::generateSuggestionsForTransactions()` +
  `PersonalPatternService::isLikelyPersonal()`
- `POST /lessons/api/transactions/{tx}/categorize` mirroring core `ReconciliationController`:
  actions invoice/expense/contra/personal/confirm_match → `ReconciliationService` methods;
  `confirmMatch(BankMatch)` reconciles + records invoice payment (closes the lesson loop)
- TransactionCard: right=accept suggestion, left=personal, tap=full picker

### Phase 4 — Google Calendar two-way sync
- `rl_google_connections` migration (encrypted token casts, sync_token, calendar_id)
- `google/apiclient` in plugin composer.json (trim services to Calendar)
- OAuth: `/lessons/google/connect` + `/lessons/google/callback` (callback outside org middleware,
  `['web','auth']` only); Google Cloud project in "testing" mode with her account as test user
- `LessonObserver` → `PushLessonToGoogleJob` (store event id/etag with `saveQuietly()` — loop pitfall);
  `PullGoogleCalendarJob` every 15 min with syncToken (410 GONE → full resync −30d),
  skip when etag matches (echo suppression), never mutate confirmed/cancelled lessons;
  recommend dedicated "Reitstunde" Google calendar; foreign events import with contact_id=null
  → review UI asks to pick the customer

### Phase 5 (later) — WhatsApp plugin via `LessonMessenger` + events; calendar grid polish

## Key pitfalls (re-read before continuing)

1. Queue/console context: org global scope silently no-ops — every job needs
   `withoutGlobalScope('organization')` + explicit organization_id.
2. Plugin routes have no default middleware.
3. Vite output dir + `base` must stay `/plugins/riding-lessons/`.
4. sw.js unauthenticated and served from `/lessons/` scope.
5. Invoice-number unique race — retry loop already in `CreateLessonInvoiceJob`, keep it.
6. Web Push needs secure context (localhost or HTTPS).
