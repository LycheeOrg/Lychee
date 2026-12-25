# Feature Plan 139 – Settings Search

_Linked specification:_ [spec.md](spec.md)  
_Status:_ Draft – all questions resolved; implementation not started (waits for maintainer review of the spec)  
_Last updated:_ 2026-12-25

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
An admin types a few words on the v8 Settings page and sees the matching settings, grouped by category, ready to edit and save (G1, G2). Success: S-139-01 … S-139-25 covered by Vitest (helper, `ConfigGroup`, settings fields, results component, Settings view); `LangTest` green; `vp check --fix`, `vp run typecheck`, `vp test` green; browser pass at desktop and 390 px width and in one RTL locale.

Q-139-01 … Q-139-04 are resolved (contributor 2026-12-25) and folded into the spec; this plan follows those answers.

## Scope Alignment
- **In scope:** FR-139-01 … FR-139-17, NFR-139-01 … NFR-139-05: helper, shared visibility rule, results component, field and wiring in `Settings.vue`, toolbar inputs, pending values in the settings fields (at mount and on reload), slider fields below `sm`, password reset (also in Old settings style), Custom CSS & JS kept mounted while searching, General showing and writing pending values, the results waiting while General has a request in flight or a configs reload is running, reloads applied in start order, Save sending a snapshot and keeping edits made while it is open, two strings in 26 locales.
- **Out of scope:** N1 … N5 (v7, backend/API, Spotlight, value/English/fuzzy matching, CSS & JS editors and General-tab labels).

## Dependencies & Interfaces
- `resources/js/v8/views/admin/Settings.vue` (state: `configs`, `modified`, `tab`; `load`, `update`, `reset`, `save`; provides the pending lookup for the whole page, DO-139-04; `CssJs` hidden with `v-show` while searching, FR-139-13; `General` gets `filled`/`reset` like `ConfigGroup`, FR-139-14; the view switches between tab content and results only while the page is idle (General's exposed `busy` not true, no Save open, no reload running), FR-139-15; `load()` numbered so only the newest reload applies, with a reload-running flag, FR-139-16; `save()` sends a snapshot, counts open Saves and removes only unchanged entries, FR-139-17).
- `resources/js/v8/components/settings/General.vue` (reads the pending lookup, its Dropbox key and licence key inputs write to `modified`, each of its requests settles the key's pending edit and reloads the configs, FR-139-14; exposes `busy`, FR-139-15) and `CssJs.vue` (unchanged; kept mounted while searching, FR-139-13).
- `resources/js/v8/components/settings/ConfigGroup.vue` (`show()` moves to the helper as `isSettingShown`; hover state as optional model; `PasswordField` for password configs in Old settings style, FR-139-12), `ConfirmSave.vue` (`isCollapsed`, `hasExperts` inputs, unchanged component), `AllSettings.vue` (unchanged; unmounted while searching, FR-139-03, FR-139-13).
- `resources/js/v8/components/forms/settings/` (the eleven field components, all but `ResetField.vue`: start value and `config` watcher from the injected pending lookup, DO-139-04; `SliderField`, `ZipSliderField`: select below `sm`, FR-139-11; `PasswordField`: reset action, FR-139-12; `ResetField`: native button, FR-139-12); the fields are also used by `General.vue`, which gets the lookup (FR-139-14), and without it by `NsfwConfig.vue` and `LandingConfig.vue`.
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
  - Fields taking a pending value (FR-139-10) could change pages that save at once → only `Settings.vue` provides the lookup; on other admin pages (`NsfwConfig.vue`, `LandingConfig.vue`) a field starts from and reloads to the saved value as today (pinned in `ConfigGroup.test.ts`).
  - Configs reload while an edit is pending (a save on the General tab → `load()` keeps `modified`) → the `config` watchers take the same lookup as the start value (DO-139-04); `ConfigGroup.test.ts` per field type and one `Settings.test.ts` case with a search started during the reload (S-139-19).
  - Two controls bound to one value in the slider fields (buttons from `sm`, select below) → only one is displayed at a time (`hidden sm:flex` / `sm:hidden`), so the other is neither focusable nor announced.
  - `ResetField` as a native button changes the reset icon of every field that uses it → same icon, tooltip and click handler; Tailwind's preflight leaves the button unstyled; `PasswordField.test.ts` checks its name and focus.
  - Keeping General mounted while searching would leave its config-key ids twice in the document and two values per key (General's local state and `modified`) → General keeps nothing unsaved outside `modified` (FR-139-14) and is unmounted while searching; only `CssJs`, which has no ids and no config values, stays mounted (FR-139-13).
  - A search started while General's save or Register is in flight would unmount General before the outcome arrives (Vue drops events of an unmounted component) → the results wait until General is no longer busy (FR-139-15), so no request outcome is lost to the search; the wait also covers the configs reload that follows (FR-139-15), so the results never open on configs older than the last write; a request or reload that never settles keeps the results closed, and a tab switch during a request behaves as today.
  - Reloads answered out of order would leave older configs on screen (possible today after a Save and a General save close together) → only the most recently started reload applies (FR-139-16).
  - Save clears all of `modified` when it succeeds today, so an edit made while it is open is lost (on every tab) → Save sends a snapshot and removes only entries still equal to what it sent (FR-139-17); an open Save also holds the view (FR-139-15).
  - General's Dropbox key and licence key inputs now write to `modified`, so the Save bar appears while one of them holds unsaved text, and Save stores it → accepted as the cost of one value per key; their own buttons still save at once (and drop the pending edit when they succeed).
  - Old settings style rendering `PasswordField` changes how password rows look there (label and badge instead of the key) → accepted: the key still matches in the search (FR-139-02), and the row now masks the password as ADR-074-03 intends.
  - A control that ignores a disabled `fieldset` would stay keyboard-reachable in a locked row → all field controls render native `input`/`button` elements (Nuxt UI, `InputPassword`; the colour picker opens from a native button); T-139-03 asserts that no input or button of a locked row can take focus.

## Implementation Drift Gate
After the last task: re-read FR/NFR/S rows against code and tests, record a Requirement → Code → Tests table below, rerun `vp check --fix` (changed files), `vp run typecheck`, `vp test` (the four spec files), `php artisan test --filter=LangTest`, `vendor/bin/php-cs-fixer fix` (lang files), and note the browser pass (desktop, 390 px, RTL) or list it as left for the maintainer.

_Drift gate record: pending (implementation not started)._

## Increment Map

Execution order: I1, I2, I7, I8, I3, I4, I5, I9, I6. I7, I8 and I9 were added after review feedback and keep their numbers.

1. **I1 – Matching helper**
   - _Goal:_ `resources/js/v8/utils/settingsSearch.ts` with `searchTerms`, `normaliseSearchText`, `filterConfigCategories` (DO-139-01; FR-139-02, FR-139-04 filtering part).
   - _Preconditions:_ open questions answered; spec updated.
   - _Steps:_ red tests in `resources/js/tests/v8/utils/settingsSearch.test.ts` for S-139-01 … 05, S-139-07, S-139-11; then the helper (SPDX header as in `descriptionLength.ts`).
   - _Commands:_ `vp test resources/js/tests/v8/utils/settingsSearch.test.ts`, `vp check --fix <changed files>`, `vp run typecheck`.
   - _Exit:_ helper green, no Vue or i18n import in it.
2. **I2 – One visibility rule, locked rows, shared hover**
   - _Goal:_ `isSettingShown(config, { isOldStyle, isExpertShown })` (DO-139-02) in the helper; `ConfigGroup` uses it, gains optional props `visibleKeys` (applied with `v-show`, FR-139-07) and `dimExperts` (expert rows locked while Expert Mode is off: greyed out, controls in `<fieldset disabled>`, named icon; normal once it is on; FR-139-04), and the optional model `hoveredRequiredKeys` (FR-139-03).
   - _Steps:_ red helper cases for the rule and red `resources/js/tests/v8/components/settings/ConfigGroup.test.ts` (current behaviour of `email`, `version`, expert rows, then hidden rows via `visibleKeys`, locked expert rows via `dimExperts` with a focus check, the hover model); then the move, props and model (T-139-03, T-139-04).
   - _Commands:_ `vp test <both spec files>`, `vp check --fix <changed files>`, `vp run typecheck`.
   - _Exit:_ tab views unchanged (existing behaviour pinned), new props and model tested.
3. **I7 – Pending values in the settings fields**
   - _Goal:_ the pending lookup (DO-139-04): provided by `Settings.vue`, used by the eleven field components for their start value and in their `config` watcher (FR-139-10).
   - _Steps:_ red pending-value cases per field type in `ConfigGroup.test.ts`, at mount and after a configs reload (T-139-12); then the injection key, start values and watchers (T-139-13).
   - _Commands:_ `vp test resources/js/tests/v8/components/settings/ConfigGroup.test.ts`, `vp check --fix <changed files>`, `vp run typecheck`.
   - _Exit:_ a field shows the pending edit at mount and after a reload; fields without the lookup unchanged.
4. **I8 – Password reset, slider fields below `sm`**
   - _Goal:_ `PasswordField` reset action, `ResetField` as a native button and `PasswordField` for password configs in Old settings style (FR-139-12); `SliderField` and `ZipSliderField` show label and a select below `sm` (FR-139-11).
   - _Steps:_ red `resources/js/tests/v8/components/forms/settings/PasswordField.test.ts` (T-139-14), then the reset (T-139-15); red `resources/js/tests/v8/components/forms/settings/SliderField.test.ts` (T-139-16), then the narrow layout (T-139-17).
   - _Commands:_ `vp test <spec file>`, `vp check --fix <changed files>`, `vp run typecheck`.
   - _Exit:_ both spec files green; the button group from `sm` up unchanged.
5. **I3 – Strings**
   - _Goal:_ `settings.search.placeholder`, `settings.search.no_results` in `lang/en/settings.php`, English copies in the 25 other locales (DO-139-03, NFR-139-05).
   - _Commands:_ `php artisan test --filter=LangTest`, `vendor/bin/php-cs-fixer fix`.
6. **I4 – Results component**
   - _Goal:_ `resources/js/v8/components/settings/SettingsSearchResults.vue`: one `Fieldset` + `ConfigGroup` per category, categories without shown matches hidden, `UEmpty` with `role="status"` when nothing is shown, `filled`/`reset` passed up, one hover ref bound to every `ConfigGroup` (FR-139-03 … 05, FR-139-07).
   - _Steps:_ red `resources/js/tests/v8/components/settings/SettingsSearchResults.test.ts` (S-139-06, S-139-09 events, S-139-10 across two groups, S-139-14 mount count); then the component.
   - _Commands:_ `vp test <spec file>`, `vp check --fix <changed files>`, `vp run typecheck`.
7. **I5 – Settings page wiring**
   - _Goal:_ field in `Settings.vue` (FR-139-01), results in place of the sidebar and tab content (FR-139-03), Escape and clearing (FR-139-06), toolbar inputs while searching with the Expert Mode switch enabled (FR-139-09), query kept across Save (FR-139-07), no URL sync (FR-139-08), Custom CSS & JS kept mounted and every other tab content unmounted while searching (FR-139-13).
   - _Steps:_ red `resources/js/tests/v8/views/admin/Settings.test.ts` (shallow mount, `SettingsService` mocked as in `Users.test.ts`) for S-139-07, 08, 09, 15, plus one case with the results, `ConfigGroup` and a real field mounted for S-139-19 (General-tab save with a pending edit, search started during the reload, Save submits the value on screen); then the wiring (T-139-08, T-139-09). Red cases for S-139-21 (Custom CSS & JS kept, other tabs unmounted) and S-139-22 (Old-style password Save) (T-139-18), then the mounting rule (T-139-19).
   - _Commands:_ `vp test <spec file>`, `vp check --fix <changed files>`, `vp run typecheck`.
8. **I9 – General follows `modified`**
   - _Goal:_ `General.vue` shows pending values in its fields, switches and inputs, writes its Dropbox key and licence key text to `modified`, settles a key's pending edit around each of its requests and reloads after each (FR-139-14); it exposes `busy`, and the view changes only while the page is idle (FR-139-15); only the newest reload applies (FR-139-16); Save sends a snapshot and keeps edits made while it is open (FR-139-17).
   - _Steps:_ red `resources/js/tests/v8/components/settings/General.test.ts` and page cases in `Settings.test.ts` with the real General (T-139-20), then the changes in `General.vue` and its `filled`/`reset` binding and the wait in `Settings.vue` (T-139-21); red reload cases in `Settings.test.ts` (T-139-22), then the numbered `load()`, the reload flag and the view that follows the query only when idle (T-139-23); red Save cases (T-139-24), then the snapshot Save and its count in the idle rule (T-139-25). Runs after I5, whose page tests and search it builds on.
   - _Commands:_ `vp test resources/js/tests/v8/components/settings/General.test.ts resources/js/tests/v8/views/admin/Settings.test.ts`, `vp check --fix <changed files>`, `vp run typecheck`.
   - _Exit:_ General shows what Save submits for every key it displays; no unsaved value outside `modified`; a query typed during a General request opens the results once the request and the reload after it have settled, on the newest configs.
9. **I6 – Quality gate, browser pass, docs**
   - _Goal:_ full frontend gate, `LangTest`, browser pass (desktop, 390 px with slider-type settings, `ar`, keyboard through a locked row and a password reset), roadmap row, knowledge-map line, drift gate record.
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
| S-139-10 | I2, I4 / T-139-03, T-139-04, T-139-06, T-139-07; I6 / T-139-11 | hover model (`ConfigGroup.test.ts`), highlight across two groups (`SettingsSearchResults.test.ts`), browser pass |
| S-139-11 | I1, I2 / T-139-01, T-139-03 | |
| S-139-12 | I2, I5 / T-139-03, T-139-04, T-139-08, T-139-09 | greyed-out expert rows (`ConfigGroup.test.ts`), switch enabled (`Settings.test.ts`) |
| S-139-13 | I5 / T-139-08, T-139-09 | nothing written to the route |
| S-139-14 | I2, I4 / T-139-03, T-139-06 | rows stay mounted (`ConfigGroup.test.ts`, `SettingsSearchResults.test.ts`) |
| S-139-15 | I5 / T-139-08, T-139-09 | |
| S-139-16 | I7 / T-139-12, T-139-13; I6 / T-139-11 | per field type (`ConfigGroup.test.ts`); edit, search, clear in the browser pass |
| S-139-17 | I2 / T-139-03, T-139-04; I6 / T-139-11 | no focusable control in a locked row (`ConfigGroup.test.ts`); keyboard in the browser pass |
| S-139-18 | I8 / T-139-16, T-139-17; I6 / T-139-11 | narrow markup (`SliderField.test.ts`); 390 px in the browser pass |
| S-139-19 | I7, I5 / T-139-12, T-139-13, T-139-08, T-139-09 | per field type (`ConfigGroup.test.ts`); General-tab save plus search during the reload (`Settings.test.ts`) |
| S-139-20 | I8 / T-139-14, T-139-15; I6 / T-139-11 | `PasswordField.test.ts`; keyboard reset in the browser pass |
| S-139-21 | I5 / T-139-18, T-139-19; I6 / T-139-11 | `Settings.test.ts` (real `CssJs`); browser pass |
| S-139-22 | I8 / T-139-14, T-139-15; I5 / T-139-18; I6 / T-139-11 | routing in `ConfigGroup.test.ts`, erase in `PasswordField.test.ts`, Save payload in `Settings.test.ts` |
| S-139-23 | I9 / T-139-20, T-139-21; I6 / T-139-11 | `General.test.ts`; real General in `Settings.test.ts` (input compared with the `setConfigs` payload) |
| S-139-24 | I9 / T-139-20, T-139-21; I6 / T-139-11 | typed key is a pending edit (`General.test.ts`); saved with a result and shown after clearing (`Settings.test.ts`) |
| S-139-25 | I9 / T-139-20, T-139-21 | events around each request in `General.test.ts`; payloads, reload and a Save during the request in `Settings.test.ts` |
| S-139-26 | I9 / T-139-20, T-139-21; I6 / T-139-11 | `busy` in `General.test.ts`; a query typed while a save or Register is deferred, in `Settings.test.ts`; browser pass |
| S-139-27 | I5 / T-139-18 | real `ColorField` with fake timers in `Settings.test.ts` (pins current behaviour) |
| S-139-28 | I9 / T-139-22 … T-139-25; I6 / T-139-11 | save resolved, `getAll` deferred (`Settings.test.ts`); browser pass with a slowed network |
| S-139-29 | I9 / T-139-22, T-139-23 | two deferred `getAll` resolved in reverse order; Save in the results with `getAll` deferred (`Settings.test.ts`) |
| S-139-30 | I9 / T-139-24, T-139-25 | deferred `setConfigs`, edits made while it is open, resolved and rejected (`Settings.test.ts`) |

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

2026-12-25, fourth run (PR author), after review feedback on the spec PR (hover state per group, keyboard access to locked expert rows, pending edits when the search starts or ends):
1. Specification completeness: pass. FR-139-03, FR-139-04, FR-139-07, NFR-139-03, DO-139-02 tightened; FR-139-10, DO-139-04, S-139-16, S-139-17 added; S-139-10 spans two groups; N6 removed (now in scope); the revised Q-139-04 folded in.
2. Open questions review: pass. No `Open` entry; Q-139-04 revised to A and C, Q-139-01 outcome unchanged. No ADR: the pending lookup is an injection inside the v8 settings components, no module boundary or persistence.
3. Plan alignment: pass. Scope, dependencies, risks, I2, I4 and scenario tracking updated.
4. Tasks coverage: pass. FR-139-10 maps to T-139-12 (red) and T-139-13; S-139-10 and S-139-17 queued as red cases in T-139-03 and T-139-06; increments still planned ≤ 90 minutes.
5. Working-agreement compliance: pass. No dependency, no fallback code; each field changes one start expression, the lock is one native element.
6. Tooling readiness: pass. Commands per task; this record.

Outcome: the analysis gate passes again (items 1–6).

2026-12-25, fifth run (PR author), after a second round of review feedback (slider fields hidden below `sm`, configs reload with pending edits, no password reset):
1. Specification completeness: pass. FR-139-03 success path, FR-139-10, NFR-139-03, DO-139-04 corrected; FR-139-11, FR-139-12, S-139-18 … S-139-20 and a narrow-width mock-up for slider and password fields added.
2. Open questions review: pass. No `Open` entry; no outcome changed. No ADR: changes stay inside the v8 settings field components; ADR-074-03 still holds, since the password reset never needs the saved value.
3. Plan alignment: pass. Scope, dependencies, risks, I5, I6 and scenario tracking updated; I7 (pending values, T-139-12, T-139-13 moved from I2) and I8 added so each increment stays small.
4. Tasks coverage: pass. FR-139-11 maps to T-139-16 (red) and T-139-17, FR-139-12 to T-139-14 (red) and T-139-15; the reload case is queued red in T-139-12 before T-139-13, and T-139-08 adds the page-level case (General-tab save, search during the reload); increments planned ≤ 90 minutes.
5. Working-agreement compliance: pass. No dependency, no fallback code; the slider fix reuses `USelectMenu` as `SelectField` does, the password reset reuses `ResetField`, and the watchers reuse the start expression.
6. Tooling readiness: pass. Commands per task; this record.

Outcome: the analysis gate passes again (items 1–6).

2026-12-25, sixth run (PR author), after a third round of review feedback (unsaved tab input lost when a search starts, password clear in Old settings style), with a re-read of every section changed in rounds 1–3 for gaps of the same kind:
1. Specification completeness: pass. FR-139-03, FR-139-07, FR-139-12 extended; FR-139-13, S-139-21, S-139-22 added. Sibling paths checked: the only tabs with input outside `modified` are General (licence and Dropbox key) and Custom CSS & JS (editors); category tabs and All settings hold field edits only, covered by FR-139-10; `password` is the only config type whose client value differs from the stored one (`ConfigResource` sends `''` for it), and `gallery_password` its only config, so no other `OldField` row can hold an uncancellable clear (erasing any other value shows the reset icon, or writes the value already stored); in Old settings style slider-type settings render `OldField`, visible at every width, so FR-139-11 needs no Old-style case.
2. Open questions review: pass. No `Open` entry; no outcome changed. No ADR: FR-139-12 now follows ADR-074-03 in Old settings style too.
3. Plan alignment: pass. Scope, dependencies, risks, I5, I8, scenario tracking and follow-ups updated.
4. Tasks coverage: pass. FR-139-13 maps to T-139-18 (red) and T-139-19; the Old-style password routing is red in T-139-14 before T-139-15, and its Save payload is checked in T-139-18; each task planned ≤ 90 minutes (the new page work is its own pair, T-139-18 and T-139-19).
5. Working-agreement compliance: pass. No dependency (`KeepAlive` is part of Vue), no fallback code; `General.vue` and `CssJs.vue` stay unchanged; the password fix is one condition in `ConfigGroup`.
6. Tooling readiness: pass. Commands per task; this record.

Outcome: the analysis gate passes again (items 1–6).

2026-12-25, seventh run (PR author), after a fourth round of review feedback (General kept alive held values outside `modified`), with every path listed where General's or Custom CSS & JS's local state meets the search:
1. Specification completeness: pass. FR-139-10, FR-139-13, DO-139-04, FR-139-03, FR-139-07, S-139-19 revised; FR-139-14, DO-139-05, S-139-23 … S-139-25 and a General mock-up added; S-139-21 rewritten. Paths and their rule: edit in the results then return (General shows the pending value, S-139-23); Save from the results (General's typed values are pending, so they are saved with it, S-139-24); reload while hidden (General is unmounted, Custom CSS & JS ignores reloads); hide and show (General remounts from `modified`, Custom CSS & JS stays mounted, S-139-21); tab switch or route change while searching (as a tab switch today, FR-139-13); Old settings style (only `ConfigGroup` rows, FR-139-12; General and Custom CSS & JS have none); failed Save (all pending values stay, FR-139-14); General's own saves, sent by the page so they finish even when a search unmounts General mid-request, a failed one included (its value becomes pending), and Register (S-139-25).
2. Open questions review: pass. No `Open` entry; no outcome changed. No ADR: the rule stays inside the v8 Settings page.
3. Plan alignment: pass. Scope, dependencies, risks, I7, I5, I9, scenario tracking and follow-ups updated; the follow-up about General's reload is resolved by FR-139-14 and removed.
4. Tasks coverage: pass. FR-139-14 maps to T-139-20 (red, General and page cases) and T-139-21; I9 runs after I5 because its page cases need the search and the mounting rule; each task planned ≤ 90 minutes.
5. Working-agreement compliance: pass. No dependency, no fallback code; General reuses the `filled`/`reset` events and the lookup that every field already uses, and one new event (`save-now`) moves its config writes to the page that owns `modified`, instead of a second rule.
6. Tooling readiness: pass. Commands per task; this record.

Outcome: the analysis gate passes again (items 1–6).

2026-12-25, eighth run (PR author), after a fifth round of review feedback (requests outliving General, a colour pick inside the picker debounce):
1. Specification completeness: pass. FR-139-03, FR-139-13, FR-139-14 (3), DO-139-05, S-139-25 revised; FR-139-15, S-139-26, S-139-27 added. Bounded rule: a search unmounts General only when it has no request in flight, so every request outcome (success, failure, Register error) reaches a mounted General; a tab switch or route change during a request behaves as today and is stated in FR-139-15. A Save from the Save bar during a request never sends another value for that key; a failed save of a field or switch shows the stored value after the reload; a failed Set key or Register keeps the typed key pending.
2. Open questions review: pass. No `Open` entry; no outcome changed (the contributor's FR-139-14 intent, General's typed keys pending in `modified` and stored by Save, stays). No ADR.
3. Plan alignment: pass. Scope, dependencies, risks, I9, scenario tracking and the FR table updated.
4. Tasks coverage: pass. FR-139-15 maps to T-139-20 (red) and T-139-21; S-139-27 is a pinning case in T-139-18; each task planned ≤ 90 minutes.
5. Working-agreement compliance: pass. No dependency, no fallback code; the page-side save path of round four is removed again, and the wait is one condition on the existing search state plus one exposed flag.
6. Tooling readiness: pass. Commands per task; this record.

Outcome: the analysis gate passes again (items 1–6).

2026-12-25, ninth run (PR author), after a sixth round of review feedback (results opening before the configs reload):
1. Specification completeness: pass. FR-139-06, FR-139-15, DO-139-05, S-139-26 revised; FR-139-16, S-139-28, S-139-29 added. Ordering checked step by step: the action (`reset`, then the request, `busy` raised), the settle (`reset` if still the sent value, `refresh`, then `busy` lowered, all in one callback), the reload (flag raised before `getAll`, lowered when the newest reload settles, older answers ignored), changing the view in either direction (only with neither pending; a reload alone never changes it, so the results stay after a Save in them, and clearing the query during that reload shows the tab with the saved values), tab switch during a request (as today, stated).
2. Open questions review: pass. No `Open` entry; no outcome changed. No ADR.
3. Plan alignment: pass. Scope, dependencies, risks, I9, scenario tracking and the FR table updated.
4. Tasks coverage: pass. FR-139-16 and the reload part of FR-139-15 map to T-139-22 (red) and T-139-23; each task planned ≤ 90 minutes.
5. Working-agreement compliance: pass. No dependency, no fallback code; one counter in `load()` and one flag, no new event.
6. Tooling readiness: pass. Commands per task; this record.

Outcome: the analysis gate passes again (items 1–6).

2026-12-25, tenth run (PR author), after a seventh round of review feedback (Save request outside the idle rule, edits lost during Save), with every request on the Settings page checked against FR-139-15 … FR-139-17:
1. Specification completeness: pass. FR-139-06, FR-139-07, FR-139-15, DO-139-04, S-139-28 revised; FR-139-17, S-139-30 added. Requests and their rule: `getAll` in `load()` (reload flag, newest applies, FR-139-16); Save `setConfigs` (snapshot, open count, removes only unchanged entries, calls `load()` before lowering its count, FR-139-17); General `setConfigs` and `MaintenanceService.register` (`busy`, `refresh` before lowering it, FR-139-14, DO-139-05); not holding the view, with the reason in FR-139-15: `ConfirmSave` `init` (store defaults), `CssJs` `getCss`/`getJs`/`setCss`/`setJs` (files, mounted while searching), `SelectLang` `getLanguages` (option list), `loadLanguageAsync` after a language save (translations). No other request is sent from `Settings.vue`, `General.vue`, `CssJs.vue`, `ConfirmSave.vue`, `AllSettings.vue`, `ConfigGroup.vue` or the field components.
2. Open questions review: pass. No `Open` entry; no outcome changed. No ADR.
3. Plan alignment: pass. Scope, dependencies, risks, I9, scenario tracking and the FR table updated.
4. Tasks coverage: pass. FR-139-17 and the Save part of FR-139-15 map to T-139-24 (red) and T-139-25; each task planned ≤ 90 minutes.
5. Working-agreement compliance: pass. No dependency, no fallback code; a copy and a count in `save()`, no new event or UI element.
6. Tooling readiness: pass. Commands per task; this record.

Outcome: the analysis gate passes again (items 1–6).

| FR | Tasks |
|----|-------|
| FR-139-01 | T-139-08, T-139-09 |
| FR-139-02 | T-139-01, T-139-02 |
| FR-139-03 | T-139-03, T-139-04, T-139-06, T-139-07, T-139-09 |
| FR-139-04 | T-139-01 … T-139-04, T-139-07 |
| FR-139-05 | T-139-05, T-139-06, T-139-07 |
| FR-139-06 | T-139-08, T-139-09 |
| FR-139-07 | T-139-06 … T-139-09, T-139-12, T-139-13 |
| FR-139-08 | T-139-08, T-139-09 |
| FR-139-09 | T-139-08, T-139-09 |
| FR-139-10 | T-139-12, T-139-13, T-139-08, T-139-09, T-139-11 |
| FR-139-11 | T-139-16, T-139-17, T-139-11 |
| FR-139-12 | T-139-14, T-139-15, T-139-18, T-139-11 |
| FR-139-13 | T-139-18, T-139-19, T-139-11 |
| FR-139-14 | T-139-20, T-139-21, T-139-11 |
| FR-139-15 | T-139-20 … T-139-25, T-139-11 |
| FR-139-16 | T-139-22, T-139-23 |
| FR-139-17 | T-139-24, T-139-25, T-139-11 |

## Exit Criteria
- `vp check --fix`, `vp run typecheck`, `vp test` green; `php artisan test --filter=LangTest` green; `vendor/bin/php-cs-fixer fix` clean on the lang files.
- No change under `resources/js/` outside `v8/` and `tests/v8/` (v7 untouched); no PHP change outside `lang/*/settings.php`.
- Browser pass (desktop, 390 px with slider-type settings, one RTL locale, keyboard) done or listed as left for the maintainer.
- Roadmap and knowledge map updated; drift gate recorded; open questions resolved and struck through.

## Intent Log
- 2026-12-25: a seventh round of review feedback raised two points, both checked against the code: (1) the idle rule of FR-139-15 did not include the Save request itself, so a query typed after clicking Save could open the results before `setConfigs` settled; (2) `save()` sets `modified` to `[]` when it succeeds (`Settings.vue`), so an edit made while Save is open is lost, on every tab today and in the results too. The idle rule now counts open Saves, and a successful Save calls `load()` before lowering its count; new FR-139-17 makes Save send a snapshot and remove only the entries still equal to what it sent (the dark-mode switch reads the snapshot). A final pass listed every request on the page: `getAll` (FR-139-16), Save (FR-139-17), General's saves and Register (DO-139-05) hold the view; `ConfirmSave`'s `init`, the Custom CSS & JS requests, `SelectLang`'s `getLanguages` and the language file loaded after a language save do not, for the reasons now stated in FR-139-15. S-139-28 extended, S-139-30 added; T-139-24 and T-139-25 added in I9; analysis gate run a tenth time and passed.
- 2026-12-25: a sixth round of review feedback raised one point, checked against the code: `refresh` only starts `load()`, whose `getAll()` is a separate request, so with `busy` alone the results could open on the old configs after General's save had settled. FR-139-15 now waits for both: General emits `refresh` before it lowers `busy`, `load()` marks its reload as running before sending it, and the view switches between tab content and results, in either direction, only when neither is pending; a reload alone never changes the view. Re-reading FR-139-14 and FR-139-15 for ordering found one more gap, two reloads answered out of order, closed by FR-139-16 (only the most recently started reload applies). S-139-26 revised, S-139-28 and S-139-29 added; T-139-22 and T-139-23 added in I9; T-139-20, T-139-21 and T-139-11 updated; analysis gate run a ninth time and passed.
- 2026-12-25: a fifth round of review feedback raised four points, three of them about the page sending General's saves (round four): a result mounted during such a save showed the old stored value, a failed save could restore an older value over a newer edit, and Register's error was lost when a search unmounted General mid-request; the fourth said a colour picked less than 300 ms before a search reaches `modified` after the result field has mounted. Checked against the code: the first three hold; the fourth does not, as `ColorField` emits the debounced change from an unmounted component, which Vue does not deliver (`emit` returns early for an unmounted instance), so the pick is dropped and screen and Save agree. Instead of more rules for requests outliving General, the design now keeps every request inside a mounted General: General sends its saves and Register itself again (FR-139-14 (3): a field or switch drops the key's pending edit first, success removes a key input's sent text, every request ends with a reload), and the results wait while General is busy (new FR-139-15, `busy` in DO-139-05), so a search never unmounts General mid-request; the page no longer sends General's saves. The dropped colour pick is stated in FR-139-13 and pinned by S-139-27. S-139-25 rewritten, S-139-26 and S-139-27 added; T-139-20, T-139-21, T-139-18 and T-139-11 updated; analysis gate run an eighth time and passed.
- 2026-12-25: a fourth round of review feedback raised two points about General kept alive by `<KeepAlive>`, both checked against the code first: (1) General ignores `modified` (it saves at once and reads only `configs`), so after an edit of a General key in the results (for example `dropbox_key`, `General.vue` Dropbox input) clearing the query showed General's own value while Save submitted the pending one; (2) a Save in the results reloads the configs, and General's `hash` watcher then replaced its unsaved Dropbox or licence key. Every path where General's or Custom CSS & JS's local state meets the search was listed (edit in the results then return, Save from the results, reload while hidden, hide and show, tab switch or route change while searching, Old settings style, failed Save, an immediate save from General still in flight when a search starts, Register) and resolved by one rule: one value per key, kept in `modified` and shown first everywhere (FR-139-14). General no longer keeps unsaved input of its own, hands its immediate saves to `Settings.vue` (DO-139-05) and is unmounted while searching; Custom CSS & JS, whose files are not configs, stays mounted with `v-show` (FR-139-13 narrowed, `<KeepAlive>` dropped); the lookup moves from `ConfigGroup` to `Settings.vue` (DO-139-04). S-139-21 rewritten, S-139-23 … S-139-25 added; T-139-20, T-139-21 added in the new increment I9; T-139-12, T-139-13, T-139-18, T-139-19, T-139-11 updated; analysis gate run a seventh time and passed.
- 2026-12-25: a third round of review feedback raised two points, both checked against the code first: (1) `CssJs.vue` keeps its editors in local refs loaded on mount, so replacing the tab content with the results lost unsaved CSS or JS; the same holds for the licence key and Dropbox key inputs of `General.vue` → General and Custom CSS & JS are kept alive with `<KeepAlive>` while searching (DOM detached, so General's config-key ids are not duplicated next to the result fields), category tabs and All settings still remount through FR-139-10 (FR-139-13, S-139-21); (2) Old settings style renders `OldField`, a plain text input, for password configs as well: a typed password shows in clear text, and typing then erasing one leaves an empty pending value that Save stores as a clear, with no reset → password configs use `PasswordField` in Old settings style too (FR-139-12, S-139-22). T-139-18 and T-139-19 added in I5; T-139-14, T-139-15 and T-139-11 extended; analysis gate run a sixth time and passed.
- 2026-12-25: a second round of review feedback raised three more points, each checked against the code first: (1) `SliderField` and `ZipSliderField` use `hidden sm:flex`, so below `sm` a matching slider-type setting (for example `zip_deflate_level`) shows nothing, in the tab views as well → label at every width and a `USelectMenu` below `sm` (FR-139-11, S-139-18, mock-up); (2) the claim that configs reload only after Save was wrong: `General.vue` saves at once and emits `refresh`, and `Settings.vue` `load()` replaces `configs` but keeps `modified`, so a field's `config` watcher showed the saved value while Save submitted the pending one → the watchers take the pending lookup too (FR-139-10, DO-139-04, S-139-19, with a page test that starts a search during that reload); (3) `PasswordField` has no reset icon and its Clear button is disabled after a clear → a reset action through `ResetField`, which becomes a native button so it works by keyboard (FR-139-12, S-139-20). Tasks T-139-14 … T-139-17 added in the new increment I8; T-139-12 and T-139-13 moved to the new increment I7 and extended to reloads; T-139-08 and T-139-11 extended; analysis gate run a fifth time and passed.
- 2026-12-25: review feedback on the spec PR raised three points, each checked against the code first: (1) `ConfigGroup` keeps `hoveredRequiredKeys` per instance, so with one group per result category the hover highlight cannot reach a required setting in another category → shared hover model (FR-139-03, DO-139-02, S-139-10 across two groups); (2) `pointer-events-none` blocks only the pointer, and the fields' native inputs and buttons stay focusable and editable by keyboard → locked expert rows put their controls in a disabled `fieldset`, named expert icon, keyboard test (FR-139-04, NFR-139-03, S-139-17; Q-139-01 outcome unchanged); (3) fields start from the saved `config.value` while `modified` holds the edit, so entering or leaving the search showed the saved value while Save submitted the pending one → the contributor chose the real fix, Q-139-04 C added to A (FR-139-07, FR-139-10, DO-139-04, S-139-16; N6 removed). Tasks T-139-03, T-139-04, T-139-06, T-139-07, T-139-11 extended, T-139-12 and T-139-13 added; analysis gate run a fourth time and passed.
- 2026-12-25: the contributor answered Q-139-03 (A: results in place of the sidebar and tab content, full width, route unchanged) and Q-139-04 (A: result rows stay mounted, non-matching ones hidden with `v-show`). Folded into FR-139-03, FR-139-06, FR-139-07, NFR-139-02, DO-139-02, S-139-14, I2, I5, T-139-03, T-139-06, T-139-08; analysis gate run again and passed.
- 2026-12-25: the contributor answered Q-139-01 (variant of A: matching expert settings shown while searching even with Expert Mode off, greyed out and not editable like rows with unmet `required_keys`, marked with the expert icon; the Expert Mode switch stays enabled while searching and turning it on makes them editable) and Q-139-02 (A: no query in the URL). Folded into FR-139-04, FR-139-08, FR-139-09, DO-139-02, S-139-12, S-139-13, the desktop mock-up, I2, I5 and T-139-03, T-139-08; Q-139-03 and Q-139-04 stay open for the maintainers.
- 2026-12-25: a contributor asked for a specification-only PR for a search on the v8 Settings page, built from a working instance-level `custom.js` prototype (field above the page, switch to All settings, hide DOM rows lacking any search word). Decisions taken with the request: v8 only, client-side over `SettingsService.getAll`, `UInput` with `lucide:search` on every tab, results grouped by category through `ConfigGroup`, empty state, Escape clears, case- and diacritic-insensitive all-words matching over key, label, help text and category name, pure helper with Vitest first, strings in every locale. Steps: the prototype was built and tested as a `custom.js` on one instance; then AGENTS.md, Contribute.md, the templates, coding conventions, translation guide and Feature 135 (as a size reference) were read, followed by the Settings code (`Settings.vue`, `ConfigGroup.vue`, `AllSettings.vue`, `ConfirmSave.vue`, the settings fields, `useTranslation.ts`, `SettingsController::getAll()`, `ConfigResource`, `lang/en/all_settings.php`). Reading the code raised Q-139-04 (field components keep local state, so rows that remount show the saved value while an edit is pending) and the need for one shared visibility rule (`ConfigGroup.show()`), so results never show a category whose matches are all hidden. Only files under this feature folder were created; roadmap and knowledge map are left for the implementation PR.

## Follow-ups / Backlog
- A "Settings" group in Spotlight (`SpotlightSearch.vue`) that opens the Settings page with a query (the page reads no query from the URL, Q-139-02 A, so this would have to add one).
- All settings tab: it also renders one `ConfigGroup` per category, so hovering a dependent there does not highlight a required setting in another category today; binding one ref to the hover model of DO-139-02 in `AllSettings.vue` would fix it.
- `StringField` and `OldField` draw their own reset icon in the input's trailing slot instead of using `ResetField`, so that icon stays mouse-only (keyboard users can still retype the saved value); moving them to `ResetField` would make every reset keyboard-reachable.
- Rows whose required keys are off are dimmed with `pointer-events-none` only, so their controls stay editable by keyboard today; the disabled `fieldset` of FR-139-04 would make them really not editable (a change to the tab views).
