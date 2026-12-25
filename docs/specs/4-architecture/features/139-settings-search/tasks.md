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

### I2 – One visibility rule, locked rows, shared hover

- [ ] T-139-03 – Red tests for the shared rule and the new `ConfigGroup` props and model (FR-139-03, FR-139-04, S-139-10, S-139-11, S-139-12, S-139-14, S-139-17).  
  _Intent:_ helper cases for `isSettingShown` (`email` never; `version` only with Old settings style; expert per `isExpertShown`); `resources/js/tests/v8/components/settings/ConfigGroup.test.ts` pinning today's rows, then `visibleKeys` hiding rows without unmounting them (FR-139-07) and `dimExperts` locking expert rows while Expert Mode is off (`opacity-50 pointer-events-none`, expert icon named `settings.all.expert_settings`, every input and button inside disabled: `focus()` leaves `document.activeElement` unchanged) and unlocking them once it is on, a row with unmet required keys staying greyed out (FR-139-04, S-139-17); `hoveredRequiredKeys` unbound keeps today's local highlight, bound it emits `update:hoveredRequiredKeys` on enter and leave and highlights rows whose key is in the bound value (S-139-10).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/utils/settingsSearch.test.ts resources/js/tests/v8/components/settings/ConfigGroup.test.ts` (red for the new cases)

- [ ] T-139-04 – Move `show()` into `isSettingShown`; add the props, the hover model and the disabled `fieldset` (FR-139-03, FR-139-04, S-139-10, S-139-11, S-139-12, S-139-14, S-139-17).  
  _Intent:_ the row wrapper that carries `opacity-50 pointer-events-none` becomes an unstyled native `<fieldset>` (`min-w-0`), `disabled` only for locked expert rows; `hoveredRequiredKeys` via `defineModel` (local when unbound).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/utils/settingsSearch.test.ts resources/js/tests/v8/components/settings/ConfigGroup.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

### I7 – Pending values in the settings fields

- [ ] T-139-12 – Red tests for pending values at mount and on reload (FR-139-07, FR-139-10, S-139-16, S-139-19).  
  _Intent:_ in `ConfigGroup.test.ts`, mount a group whose `modified` holds a pending value for one config of each field type (bool, string, number, int range, slider, zip slider, select, select options, language, colour, password value, password clear, Old settings style): each field shows the pending value and its reset icon (`PasswordField`: the masked pending value, or the `Not set` badge for a pending clear; its reset is T-139-14); reset shows the saved value and emits `reset`; a key without a pending edit shows the saved value; replacing `configs` with fresh objects while the edit is pending (a reload) keeps the pending value on screen; a field mounted without `ConfigGroup` (nothing provided) shows the saved value, also after a reload.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/settings/ConfigGroup.test.ts` (red for the new cases)

- [ ] T-139-13 – Provide the pending lookup; each field starts and reloads from it (FR-139-10, DO-139-04, S-139-16, S-139-19).  
  _Intent:_ `resources/js/v8/composables/settings/pendingConfigValue.ts` (injection key, SPDX header as in `motionUrlLoader.ts`); `provide` in `ConfigGroup.vue` from `modified`; in each of the eleven field components in `forms/settings/` (all but `ResetField.vue`) the start value and the `config` watcher use the same expression, pending value first (`PasswordField`: value and `is_cleared`), while `changed` and `reset` stay.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/settings/ConfigGroup.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

### I8 – Password reset, slider fields below `sm`

- [ ] T-139-14 – Red tests for the password reset, also in Old settings style (FR-139-12, S-139-20, S-139-22).  
  _Intent:_ `resources/js/tests/v8/components/forms/settings/PasswordField.test.ts`: no reset action without a change; after typing a new password, and after Clear, the reset action shows; using it empties the input, restores the badge from `is_set`, re-enables Clear when `is_set` and emits `reset`; nothing in the field ever holds the saved password; `ResetField` renders a `button` named `settings.all.reset_tooltip` that can take focus; typing a password and erasing it emits `reset`, never `filled` with `""`. In `ConfigGroup.test.ts`, Old settings style renders `PasswordField` (not `OldField`) for a `password` config and `OldField` for the others (S-139-22).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/forms/settings/PasswordField.test.ts resources/js/tests/v8/components/settings/ConfigGroup.test.ts` (red)

- [ ] T-139-15 – Reset action in `PasswordField`, `ResetField` as a native button, `PasswordField` in Old settings style (FR-139-12, S-139-20, S-139-22).  
  _Intent:_ `ResetField` shown while `val !== ""` or `is_cleared`; reset sets `val = ""`, `is_cleared = false` and emits `reset`; `ResetField` wraps its icon in `<button type="button">` with the tooltip text as accessible name, icon and click unchanged; in `ConfigGroup.vue` the Old settings style branch skips `password` configs (`is_old_style && config.type !== 'password'`), so they reach the existing `PasswordField` branch.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/forms/settings/PasswordField.test.ts resources/js/tests/v8/components/settings/ConfigGroup.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

- [ ] T-139-16 – Red tests for slider fields below `sm` (FR-139-11, S-139-18).  
  _Intent:_ `resources/js/tests/v8/components/forms/settings/SliderField.test.ts` for `SliderField` and `ZipSliderField`: the label is not inside a `hidden` container; the button group carries `hidden sm:flex`, a `USelectMenu` (stubbed) carries `sm:hidden`, has the same options and value and is labelled by the setting's label; choosing an option in the select emits `filled` like a button click; reset sets both back.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/forms/settings/SliderField.test.ts` (red)

- [ ] T-139-17 – Narrow layout of `SliderField` and `ZipSliderField` (FR-139-11, S-139-18).  
  _Intent:_ root row always shown (`flex flex-wrap`), label visible; `UFieldGroup` `hidden sm:flex`; `USelectMenu` `sm:hidden` bound to the same `val` and `update`, as in `SelectField`; help text unchanged (`hidden sm:block`).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/forms/settings/SliderField.test.ts`  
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
  _Intent:_ `resources/js/tests/v8/components/settings/SettingsSearchResults.test.ts`: categories with legends in order; category without shown matches hidden; empty state with `role="status"` and `settings.search.no_results`; `filled`/`reset` passed up; `allConfigs` passed to every `ConfigGroup`; two categories where a dependent in one requires a disabled setting in the other: `mouseenter` on the dependent row highlights the required row in the other group, `mouseleave` clears it (S-139-10); changing the terms does not remount `ConfigGroup` (FR-139-07, NFR-139-02).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/settings/SettingsSearchResults.test.ts` (red)

- [ ] T-139-07 – `SettingsSearchResults.vue` (FR-139-03, FR-139-04, FR-139-05, FR-139-07, UI-139-02, UI-139-03).  
  _Intent:_ one hover ref bound with `v-model:hovered-required-keys` to every `ConfigGroup`.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/settings/SettingsSearchResults.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

### I5 – Settings page wiring

- [ ] T-139-08 – Red tests for the page (FR-139-01, FR-139-06, FR-139-07, FR-139-08, FR-139-09, FR-139-10, S-139-07, S-139-08, S-139-09, S-139-12, S-139-13, S-139-15, S-139-19).  
  _Intent:_ `resources/js/tests/v8/views/admin/Settings.test.ts` (shallow mount, `SettingsService` and toast mocked as in `Users.test.ts`): field with accessible name on General, a category tab, CSS & JS and All settings; typing shows the results in place of the sidebar and tab content, route unchanged (FR-139-03); whitespace-only shows the tab; Escape clears, Escape on empty does nothing; toolbar expanded while searching with the Expert Mode switch enabled on every tab; Save keeps the query and reloads; failed Save keeps query and edits; route untouched while typing (FR-139-08). One deeper case mounts `SettingsSearchResults`, `ConfigGroup` and `StringField` for real (Nuxt UI stubbed, `General` stubbed to emit `refresh`, `getAll` deferred): edit a string setting on its tab, switch to General and save there, type a query before the reload resolves, resolve it with fresh config objects; the result field shows the pending value, and Save sends exactly that value (S-139-19).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/Settings.test.ts` (red)

- [ ] T-139-09 – Wire the field and results into `Settings.vue` (FR-139-01, FR-139-03, FR-139-06 … FR-139-09, UI-139-01 … UI-139-04).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/Settings.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

- [ ] T-139-18 – Red tests for tab content kept alive and the Old-style password Save (FR-139-12, FR-139-13, S-139-21, S-139-22).  
  _Intent:_ in `Settings.test.ts`: `CssJs` mounted for real (`getCss`/`getJs` mocked, `UTextarea` stubbed): type CSS, type a query, clear it → the editor still holds the typed CSS, `getCss` called once, no `CssJs` element in the document while searching; `General` stubbed with a mount counter and an element carrying a config-key id: a search deactivates it (that id absent from the document) and clearing it activates the same instance; a category tab's `ConfigGroup` is unmounted while searching and mounted again after (S-139-21). Old settings style with the real `ConfigGroup` and `PasswordField`: type a password into `gallery_password` and erase it, edit one other setting, Save → `setConfigs` receives no `gallery_password` entry (S-139-22).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/Settings.test.ts` (red for the kept-alive cases)

- [ ] T-139-19 – Keep General and Custom CSS & JS alive while searching (FR-139-13, S-139-21).  
  _Intent:_ the grouped-tab container stays mounted while searching and is hidden with `v-show`; `General` and `CssJs` sit in one `<KeepAlive>` with `v-if` conditions that are false while searching; the category fieldsets get `!isSearching` in their `v-if`; All settings stays `v-else` as today.  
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

- [ ] T-139-11 – Browser pass and docs (NFR-139-02, NFR-139-03, FR-139-10 … FR-139-13, S-139-10, S-139-16, S-139-17, S-139-18, S-139-20 … S-139-22).  
  _Intent:_ desktop, 390 px and `ar`: field, results, hover highlight of a required setting in another category, a locked expert row (Tab skips its controls, a screen reader reads its label and announces the controls as unavailable) becoming editable when Expert Mode is turned on, an edit made on a tab still shown after starting and after clearing a search, at 390 px `zip_deflate_level` (Expert Mode on) and a generic slider setting with label and select, a password field reset after Clear by keyboard, in Old settings style a password typed and erased leaves no Save bar, CSS typed on Custom CSS & JS still there after a search, empty state, Save bar, Escape; typing stays fluid after the first keystroke. Roadmap row, knowledge-map line, drift gate record in the plan.  
  _Verification commands:_ manual pass; re-run T-139-10 if anything changed.

## Notes / TODOs
- Q-139-01 … Q-139-04 are resolved (2026-12-25); start with T-139-01 once the maintainers approve the spec.
- Run test commands one at a time (shared SQLite test database for `LangTest`).
