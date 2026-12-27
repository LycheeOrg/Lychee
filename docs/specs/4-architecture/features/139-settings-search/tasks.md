# Feature 139 Tasks – Settings Search

_Status: In progress – spec approved (#5180); I1, I2, I7, I8, I3 done (phase A); I4, I5, I9 done (phase B); I6 open_  
_Last updated: 2026-12-26_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist

### I1 – Matching helper

- [x] T-139-01 – Red tests for the matching rule (FR-139-02, FR-139-04, S-139-01, S-139-02, S-139-03, S-139-04, S-139-05, S-139-07, S-139-11, S-139-34).  
  _Intent:_ `resources/js/tests/v8/utils/settingsSearch.test.ts` with inline categories and fake `tDoc`/`tDetails`/`tCatName`: one word; several words across fields; a word in no field; case and diacritics; Greek final sigma (`ΡΥΘΜΙΣ` finds `Ρυθμίσεις`); Turkish dotless i (`BAŞLIĞI` finds `başlığı`); a Chinese label; a Japanese label where `か` finds `が`; key fragment; text inside and between HTML tags; whitespace-only query → no terms; a punctuation word (`?`) matches only texts that contain it (S-139-34); category order and setting order kept; categories without matches dropped; a match hidden by `isShown` does not keep its category.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/utils/settingsSearch.test.ts` (red)

- [x] T-139-02 – Helper (FR-139-02, NFR-139-04).  
  _Intent:_ `resources/js/v8/utils/settingsSearch.ts`: `searchTerms`, `normaliseSearchText`, `filterConfigCategories`; no Vue or i18n import.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/utils/settingsSearch.test.ts`  
  - `vp check --fix resources/js/v8/utils/settingsSearch.ts resources/js/tests/v8/utils/settingsSearch.test.ts`  
  - `vp run typecheck`

### I2 – One visibility rule, locked rows, shared hover

- [x] T-139-03 – Red tests for the shared rule and the new `ConfigGroup` props and model (FR-139-03, FR-139-04, S-139-10, S-139-11, S-139-12, S-139-14, S-139-17).  
  _Intent:_ helper cases for `isSettingShown` (`email` never; `version` only with Old settings style; expert per `isExpertShown`); `resources/js/tests/v8/components/settings/ConfigGroup.test.ts` pinning today's rows, then `visibleKeys` hiding rows without unmounting them (FR-139-07) and `dimExperts` locking expert rows while Expert Mode is off (`opacity-50 pointer-events-none`, visually hidden text `settings.all.expert_settings` next to the expert icon and not inside an `aria-hidden` element, every input and button inside disabled: with the group mounted with `attachTo: document.body` (jsdom focuses only connected elements), `focus()` on them leaves `document.activeElement` unchanged, while the same control in an unlocked row takes focus) and unlocking them once it is on, the `fieldset` of a row that is not locked carrying `role="none"`, a row with unmet required keys staying greyed out (FR-139-04, S-139-17); `hoveredRequiredKeys` unbound keeps today's local highlight, bound it emits `update:hoveredRequiredKeys` on enter and leave and highlights rows whose key is in the bound value (S-139-10).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/utils/settingsSearch.test.ts resources/js/tests/v8/components/settings/ConfigGroup.test.ts` (red for the new cases)

- [x] T-139-04 – Move `show()` into `isSettingShown`; add the props, the hover model and the disabled `fieldset` (FR-139-03, FR-139-04, S-139-10, S-139-11, S-139-12, S-139-14, S-139-17).  
  _Intent:_ the row wrapper that carries `opacity-50 pointer-events-none` becomes an unstyled native `<fieldset>` (`min-w-0`), `disabled` only for locked expert rows and `role="none"` on every other row, with an `sr-only` span holding `settings.all.expert_settings` next to their expert icon; `hoveredRequiredKeys` via `defineModel` (local when unbound).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/utils/settingsSearch.test.ts resources/js/tests/v8/components/settings/ConfigGroup.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

### I7 – Pending values in the settings fields

- [x] T-139-12 – Red tests for pending values at mount and on reload (FR-139-07, FR-139-10, S-139-16, S-139-19).  
  _Intent:_ in `ConfigGroup.test.ts`, mount a group whose `modified` holds a pending value for one config of each field type (bool, string, number, int range, slider, zip slider, select, select options, language, colour, password value, password clear, Old settings style), with the lookup provided by the test as `Settings.vue` provides it: each field shows the pending value and its reset icon (`PasswordField`: the masked pending value, or the `Not set` badge for a pending clear; its reset is T-139-14); reset shows the saved value and emits `reset`; a key without a pending edit shows the saved value; replacing `configs` with fresh objects while the edit is pending (a reload) keeps the pending value on screen; a field mounted without the lookup provided (as on `NsfwConfig.vue` and `LandingConfig.vue`) shows the saved value, also after a reload.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/settings/ConfigGroup.test.ts` (red for the new cases)

- [x] T-139-13 – Provide the pending lookup; each field starts and reloads from it (FR-139-10, DO-139-04, S-139-16, S-139-19).  
  _Intent:_ `resources/js/v8/composables/settings/pendingConfigValue.ts` (injection key, SPDX header as in `motionUrlLoader.ts`); `provide` in `Settings.vue` from `modified` (the only provider, for every tab, All settings, the results and `General.vue`); in each of the eleven field components in `forms/settings/` (all but `ResetField.vue`) the start value and the `config` watcher use the same expression, pending value first (`PasswordField`: value and `is_cleared`), while `changed` and `reset` stay.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/settings/ConfigGroup.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

### I8 – Password reset, slider fields below `sm`

- [x] T-139-14 – Red tests for the password reset, also in Old settings style (FR-139-12, S-139-20, S-139-22).  
  _Intent:_ `resources/js/tests/v8/components/forms/settings/PasswordField.test.ts`: no reset action without a change; after typing a new password, and after Clear, the reset action shows; using it empties the input, restores the badge from `is_set`, re-enables Clear when `is_set` and emits `reset`; nothing in the field ever holds the saved password; `ResetField` renders a `button` named `settings.all.reset_tooltip` that can take focus (mounted with `attachTo: document.body`); label and control row carry `w-full sm:w-1/2`; typing a password and erasing it emits `reset`, never `filled` with `""`. In `ConfigGroup.test.ts`, Old settings style renders `PasswordField` (not `OldField`) for a `password` config and `OldField` for the others (S-139-22).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/forms/settings/PasswordField.test.ts resources/js/tests/v8/components/settings/ConfigGroup.test.ts` (red)

- [x] T-139-15 – Reset action and narrow layout in `PasswordField`, `ResetField` as a Nuxt UI button, `PasswordField` in Old settings style (FR-139-12, S-139-20, S-139-22).  
  _Intent:_ `ResetField` shown while `val !== ""` or `is_cleared`, between the badge and the input; label and control row `w-full sm:w-1/2` instead of `w-1/2`; reset sets `val = ""`, `is_cleared = false` and emits `reset`; `ResetField` renders its icon as a `UButton` (link variant) with the tooltip text as accessible name, icon and click unchanged; in `ConfigGroup.vue` the Old settings style branch skips `password` configs (`is_old_style && config.type !== 'password'`), so they reach the existing `PasswordField` branch.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/forms/settings/PasswordField.test.ts resources/js/tests/v8/components/settings/ConfigGroup.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

- [x] T-139-16 – Red tests for slider fields below `sm` (FR-139-11, S-139-18).  
  _Intent:_ `resources/js/tests/v8/components/forms/settings/SliderField.test.ts` for `SliderField` and `ZipSliderField`: the label is not inside a `hidden` container; the button group carries `hidden sm:flex`, a `USelectMenu` (stubbed) carries `sm:hidden`, has the same options and value and is labelled by the setting's label; choosing an option in the select emits `filled` like a button click; reset sets both back.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/forms/settings/SliderField.test.ts` (red)

- [x] T-139-17 – Narrow layout of `SliderField` and `ZipSliderField` (FR-139-11, S-139-18).  
  _Intent:_ root row always shown (`flex flex-wrap`), label visible; `UFieldGroup` `hidden sm:flex`; `USelectMenu` `sm:hidden` bound to the same `val` and `update`, as in `SelectField`; help text unchanged (`hidden sm:block`).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/forms/settings/SliderField.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

### I3 – Strings

- [x] T-139-05 – `settings.search.placeholder` and `settings.search.no_results` in every locale (FR-139-01, FR-139-05, NFR-139-05).  
  _Intent:_ English in `lang/en/settings.php`; the same English text in the 25 other `lang/<locale>/settings.php`, per translating-lychee.md (Weblate translates later).  
  _Verification commands:_  
  - `php artisan test --filter=LangTest`  
  - `vendor/bin/php-cs-fixer fix`

### I4 – Results component

- [x] T-139-06 – Red tests for the results (FR-139-03, FR-139-05, FR-139-07, S-139-06, S-139-09, S-139-10, S-139-14).  
  _Intent:_ `resources/js/tests/v8/components/settings/SettingsSearchResults.test.ts`: categories with legends in order; category without shown matches hidden; the empty state (`UEmpty` with `settings.search.no_results`) once the terms match nothing, and no category legend; `filled`/`reset` passed up; `allConfigs` passed to every `ConfigGroup`; two categories where a dependent in one requires a disabled setting in the other: `mouseenter` on the dependent row highlights the required row in the other group, `mouseleave` clears it (S-139-10); changing the terms does not remount `ConfigGroup` (FR-139-07, NFR-139-02).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/settings/SettingsSearchResults.test.ts` (red)

- [x] T-139-07 – `SettingsSearchResults.vue` (FR-139-03, FR-139-04, FR-139-05, FR-139-07, UI-139-02, UI-139-03).  
  _Intent:_ one hover ref bound with `v-model:hovered-required-keys` to every `ConfigGroup`.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/settings/SettingsSearchResults.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

### I5 – Settings page wiring

- [x] T-139-08 – Red tests for the page (FR-139-01, FR-139-05, FR-139-06, FR-139-07, FR-139-08, FR-139-09, FR-139-10, S-139-06, S-139-07, S-139-08, S-139-09, S-139-12, S-139-13, S-139-15, S-139-19, S-139-33).  
  _Intent:_ `resources/js/tests/v8/views/admin/Settings.test.ts` (shallow mount, `SettingsService` and toast mocked as in `Users.test.ts`): field with accessible name on General, a category tab, CSS & JS and All settings; typing shows the results in place of the sidebar and tab content, route unchanged (FR-139-03); whitespace-only shows the tab; an `sr-only` `role="status"` element next to the field, present and empty before any query and while matches show, holding `settings.search.no_results` once the shown results match nothing (S-139-06); Escape in the field clears, Escape on empty does nothing, Escape dispatched on an element of the results leaves the query alone, and so does an Escape with `isComposing: true` in the field; toolbar expanded while searching with the Expert Mode switch enabled on every tab, and on All settings without the link back to General; Save keeps the query and reloads; failed Save keeps query and edits; route untouched while typing (FR-139-08); `getAll` rejected on mount → error toast, the field shown, a query gives the empty state (S-139-33). One deeper case mounts `SettingsSearchResults`, `ConfigGroup` and `StringField` for real (Nuxt UI stubbed, `General` stubbed to emit `refresh`, `getAll` deferred): edit a string setting on its tab, switch to General and save there, type a query before the reload resolves, resolve it with fresh config objects; the result field shows the pending value, and Save sends exactly that value (S-139-19).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/Settings.test.ts` (red)

- [x] T-139-09 – Wire the field, the live region and the results into `Settings.vue` (FR-139-01, FR-139-03, FR-139-05 … FR-139-09, UI-139-01 … UI-139-04).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/Settings.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

- [x] T-139-18 – Red tests for the tab contents while searching and the Old-style password Save (FR-139-12, FR-139-13, S-139-21, S-139-22, S-139-27).  
  _Intent:_ in `Settings.test.ts`: `CssJs` mounted for real (`getCss`/`getJs` mocked, `UTextarea` stubbed): type CSS, type a query, clear it → the editor still holds the typed CSS and `getCss` was called once; with the results mounted for real (as in the S-139-19 case of T-139-08): on the General tab a query removes General's `pp_dialog_nsfw_visible` from the document; on a category tab the tab's `ConfigGroup` is unmounted while one of its config-key ids occurs exactly once in the document (in the results); clearing the query mounts both again, the id still once (S-139-21). With fake timers, a real `ColorField` on a category tab (`BlossomColorPicker` stubbed to emit `change`): pick a colour, type a query 100 ms later, advance 300 ms → no Save bar, the result shows the stored colour, and a Save with another edit sends no colour key (S-139-27, pins current behaviour). Old settings style with the real `ConfigGroup` and `PasswordField`: type a password into `gallery_password` and erase it, edit one other setting, Save → `setConfigs` receives no `gallery_password` entry (S-139-22).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/Settings.test.ts` (red for the S-139-21 cases; the S-139-22 case checks at page level what T-139-15 (I8) already made green, and S-139-27 pins current behaviour, so both pass on arrival)

- [x] T-139-19 – Keep Custom CSS & JS mounted while searching, unmount every other tab content (FR-139-13, S-139-21).  
  _Intent:_ the grouped-tab container stays mounted while searching and is hidden with `v-show`; `CssJs` keeps `v-if="tab === 'CssJs'"`, so a tab switch still unmounts it; `General` and the category fieldsets get `!isSearching` in their `v-if`; All settings is not rendered while searching (FR-139-03); no `<KeepAlive>`.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/Settings.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

### I9 – General follows `modified`

Order inside I9: T-139-24, T-139-25, T-139-26, T-139-27, T-139-20, T-139-21, T-139-22, T-139-23 (the outcome rule first, as every write applies it; the busy page next, as General builds on it; T-139-24 … T-139-27 were added after review feedback and keep their numbers).

- [x] T-139-24 – Red tests for what stays pending after a write and a reload (FR-139-16, FR-139-17, S-139-29, S-139-35, S-139-36).  
  _Intent:_ in `Settings.test.ts` with `setConfigs` and `getAll` deferred per call: a `BoolField` stored as `0`, changed to `1`, Save resolved with configs holding `1` and `getAll` rejected → error toast, the field shows `1` without a reset icon, nothing pending; turning it back to `0` makes `0` pending (S-139-35); Save rejected with an error that has no `response` and the next `getAll` returning `1` → error toast, `1` pending until it resolves, then nothing; returning `0` → `1` stays pending (S-139-36); an entry added through `update` while Save is open (a late colour) with another value stays pending after success; colour `B` pending, Save clicked, a late `update` of the same key to `C` while it is open → after success `C` stays pending and the loaded config holds `B`; `setConfigs` resolving with configs in which a sent string is stored trimmed, and `getAll` rejected → the field shows the trimmed value without a reset icon, a field of a written key (General's included) gets a new config object, so its `config` watcher runs, and a saved password shows an empty input with the `Set` badge from the returned `is_set`; a saved password leaves `modified` and its config value stays `''`, and a pending password clear survives a reload; with `dark_mode_enabled` sent, the body class follows the sent value; Save in the results with `getAll` rejected → the configs keep the saved values and the pending edits stay (S-139-29).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/Settings.test.ts` (red for these cases)

- [x] T-139-25 – The outcome rule (FR-139-16, FR-139-17, S-139-29, S-139-35, S-139-36).  
  _Intent:_ in `Settings.vue`, `save()` sends `modified.value.map((e) => ({ ...e }))`; on success it removes the entries equal to the sent value and applies the configs `setConfigs` returns with the same function `load()` uses for `getAll` (`configs`, `hash`, removal of entries equal to the loaded value, `password` configs left alone); its error toast reads `e.response?.data?.message`, as `load()` does; it calls `load()` after success and after failure; `load()` removes the entries equal to the reloaded value (not for `password` configs) and, after the first load, keeps `configs` when it fails; `setDarkMode()` reads the sent values.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/Settings.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

- [x] T-139-26 – Red tests for the busy page (FR-139-18, DO-139-05, S-139-30).  
  _Intent:_ in `Settings.test.ts` with `setConfigs` and `getAll` deferred: click Save → the tab content sits in a `fieldset` that is `disabled` and carries `pointer-events-none`, the search field is outside it, and `ConfirmSave` gets `is-saving` true; a focused General switch toggled to start a write, then blurred by hand (jsdom does no focus fixup), is focused again once the write and its reload have settled; the Save button focused for a Save of the last pending edit → once it has settled, focus is on the search field; a General switch toggled, then the search field focused while busy → once it has settled, focus stays on the search field; a stub child's write of ` KEY ` to `license_key` with a `send` resolving with nothing (Register) and `getAll` rejected → `license_key` in `configs` holds `KEY` with a new `hash`, nothing pending; a stub child that injects `CONFIG_WRITE` while busy sees its `send` not called, its values pending in `modified` and the call resolving `false`; resolve `setConfigs` → still disabled while `getAll` is open; resolve it → enabled; a write of a key with a pending edit sets that entry to the written value at once; `getAll` is called after a failed write too (S-139-30). New `resources/js/tests/v8/components/settings/ConfirmSave.test.ts` (`UButton` stubbed, `SettingsService.init` mocked): with `is-save-visible` and `is-saving` the Save stub gets `loading` and `disabled`, without `is-saving` neither.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/Settings.test.ts resources/js/tests/v8/components/settings/ConfirmSave.test.ts` (red for these cases)

- [x] T-139-27 – One write at a time (FR-139-18, DO-139-05, S-139-30).  
  _Intent:_ `resources/js/v8/composables/settings/configWrite.ts` (`CONFIG_WRITE`, SPDX header as in `motionUrlLoader.ts`); in `Settings.vue` a `busy` ref and one write function used by `save()` and by the provided `CONFIG_WRITE`: while busy, adds the values to `modified` through `update` and resolves `false`; otherwise sets busy, gives pending edits of its keys the written values, runs `send`, applies the outcome (T-139-25; when `send` resolves with nothing, as Register does, it sets each written key present in `configs` to the value sent, trimmed as Laravel's `Str::trim` does, and renews `hash`), waits for `load()`, clears busy and resolves `true` or rejects with the outcome of `send`; `ConfirmSave` gains the prop `isSaving`, bound to its Save `UButton`'s `loading` and `disabled`, and `Settings.vue` passes `busy`; when busy turns on, `document.activeElement` is noted, and when it turns off, after `nextTick`, if `document.activeElement` is `document.body`, `null` or inside the `fieldset`, the noted element is focused again if still connected, else the search field (as in `useFocusReturn.ts`); the tab content and the results wrapped in a `fieldset` handled like a locked row's (T-139-04): `disabled` and `pointer-events-none` while busy, `role="none"` otherwise.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/Settings.test.ts resources/js/tests/v8/components/settings/ConfirmSave.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

- [x] T-139-20 – Red tests for General with pending values and its writes through the page (FR-139-10, FR-139-14, DO-139-05, S-139-23, S-139-24, S-139-25, S-139-30).  
  _Intent:_ `resources/js/tests/v8/components/settings/General.test.ts` (`CONFIG_WRITE` provided by a test double that records each call and returns a deferred promise, the lookup provided as `Settings.vue` provides it, `SettingsService`, `MaintenanceService` and toast mocked, Nuxt UI stubbed with `UCollapsible` rendering its content): with pending values for `lang`, `nsfw_visible`, `dropbox_key` and `license_key`, General shows them in the field, the switch and both inputs, at mount and after a `hash` change with fresh configs (S-139-23); typing in the Dropbox key or licence key input emits `filled` with the text, typing the saved text back emits `reset`, and a reload keeps the typed text on screen (S-139-24); a field change, a switch toggle and Set key call the injected write with that key and value and a `send` that resolves with the configs `setConfigs` returns, and call no service directly; the success toast, the dark-mode class and the language file follow only a write that resolves `true` (a rejected `dark_mode_enabled` write leaves the body class unchanged); Register emits `filled` with the attempted key (also when it equals the saved key), then passes a `send` that calls `MaintenanceService.register` and rejects on `success: false`, then sets the SE flags on success or shows the error message on failure; a reset from a field or an input emits `reset` and calls no write (S-139-25). In `Settings.test.ts`, with the real `General` (the same stubs), results, `ConfigGroup` and `StringField`: on General, search `dropbox`, edit `dropbox_key` in the results, clear the query → General's `api_key` input holds the edited value and Save sends exactly that value (S-139-23); type a Dropbox key in General, search, edit a result, Save → `setConfigs` receives both, the reload returns the stored key and General shows it after clearing; with `setConfigs` rejected, both stay pending and General shows the typed key after clearing (S-139-24); with a pending edit of `nsfw_visible`, toggle it in General → `modified` holds the new value at once; resolved → the entry is gone and the configs reload; rejected → the new value stays pending; without a prior pending edit, a rejected toggle shows the stored value after the reload; Register answered with `success: false` and the reload returning an empty `license_key` → the input shows the attempted key with the error message, and it stays pending; with a pending edit of `sorting_photos_col` from the results, General's reset of that field → the entry is removed and `setConfigs` is not called (S-139-25); `primary_color` changed in General while another General write is deferred → no second write, `primary_color` is pending with the Save bar, and the next Save sends it (S-139-30).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/settings/General.test.ts resources/js/tests/v8/views/admin/Settings.test.ts` (red for these cases)

- [x] T-139-21 – General on the page's writes (FR-139-14, DO-139-05, S-139-23, S-139-24, S-139-25, S-139-30).  
  _Intent:_ `General.vue` injects `PENDING_CONFIG_VALUE` (T-139-13) and `CONFIG_WRITE` (T-139-27) and uses the lookup, pending value first, in `load()` for the three switches and the two inputs; the inputs emit `filled`, or `reset` when the text equals the saved value; `save()` calls the injected write with its key, value and a `send` that resolves with the configs `setConfigs` returns, and shows the toast when it resolves `true`; `saveDarkMode()` and `saveLang()` apply their effect then too; `register()` emits `filled` with the attempted key, then does the same for `license_key` with a `send` around `MaintenanceService.register` that rejects on `success: false`, then sets the SE flags or the error message; every field's `reset` is emitted; `defineEmits` gains `filled` and `reset`, and `refresh` is removed with its listener. In `Settings.vue`, `General` gets `@filled="update"` and `@reset="reset"`, and the S-139-19 case of T-139-08 switches its `General` stub from emitting `refresh` to calling the injected write.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/settings/General.test.ts resources/js/tests/v8/views/admin/Settings.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

- [x] T-139-22 – Red tests for the view that changes only when the page is not busy (FR-139-06, FR-139-09, FR-139-15, S-139-26, S-139-28, S-139-29).  
  _Intent:_ in `Settings.test.ts` with the real `General` and `setConfigs` and `getAll` deferred per call: toggle a General switch, type a query, resolve the write → no results, General still mounted and the toolbar collapsed while `getAll` is open; resolve it → the results open and show the stored value; on a category tab, click Save and type a query → no results while `setConfigs` is open, none while only `getAll` is open, results once both have resolved (S-139-28); with the toggle's write (and in a second case Register) deferred, type a query → General still mounted, no results; settle it and the reload → the results open, for a failed Register with the typed key pending (S-139-26); Save in the results with `getAll` deferred → the results stay on screen with the query and the fields show the saved values after it resolves; Save `dropbox_key` in the results, clear the query while `getAll` is open → the results stay, with the matches of the last query, until it resolves, then General shows the saved key; `getAll` rejected → the view follows the query (S-139-29).  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/Settings.test.ts` (red for these cases)

- [x] T-139-23 – View that changes only when the page is not busy (FR-139-06, FR-139-09, FR-139-15, S-139-26, S-139-28, S-139-29).  
  _Intent:_ in `Settings.vue`, the shown view (results or tab content) is a ref that takes the query's state (at least one word or none) only while the page is not busy, and is otherwise left as it is; the results filter by the terms of the last query that had a word; `isCollapsed`, `hasExperts` and `areAllSettingsEnabled` read the shown view.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/Settings.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

### I6 – Gate and docs

- [x] T-139-10 – Full quality gate (NFR-139-01, NFR-139-05).  
  _Verification commands:_  
  - `vp check --fix`  
  - `vp run typecheck`  
  - `vp test`  
  - `php artisan test --filter=LangTest`

- [x] T-139-11 – Browser pass and docs (NFR-139-02, NFR-139-03, FR-139-10 … FR-139-15, FR-139-17, FR-139-18, S-139-10, S-139-16, S-139-17, S-139-18, S-139-20 … S-139-26, S-139-28, S-139-30).  
  _Intent:_ desktop, 390 px and `ar`: field, results, hover highlight of a required setting in another category, a locked expert row (Tab skips its controls, a screen reader reads its label and announces the controls as unavailable) becoming editable when Expert Mode is turned on, an edit made on a tab still shown after starting and after clearing a search, at 390 px `zip_deflate_level` (Expert Mode on) and a generic slider setting with label and select, a password field reset after Clear by keyboard, at 390 px a password row with its controls on their own line under the label, in Old settings style a password typed and erased leaves no Save bar, CSS typed on Custom CSS & JS still there after a search, `dropbox_key` edited in the results shown in General after clearing, a Dropbox key typed in General saved together with a result, a query typed right after toggling a General switch (results after the save and its reload, also with a slowed network), Register with a wrong key keeping it in the input with the error message, with a slowed network the content disabled while a save runs and enabled after it, the Save button loading and disabled meanwhile, keyboard focus back on a General switch or on Save after its write, empty state, Save bar, Escape; typing stays fluid after the first keystroke. Roadmap row, knowledge-map line, drift gate record in the plan.  
  _Verification commands:_ manual pass; re-run T-139-10 if anything changed.

## Notes / TODOs
- Q-139-01 … Q-139-04 are resolved (2026-12-25); start with T-139-01 once the maintainers approve the spec.
- Run test commands one at a time (shared SQLite test database for `LangTest`).
