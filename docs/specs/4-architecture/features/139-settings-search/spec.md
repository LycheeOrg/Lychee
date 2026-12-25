# Feature 139 – Settings Search

| Field | Value |
|-------|-------|
| Status | Draft – ready for maintainer review (implementation not started) |
| Last updated | 2026-12-25 |
| Owners | Siddo987 |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #139 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
The v8 admin Settings page (`resources/js/v8/views/admin/Settings.vue`) lists about 560 settings in about 30 categories (`lang/en/all_settings.php`; the number shown depends on edition and enabled features) and offers no way to search them: an admin has to know the category or scroll through All settings. This feature adds a search field to the page that filters the settings it has already loaded, by key, label, help text and category name, and shows the matches grouped by category with the usual editing and saving.

Layers: v8 frontend only. One pure helper (`resources/js/v8/utils/settingsSearch.ts`) with Vitest tests, one results component, small changes to `Settings.vue` (including the props it passes to `ConfirmSave.vue`, which itself stays unchanged) and `ConfigGroup.vue`, two strings in `lang/<locale>/settings.php`. No API, backend, migration or dependency change; no ADR (no module boundary, persistence or API is touched).

A working prototype exists as an instance-level `custom.js` (Settings › Custom CSS & JS): it inserts a field above the page, switches to All settings and hides DOM rows that do not contain every word. This spec does the same job in Vue without DOM manipulation. Decisions taken with the request (v8 only, client-side, field placement, matching rule, helper with tests first, strings) are normative below. Q-139-01 … Q-139-04 are resolved (contributor 2026-12-25) and folded in below; their history is in [open-questions.md](open-questions.md).

## Goals

- G1: an admin finds any setting by typing words from its label, help text, category or key, in the UI language.
- G2: settings found by search are edited and saved exactly as in the tab views (field types, reset, required-key dimming, Save bar).
- G3: the matching rule is one pure, unit-tested function.

## Non-Goals

- N1: v7 Settings page (unchanged), as for other recent v8-only features.
- N2: server-side search, a new API, any backend or database change.
- N3: Spotlight integration. `resources/js/v8/components/modals/SpotlightSearch.vue` searches navigation, actions, languages and albums; a "settings" group there is a possible follow-up, out of scope here.
- N4: matching on current values (password values never reach the client), on the English text while another locale is active (the key stays searchable), fuzzy matching or ranking.
- N5: searching the Custom CSS & JS editors or the curated labels of the General tab (`settings.php`); results always use the setting labels of `all_settings.php`.
- N6: fixing the existing mismatch where a remounted field shows the saved value while an edit is pending (see Q-139-04 C).

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-139-01 | A search field at the top of the Settings page, below the header and above the toolbar (`ConfirmSave`), on every tab (General, categories, Custom CSS & JS, All settings): Nuxt UI `UInput`, `type="search"`, `icon="lucide:search"`, full width, placeholder and accessible name `settings.search.placeholder`. Shown once the configs are loaded. | Field visible on every tab. | — | Configs failed to load (`configs = []` after the error toast): the field is shown, every query gives the empty state (FR-139-05). | None. | Request |
| FR-139-02 | Matching: the query is split on whitespace into words; a setting matches when every word occurs as a substring in at least one of: config `key`, translated label (`tDoc`), translated help text (`tDetails`), translated category name (`tCatName`). Query and texts are compared case- and diacritic-insensitively (lower-cased, Unicode NFD, combining marks removed); HTML tags in labels and help texts are removed before matching. | `frame time` matches "Show the current time" in Frame; `galerie` matches "Galérie"; `mod_frame` matches by key in any locale. | Whitespace-only query = no words = not searching (FR-139-06). Words of punctuation match literally. | — | None. | Request |
| FR-139-03 | While the query has at least one word, the page shows the matching settings grouped by category, in the order of the loaded configs (categories, then settings), each category as a `Fieldset` with `tCatName` as legend and its settings rendered by `ConfigGroup` (all field types, Old settings style, reset, required-key dimming and highlight across categories via `allConfigs`). The results replace the sidebar and the tab content (on the All settings tab, the All settings view) and use the full width; the route does not change. | Matches listed and editable. | — | — | None. | Request, Q-139-03 |
| FR-139-04 | Results use the visibility rule of the tab views, taken from one shared function (DO-139-02): `email` never shown, `version` only with Old settings style. A category appears only when at least one of its matches is shown. Matching expert settings are shown even while Expert Mode is off: greyed out and not editable, as rows whose required keys are off are today (`opacity-50 pointer-events-none`), with the expert icon; turning Expert Mode on (also while searching) shows them normal and editable. A row whose required keys are off stays greyed out either way. The tab views keep hiding expert settings while Expert Mode is off. | Shown rows only; expert matches greyed out until Expert Mode is on. | — | — | None. | Request, Q-139-01 |
| FR-139-05 | No shown match: the results area shows only an empty state (`UEmpty`, `icon="lucide:search-x"`, title `settings.search.no_results`, as in `SearchPanel.vue`), announced to screen readers (`role="status"`). | — | Query without matches → empty state, no category legend. | Configs failed to load → empty state. | None. | Request |
| FR-139-06 | Clearing the query (deleting the text, or Escape while the field is not empty) shows the view that was open before the search, on the same tab (the route never changed). Escape on an empty field does nothing. | Tab view back. | Whitespace-only text counts as cleared. | — | None. | Request, Q-139-03 |
| FR-139-07 | Edits in the results go to the page's `modified` list: the Save bar appears, Save stores them as today, then the configs reload and the results are recomputed with the query kept. While the query changes, result rows stay mounted: when a search starts, every category is mounted once and non-matching rows and categories are hidden with `v-show`, so a field keeps an edit on screen while the query is narrowed and widened again. Leaving the search mounts the tab view again, as a tab switch does today (N6). | Edit, Save, toast, results refreshed. | — | Save fails: error toast as today, query and pending edits kept. | None. | Request, Q-139-04 |
| FR-139-08 | The query is page state only and is not reflected in the URL: typing never changes the route, and reloading or leaving the page clears the query. | Route unchanged while typing. | — | — | None. | Q-139-02 |
| FR-139-09 | While searching, the toolbar is expanded on every tab (also General and Custom CSS & JS, where it is collapsed today) so Old settings style and the Save bar apply to the results. The Expert Mode switch stays enabled while searching on every tab (`hasExperts` true); turning it on makes greyed-out expert matches normal and editable (FR-139-04). | Toolbar visible above the results, Expert Mode switch enabled. | — | — | None. | Request, Q-139-01 |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-139-01 | v8 only, client-side only: no file outside `resources/js/v8/`, `resources/js/tests/v8/`, `lang/*/settings.php` and this feature's docs changes; no new dependency. | Scope (N1, N2). | Diff review. | `SettingsService.getAll` (unchanged). | Request, AGENTS.md (dependencies) |
| NFR-139-02 | Filtering runs synchronously on each input, without debounce, over the loaded configs. Because result rows stay mounted (FR-139-07), changing the query after the first word does not mount or unmount field components. | Responsiveness. | Vitest (mount count stable while the query changes); manual check in the browser. | — | Request, Q-139-04 |
| NFR-139-03 | Accessible: the field has an accessible name, is reachable with Tab, Escape clears it, the empty state is announced; layout correct in RTL locales and at 390 px width. | Accessibility. | Vitest for name and Escape; browser pass (desktop, 390 px, `ar` or `fa`). | Nuxt UI `UInput`, `UEmpty`. | Coding conventions |
| NFR-139-04 | The matching rule and the visibility rule are pure TypeScript in `resources/js/v8/utils/settingsSearch.ts`, tested first in `resources/js/tests/v8/utils/settingsSearch.test.ts` (path mirrors the module, import through `@/`). | G3, test-first. | `vp test` green; each S-139 branch of the helper has a case. | Vitest (`vite.config.ts` `test.include`). | Coding conventions, AGENTS.md |
| NFR-139-05 | New strings in `lang/en/settings.php`, copied with the English text into the 25 other `lang/<locale>/settings.php`. | i18n. | `php artisan test --filter=LangTest`. | — | translating-lychee.md |

## UI / Interaction Mock-ups

Idle, General tab (UI-139-01). The toolbar is collapsed on this tab today and stays so while the field is empty:

```
+------------------------------------------------------------------------------+
| ☰  Settings                                                                  |
+------------------------------------------------------------------------------+
|  ┌────────────────────────────────────────────────────────────────────────┐  |
|  │ 🔍 Search settings…                                                    │  |  ← new, every tab
|  └────────────────────────────────────────────────────────────────────────┘  |
|  ┌──────────────┐  ┌──────────────────────────────────────────────────────┐  |
|  │[ General    ]│  │  (General tab content, unchanged)                    │  |
|  │ ── SYSTEM ── │  │                                                      │  |
|  │ Basics       │  │                                                      │  |
|  │ Gallery  …   │  │                                                      │  |
|  └──────────────┘  └──────────────────────────────────────────────────────┘  |
+------------------------------------------------------------------------------+
```

Searching, desktop (UI-139-02):

```
+------------------------------------------------------------------------------+
| ☰  Settings                                                                  |
+------------------------------------------------------------------------------+
|  ┌────────────────────────────────────────────────────────────────────────┐  |
|  │ 🔍 frame time                                                          │  |  ⌫ / Esc → back to General
|  └────────────────────────────────────────────────────────────────────────┘  |
|      Expert Mode ( ○ ) 🎓                                            [✎]     |  ← toolbar expanded, switch enabled
|  ┌─ Frame ────────────────────────────────────────────────────────────────┐  |
|  │     Show the current time                                     [ ○ ]    │  |
|  │     Override it on one device by adding ?clock_time_enabled=1 …        │  |
|  │     Time format                                           [ 24h  ▾ ]   │  |
|  │     Position of the time and date                  [ bottom right ▾ ]  │  |
|  │     Background colour of the time and date                [ ■ ]        │  |
|  │     Background opacity of the time and date (%)    [=====|-----]  50   │  |
|  │     Opacity of the time and date (%)               [==========|] 100   │  |
|  └────────────────────────────────────────────────────────────────────────┘  |
|   (sidebar and tab content hidden while searching; route unchanged)          |
+------------------------------------------------------------------------------+

  "frame" matches the category name and the help texts, "time" the labels.
  ░░ Rows are dimmed while mod_frame_enabled is off, as in the tab view;
     hovering one highlights "Enable Mod Frame" when it is in the results.
  🎓 in front of a row marks an expert setting: with Expert Mode off it is
     listed greyed out and not editable; turning the switch on makes it normal.
```

Searching, narrow width (390 px) with a pending edit (UI-139-04):

```
+--------------------------------------+
| ☰  Settings                          |
+--------------------------------------+
|  For a better experience on this     |
|  page, we recommend you use a        |
|  larger screen.        (as today)    |
| ┌──────────────────────────────────┐ |
| │ 🔍 watermark                     │ |
| └──────────────────────────────────┘ |
| ┌──────────────────────────┬───────┐ |
| │ ⚠ Some settings changed. │ Save  │ |  ← sticky Save bar, as today
| └──────────────────────────┴───────┘ |
| ┌─ Watermarker ────────────────────┐ |
| │ Enable watermarking of   [ ● ] ↺ │ |  ← edited, reset icon
| │ photos                           │ |
| │ Watermark position [ center ▾ ]  │ |
| │ …                                │ |
| └──────────────────────────────────┘ |
+--------------------------------------+
```

No match (UI-139-03):

```
+--------------------------------------+
| ┌──────────────────────────────────┐ |
| │ 🔍 xyzzy                         │ |
| └──────────────────────────────────┘ |
|                                      |
|           ( search-x icon )          |
|     No setting matches your search.  |  ← role="status"
|                                      |
+--------------------------------------+
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-139-01 | One word matching a label → only matching settings, grouped by category, in loaded order. |
| S-139-02 | Several words → a setting matches only if every word occurs in one of key, label, help text, category name (words may hit different fields). |
| S-139-03 | Case and diacritics ignored (`GALERIE` = `galérie`); scripts without case (`ja`, `zh_CN`) match by plain substring. |
| S-139-04 | A key fragment (`mod_frame`) matches in any locale. |
| S-139-05 | Text inside HTML tags of help texts (`class`, `pi-exclamation-triangle`) does not match; text between tags does. |
| S-139-06 | No match → empty state only, announced. |
| S-139-07 | Whitespace-only query → tab view, no empty state. |
| S-139-08 | Escape with text → query cleared, previous tab view back; Escape on an empty field → nothing. |
| S-139-09 | Edit in the results → Save bar; Save → stored, query kept, results recomputed; Save failure → toast, edit kept. |
| S-139-10 | A setting whose required key lives in another category is dimmed in the results and hovering highlights the required setting when it is shown. |
| S-139-11 | `email` never in the results; `version` only with Old settings style; a category whose only matches are hidden does not appear. |
| S-139-12 | Expert setting matched with Expert Mode off → listed greyed out (not editable) with the expert icon; the Expert Mode switch is enabled while searching; turning it on makes the row normal and editable, unless its required keys are off. |
| S-139-13 | Typing never changes the route; reloading or leaving the page clears the query. |
| S-139-14 | Narrowing then widening the query keeps a pending edit visible in its field (rows stay mounted, hidden with `v-show`). |
| S-139-15 | Toolbar expanded while searching on General and Custom CSS & JS; collapsed again after clearing. |

## Test Strategy
Failing tests are written before each increment's code (see [tasks.md](tasks.md)).
- **Models / Actions:** none.
- **REST API (v2/v3):** none (no API change).
- **Artisan commands:** none.
- **Frontend (v8):** `resources/js/tests/v8/utils/settingsSearch.test.ts` for S-139-01 … 07, S-139-11, S-139-12 (pure helper); `resources/js/tests/v8/components/settings/ConfigGroup.test.ts` for the shared visibility rule, greyed-out expert rows and the visible-keys prop (S-139-11, S-139-12, S-139-14); `resources/js/tests/v8/components/settings/SettingsSearchResults.test.ts` for grouping, empty state and edit events (S-139-06, S-139-09, S-139-10); `resources/js/tests/v8/views/admin/Settings.test.ts` (shallow mount, `SettingsService` mocked) for the field, Escape, clearing, the route and the toolbar (S-139-07, S-139-08, S-139-09, S-139-12, S-139-13, S-139-15). v7: none (unchanged).
- **Strings:** `php artisan test --filter=LangTest`.
- **Manual:** browser pass at desktop and 390 px width, one RTL locale.
- **Docs/Contracts:** no generated TypeScript type changes.

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-139-01 | `settingsSearch.ts`: `searchTerms(query): string[]` (normalised words, empty for whitespace); `normaliseSearchText(text): string` (tags removed, NFD, marks removed, lower case); `filterConfigCategories(categories, terms, texts, isShown): ConfigCategoryResource[]` (categories in order, each with its matching shown configs, empty categories dropped). `texts` is `{ tDoc, tDetails, tCatName }` from `useTranslation`, passed in so the helper stays pure. | v8 utils |
| DO-139-02 | `isSettingShown(config, { isOldStyle, isExpertShown }): boolean`, moved out of `ConfigGroup.show()` and used by `ConfigGroup` and the search (the results pass `isExpertShown: true`). In the results, `ConfigGroup` greys out expert rows while Expert Mode is off (optional prop `dimExperts`) and hides rows outside an optional `visibleKeys` set with `v-show` (FR-139-07). | v8 utils, `ConfigGroup.vue` |
| DO-139-03 | Strings `settings.search.placeholder` ("Search settings…"), `settings.search.no_results` ("No setting matches your search."). | `lang/*/settings.php` |

### API Routes / Services
None. `SettingsService.getAll()` and `setConfigs()` are used as today.

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-139-01 | Idle | Empty field: the page as today, plus the field. |
| UI-139-02 | Results | At least one word with shown matches: grouped results (FR-139-03). |
| UI-139-03 | No results | At least one word, nothing shown: empty state (FR-139-05). |
| UI-139-04 | Results with pending edit | Edit in the results: Save bar above the results (FR-139-07). |

## Telemetry & Observability
None: the v8 frontend emits no telemetry, and the feature makes no request.

## Documentation Deliverables
- Roadmap: Active Features row when implementation starts, Completed row when done.
- Knowledge map: one line under the v8 settings components for `settingsSearch.ts` and the results component.
- No ADR, no how-to (the field explains itself).

## Fixtures & Sample Data
None: Vitest builds small `ConfigCategoryResource` objects inline.

## Spec DSL

```
domain_objects:
  - id: DO-139-01
    name: settingsSearch
    path: resources/js/v8/utils/settingsSearch.ts
    functions: [searchTerms, normaliseSearchText, filterConfigCategories]
  - id: DO-139-02
    name: isSettingShown
    inputs: [config, isOldStyle, isExpertShown]
  - id: DO-139-03
    strings: [settings.search.placeholder, settings.search.no_results]
routes: []
cli_commands: []
telemetry_events: []
fixtures: []
ui_states:
  - { id: UI-139-01, description: Idle }
  - { id: UI-139-02, description: Results }
  - { id: UI-139-03, description: No results }
  - { id: UI-139-04, description: Results with pending edit }
open_questions: []
resolved_questions: [Q-139-01, Q-139-02, Q-139-03, Q-139-04]
```

## Appendix
- Written following [AGENTS.md](../../../../../AGENTS.md) and the two-PR SDD workflow in [Contribute.md](../../../../Contribute.md): this is the specification PR; implementation follows once the open questions are answered.
- The prototype was built and tested as a `custom.js` on one instance before this spec was written.
- Files read for this spec: `Settings.vue`, `ConfigGroup.vue`, `AllSettings.vue`, `ConfirmSave.vue`, `forms/settings/*Field.vue`, `useTranslation.ts`, `SearchPanel.vue`, `SpotlightSearch.vue`, `SettingsController::getAll()`, `ConfigResource`, `lang/en/all_settings.php`, `lang/en/settings.php`.
- Labels and help texts carry HTML (`<code>`, `<br>`, `<i class="pi …">`); no `all_settings.php` of any locale contains HTML entities, so removing tags is enough.
