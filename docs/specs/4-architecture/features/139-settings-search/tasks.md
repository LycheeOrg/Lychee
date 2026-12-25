# Feature 139 Tasks – Settings Search

_Status: Not started – all questions resolved; waits for maintainer review of the spec_  
_Last updated: 2026-12-25_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist

### I1 – Matching helper

- [ ] T-139-01 – Red tests for the matching rule (FR-139-02, FR-139-04, S-139-01, S-139-02, S-139-03, S-139-04, S-139-05, S-139-07, S-139-11).  
  _Intent:_ `resources/js/tests/v8/utils/settingsSearch.test.ts` with inline categories and fake `tDoc`/`tDetails`/`tCatName`: one word; several words across fields; a word in no field; case and diacritics; a CJK label; key fragment; text inside and between HTML tags; whitespace-only query → no terms; category order and setting order kept; categories without matches dropped; a match hidden by `isShown` does not keep its category.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/utils/settingsSearch.test.ts` (red)

- [ ] T-139-02 – Helper (FR-139-02, NFR-139-04).  
  _Intent:_ `resources/js/v8/utils/settingsSearch.ts`: `searchTerms`, `normaliseSearchText`, `filterConfigCategories`; no Vue or i18n import.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/utils/settingsSearch.test.ts`  
  - `vp check --fix resources/js/v8/utils/settingsSearch.ts resources/js/tests/v8/utils/settingsSearch.test.ts`  
  - `vp run typecheck`

### I2 – One visibility rule

- [ ] T-139-03 – Red tests for the shared rule and the new `ConfigGroup` props (FR-139-04, S-139-11, S-139-12, S-139-14).  
  _Intent:_ helper cases for `isSettingShown` (`email` never; `version` only with Old settings style; expert per `isExpertShown`); `resources/js/tests/v8/components/settings/ConfigGroup.test.ts` pinning today's rows, then `visibleKeys` hiding rows without unmounting them (FR-139-07) and `dimExperts` showing expert rows greyed out (`opacity-50 pointer-events-none`, expert icon) while Expert Mode is off and normal once it is on, a row with unmet required keys staying greyed out (FR-139-04).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/utils/settingsSearch.test.ts resources/js/tests/v8/components/settings/ConfigGroup.test.ts` (red for the new cases)

- [ ] T-139-04 – Move `show()` into `isSettingShown`; add the props (FR-139-04, S-139-11, S-139-12, S-139-14).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/utils/settingsSearch.test.ts resources/js/tests/v8/components/settings/ConfigGroup.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

### I3 – Strings

- [ ] T-139-05 – `settings.search.placeholder` and `settings.search.no_results` in every locale (FR-139-01, FR-139-05, NFR-139-05).  
  _Intent:_ English in `lang/en/settings.php`; the same English text in the 25 other `lang/<locale>/settings.php`, per translating-lychee.md (Weblate translates later).  
  _Verification commands:_  
  - `php artisan test --filter=LangTest`  
  - `vendor/bin/php-cs-fixer fix`

### I4 – Results component

- [ ] T-139-06 – Red tests for the results (FR-139-03, FR-139-05, FR-139-07, S-139-06, S-139-09, S-139-10, S-139-14).  
  _Intent:_ `resources/js/tests/v8/components/settings/SettingsSearchResults.test.ts`: categories with legends in order; category without shown matches hidden; empty state with `role="status"` and `settings.search.no_results`; `filled`/`reset` passed up; `allConfigs` passed to every `ConfigGroup`; changing the terms does not remount `ConfigGroup` (FR-139-07, NFR-139-02).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/settings/SettingsSearchResults.test.ts` (red)

- [ ] T-139-07 – `SettingsSearchResults.vue` (FR-139-03, FR-139-04, FR-139-05, FR-139-07, UI-139-02, UI-139-03).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/settings/SettingsSearchResults.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

### I5 – Settings page wiring

- [ ] T-139-08 – Red tests for the page (FR-139-01, FR-139-06, FR-139-07, FR-139-08, FR-139-09, S-139-07, S-139-08, S-139-09, S-139-12, S-139-13, S-139-15).  
  _Intent:_ `resources/js/tests/v8/views/admin/Settings.test.ts` (shallow mount, `SettingsService` and toast mocked as in `Users.test.ts`): field with accessible name on General, a category tab, CSS & JS and All settings; typing shows the results in place of the sidebar and tab content, route unchanged (FR-139-03); whitespace-only shows the tab; Escape clears, Escape on empty does nothing; toolbar expanded while searching with the Expert Mode switch enabled on every tab; Save keeps the query and reloads; failed Save keeps query and edits; route untouched while typing (FR-139-08).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/Settings.test.ts` (red)

- [ ] T-139-09 – Wire the field and results into `Settings.vue` (FR-139-01, FR-139-03, FR-139-06 … FR-139-09, UI-139-01 … UI-139-04).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/Settings.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

### I6 – Gate and docs

- [ ] T-139-10 – Full quality gate (NFR-139-01, NFR-139-05).  
  _Verification commands:_  
  - `vp check --fix`  
  - `vp run typecheck`  
  - `vp test`  
  - `php artisan test --filter=LangTest`

- [ ] T-139-11 – Browser pass and docs (NFR-139-02, NFR-139-03, S-139-10).  
  _Intent:_ desktop, 390 px and `ar`: field, results, hover highlight of a required setting, a greyed-out expert row becoming editable when Expert Mode is turned on, empty state, Save bar, Escape; typing stays fluid after the first keystroke. Roadmap row, knowledge-map line, drift gate record in the plan.  
  _Verification commands:_ manual pass; re-run T-139-10 if anything changed.

## Notes / TODOs
- Q-139-01 … Q-139-04 are resolved (2026-12-25); start with T-139-01 once the maintainers approve the spec.
- Run test commands one at a time (shared SQLite test database for `LangTest`).
