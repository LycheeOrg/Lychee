# Feature 128 Tasks – Person Birthdate and Age

_Status: Done (#5074 merged 2026-12-06)_  
_Last updated: 2026-12-06_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist
- [x] T-128-01 – Migrations and model (FR-128-01, Settings).  
  _Intent:_ `persons` columns, config migration (two keys), `Person` casts/fillable/phpdoc; run on the dev DB.  
  _Verification commands:_ `php artisan migrate`, `make phpstan`  
  _Notes:_ no migration tests (owner rule).

- [x] T-128-02 – Age calculator, tests first (FR-128-07, S-128-14 … 18).  
  _Intent:_ `PersonAgeCalculatorTest` red, then `App\DTO\PersonAge`, `App\Actions\Person\PersonAgeCalculator`.  
  _Verification commands:_ `php artisan test --filter=PersonAgeCalculatorTest`

- [x] T-128-03 – Visibility helper, tests first (FR-128-04 … 06, S-128-06 … 13).  
  _Intent:_ `PersonalDataVisibilityTest` red, then `App\Actions\Person\PersonalDataVisibility`.  
  _Verification commands:_ `php artisan test --filter=PersonalDataVisibilityTest`

- [x] T-128-04 – Update endpoint tests (FR-128-02 … 04, S-128-01 … 05).  
  _Intent:_ `PersonBirthdateUpdateTest` written and red.  
  _Verification commands:_ `php artisan test --filter=PersonBirthdateUpdateTest`

- [x] T-128-05 – Update endpoint implementation (FR-128-02 … 04, FR-128-12).  
  _Intent:_ `UpdatePersonRequest` rules/authorize/values, `PeopleController::update()`.  
  _Verification commands:_ `php artisan test --filter=PersonBirthdateUpdateTest`, `php artisan test --filter=PeopleController`

- [x] T-128-06 – PersonResource visibility tests (FR-128-05, FR-128-06, FR-128-10, S-128-06 … 13, S-128-22).  
  _Intent:_ `PersonBirthdateVisibilityTest` written and red.  
  _Verification commands:_ `php artisan test --filter=PersonBirthdateVisibilityTest`

- [x] T-128-07 – PersonResource implementation.  
  _Intent:_ `PersonAgeResource`; `PersonResource` `birthdate`, switches, `current_age`, `can_edit_birthdate`.  
  _Verification commands:_ `php artisan test --filter=PersonBirthdateVisibilityTest`

- [x] T-128-08 – Faces and person photos age tests (FR-128-08, FR-128-09, S-128-10 … 13, 19, 22).  
  _Intent:_ `PhotoFacesAgeTest`, `PersonPhotosAgeTest` written and red.  
  _Verification commands:_ `php artisan test --filter=PhotoFacesAgeTest`, `php artisan test --filter=PersonPhotosAgeTest`

- [x] T-128-09 – Faces and person photos age implementation.  
  _Intent:_ `FaceResource.person_age`, `PhotoFacesResource`, `PaginatedPersonPhotosResource`, `PersonPhotosController`.  
  _Verification commands:_ same as T-128-08, plus existing `PhotoFaces` and `PersonPhotos` test classes.

- [x] T-128-10 – Merge rule, tests first (FR-128-11, S-128-20, 21).  
  _Intent:_ `PersonMergeBirthdateTest` red, then `PersonClaimController::merge()`.  
  _Verification commands:_ `php artisan test --filter=PersonMergeBirthdateTest`

- [x] T-128-11 – TypeScript types and translations.  
  _Intent:_ `php artisan typescript:transform`; `people` keys; `all_settings` keys in every locale (English text).  
  _Verification commands:_ `vp run typecheck`

- [x] T-128-12 – Age text helper and face labels, tests first (FR-128-15, FR-128-16, S-128-23).  
  _Intent:_ Vitest for `formatPersonAge`; helper; `FaceOverlay.vue`, `PhotoDetails.vue`.  
  _Verification commands:_ `vp test run resources/js/tests/utils/personAge.test.ts`, `vp run typecheck`

- [x] T-128-13 – Person page: birthdate line, dialog, tile badges (FR-128-13, S-128-23).  
  _Intent:_ extend `PersonDetail.test.ts` first; `PersonBirthdateDialog.vue`; `PersonDetail.vue`; `people-service` types.  
  _Verification commands:_ `vp test run resources/js/tests/v8/views/face-recog/PersonDetail.test.ts`, `vp run typecheck`

- [x] T-128-14 – People cards (FR-128-14, S-128-23).  
  _Intent:_ `PersonCard.vue` birthdate / age line.  
  _Verification commands:_ `vp run typecheck`

- [x] T-128-15 – Docs and quality gate.  
  _Intent:_ knowledge map, roadmap; php-cs-fixer, phpstan, `vp check --fix` on changed files, scoped tests.  
  _Verification commands:_ `vendor/bin/php-cs-fixer fix`, `make phpstan`, `vp check --fix <files>`, `vp run typecheck`

- [x] T-128-16 – PR #5074 review fixes, tests first (FR-128-01, FR-128-04, FR-128-11, FR-128-13, S-128-24 … 26).  
  _Intent:_ birthdate-only `PATCH` without the rename right, linked user not in `restricted` mode; `CalendarDateCast` and UTC parse; locked merge transaction; roadmap table; v8 dialog date bound, `cz` → `cs`, stale photo pages and cached faces dropped on save, shortcuts paused under the page's dialogs.  
  _Verification commands:_ `php artisan test --filter=PersonBirthdateUpdateTest` (and the other Feature 128, person and `FacePermissions` classes), `vp test run resources/js/tests/v8/views/face-recog/PersonDetail.test.ts resources/js/tests/v8/components/forms/people/PersonBirthdateDialog.test.ts resources/js/tests/utils/personAge.test.ts`, `make phpstan`, `vp run typecheck`

- [x] T-128-17 – Supporter Edition gate, tests first (FR-128-17, S-128-27 … 29, Q-128-07 A).  
  _Intent:_ `requireSe()` in the five Feature 128 API classes plus no-SE cases; `PersonalDataVisibility` takes `is_supporter`; `can_edit_birthdate` needs SE; SE rules on the three `PATCH` fields; settings `level` 1 and `ConfigIntegrity::SE_FIELDS`.  
  _Verification commands:_ `php artisan test --filter=PersonalDataVisibilityTest` (and `PersonBirthdateUpdateTest`, `PersonBirthdateVisibilityTest`, `PhotoFacesAgeTest`, `PersonPhotosAgeTest`, `PersonMergeBirthdateTest`, `ConfigIntegrityTest`), `make phpstan`

## Notes / TODOs
- New keys translated in every locale (2026-12-06).
- `ConfigTranslationKeysTest` green since the master merge (054aa1f7d) brought `moderation_skip_delete_confirmation`.
