# Feature Plan 128 – Person Birthdate and Age

_Linked specification:_ [spec.md](spec.md)  
_Status:_ Complete (#5074 merged 2026-12-06, owner closed the feature)  
_Last updated:_ 2026-12-06

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
People in a family library get a birthdate, and their age shows on their faces, on their photos and on their card. Success: the scenarios S-128-01 … 23 pass; no birthdate or age reaches a viewer ADR-128-01 refuses (NFR-128-02); no added query on the three listings (NFR-128-01).

## Scope Alignment
- **In scope:** migration and config migration; `PersonAge` DTO, `PersonAgeCalculator`, `PersonalDataVisibility`; `UpdatePersonRequest` and `PeopleController::update()`; merge rule; `PersonResource`, `FaceResource`, `PhotoFacesResource`, `PersonAgeResource`, `PaginatedPersonPhotosResource`; v8 `PersonDetail`, birthdate dialog, `PersonCard`, `FaceOverlay`, `PhotoDetails`; `people` and `all_settings` translations (English text in every locale); knowledge map.
- **Out of scope:** v7 (N7), v3 `GET /People` and MCP (N5), search/filter by age (N2).

## Dependencies & Interfaces
- `AiVisionPolicy::CAN_EDIT_PERSON_BIRTHDATE` (new, same check as `CAN_CHANGE_PERSON_SEARCHABILITY`; edit rule, FR-128-04).
- `request()->configs()` (`ConfigManager`) for the two settings.
- `GetPhotoFacesRequest` already eager loads `faces.person`; `taken_at` cast `DateTimeWithTimezoneCast` returns the date in `taken_at_orig_tz`.
- `php artisan typescript:transform` for `resources/js/lychee.d.ts`.

## Assumptions & Risks
- **Assumptions:** `persons` has no birthdate data anywhere today; MySQL, PostgreSQL and SQLite all store `date` columns.
- **Risks / Mitigations:**
  - `PaginatedPersonPhotosResource` extending `PaginatedPhotosResource`: TypeScript transformer must emit the parent fields → check the generated type; fall back to composing the fields if it does not.
  - Empty `person_ages` serializes as `[]` instead of `{}` → typed as `Record<string, …>`; lookups on `[]` return `undefined`, harmless.
  - `PersonResource` is built per person in `GET /People`: the visibility helper must not query (configs cached per request, user from `Auth`).

## Implementation Drift Gate
Run 2026-12-06 (agent), all tasks T-128-01 … 15 checked.

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-128-01 | `2026_12_06_000001_add_birthdate_to_persons`, `Person`, `CalendarDateCast` | through every feature test (no migration tests, owner rule); `PersonBirthdateUpdateTest::testSkippedLocalDayIsKept` |
| Settings | `2026_12_06_000002_add_birthdate_age_display_configs` (`level` 1), `ConfigIntegrity::SE_FIELDS`, `lang/*/all_settings.php` | `ConfigTranslationKeysTest`, `ConfigIntegrityTest` |
| FR-128-02 … 04, 12 | `BirthdateFormat`, `BirthdateRule`, `UpdatePersonRequest`, `PeopleController::update()`, `AiVisionPolicy::canEditPersonBirthdate()` | `PersonBirthdateUpdateTest` (39) |
| FR-128-05, 06, 10 | `PersonalDataVisibility`, `PersonResource`, `PersonAgeResource` | `PersonalDataVisibilityTest` (27), `PersonBirthdateVisibilityTest` (13) |
| FR-128-07 | `PersonAgeCalculator`, `PersonAge` | `PersonAgeCalculatorTest` (18) |
| FR-128-08 | `FaceResource`, `PhotoFacesResource` | `PhotoFacesAgeTest` (12) |
| FR-128-09 | `PaginatedPersonPhotosResource`, `PersonPhotosController` | `PersonPhotosAgeTest` (7) |
| FR-128-11 | `PersonClaimController::merge()` (locked transaction), `takeBirthdate()` | `PersonMergeBirthdateTest` (5) |
| FR-128-13 | `PersonDetail.vue`, `PersonBirthdateDialog.vue`, `PhotoFacesState.forgetPerson()` | `PersonDetail.test.ts` (11), `PersonBirthdateDialog.test.ts` (1), `personAge.test.ts` `birthdateInput`, `birthdateLocale` |
| FR-128-14 | `PersonCard.vue` | `PersonCard.test.ts` (3) |
| FR-128-15, 16 | `FaceOverlay.vue`, `PhotoDetails.vue`, `utils/personAge.ts` | `personAge.test.ts` (17) |
| FR-128-17 | `PersonalDataVisibility::isAvailable()`, `PersonResource::can_edit_birthdate`, `UpdatePersonRequest` (`StringRequireSupportRule`, `BooleanRequireSupportRule`), settings `level` 1 | the `…WithoutSupporterEdition` tests in the five classes above, `PersonalDataVisibilityTest::testNobodyWithoutSupporterEdition` |
| NFR-128-01 | no query added | query-count tests in `PersonBirthdateVisibilityTest`, `PhotoFacesAgeTest`, `PersonPhotosAgeTest` |

Results: all classes above green; existing AI Vision classes green (`PeopleControllerTest`, `PersonClaimTest`, `SelfieClaimTest`, `PhotoFacesTest`, `PersonPhotosTest`, `FaceAssignmentTest`, `FaceMaintenanceTest`, `FaceClusterFacesTest`, `PeopleListV3Test`, the four `FacePermissions` mode classes, `PersonAlbumTest`, `McpTagPeopleToolsTest`), plus `RequestContractsTest`, `LangTest`, `OpenApiTest`, v7 `PersonDetail.test.ts`. `make phpstan` clean, php-cs-fixer on the changed PHP files, `vp check --fix` on the changed frontend files, `vp run typecheck` clean.

Drift found and fixed in the spec: the drawer shows the age on a line of its own (56 px column, UI-128-05, FR-128-15); the edit right is a new ability `CAN_EDIT_PERSON_BIRTHDATE` (DO-128-04, FR-128-04); the dialog is a modal, as the other person dialogs.

Notes:
- `ConfigTranslationKeysTest` fails on the shared test DB only because of `moderation_skip_delete_confirmation`, migrated there from the `fix/profile` branch; it passes on a fresh SQLite file (`DB_DATABASE=<scratch file>`).
- `php artisan typescript:transform` also added the Feature 126 enums (`ResizeSkipReason`, `ResizeStatus`, `OriginalResizeSkipReason`) missing from `lychee.d.ts` on master.
- v7 `FaceClusters.vue` builds a `PersonResource` placeholder: the five new fields added with empty values so the type check passes (no v7 behaviour change).

## Increment Map

1. **I1 – Schema and settings** (FR-128-01, Settings)
   - _Steps:_ migration `persons` columns; config migration (two keys, `order` 16 and 17, next to the face overlay settings); `Person` casts/fillable/phpdoc; run both on the dev DB (no migration tests, owner rule).
   - _Commands:_ `php artisan migrate`, `make phpstan`.
   - _Exit:_ columns and configs present on the dev DB.
2. **I2 – Age calculator** (FR-128-07, DO-128-02, DO-128-03, S-128-14 … 18)
   - _Steps:_ `PersonAgeCalculatorTest` first (red), then `App\DTO\PersonAge`, `App\Actions\Person\PersonAgeCalculator`.
   - _Commands:_ `php artisan test --filter=PersonAgeCalculatorTest`.
3. **I3 – Visibility helper** (FR-128-04 … 06, DO-128-04, S-128-06 … 13)
   - _Steps:_ `PersonalDataVisibilityTest` first, then the helper.
   - _Commands:_ `php artisan test --filter=PersonalDataVisibilityTest`.
4. **I4 – Update endpoint** (FR-128-02 … 04, FR-128-12, S-128-01 … 05)
   - _Steps:_ `PersonBirthdateUpdateTest` first; then `UpdatePersonRequest` rules, `authorize()`, `PeopleController::update()`.
5. **I5 – PersonResource** (FR-128-05, FR-128-06, FR-128-10, S-128-06 … 13, S-128-22)
   - _Steps:_ `PersonBirthdateVisibilityTest` first; then `PersonAgeResource`, `PersonResource` fields.
6. **I6 – Ages on faces and person photos** (FR-128-08, FR-128-09, S-128-10 … 13, 19, 22)
   - _Steps:_ `PhotoFacesAgeTest`, `PersonPhotosAgeTest` first; then `FaceResource.person_age`, `PhotoFacesResource`, `PaginatedPersonPhotosResource`, `PersonPhotosController`.
7. **I7 – Merge** (FR-128-11, S-128-20, 21)
   - _Steps:_ `PersonMergeBirthdateTest` first; then `PersonClaimController::merge()`.
8. **I8 – TypeScript types and translations**
   - _Steps:_ `php artisan typescript:transform`; `people.birthdate.*`, `people.age.*` keys; `all_settings` keys in every locale (English text).
9. **I9 – v8 age helper and labels** (FR-128-15, FR-128-16, S-128-23)
   - _Steps:_ Vitest for `formatPersonAge` first; helper in `resources/js/utils/personAge.ts`; `FaceOverlay`, `PhotoDetails` labels.
10. **I10 – v8 person page and cards** (FR-128-13, FR-128-14, S-128-23)
    - _Steps:_ extend `PersonDetail.test.ts` first; birthdate line, dialog `PersonBirthdateDialog.vue`, tile badges; `PersonCard` line; `people-service` types.
    - _Commands:_ `vp test run <files>`, `vp check --fix <changed files>`, `vp run typecheck`.
11. **I11 – Docs and quality gate**
    - _Steps:_ knowledge map, roadmap, php-cs-fixer, phpstan, scoped tests.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-128-01 … 05 | I4 / T-128-04, T-128-05 | `PersonBirthdateUpdateTest` |
| S-128-06 … 13 | I3, I5 / T-128-03, T-128-06, T-128-07 | `PersonalDataVisibilityTest`, `PersonBirthdateVisibilityTest` |
| S-128-14 … 18 | I2 / T-128-02 | `PersonAgeCalculatorTest` |
| S-128-19 | I6 / T-128-08 | `PhotoFacesAgeTest`, `PersonPhotosAgeTest` |
| S-128-20, 21 | I7 / T-128-10 | `PersonMergeBirthdateTest` |
| S-128-22 | I5, I6 / T-128-07, T-128-09 | query counts |
| S-128-23 | I9, I10 / T-128-12 … 14 | Vitest |

## Analysis Gate
2026-12-06, agent self-review against [analysis-gate-checklist.md](../../../5-operations/analysis-gate-checklist.md):
1. Specification completeness: pass (FR-128-01 … 16, NFR-128-01 … 03, mock-ups UI-128-01 … 07; Q-128-01 … 06 folded in).
2. Open questions: pass (none open; ADR-128-01 for edit rights and visibility).
3. Plan alignment: pass.
4. Tasks coverage: pass. FR-128-12 (defaults on create) is covered by an assertion in `PersonBirthdateUpdateTest` (T-128-04). Tests precede code in every increment.
5. Working agreements: pass (age and visibility rules in pure helpers; no new dependency; no fallback behaviour).
6. Tooling: pass (commands per increment and task).

## Exit Criteria
- All tasks checked; scoped PHP tests and Vitest files green; `make phpstan`, `vendor/bin/php-cs-fixer fix`, `vp check --fix` (changed files), `vp run typecheck` clean.
- `php artisan typescript:transform` rerun; roadmap and knowledge map updated.

## Follow-ups / Backlog
- v7 support if asked later (N7).

## Intent Log
- 2026-12-06: owner request (birthdate per person, four settings). Q-128-01 … 06 logged and answered "A B A A (ABC) A". Spec, ADR-128-01, plan, tasks written; implementation follows test-first.
- 2026-12-06: implemented T-128-01 … 15, each test class red before its code. Migrations run on the dev DB (down/up checked). Commands: `php8.4 artisan test --filter=<Class>` (one at a time), `vp test run <files>`, `php artisan typescript:transform` then `vp check --fix resources/js/lychee.d.ts`, `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --path-mode=intersection <changed PHP files>` (never lang files), `make phpstan`, `vp run typecheck`.
- 2026-12-06: owner "translate the added lines": the 21 Feature 128 strings translated in the 23 non-English locales (one script over the lines still holding the English text). `people.age.months` now goes through `trans_choice`, so Spanish, Italian, Portuguese and Arabic give plural forms; the other languages use a form valid for every count (`mois`, `мес.`, `Mon.` …). Lychee's Czech code `cz` has no plural rule in laravel-vue-i18n, so Czech uses the abbreviation `měs.`.
- 2026-12-06: PR #5074 CodeRabbit review, owner "see comments" (T-128-16). Fixed: linked user's birthdate-only `PATCH` refused in `privacy-preserving` mode (the rename check now applies only when the request renames, relinks or changes `is_searchable`; the linked user's birthdate right follows `canShowPerson`, so not in `restricted` mode; FR-128-04, ADR-128-01 amended); a day skipped by the application time zone shifted the birthdate on parse and on read (`CalendarDateCast`, UTC parse); merge now in one transaction with both rows locked; roadmap row back inside its table; v8: dialog date bound refreshed on opening, `cz` → `cs` for Intl, photo pages asked before a save dropped (generation counter), cached faces of the person forgotten on save, page shortcuts paused while its dialogs are open (birthdate, merge, delete, remove photo). Each new test red on the old code first. Commands as above, plus `vp test run` on the four touched test files.
- 2026-12-06: owner "for the birthday date picker use" UInputDate + UPopover + UCalendar (snippet), then "similarly fix the upload date / taken at date forms in Edit Photo". New `forms/basic/InputDatePicker.vue` (date or date-time segments, calendar keeps the typed time, locale from the new `utils/intlLocale.ts`, which takes over `birthdateLocale`); used by `PersonBirthdateDialog` and `PhotoEdit` (wall-clock `CalendarDateTime` instead of JS `Date`). `@internationalized/date` used as installed by Nuxt UI (3.12.4), not added to `package.json`. Tests first: `InputDatePicker.test.ts`, `PhotoEdit.test.ts`, `PersonBirthdateDialog.test.ts`, `intlLocale.test.ts`.
- 2026-12-06: owner "make the birthday thing a SE feature". Q-128-07 logged (what a non-SE install gets), owner chose A: full gate as for album slugs (T-128-17). Spec FR-128-17, S-128-27 … 29, ADR-128-01 amended. Tests first (10 red, 2 guards green): every Feature 128 API class now runs with `requireSe()` and has a no-SE case. The settings migration is unreleased, so its `level` was changed in place to 1; the dev DB (MySQL) and the local SQLite test DB already had it at 0 and were updated to 1 with a scratch script (`UPDATE configs SET level = 1` for the two keys). `ConfigIntegrity::SE_FIELDS` gained both keys (`ConfigIntegrityTest` red first). No frontend change: the v8 UI follows the resource fields.
- 2026-12-06: PR #5074 review (CodeRabbit, `PhotoFacesState.ts`): a faces request in flight during a birthdate save could still cache the previous ages. `forgetPerson()` now marks pending requests (their answer is not cached when it shows the person) and drops them from `pending`, so the next read sends a new request; an old request finishing no longer removes the newer one from `pending`. `PhotoFacesState.test.ts` (5, 3 red first).
- 2026-12-06: owner "Why are all those methods static? Why not use injection?", then "YES" to making `PersonalDataVisibility` an injected service (`PersonAgeCalculator` and `BirthdateFormat` stay static: pure date and string functions). The service takes `ConfigManager` and `VerifyInterface`, reads each display setting itself, and exposes `isAvailable()`; callers pass only the viewer and the person. Not registered as scoped, unlike `ThumbProtection`: Laravel keeps scoped instances across requests outside Octane and queue workers, while `ResolveVerify` gives each request its own licence object. `PersonPhotosController::index()` gets it by method injection (resolved after the middleware), the two resources by `resolve()`. Unit test rewritten first on a Mockery `ConfigManager` and `VerifyInterface` (each rule tested with the other setting set the opposite way); API tests unchanged and green, query counts unchanged.
- 2026-12-06: PR #5074 review (CodeRabbit, `PhotoEdit.vue`, `InputDatePicker.vue`), owner "check comments". A v3 album tile carries `created_at` / `taken_at` as raw UTC column values (`2024-03-12 10:20:30.000000`, no offset; `mergePhotoDetail()` never replaces them), so `parseDateTime()` threw and `load()` left the previous photo's upload date in the form. Before the date picker, `new Date()` read the same value as browser-local time and a save sent it back without an offset, so the server read it in the app zone and the date moved. `PhotoEdit` now reads a value with an offset as before, and moves an offset-less value from UTC into a zone (upload date: the viewer's, as the v3 sidebar shows it; taken date: `taken_at_orig_tz`, UTC if the browser does not know it), keeping that zone's offset for the save; an unreadable value leaves the field empty. `InputDatePicker` gives the date segments' group (`role="group"`) its `label` as `aria-label`: Nuxt UI hands the `id` to Reka's hidden native input, so a `<label for>` did not name the field. Tests first: `PhotoEdit.test.ts` (4 red), `InputDatePicker.test.ts` (1 red). Commands: `vp test run` on those two files and `PersonBirthdateDialog.test.ts`, `vp check --fix <changed files>`, `vp run typecheck`.
