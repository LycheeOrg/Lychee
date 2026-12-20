# Feature 135 Tasks – Public Insights

_Status: Done_  
_Last updated: 2026-12-20_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist

### I1 – Public scope

- [x] T-135-01 – Red tests for the public set (FR-135-01, FR-135-03, S-135-02, S-135-03, S-135-04, S-135-05, S-135-08, S-135-11).  
  _Intent:_ `tests/Feature_v3/Insights/PublicInsightsTest.php`: albums public / private / link-required / password / sensitive / under a sensitive or private parent; unvalidated, trashed, unsorted and hidden-reject photos; a photo in a public and a private album; highlight on a private link; album count; cache hit and a newly public album; small chunk.  
  _Verification commands:_ `php artisan test --filter=PublicInsightsTest` (red).

- [x] T-135-02 – Config, scope DTO, scope query, compute (FR-135-01, FR-135-02, FR-135-03, NFR-135-01, NFR-135-03).  
  _Intent:_ migration `insights_public` + `ConfigIntegrity::SE_FIELDS`; `InsightsScope::publicGallery()`; `InsightsScopeQuery::publicAlbumIds()`, public branches of `photos()`, `albums()`, `photoIdPages()`, `publicLinks()`; `ComputeInsights` stream, album links and highlighted column.  
  _Verification commands:_ `php artisan test --filter=PublicInsightsTest`, `php artisan test --filter=Insights`, `make phpstan`.

- [x] T-135-03 – Revision follows public permissions (NFR-135-02, S-135-08).  
  _Intent:_ `InsightsRevision` adds the public `access_permissions` fingerprint for the public scope.  
  _Verification commands:_ as T-135-02.

### I2 – Public API and Init flag

- [x] T-135-04 – Red API tests (FR-135-01, FR-135-06, FR-135-07, S-135-01, S-135-06, S-135-07, S-135-09, S-135-10).  
  _Intent:_ switch off (401 / 403), SE off (402), `login_required` (401), guest period (422), logged-in Year / Range, `storage` null, thumbnails, `Gallery::Init` flag.  
  _Verification commands:_ `php artisan test --filter=PublicInsightsTest` (red).

- [x] T-135-05 – Request, controller, route, nullable storage, Init flag (FR-135-01, FR-135-04, FR-135-05, FR-135-06).  
  _Intent:_ `GetPublicInsightsRequest`, `InsightsController::publicGallery`, `GET /api/v3/Insights/public`, `InsightsResource::$storage` nullable, `InitConfig::$is_insights_public_enabled`, `php artisan typescript:transform`.  
  _Verification commands:_ `php artisan test --filter=PublicInsightsTest`, `php artisan test --filter=Insights`, `make phpstan`.

- [x] T-135-06 – Thumbnails limited to photos the viewer can open (FR-135-07, S-135-10).  
  _Intent:_ `ResolveInsightsThumbs` visibility filter for the public scope.  
  _Verification commands:_ as T-135-05.

### I3 – v8 page and menu

- [x] T-135-07 – Vitest for the menu entry and the public view (FR-135-05, FR-135-06, S-135-12).  
  _Intent:_ red specs: menu shows "Public insights" with the flag; guest view has no period selector and no Storage; logged-in view has the period selector.  
  _Verification commands:_ `vp test <spec files>` (red).

- [x] T-135-08 – Route, view, shared components, menu, service (FR-135-04, FR-135-05, FR-135-06, UI-135-01 … 03).  
  _Intent:_ web route `/insights/public`, router `insights-public`, `PublicInsights.vue`, `InsightsSections.vue`, `InsightsPeriodControls.vue`, `OverviewSection` public labels, `leftMenu.ts`, `InsightsService.getPublic`.  
  _Verification commands:_ `vp test <spec files>`, `vp check --fix <changed files>`, `vp run typecheck`.

### I4 – Strings

- [x] T-135-09 – Strings in every locale (NFR-135-04).  
  _Intent:_ `insights.public.*`, overview labels, `all_settings.php` entry for `insights_public`.  
  _Verification commands:_ `php artisan test --filter=LangTest`, `vendor/bin/php-cs-fixer fix`.

### I5 – Docs

- [x] T-135-10 – Knowledge map, roadmap, drift gate.  
  _Verification commands:_ full quality gate (plan Exit Criteria).

### I6 – Review follow-ups (PR #5155)

- [x] T-135-11 – Public revision follows highlights, rejects and `culling_visibility` (NFR-135-02, S-135-08).  
  _Intent:_ red tests `testHighlightInAPublicAlbumRefreshesTheFigures`, `testCullingVisibilityRefreshesTheFigures`; `InsightsRevision` fingerprints the public links (photo count, latest `updated_at`, link and highlighted-link counts) and `culling_visibility`.  
  _Verification commands:_ `php artisan test --filter='Tests\\Feature_v3\\Insights'`, `make phpstan`.

- [x] T-135-12 – Public page: incomplete Range and failed user load (S-135-13, UI-135-04, NFR-135-04).  
  _Intent:_ three red Vitest cases; `PublicInsights.vue` drops figures and pending answers on every change and shows `insights.period.incomplete`; `onMounted` catches the user load; the string in 25 locales.  
  _Verification commands:_ `vp test resources/js/tests/v8/views/insights/PublicInsights.test.ts`, `vp check --fix <changed files>`, `vp run typecheck`, `php artisan test --filter=LangTest`.

- [x] T-135-13 – French setting strings and the stated load bound (NFR-135-04, G3, N5).  
  _Intent:_ swap `insights_public` between `details` and `documentation` in `lang/fr/all_settings.php`; spec G3, N5, NFR-135-02 and ADR-135-01 describe the one-hour entry and concurrent misses.  
  _Verification commands:_ `php artisan test --filter=LangTest`.

## Notes / TODOs
- Uploads under `public/uploads` may fail in tests (folders owned by `www-data`): build photos with factories.
