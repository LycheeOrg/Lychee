# Feature Plan 135 – Public Insights

_Linked specification:_ [spec.md](spec.md)  
_Status:_ Implemented  
_Last updated:_ 2026-12-20

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
An administrator turns on `insights_public` and visitors read Insights over the public gallery at `/insights/public`, without learning anything about photos a guest could not open (G2) and without being able to make the server compute more than once per gallery revision (G3). Success: `PublicInsightsTest` covers S-135-01 … S-135-11, existing Insights tests stay green, phpstan, php-cs-fixer, `vp check`, `vp run typecheck` and Vitest are green.

## Scope Alignment
- **In scope:** FR-135-01 … FR-135-07, NFR-135-01 … NFR-135-04: config, public scope, public API, thumbnails check, `Gallery::Init` flag, v8 page, menu entry, strings.
- **Out of scope:** N1 … N6 (v7, existing scopes, per-album / per-user publication, unlocked albums, throttle, SE preview).

## Dependencies & Interfaces
- `AlbumQueryPolicy::appendUnreachableAlbumsCondition()` and `appendRecursiveSensitiveAlbumsCondition()` (guest, no origin, no unlocked albums), `RejectedPhotosScope::apply($query, null)`, `PhotoQueryPolicy::applyVisibilityFilter()`.
- `InsightsScopeQuery`, `InsightsRevision`, `ComputeInsights`, `CachedInsights`, `ResolveInsightsThumbs` (Features 085, 108).
- `BaseConfigMigration`, `ConfigIntegrity::SE_FIELDS`, `InitConfig`.
- v8: `Insights.vue`, `insights-service.ts`, `leftMenu.ts`, `router/paths.ts`, `v8/router/routes.ts`.

## Assumptions & Risks
- **Assumptions:** `access_permissions.updated_at` is maintained by Eloquent on every permission write (used by the revision, NFR-135-02).
- **Risks / Mitigations:**
  - Reachability test per link is slower than an owner filter on large galleries → the album condition is an uncorrelated `IN` subquery evaluated once per page query (NFR-135-03); measure on the dev library during the browser pass.
  - `storage` becoming nullable touches the owner page → `Insights.vue` guards `StorageSection` with `v-if`; owner responses keep a value (existing tests).
  - Upload folders owned by `www-data` break uploads in tests (session note 2026-12-18) → public tests build photos with factories, no upload.

## Implementation Drift Gate
After the last task: re-read FR/NFR/S rows against the code and tests, record the mapping below, rerun the quality gate (php-cs-fixer, `make phpstan`, `php artisan test --filter=PublicInsightsTest` and the existing Insights test classes, `vp check` on changed files, `vp run typecheck`, Vitest on changed specs).

### Drift gate record (2026-12-19, agent)

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-135-01 | migration `2026_12_19_000002_add_insights_public_config`, `ConfigIntegrity::SE_FIELDS`, `GetPublicInsightsRequest::authorize()`, route `support:se` + `login_required:root` | `testSwitchOff`, `testSupporterEditionRequired`, `testLoginRequiredKeepsGuestsOut` |
| FR-135-02 | `InsightsScope::publicGallery()`, cache key `public` | `testLoggedInUserReadsTheSameFigures`, `testPublicScopeIsCachedApartFromTheWholeInstance` |
| FR-135-03 | `InsightsScopeQuery::publicAlbumIds()`, `publicLinks()`, `photos()`, `albums()`, `albumLinks()`, `photoIdPages()`; `ComputeInsights::projection()` highlight | `testGuestReadsThePublicGallery`, `testPhotoInAPublicAndAPrivateAlbumCountsOnceAndKeepsItsPublicHighlight`, `testRejectsHiddenFromGuestsAreNotCounted`, `testLoggedInUserChoosesAYear`, `testLoggedInUserChoosesARange` |
| FR-135-04 | `ComputeInsights` `storage: null`; `InsightsSections.vue`, `OverviewSection.vue` `isPublic` | `testGuestReadsThePublicGallery`; Vitest `PublicInsights.test.ts` |
| FR-135-05 | `InitConfig::$is_insights_public_enabled`, `leftMenu.ts`, `paths.ts`, `routes.ts`, `web_v2.php`, `PublicInsights.vue` | `testInitReportsThePublicPage`, `testInitWithoutSupporterEdition`; Vitest `leftMenu.test.ts` |
| FR-135-06 | `GetPublicInsightsRequest::rules()`; `PublicInsights.vue` controls for logged-in users only | `testGuestCannotChooseThePeriod`; Vitest `PublicInsights.test.ts` |
| FR-135-07 | `ResolveInsightsThumbs::apply(visible_only)` | `testPublicThumbnailsAreResolved`, `testThumbnailOfAPhotoTheViewerCannotOpenIsDropped` |
| NFR-135-01 | as FR-135-03 | S-135-03 fixtures in `PublicInsightsTest` |
| NFR-135-02 | `InsightsRevision` public fingerprint | `testPublicScopeIsCachedAndFollowsPublication`, `testRevisionFollowsPublicPermissions` |
| NFR-135-03 | `photoIdPages()` public branch | `testSmallPagesGiveTheSameAggregate` |
| NFR-135-04 | 25 locales (`insights.public.*`, `all_settings` `insights_public`) | `LangTest` |

Quality gate: php-cs-fixer (0 fixes), `make phpstan` (no errors), `PublicInsightsTest` 19 green (PHP 8.6 and 8.4), Feature_v3 Insights classes and `LangTest` 106 green; `vp check` on the 13 changed frontend files, `vp run typecheck`, Vitest 899 green.

Environment notes (not caused by this feature): the local `database/database.sqlite` is shared with the dev app and holds a `license_key`, so tests calling `resetSe()` (`InsightsRightsTest::testWithoutSupporterEditionPaymentIsRequired`, `WhiteLabelInitTest`) see a paid edition, and a hand-set `photo_versioning_enabled` row (Feature 134 branch) fails `ConfigIntegrityTest`. `storage/logs` files of the day belong to `www-data`, so tests ran with `LARAVEL_STORAGE_PATH` and `LYCHEE_UPLOADS` in the session scratchpad.

Not run: browser pass (guest, user, admin; switch on and off; RTL).

### Drift gate addendum (2026-12-20, agent, PR #5155 review)

| Requirement | Code | Tests |
|-------------|------|-------|
| NFR-135-02 | `InsightsRevision::linksFingerprint()` over `InsightsScopeQuery::scopeLinks()` (now public) in public scope; `REJECT_SETTINGS` adds `culling_visibility` | `testHighlightInAPublicAlbumRefreshesTheFigures`, `testCullingVisibilityRefreshesTheFigures` (both red first: stale cached figures) |
| S-135-13, UI-135-04 | `PublicInsights.vue`: `incomplete` computed, every `load()` drops figures and pending answers before the early return; `onMounted` catches a failed `userStore.load()` | Vitest `PublicInsights.test.ts` (three new cases, red first) |
| NFR-135-04 | `insights.period.incomplete` in 25 locales; `lang/fr/all_settings.php` `insights_public` swapped (the French file lists `details` first) | `LangTest` |
| G3, N5 | spec and ADR-135-01 state the bound as it is: one shared entry, recomputed on change or after an hour, concurrent misses compute each | — |

Quality gate: php-cs-fixer (0 fixes), `make phpstan` (no errors), `vp check --fix` on the 2 changed frontend files, `vp run typecheck`, Vitest 902 green; PHP 8.4: Feature_v3 Insights classes and `LangTest` 108 green, 1 red (`InsightsRightsTest::testWithoutSupporterEditionPaymentIsRequired`, the local `license_key` noted above; green in CI).

Not changed (Feature 085 behaviour, outside this feature): the owner, whole-instance and album scopes also miss highlight changes in their revision (`PhotoHighlightSync` writes `photos.is_highlighted` without `updated_at`), and `/insights` keeps the incomplete-Range early return.

## Increment Map

1. **I1 – Public scope (backend core)**
   - _Goal:_ `insights_public` config; `InsightsScope::publicGallery()`; public branches in `InsightsScopeQuery` (photos, links, albums, photo ID pages), `InsightsRevision` (public permissions), `ComputeInsights` (stream, album links, highlighted from public links).
   - _Steps:_ red tests for S-135-02 … S-135-05, S-135-08, S-135-11 by calling `CachedInsights` / `ComputeInsights` with the public scope; then code.
   - _Commands:_ `php artisan test --filter=PublicInsightsTest`, `--filter=Insights`, `make phpstan`.
   - _Exit:_ public aggregates match the fixtures; existing Insights tests green.
2. **I2 – Public API and Init flag**
   - _Goal:_ `GetPublicInsightsRequest`, `InsightsController::publicGallery`, route `GET /api/v3/Insights/public` (`support:se`, `login_required:root`), `storage: null`, visibility-checked thumbnails, `InitConfig::$is_insights_public_enabled`, TypeScript types.
   - _Steps:_ red tests for S-135-01, S-135-06, S-135-07, S-135-09, S-135-10; then code; `php artisan typescript:transform`.
   - _Commands:_ as I1.
3. **I3 – v8 page and menu**
   - _Goal:_ `/insights/public` web route, router path `insights-public`, `PublicInsights.vue`, shared `InsightsSections.vue` and `InsightsPeriodControls.vue` extracted from `Insights.vue`, `OverviewSection` public labels, left-menu entry, `InsightsService.getPublic`.
   - _Steps:_ Vitest for the menu rule and the guest view first (S-135-12); then code.
   - _Commands:_ `vp test <spec files>`, `vp check --fix <changed files>`, `vp run typecheck`.
4. **I4 – Strings**
   - _Goal:_ `insights.public.*`, overview labels and the `insights_public` setting text in every locale.
   - _Commands:_ `php artisan test --filter=LangTest` (or the locale key test in use), `vendor/bin/php-cs-fixer fix`.
5. **I5 – Docs and drift gate**
   - _Goal:_ knowledge map, roadmap, drift gate record.
6. **I6 – Review follow-ups (PR #5155)**
   - _Goal:_ the public revision follows highlights, rejects and `culling_visibility` (NFR-135-02); the public page drops stale figures on an incomplete Range and shows the error when the user cannot be loaded (S-135-13, UI-135-04); French setting label and help text in their arrays; the load bound stated as it is (G3, ADR-135-01).
   - _Steps:_ red tests (two in `PublicInsightsTest`, three in `PublicInsights.test.ts`); then code, string in 25 locales, docs.
   - _Commands:_ as I1 and I3.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-135-01 | I2 / T-135-04, T-135-05 | |
| S-135-02 | I1 / T-135-01, T-135-02 | |
| S-135-03 | I1 / T-135-01, T-135-02 | |
| S-135-04 | I1 / T-135-01, T-135-02 | |
| S-135-05 | I1 / T-135-01, T-135-02 | |
| S-135-06 | I2 / T-135-04, T-135-05 | |
| S-135-07 | I2 / T-135-04, T-135-05 | |
| S-135-08 | I1 / T-135-01, T-135-03 | |
| S-135-09 | I2 / T-135-04, T-135-05 | |
| S-135-10 | I2 / T-135-04, T-135-06 | |
| S-135-11 | I1 / T-135-01, T-135-02 | |
| S-135-12 | I3 / T-135-07, T-135-08 | |

## Analysis Gate

2026-12-19 (agent):
1. Specification completeness: pass (FR, NFR, mock-ups, answers folded in, no Clarifications section).
2. Open questions: pass (Q-135-01 … 05 resolved; ADR-135-01 written and indexed).
3. Plan alignment: pass (links, success criteria match G1 … G3).
4. Tasks coverage: pass (FR-135-01 … 07 mapped below; tests before code in each increment).
5. Working agreements: pass (no new dependency, no migration on existing tables, no fallback; reachability built from existing policy helpers; ADR-085-02 and ADR-085-03 reviewed).
6. Tooling: pass (commands listed per increment).

| FR | Tasks |
|----|-------|
| FR-135-01 | T-135-01, T-135-02, T-135-04, T-135-05 |
| FR-135-02 | T-135-02 |
| FR-135-03 | T-135-01, T-135-02, T-135-03 |
| FR-135-04 | T-135-05, T-135-08 |
| FR-135-05 | T-135-05, T-135-07, T-135-08 |
| FR-135-06 | T-135-04, T-135-05, T-135-08 |
| FR-135-07 | T-135-06 |

## Exit Criteria
- Quality gate green (php-cs-fixer, `make phpstan`, scoped tests, `vp check`, `vp run typecheck`, Vitest).
- `php artisan typescript:transform` rerun after resource changes.
- Roadmap, knowledge map, drift gate recorded.
- Browser pass (guest, user, admin; switch on and off; RTL) listed as left for the owner if not run.

## Intent Log
- 2026-12-20: owner pointed at PR #5155. CodeRabbit raised six findings; each was checked against the code and all six held: public highlights and `culling_visibility` missing from the revision, stale figures on an incomplete Range, endless loading on a failed user load, the "one computation per revision" claim (the entry lasts an hour), French label and help text swapped. Fixed test-first (I6). The links fingerprint replaces the photos fingerprint in public scope, so the revision costs one scan of the public links, not two. CI was green on 3f8c22bf8 before the fixes.
- 2026-12-19: implemented I1 … I5 test-first (PHP red: missing `insights_public`; Vitest red: missing entry and view). Q-135-04 C placed the menu entry in the main section after Map (guests see no profile section). The owner page and the public page share the section list and period controls (`InsightsSections.vue`, `InsightsPeriodControls.vue`, `useInsightsPeriod`) so they stay in step. Translations of the 7 new strings written for the 25 locales in one script.
- 2026-12-19: owner request "make it possible for the insight to be made public"; Q-135-01 … 05 logged, answered "A A A C D: guest can't choose". Q-135-05 D read as: guests get Library only with no selector, logged-in users choose any period on the public page, no throttle (recorded in the spec FR-135-06, N5).

## Follow-ups / Backlog
- Measure the public stream on a large MySQL / PostgreSQL gallery (`EXPLAIN` of the page query).
