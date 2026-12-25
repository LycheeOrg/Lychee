# Feature Plan 139 – Settings Search

_Linked specification:_ [spec.md](spec.md)  
_Status:_ Draft – all questions resolved; implementation not started (waits for maintainer review of the spec)  
_Last updated:_ 2026-12-25

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
An admin types a few words on the v8 Settings page and sees the matching settings, grouped by category, ready to edit and save (G1, G2). Success: S-139-01 … S-139-15 covered by Vitest (helper, `ConfigGroup`, results component, Settings view); `LangTest` green; `vp check --fix`, `vp run typecheck`, `vp test` green; browser pass at desktop and 390 px width and in one RTL locale.

Q-139-01 … Q-139-04 are resolved (contributor 2026-12-25) and folded into the spec; this plan follows those answers.

## Scope Alignment
- **In scope:** FR-139-01 … FR-139-09, NFR-139-01 … NFR-139-05: helper, shared visibility rule, results component, field and wiring in `Settings.vue`, toolbar inputs, two strings in 26 locales.
- **Out of scope:** N1 … N6 (v7, backend/API, Spotlight, value/English/fuzzy matching, CSS & JS editors and General-tab labels, the existing remount mismatch).

## Dependencies & Interfaces
- `resources/js/v8/views/admin/Settings.vue` (state: `configs`, `modified`, `tab`; `load`, `update`, `reset`, `save`).
- `resources/js/v8/components/settings/ConfigGroup.vue` (`show()` moves to the helper as `isSettingShown`), `ConfirmSave.vue` (`isCollapsed`, `hasExperts` inputs, unchanged component), `AllSettings.vue` (unchanged; hidden while searching, FR-139-03).
- `resources/js/composables/useTranslation.ts` (`tDoc`, `tDetails`, `tCatName`), `@/stores/LycheeState` (`is_old_style`, `is_expert_mode`).
- Nuxt UI `UInput`, `UEmpty`; `Fieldset` (`@/v8/components/forms/basic/Fieldset.vue`).
- Vitest (`vite.config.ts`, `test.include: resources/js/tests/**/*.test.ts`, jsdom); `tests/Unit/LangTest.php`.
- No new dependency.

## Assumptions & Risks
- **Assumptions:** `SettingsService.getAll()` returns every setting the admin may edit, so client-side filtering sees the same set as the tab views. `trans()` of laravel-vue-i18n returns the active locale, so `tDoc`/`tDetails`/`tCatName` match what the page shows.
- **Risks / Mitigations:**
  - First keystroke mounts all field components (FR-139-07) → the All settings tab already does this; check in the browser pass that typing stays fluid, and fall back to Q-139-04 B only with maintainer approval.
  - Moving `ConfigGroup.show()` into the helper could change the tab views → `ConfigGroup.test.ts` pins `email`, `version` and expert behaviour before the move.
  - Strings in 25 locales by hand → copy with a small script, then `LangTest`.

## Implementation Drift Gate
After the last task: re-read FR/NFR/S rows against code and tests, record a Requirement → Code → Tests table below, rerun `vp check --fix` (changed files), `vp run typecheck`, `vp test` (the four spec files), `php artisan test --filter=LangTest`, `vendor/bin/php-cs-fixer fix` (lang files), and note the browser pass (desktop, 390 px, RTL) or list it as left for the maintainer.

_Drift gate record: pending (implementation not started)._

## Increment Map

1. **I1 – Matching helper**
   - _Goal:_ `resources/js/v8/utils/settingsSearch.ts` with `searchTerms`, `normaliseSearchText`, `filterConfigCategories` (DO-139-01; FR-139-02, FR-139-04 filtering part).
   - _Preconditions:_ open questions answered; spec updated.
   - _Steps:_ red tests in `resources/js/tests/v8/utils/settingsSearch.test.ts` for S-139-01 … 05, S-139-07, S-139-11; then the helper (SPDX header as in `descriptionLength.ts`).
   - _Commands:_ `vp test resources/js/tests/v8/utils/settingsSearch.test.ts`, `vp check --fix <changed files>`, `vp run typecheck`.
   - _Exit:_ helper green, no Vue or i18n import in it.
2. **I2 – One visibility rule**
   - _Goal:_ `isSettingShown(config, { isOldStyle, isExpertShown })` (DO-139-02) in the helper; `ConfigGroup` uses it, gains optional props `visibleKeys` (applied with `v-show`, FR-139-07) and `dimExperts` (expert rows shown greyed out and not editable while Expert Mode is off, normal once it is on; FR-139-04).
   - _Steps:_ red helper cases for the rule and red `resources/js/tests/v8/components/settings/ConfigGroup.test.ts` (current behaviour of `email`, `version`, expert rows, then hidden rows via `visibleKeys` and greyed-out expert rows via `dimExperts`); then the move and props.
   - _Commands:_ `vp test <both spec files>`, `vp check --fix <changed files>`, `vp run typecheck`.
   - _Exit:_ tab views unchanged (existing behaviour pinned), new props tested.
3. **I3 – Strings**
   - _Goal:_ `settings.search.placeholder`, `settings.search.no_results` in `lang/en/settings.php`, English copies in the 25 other locales (DO-139-03, NFR-139-05).
   - _Commands:_ `php artisan test --filter=LangTest`, `vendor/bin/php-cs-fixer fix`.
4. **I4 – Results component**
   - _Goal:_ `resources/js/v8/components/settings/SettingsSearchResults.vue`: one `Fieldset` + `ConfigGroup` per category, categories without shown matches hidden, `UEmpty` with `role="status"` when nothing is shown, `filled`/`reset` passed up (FR-139-03 … 05, FR-139-07).
   - _Steps:_ red `resources/js/tests/v8/components/settings/SettingsSearchResults.test.ts` (S-139-06, S-139-09 events, S-139-10, S-139-14 mount count); then the component.
   - _Commands:_ `vp test <spec file>`, `vp check --fix <changed files>`, `vp run typecheck`.
5. **I5 – Settings page wiring**
   - _Goal:_ field in `Settings.vue` (FR-139-01), results in place of the sidebar and tab content (FR-139-03), Escape and clearing (FR-139-06), toolbar inputs while searching with the Expert Mode switch enabled (FR-139-09), query kept across Save (FR-139-07), no URL sync (FR-139-08).
   - _Steps:_ red `resources/js/tests/v8/views/admin/Settings.test.ts` (shallow mount, `SettingsService` mocked as in `Users.test.ts`) for S-139-07, 08, 09, 15; then the wiring.
   - _Commands:_ `vp test <spec file>`, `vp check --fix <changed files>`, `vp run typecheck`.
6. **I6 – Quality gate, browser pass, docs**
   - _Goal:_ full frontend gate, `LangTest`, browser pass (desktop, 390 px, `ar`), roadmap row, knowledge-map line, drift gate record.
   - _Commands:_ `vp check --fix`, `vp run typecheck`, `vp test`, `php artisan test --filter=LangTest`.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-139-01 | I1 / T-139-01, T-139-02 | `settingsSearch.test.ts` |
| S-139-02 | I1 / T-139-01, T-139-02 | |
| S-139-03 | I1 / T-139-01, T-139-02 | |
| S-139-04 | I1 / T-139-01, T-139-02 | |
| S-139-05 | I1 / T-139-01, T-139-02 | |
| S-139-06 | I4 / T-139-06, T-139-07 | `SettingsSearchResults.test.ts` |
| S-139-07 | I1, I5 / T-139-01, T-139-08 | helper and view |
| S-139-08 | I5 / T-139-08, T-139-09 | `Settings.test.ts` |
| S-139-09 | I4, I5 / T-139-06, T-139-08, T-139-09 | |
| S-139-10 | I4 / T-139-06, T-139-07; I6 / T-139-11 | browser pass for hover highlight |
| S-139-11 | I1, I2 / T-139-01, T-139-03 | |
| S-139-12 | I2, I5 / T-139-03, T-139-04, T-139-08, T-139-09 | greyed-out expert rows (`ConfigGroup.test.ts`), switch enabled (`Settings.test.ts`) |
| S-139-13 | I5 / T-139-08, T-139-09 | nothing written to the route |
| S-139-14 | I2, I4 / T-139-03, T-139-06 | rows stay mounted (`ConfigGroup.test.ts`, `SettingsSearchResults.test.ts`) |
| S-139-15 | I5 / T-139-08, T-139-09 | |

## Analysis Gate

Earlier runs on 2026-12-25: item 2 failed while Q-139-01 … 04 (first run) and then Q-139-03 and Q-139-04 (second run, after the answers to Q-139-01 and Q-139-02) were open; all other items passed.

2026-12-25, third run (PR author), after the answers to Q-139-03 and Q-139-04:
1. Specification completeness: pass. Goals, FR-139-01 … 09, NFR-139-01 … 05 filled; decisions taken with the request written as requirements; the answers folded in: Q-139-01 into FR-139-04, FR-139-09, DO-139-02, S-139-12; Q-139-02 into FR-139-08, S-139-13; Q-139-03 into FR-139-03, FR-139-06, UI-139-02; Q-139-04 into FR-139-07, NFR-139-02, DO-139-02, S-139-14; ASCII mock-ups for idle, results (desktop), narrow width with pending edit, no results; no Clarifications section.
2. Open questions review: pass. No `Open` entry left; Q-139-01 … Q-139-04 struck through as resolved, with outcomes in their Question Details. No ADR: no answer crosses a module boundary, touches security or telemetry strategy, or trades off a major NFR (Q-139-04 A mounts all fields once per search, as the All settings tab already does).
3. Plan alignment: pass. Links to spec and tasks; success criteria match G1 … G3 and the requested quality gates; no step depends on an open answer any more.
4. Tasks coverage: pass. Every FR maps to a task (table below); each increment starts with red tests; increments planned ≤ 90 minutes; success, validation (whitespace-only, punctuation, Escape on empty) and failure (load failure, save failure) branches listed in S-139 and queued as failing tests.
5. Working-agreement compliance: pass. Spec first, test first, no dependency, no fallback or compatibility code, no backend change; the visibility rule and matching are pure helpers so the Vue changes stay nearly straight-line. No ADR lists Feature 139; ADR-074-03 (password configs: value never sent, `PasswordField` in `ConfigGroup`) was reviewed and holds, since search never reads values (N4). The knowledge map holds nothing specific to the Settings page beyond "settings components"; `architecture-graph.json` is empty in this checkout.
6. Tooling readiness: pass. Commands per increment and task; this record.

Outcome: the analysis gate passes (items 1–6). Implementation has not started; following the two-PR workflow in Contribute.md, it begins with T-139-01 once the maintainers approve this specification.

| FR | Tasks |
|----|-------|
| FR-139-01 | T-139-08, T-139-09 |
| FR-139-02 | T-139-01, T-139-02 |
| FR-139-03 | T-139-06, T-139-07, T-139-09 |
| FR-139-04 | T-139-01 … T-139-04, T-139-07 |
| FR-139-05 | T-139-05, T-139-06, T-139-07 |
| FR-139-06 | T-139-08, T-139-09 |
| FR-139-07 | T-139-06 … T-139-09 |
| FR-139-08 | T-139-08, T-139-09 |
| FR-139-09 | T-139-08, T-139-09 |

## Exit Criteria
- `vp check --fix`, `vp run typecheck`, `vp test` green; `php artisan test --filter=LangTest` green; `vendor/bin/php-cs-fixer fix` clean on the lang files.
- No change under `resources/js/` outside `v8/` and `tests/v8/` (v7 untouched); no PHP change outside `lang/*/settings.php`.
- Browser pass (desktop, 390 px, one RTL locale) done or listed as left for the maintainer.
- Roadmap and knowledge map updated; drift gate recorded; open questions resolved and struck through.

## Intent Log
- 2026-12-25: the contributor answered Q-139-03 (A: results in place of the sidebar and tab content, full width, route unchanged) and Q-139-04 (A: result rows stay mounted, non-matching ones hidden with `v-show`). Folded into FR-139-03, FR-139-06, FR-139-07, NFR-139-02, DO-139-02, S-139-14, I2, I5, T-139-03, T-139-06, T-139-08; analysis gate run again and passed.
- 2026-12-25: the contributor answered Q-139-01 (variant of A: matching expert settings shown while searching even with Expert Mode off, greyed out and not editable like rows with unmet `required_keys`, marked with the expert icon; the Expert Mode switch stays enabled while searching and turning it on makes them editable) and Q-139-02 (A: no query in the URL). Folded into FR-139-04, FR-139-08, FR-139-09, DO-139-02, S-139-12, S-139-13, the desktop mock-up, I2, I5 and T-139-03, T-139-08; Q-139-03 and Q-139-04 stay open for the maintainers.
- 2026-12-25: a contributor asked for a specification-only PR for a search on the v8 Settings page, built from a working instance-level `custom.js` prototype (field above the page, switch to All settings, hide DOM rows lacking any search word). Decisions taken with the request: v8 only, client-side over `SettingsService.getAll`, `UInput` with `lucide:search` on every tab, results grouped by category through `ConfigGroup`, empty state, Escape clears, case- and diacritic-insensitive all-words matching over key, label, help text and category name, pure helper with Vitest first, strings in every locale. Steps: the prototype was built and tested as a `custom.js` on one instance; then AGENTS.md, Contribute.md, the templates, coding conventions, translation guide and Feature 135 (as a size reference) were read, followed by the Settings code (`Settings.vue`, `ConfigGroup.vue`, `AllSettings.vue`, `ConfirmSave.vue`, the settings fields, `useTranslation.ts`, `SettingsController::getAll()`, `ConfigResource`, `lang/en/all_settings.php`). Reading the code raised Q-139-04 (field components keep local state, so rows that remount show the saved value while an edit is pending) and the need for one shared visibility rule (`ConfigGroup.show()`), so results never show a category whose matches are all hidden. Only files under this feature folder were created; roadmap and knowledge map are left for the implementation PR.

## Follow-ups / Backlog
- A "Settings" group in Spotlight (`SpotlightSearch.vue`) that opens the Settings page with a query (the page reads no query from the URL, Q-139-02 A, so this would have to add one).
- Fix the remount mismatch for all settings fields (Q-139-04 C) as its own change.
