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

Layers: v8 frontend only. One pure helper (`resources/js/v8/utils/settingsSearch.ts`) with Vitest tests, one results component, small changes to `Settings.vue` (including the props it passes to `ConfirmSave.vue`, which itself stays unchanged) and `ConfigGroup.vue`, the start value of the eleven settings fields in `resources/js/v8/components/forms/settings/` (all but `ResetField.vue`, FR-139-10), the narrow layout of `SliderField` and `ZipSliderField` (FR-139-11), a reset action and a two-line layout below `sm` in `PasswordField`, a native button in `ResetField` and `PasswordField` for password configs in Old settings style too (FR-139-12), Custom CSS & JS kept mounted while searching (FR-139-13), `General.vue` showing and writing pending values (FR-139-14), the view changing only when no write of the page is queued or open (FR-139-15), reloads that never overlap and keep the configs on screen when they fail (FR-139-16), one rule for what a write leaves pending (FR-139-17), one config write at a time, each after the reload of the one before (FR-139-18), two strings in `lang/<locale>/settings.php`. No API, backend, migration or dependency change; no ADR (no module boundary, persistence or API is touched).

A working prototype exists as an instance-level `custom.js` (Settings › Custom CSS & JS): it inserts a field above the page, switches to All settings and hides DOM rows that do not contain every word. This spec does the same job in Vue without DOM manipulation. Decisions taken with the request (v8 only, client-side, field placement, matching rule, helper with tests first, strings) are normative below. Q-139-01 … Q-139-04 are resolved (contributor 2026-12-25) and folded in below; review feedback on the spec PR the same day tightened FR-139-03, FR-139-04 and FR-139-07 and widened the outcome of Q-139-04 (FR-139-10); a second review round extended FR-139-10 to config reloads and added FR-139-11 and FR-139-12; a third added FR-139-13 and extended FR-139-12 to Old settings style; a fourth added FR-139-14 and narrowed FR-139-13 to Custom CSS & JS; a fifth added FR-139-15 so that a search never interrupts General's requests; a sixth extended that wait to the configs reload and added FR-139-16; a seventh added the Save request to the wait and FR-139-17; an eighth put every config write into one queue (FR-139-18) and applied FR-139-17 to all of them; a review before publishing made each write wait for the reload of the one before, so reloads never overlap (FR-139-16), and closed further gaps. The questions' history is in [open-questions.md](open-questions.md); each review round is logged in the Intent Log of [plan.md](plan.md).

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

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-139-01 | A search field at the top of the Settings page, below the header and above the toolbar (`ConfirmSave`), on every tab (General, categories, Custom CSS & JS, All settings): Nuxt UI `UInput`, `type="search"`, `icon="lucide:search"`, full width, placeholder and accessible name `settings.search.placeholder`. Shown once the first load of the configs has settled, as the page content today. | Field visible on every tab. | — | The first load fails (`configs = []` after the error toast, as today): the field is shown, every query gives the empty state (FR-139-05, S-139-33). A later reload that fails keeps the configs (FR-139-16). | None. | Request |
| FR-139-02 | Matching: the query is split on whitespace into words; a setting matches when every word occurs as a substring in at least one of: config `key`, translated label (`tDoc`), translated help text (`tDetails`), translated category name (`tCatName`). Query and texts are compared case- and diacritic-insensitively (lower-cased, Unicode NFD, combining marks removed, Greek final `ς` mapped to `σ`, since lower-casing turns a word-final `Σ` into `ς`, and Turkish dotless `ı` mapped to `i`, since lower-casing turns `I` into `i`); HTML tags in labels and help texts are removed before matching. NFD also splits the voicing marks off Japanese kana (`が` → `か` + mark) and Hangul syllables into their letters, so kana with and without voicing marks match each other and a Korean word is found from part of a syllable; accepted (more matches, never fewer). | `frame time` matches "Show the current time" in Frame; `galerie` matches "Galérie"; `mod_frame` matches by key in any locale. | Whitespace-only query = no words = not searching (FR-139-06). Words of punctuation match literally (S-139-34). | — | None. | Request |
| FR-139-03 | Once the query has at least one word, the page shows the results view ("searching" in this spec means that this view is shown; it opens and closes only when the page is idle, FR-139-15): the matching settings grouped by category, in the order of the loaded configs (categories, then settings), each category as a `Fieldset` with `tCatName` as legend and its settings rendered by `ConfigGroup` (all field types, Old settings style, reset, required-key dimming across categories via `allConfigs`, and the hover highlight of a required setting in another category through one hover state shared by all result groups, DO-139-02). The results replace the sidebar and the tab content (on the All settings tab, the All settings view) and use the full width; the route does not change. While shown, the results follow the query as typed; once the query has no word left, they keep the matches of the last query that had one until the view closes (FR-139-06). Custom CSS & JS stays mounted while hidden; every other tab content is unmounted (FR-139-13). | Matches listed and editable at every width (slider-type fields below `sm`: FR-139-11). | — | — | None. | Request, Q-139-03 |
| FR-139-04 | Results use the visibility rule of the tab views, taken from one shared function (DO-139-02): `email` never shown, `version` only with Old settings style. A category appears only when at least one of its matches is shown. Matching expert settings are shown even while Expert Mode is off, locked: greyed out with the expert icon like rows whose required keys are off (`opacity-50 pointer-events-none`), and with their controls inside a native `<fieldset disabled>`, because `pointer-events-none` blocks only the pointer. A locked row's controls can therefore not be focused or changed by keyboard either (links in its help text, such as those of the expert `date_format_*` settings, stay reachable, as a disabled `fieldset` does not disable links; they only lead to documentation), assistive technology announces them as unavailable, and label and help text stay readable; next to the expert icon of a locked row, visually hidden text (`sr-only`, outside any `aria-hidden` element) reads `settings.all.expert_settings` ("Expert Mode"), so the reason is announced too (an `aria-label` on `UIcon` would not be: Iconify renders the icon with `aria-hidden="true"`). The `fieldset` of a row that is not locked gets `role="none"`, so the rows of the tab views do not become unnamed groups. `inert` is not used: it would remove the row from the accessibility tree. Turning Expert Mode on (also while searching) unlocks them: normal and editable. A row whose required keys are off stays greyed out either way (pointer dimming as today). The tab views keep hiding expert settings while Expert Mode is off. | Shown rows only; expert matches locked until Expert Mode is on. | Keyboard: Tab skips the controls of a locked row (S-139-17). | — | None. | Request, Q-139-01, review feedback |
| FR-139-05 | No shown match: the results area shows only an empty state (`UEmpty`, `icon="lucide:search-x"`, title `settings.search.no_results`, as in `SearchPanel.vue`), announced to screen readers through one live region: a visually hidden (`sr-only`) element with `role="status"` next to the search field, mounted with it (FR-139-01), empty unless the results view is shown with no match, then holding `settings.search.no_results` (a live region inserted together with its text is often not announced, so it is not part of the results). | — | Query without matches → empty state, no category legend. | The first load failed → empty state (S-139-33). | None. | Request |
| FR-139-06 | Clearing the query (deleting the text, or Escape pressed in the search field while it is not empty: a `keydown` handler on the input, so Escape in a result's control, such as closing a select, leaves the query alone; an Escape with `isComposing` ends an input method composition and is left to it, as in `blurOnEscape` in `resources/js/v8/utils/comments.ts`) shows the tab of the current route: the search never changes the route, so this is the tab open before it, unless browser history changed the route meanwhile (FR-139-13). Escape on an empty field does nothing. The switch back waits until the page is idle (FR-139-15). | Tab view back. | Whitespace-only text counts as cleared. | — | None. | Request, Q-139-03 |
| FR-139-07 | Edits in the results go to the page's `modified` list: the Save bar appears, Save stores them as today (through the write queue, FR-139-17, FR-139-18), then the configs reload and the results are recomputed with the query kept. While the query changes, result rows stay mounted: when a search starts, every category is mounted once and non-matching rows and categories are hidden with `v-show`, so a field keeps an edit on screen while the query is narrowed and widened again. Entering the search mounts the result fields and leaving it mounts General, a category tab or All settings again, as a tab switch does (Custom CSS & JS stays mounted, FR-139-13); those fields start from the pending value (FR-139-10), so what is on screen is what Save submits. | Edit, Save, toast, results refreshed. | Edit on a tab, then search: the result field shows the edit; clear: the tab field shows it (S-139-16). | Save fails: error toast as today, query and pending edits kept. The reload after a Save fails: error toast, the configs on screen stay (FR-139-16). | None. | Request, Q-139-04 |
| FR-139-08 | The query is page state only and is not reflected in the URL: typing never changes the route, and reloading or leaving the page clears the query. | Route unchanged while typing. | — | — | None. | Q-139-02 |
| FR-139-09 | While the results are shown (FR-139-03), the toolbar is expanded on every tab (also General and Custom CSS & JS, where it is collapsed today) so Old settings style and the Save bar apply to the results. The Expert Mode switch stays enabled while the results are shown, on every tab (`hasExperts` true); turning it on makes greyed-out expert matches normal and editable (FR-139-04). Toolbar and switch follow the shown view, not the query: while a query waits for the page to be idle (FR-139-15), they stay as on the tab. `ConfirmSave` also gets `areAllSettingsEnabled` false while the results are shown on the All settings tab, so its link back to General is hidden then, as on the other tabs; the toolbar keeps the start spacer that aligns it with the sidebar (`lg:w-3xs`), although the results use the full width; accepted, as `ConfirmSave` stays unchanged. While an edit is pending, `ConfirmSave` shows the Save bar in place of the toolbar, as on every tab today, so the switch is hidden until the edit is saved or reset; this is accepted, not changed. | Toolbar visible above the results, Expert Mode switch enabled. | — | — | None. | Request, Q-139-01 |
| FR-139-10 | Every settings field on the Settings page (rendered by `ConfigGroup` in a tab, in All settings or in the results, or by `General.vue`) starts from the pending value of its key in `modified` when there is one, else from the saved value, through a lookup that `Settings.vue` provides from `modified` (DO-139-04). This holds for every mount (entering or leaving the search, switching tabs) and for every configs reload while an edit is pending: a save from General reloads the configs, and `load()` replaces `configs` but keeps `modified`, also when a query was typed before that reload returns (the results then open on the reloaded configs, FR-139-15); the field's `config` watcher therefore takes the same lookup (DO-139-04). The field differs from the saved value, so its reset action shows (for `PasswordField` see FR-139-12); reset returns to the saved value and drops the pending edit, as today. Fields on other admin pages (`NsfwConfig.vue`, which saves at once, and `LandingConfig.vue`, which keeps its own draft until its own save) get no lookup and start from the saved value as today; General's own controls follow FR-139-14. | Remounted field shows the pending edit and its reset action. | Password field: a pending new password is shown (masked), a pending clear is shown as cleared. Configs reload with an edit pending: the field keeps showing the edit, which is what Save submits (S-139-19). | — | None. | Q-139-04 (revised after review feedback) |
| FR-139-11 | Slider-type fields are visible and usable at every width: `SliderField` (generic `a\|b\|c` types) and `ZipSliderField` (`zip_deflate_level`) show their label at every width; from `sm` up their button group stays as today, below `sm` a `USelectMenu` with the same options and the same value takes its place (as in `SelectField`, labelled by the setting's label). `SliderField`'s help text keeps today's `hidden sm:block`, as in `NumberField` and `ColorField`; `ZipSliderField` shows no help text today and gets none, so a search that matches only its help text (`store`) shows the row by its label alone, as a help text hidden below `sm` does for other fields; accepted. The tab views get the same change, since they hide these rows below `sm` today too. | At 390 px, a search for `zip_deflate_level` (Expert Mode on) shows its label and a select; choosing a level adds the edit (Save bar). | — | — | None. | Review feedback |
| FR-139-12 | `PasswordField` gets a reset action: while a new password is typed or a clear is pending, it shows the shared reset icon (`ResetField`); using it empties the input, cancels the clear, emits `reset` (the entry leaves `modified`) and shows the `Set`/`Not set` badge from `is_set` again. The saved password is neither needed nor shown (it never reaches the client, ADR-074-03). `ResetField` renders its icon inside a native `<button type="button">` named by `settings.all.reset_tooltip`, so this reset, and that of every other field using `ResetField`, works by keyboard too (inside a locked row it is disabled with the rest, FR-139-04). Old settings style: `ConfigGroup` renders `OldField`, a plain text input, for every config today, password configs included, so a typed password shows in clear text, and typing then erasing one leaves an empty pending value that Save stores as a clear, while `OldField` offers no reset because the saved value is empty on the client too. `ConfigGroup` therefore renders `PasswordField` for password configs in Old settings style as well, as ADR-074-03 already describes: masked input, badge, Clear, this reset, and erasing typed text cancels the change. Below `sm`, the label and the controls (badge, reset, input, Clear) each take the full width, on two lines, so the input keeps room at 390 px with the reset action added; from `sm` up they stay side by side at half width each, as today (`w-full sm:w-1/2`). The tab views get the same change. | Clear, then reset: badge `Set`, no pending entry, Save bar gone when nothing else is pending. | Typed password, then reset: input empty, entry removed; emptying the input still cancels a typed password, as today, also in Old settings style; Save then leaves the stored password unchanged (S-139-22). | — | None. | Review feedback |
| FR-139-13 | While searching, the Custom CSS & JS tab content stays mounted, hidden with `v-show`: its editors hold unsaved CSS and JS in local state, and these are files, not configs, so they never reach `modified` or the results. Clearing the query shows them unchanged, without loading the files again, and a Save or configs reload in the meantime leaves them alone (`CssJs` takes no props and reads no configs); `CssJs.vue` has no element ids, so the hidden copy duplicates nothing. Every other tab content (General, a category, All settings) is unmounted while searching and mounted again afterwards; all of its unsaved values live in `modified` (FR-139-14) and come back through the lookup (FR-139-10). A tab switch, or a route change while searching (browser history), still unmounts Custom CSS & JS as every tab switch does today, so unsaved CSS or JS is lost there as before; input that is not yet a value is not kept either: an incomplete hex colour typed into `ColorField`, and a colour picked less than 300 ms before the field unmounts (`ColorField` emits a picker change after a 300 ms debounce; Vue does not deliver events of an unmounted component, so that change never becomes pending, the results show the stored colour and Save sends nothing for it, S-139-27). | Type CSS, search, clear the query: the typed CSS is still there and the files were not loaded again (S-139-21). | — | — | None. | Review feedback |
| FR-139-14 | One value per key on the whole page: `modified` holds every unsaved config value, and every control that shows a config value shows the pending value first, General's controls included. `General.vue` keeps saving at once and changes in four points: (1) its field components get the lookup like every field (FR-139-10), and its own controls bound to configs (the `nsfw_visible`, `enable_se_preview` and `disable_se_call_for_actions` switches, the Dropbox key and licence key inputs) read it too when General loads or reloads, so an edit made in the results or on another tab shows in General; (2) the Dropbox key and licence key inputs keep no local draft: typing emits `filled` into `modified` (the Save bar appears, as for any field, and Save stores the text like any pending edit), and typing the saved text back emits `reset`; (3) General keeps saving at once (a field, a switch, Set key) and registering (Register), but sends none of these requests itself: it hands each write to the page's write queue (DO-139-05) with the key, the value and the request (`setConfigs`, or `MaintenanceService.register` for Register); the page sends it in turn (FR-139-18), applies the outcome rule of FR-139-17 and reloads the configs, so nothing depends on General staying mounted. When a key with a pending edit is written, that edit becomes the written value at once. Register first makes the attempted key the pending edit of `license_key`, also when it equals the stored key: the server stores the key before checking it and clears it when the check fails (`RegisterController`), so after a Register answered with `success: false` the stored key is empty, and after a failed request it is the old or the attempted key, depending on where it failed; in each case the attempted key stays pending and the input shows it with the error message; after a successful one the entry is removed (FR-139-17). After a failed write of a key without a pending edit, the reload shows the stored value again (the error overlay reports a failure the server answered; a request that gets no answer fails without a message, as a General save does today); a key that had one keeps the written value pending, so Save can store it. General keeps only its own effects: the success toast, the language and dark-mode switches, and for Register the SE flags in the store and the error message below the licence input (feedback for that attempt: it goes when the key is edited or General is unmounted, as on a tab switch today). A licence key that failed Register stays pending, and Save would store it unverified: the server already accepts `license_key` from every admin who may edit settings (Register stores it before the check, and `setConfigs` guards only `owner_id`), so this adds a path in the UI, not a right; (4) a `reset` in General is forwarded to the page and removes the pending edit, as in `ConfigGroup`, without a request (FR-139-10), with one exception: a `reset` from one of General's field components while a General write of the same key is queued or open (General keeps the keys of its writes that have not settled, as local state: after a tab switch and back during such a write the set starts empty, so a reset then is forwarded and the earlier write still stores its value; accepted) is a write of the field's loaded value through the queue, with the same handler as a change, as the earlier write would otherwise store a value the field no longer shows (a switch toggled back before the reload of its first save); a pending edit of the key becomes that value and is removed when the write succeeds, and the field shows each reload's value in turn, ending on the stored one. So an unchanged value is never written just to drop an edit, which matters because the server starts its bucket jobs for some keys (`sorting_photos_col`, `sorting_albums_col`) whenever they are written. With nothing unsaved left outside `modified`, General is unmounted while searching (FR-139-13; never while one of its writes is pending, FR-139-15), and no reload replaces a typed value: it is pending, so the lookup shows it again, or Save has just stored it. Old settings style switches only `ConfigGroup` rows (FR-139-12); General and Custom CSS & JS look and behave the same in both styles. | Edit `dropbox_key` in the results, clear the query: General shows that value and Save submits it (S-139-23). Type a Dropbox key in General, search, save a result: the key is saved too and General shows it after clearing (S-139-24). | Change a key in General while it has a pending edit: the pending edit becomes the new value and is written at once; after success the next Save does not send it. Turn a General switch on and off again before the first reload: both writes go in turn and the loaded value is stored (S-139-25). | A write from General fails: a key without a pending edit shows the stored value again after the reload, a key with one keeps the new value pending; Set key or Register keeps the typed key pending, Register with its error message; a reset of the input drops it (S-139-25). Save fails: every pending value stays, General's included. | None. | Review feedback |
| FR-139-15 | The view never changes on unfinished work: the page switches between the tab content and the results (opening them on a query with a word, FR-139-03, closing them when the query is cleared, FR-139-06) only when the page is idle, that is when no write is queued or open (FR-139-18; a write stays open until the reload after it has settled, FR-139-16); until then the current view stays and the query stays in the field as typed. Whichever view appears is therefore mounted from the configs of the last reload (FR-139-16). A reload alone never changes the view: after a Save in the results (FR-139-07) they stay on screen, and if the query is cleared during that Save or its reload, General or the tab appears once the reload has settled, with the saved values. Since General's writes are queued, General stays mounted until they have settled, so Register's error message shows unless a query is already waiting (it is feedback for that attempt and is not kept across the switch, FR-139-14 (3)); a tab switch or route change during a write does not affect its outcome, which the page applies. The page's writes and reloads are its only requests that write or load configs. The others never hold the view, as they change no config value and nothing they load is lost by switching it: `ConfirmSave`'s `init` (defaults for Old settings style and Expert Mode, written to the store, which the results follow), the Custom CSS & JS requests (`getCss`, `getJs`, `setCss`, `setJs`: files, and `CssJs` stays mounted while searching, FR-139-13), `SelectLang`'s `getLanguages` (the option list, fetched by each mounted language field as today) and the language file General loads after a language save (labels and matching follow the active locale, FR-139-02). Components outside the page write configs on their own, as today: Spotlight, mounted for the whole app (`App.vue`), switches the language (`useLanguageSwitcher`) and the theme (`useDarkMode`) with `setConfigs`. These writes are not queued and reload nothing, so the page shows them after its next reload, and a pending edit of the same key overwrites them on Save; this is accepted. | Toggle a General switch and type a query at once: the results open after the write and the reload that follows it, and show the stored value (S-139-26, S-139-28). | — | Register fails while a query waits: the results show the typed key as a pending edit (S-139-26). A write that never settles keeps the current view (FR-139-18). The reload after a write fails: error toast, the configs on screen stay (FR-139-16), and the view then follows the query (S-139-29). | None. | Review feedback |
| FR-139-16 | Configs reloads never overlap: after the first load (FR-139-01), `Settings.vue` reloads only as the last step of a write's turn (FR-139-18), and the next write is sent only after that reload has settled. The configs on screen are therefore those of the last reload and do not change while a write is open, so the loaded value a write notes (FR-139-17) is the one its fields return to on reset. A reload that fails shows the error toast and keeps the configs on screen; they can then be older than what is stored until the next reload (after the next write, or when the page is opened again): a field that write saved shows the saved value with a reset icon, as its loaded value is the old one, and its reset shows the old value and sends nothing; accepted. Only a failed first load sets `configs = []`, as today (FR-139-01). | Save in the results with `getAll` deferred: results and query stay, the fields show the saved values once it resolves (S-139-29), and a second Save is sent only after that (S-139-31). | — | The reload after a write fails: error toast, the configs and the pending edits stay, the view follows the query (S-139-29). | None. | Review feedback |
| FR-139-17 | Every config write (FR-139-18) settles `modified` by one rule. When it is sent, the page notes which of its keys have a pending edit and the loaded value of each (the value in the configs, which a field returns to on reset; the configs do not change while the write is open, as no reload runs then, FR-139-16). When it succeeds, for each of those keys: an entry still equal to the written value is removed (that value is now stored); an entry with another value stays pending (edited while the write was open); a key without an entry any more was reset while the write was open, so its field shows the noted value, and the page records that value as the key's pending edit, as the stored value has just changed. Keys whose loaded value the page does not know are the exception to the last case, and the written value stays stored: password configs (`ConfigResource` sends `''`) and `license_key` for an admin who is not the owner (`getAll` leaves it out). Keys without a pending edit when sent are left alone; so a key reset while a write of it is still queued, before it is sent, cancels nothing: the written value is stored and shown after the reload (General writes the loaded value instead for its fields while it stays mounted, FR-139-14 (4); otherwise this is accepted). When the write fails, `modified` is left as it is. Save from the Save bar is the write of a snapshot of `modified` taken when it is sent (FR-139-18); the dark-mode switch that Save applies today takes its value from that snapshot. This applies on every tab, in the results and in All settings. | Edit a setting while Save is open: it is still pending afterwards and the next Save sends it (S-139-30). A boolean stored as `0`, changed to `1`, Save clicked, toggled back to `0` while Save is open: afterwards `0` is pending and the next Save stores it (S-139-32). | — | A write fails: every pending edit stays, those made while it was open included (S-139-30); a toggle back during a failed Save leaves nothing pending, as the stored value never changed (S-139-32). | None. | Review feedback |
| FR-139-18 | One config write at a time, in the order the admin made them: the writes of the Settings page (Save, General's saves and resets, Set key, Register) go through one queue in `Settings.vue` (DO-139-05). A write's turn is: send it, apply its outcome (FR-139-17), reload the configs and wait until that reload has settled (FR-139-16); every write, succeeded or failed, is followed by a reload, and the next write is sent only when the turn has ended. A Save clicked while another write is queued or open waits its turn and takes its snapshot then, so it sends the edits made in between, and nothing if none is left: a Save with nothing left is no write (no request, no reload, no toast; `SetConfigsRequest` would refuse an empty list); two Saves never overlap, and the server receives the writes in the order they were made, so the later value is the one stored. When a write of General is queued, a pending edit of its key becomes the written value at once, so a Save queued after it cannot send an older value (FR-139-14 (3)). Writes of components outside the page are not queued (FR-139-15). | Click Save, edit the same setting again and click Save once more while the first is open: the second is sent after the first and its reload have settled, and the newer value is stored (S-139-31). | — | A write fails: the next one is still sent in turn, after the reload. A write that never settles (requests have no timeout) holds every later write and the view (FR-139-15), without a message; this is accepted, as a hanging Save today also waits without a message. Leaving the page does not stop the queue: writes already queued still go out (a Save with the snapshot of the `modified` the page held), and a page opened again is not ordered against them, so its writes and its first load can overlap them; accepted. | None. | Review feedback |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-139-01 | v8 only, client-side only: no file outside `resources/js/v8/`, `resources/js/tests/v8/`, `lang/*/settings.php`, this feature's docs, the roadmap row (`docs/specs/4-architecture/roadmap.md`) and the knowledge map (`docs/specs/4-architecture/knowledge-map.md`) changes; no new dependency. | Scope (N1, N2). | Diff review. | `SettingsService.getAll` (unchanged). | Request, AGENTS.md (dependencies) |
| NFR-139-02 | Filtering runs synchronously on each input, without debounce, over the loaded configs. Because result rows stay mounted (FR-139-07), changing the query after the first word does not mount or unmount field components. | Responsiveness. | Vitest (mount count stable while the query changes); manual check in the browser. | — | Request, Q-139-04 |
| NFR-139-03 | Accessible: the field has an accessible name, is reachable with Tab, Escape in it clears it, the empty state is announced; the controls of a locked expert row are disabled (not focusable) and announced as unavailable, with the reason announced next to the expert icon (FR-139-04); reset actions that use `ResetField` work by keyboard (FR-139-12); layout correct in RTL locales and at 390 px width, where slider-type settings and password settings show a usable control (FR-139-11, FR-139-12). | Accessibility. | Vitest for name, Escape, locked rows, reset button and narrow slider markup; browser pass (desktop, 390 px with `zip_deflate_level` and a generic slider setting, `ar` or `fa`, keyboard through a locked row and a password reset). | Nuxt UI `UInput`, `UEmpty`. | Coding conventions |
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
     listed greyed out and its controls are disabled (mouse and keyboard);
     turning the switch on makes it normal.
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

Slider-type and password fields below `sm` (FR-139-11, FR-139-12):

```
| ┌─ Admin ──────────────────────────┐ |
| │ 🎓 Zip compression level.        │ |  ← label at every width
| │    [ 6                        ▾ ]│ |  ← select below sm; buttons from sm up
| └──────────────────────────────────┘ |
| ┌─ … ──────────────────────────────┐ |
| │ Password required to open the    │ |  ← below sm: label on its own line,
| │ gallery                          │ |     controls below it at full width
| │ [Set] ↺ [ New password ] [Clear] │ |  ← ↺ after typing or Clear: undo,
| └──────────────────────────────────┘ |     badge from is_set again
```

General tab with a pending value, after the search is cleared (FR-139-14):

```
| ┌──────────────────────────┬───────┐ |
| │ ⚠ Some settings changed. │ Save  │ |  ← key typed here or edited in the results
| └──────────────────────────┴───────┘ |
| ┌─ Dropbox ────────────────────────┐ |
| │ Dropbox API Key                  │ |
| │ [ ••••••••••• ] [Set Dropbox Key]│ |  ← shows the pending value; the button
| └──────────────────────────────────┘ |     saves at once and drops the pending edit
```

No match (UI-139-03):

```
+--------------------------------------+
| ┌──────────────────────────────────┐ |
| │ 🔍 xyzzy                         │ |
| └──────────────────────────────────┘ |
|                                      |
|           ( search-x icon )          |
|     No setting matches your search.  |  ← same text in the hidden role="status" region
|                                      |
+--------------------------------------+
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-139-01 | One word matching a label → only matching settings, grouped by category, in loaded order. |
| S-139-02 | Several words → a setting matches only if every word occurs in one of key, label, help text, category name (words may hit different fields). |
| S-139-03 | Case and diacritics ignored (`GALERIE` = `galérie`; Greek `ΡΥΘΜΙΣ` finds `Ρυθμίσεις`, Turkish `BAŞLIĞI` finds `başlığı`); Chinese (`zh_CN`) matches by plain substring; in Japanese, kana with and without voicing marks match each other (`か` finds `が`). |
| S-139-04 | A key fragment (`mod_frame`) matches in any locale. |
| S-139-05 | Text inside HTML tags of help texts (`class`, `pi-exclamation-triangle`) does not match; text between tags does. |
| S-139-06 | No match → empty state only, announced. |
| S-139-07 | Whitespace-only query → tab view, no empty state. |
| S-139-08 | Escape with text → query cleared, previous tab view back; Escape on an empty field → nothing. |
| S-139-09 | Edit in the results → Save bar; Save → stored, query kept, results recomputed; Save failure → toast, edit kept. |
| S-139-10 | A setting whose required key lives in another category is dimmed in the results; hovering it highlights the required setting in that other category's group when it is shown, and leaving the row clears the highlight (two groups, one shared hover state). |
| S-139-11 | `email` never in the results; `version` only with Old settings style; a category whose only matches are hidden does not appear. |
| S-139-12 | Expert setting matched with Expert Mode off → listed greyed out (not editable) with the expert icon; the Expert Mode switch is enabled while searching; turning it on makes the row normal and editable, unless its required keys are off. |
| S-139-13 | Typing never changes the route; reloading or leaving the page clears the query. |
| S-139-14 | Narrowing then widening the query keeps a pending edit visible in its field (rows stay mounted, hidden with `v-show`). |
| S-139-15 | Toolbar expanded while searching on General and Custom CSS & JS; collapsed again after clearing. |
| S-139-16 | A field mounted while its key has a pending edit (entering the search, leaving it, switching tabs) shows the pending value and its reset icon; reset shows the saved value and drops the edit; a key without a pending edit shows the saved value. |
| S-139-17 | Locked expert row (Expert Mode off): every input and button in it is disabled, so Tab skips its controls and keys change nothing (links in the help text stay reachable); label and help text stay readable and the expert icon is named "Expert Mode"; turning Expert Mode on enables the controls. |
| S-139-18 | At 390 px a slider-type match (`zip_deflate_level` with Expert Mode on, and a generic `a\|b\|c` setting) shows its label and a select with the same options and value; choosing one emits the edit (Save bar); from `sm` up the button group shows as today. |
| S-139-19 | Configs reload while an edit is pending (a save on the General tab → `load()`), also with a query typed before the reload returns (the results open once it has landed): every mounted field keeps showing the pending value, and Save submits exactly the value on screen. |
| S-139-20 | `PasswordField` with a typed new password or a pending clear shows the reset action; using it (mouse or keyboard) empties the input, restores the badge from `is_set` and drops the pending entry; the saved password is never requested or shown; below `sm` the controls sit on their own line under the label. |
| S-139-21 | Unsaved CSS or JS in the Custom CSS & JS tab is still there after typing a query and clearing it, and the files are not loaded again; General and a category tab are unmounted while searching (General's own element ids, such as `pp_dialog_nsfw_visible`, are not in the document, and a config-key id occurs only once, in the results) and mounted again after it. |
| S-139-22 | Old settings style, password config: the row shows `PasswordField` (masked input, badge, Clear); typing a new password and erasing it leaves no pending entry, and so do typing then reset and Clear then reset; a Save with another pending edit sends nothing for the password key, so the stored password stays unchanged. |
| S-139-23 | On the General tab, search `dropbox`, edit `dropbox_key` in the results, clear the query: General's Dropbox key input (in its collapsed Dropbox section, once opened) shows the pending value (one value per key) and Save submits exactly that value; the same holds for a General switch or field, such as `nsfw_visible` or `lang`. |
| S-139-24 | Type a Dropbox key (or a licence key) in General: it is a pending edit and the Save bar shows; search, edit a result and Save: both are stored, the configs reload, and after clearing the query General shows the stored key; if Save fails, both stay pending and General shows the typed key after clearing. |
| S-139-25 | A key with a pending edit is changed in General: the pending edit becomes the new value at once and is written in turn; when the write succeeds the entry leaves `modified`, the configs reload and the next Save does not send it; when it fails, the new value stays pending; a key without a pending edit whose write fails shows the stored value again after the reload; Set key success removes the typed key from `modified` (unless it was changed during the write), failure keeps it pending; Register makes the attempted key pending, also when it equals the stored key: success removes it, failure (an error or `success: false`) keeps it pending, shown in the input with the error message; a General switch stored as `0`, turned on and off again before the first reload: both writes go in turn and `0` is stored; a General field with a pending edit from the results and no write of its key open, reset in General: the edit is dropped and nothing is sent; a reset of the Dropbox key or licence key input removes its pending edit. |
| S-139-26 | On General, toggle a switch (or click Register) and type a query while the write is queued or open: General stays mounted and the results do not show yet; when the write and the reload after it have settled, the results open and show the stored value (or, after a failed Register, the typed key as a pending edit). |
| S-139-27 | Pick a colour in a category tab and type a query within 300 ms: the pick never becomes pending, the result shows the stored colour, and Save (with another edit) sends nothing for the colour key. |
| S-139-28 | On General, toggle a switch and type a query; the save resolves while `getAll` is still deferred: the results stay closed, General stays mounted and the toolbar stays collapsed; when `getAll` resolves, the results open and show the stored value. The same with a Save from the Save bar on any tab: a query typed while `setConfigs` is still open, and again while only the reload after it is open, opens the results only when both have settled. |
| S-139-29 | A Save in the results with `getAll` deferred: the results stay on screen with the query, and the fields show the saved values once the reload resolves; clearing the query before it resolves keeps the results, with the matches of the last query that had a word, until then, and the tab content that follows shows the saved values. The reload fails instead: error toast, the configs on screen and the pending edits stay, and the view then follows the query. |
| S-139-30 | With `setConfigs` deferred: edit setting A, click Save, then edit setting B and change A again. Save resolves: A's newer value and B stay pending, the Save bar stays, the reload follows; the next Save sends exactly A's newer value and B. With Save rejected instead: A's newer value and B stay pending. |
| S-139-31 | With `setConfigs` deferred: edit A to `1`, click Save, edit A to `2`, click Save again, toggle a General switch: the second Save is sent only after the first and the reload after it have settled and sends A = `2` alone, the General write after the second Save's reload; A = `2` and the switch are stored; if the first Save fails, the second still sends A = `2`. |
| S-139-32 | A boolean stored as `0`: change it to `1`, click Save, toggle it back to `0` while Save is open. Save succeeds: `0` is pending (Save bar, reset icon) and the next Save stores it; Save fails: nothing is pending and `0` is shown. A new password typed, Save clicked, the field reset while Save is open: the typed password is stored and nothing is pending; the same for `license_key` typed in General by an admin who is not the owner and emptied while Save is open. |
| S-139-33 | The first load of the configs fails: error toast, the search field is shown, and every query gives the empty state. |
| S-139-34 | A word of punctuation matches literally: `?` matches only settings whose key, label, help text or category name contains `?`; it is no wildcard and no pattern. |

## Test Strategy
Failing tests are written before each increment's code (see [tasks.md](tasks.md)).
- **Models / Actions:** none.
- **REST API (v2/v3):** none (no API change).
- **Artisan commands:** none.
- **Frontend (v8):** `resources/js/tests/v8/utils/settingsSearch.test.ts` for S-139-01 … 07, S-139-11, S-139-12, S-139-34 (pure helper); `resources/js/tests/v8/components/settings/ConfigGroup.test.ts` for the shared visibility rule, locked expert rows (disabled, not focusable), the hover model, the visible-keys prop, pending values per field type at mount and after a configs reload, and `PasswordField` for password configs in Old settings style (S-139-10, S-139-11, S-139-12, S-139-14, S-139-16, S-139-17, S-139-19, S-139-22); `resources/js/tests/v8/components/forms/settings/PasswordField.test.ts` for the reset action, the two-line layout below `sm` and `ResetField` as a button (S-139-20); `resources/js/tests/v8/components/forms/settings/SliderField.test.ts` for the narrow layout of both slider fields (S-139-18); `resources/js/tests/v8/components/settings/General.test.ts` for General's pending values, its `filled` and `reset` events and its writes through the injected queue (S-139-23 … S-139-26); `resources/js/tests/v8/components/settings/SettingsSearchResults.test.ts` for grouping, empty state, edit events and the hover highlight across two groups (S-139-06, S-139-09, S-139-10); `resources/js/tests/v8/views/admin/Settings.test.ts` (shallow mount, `SettingsService` mocked) for the field, the live region, Escape, clearing, the route, the toolbar and a failed first load (S-139-07, S-139-08, S-139-09, S-139-12, S-139-13, S-139-15, S-139-33), plus deeper cases with the results, `ConfigGroup` and real fields mounted: General-tab save with a pending edit and a search started during the reload (S-139-19); `CssJs` real with typed CSS kept across a search, General and a category tab unmounted while searching (S-139-21); General mounted for real for S-139-23 … S-139-26 (edit `dropbox_key` in the results, clear the query, compare General's input with the `setConfigs` payload; type a Dropbox key in General, search, save a result, clear the query; an immediate save with a pending edit of its key, succeeding and failing, with a Save queued after it; a switch turned on and off before the first reload; Register answered with `success: false`; a query typed while a General write or Register is deferred); a real `ColorField` with fake timers for S-139-27; deferred `getAll` responses for the wait on the reload and a Save in the results during a reload, and a rejected one for a failed reload (S-139-28, S-139-29); a deferred `setConfigs` for Save with edits made meanwhile, two Saves and a General write in a row, and a toggle back during Save (S-139-30 … S-139-32); Old settings style, a password typed and erased, then Save with another edit sends nothing for the password key (S-139-22). v7: none (unchanged).
- **Strings:** `php artisan test --filter=LangTest`.
- **Manual:** browser pass at desktop and 390 px width (with slider-type and password settings), one RTL locale, keyboard through a locked expert row and a password reset, CSS typed before a search still there after it, a password typed and erased in Old settings style, Save and General writes with a slowed network (S-139-28, S-139-30 … S-139-32).
- **Docs/Contracts:** no generated TypeScript type changes.

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-139-01 | `settingsSearch.ts`: `searchTerms(query): string[]` (normalised words, empty for whitespace); `normaliseSearchText(text): string` (tags removed, NFD, marks removed, lower case, `ς` → `σ`, `ı` → `i`); `filterConfigCategories(categories, terms, texts, isShown): ConfigCategoryResource[]` (categories in order, each with its matching shown configs, empty categories dropped). `texts` is `{ tDoc, tDetails, tCatName }` from `useTranslation`, passed in so the helper stays pure. | v8 utils |
| DO-139-02 | `isSettingShown(config, { isOldStyle, isExpertShown }): boolean`, moved out of `ConfigGroup.show()` and used by `ConfigGroup` and the search (the results pass `isExpertShown: true`). In the results, `ConfigGroup` locks expert rows while Expert Mode is off (optional prop `dimExperts`: greyed out, controls inside `<fieldset disabled>`, hidden text next to the expert icon, FR-139-04) and hides rows outside an optional `visibleKeys` set with `v-show` (FR-139-07). Its hovered required keys become an optional model `v-model:hovered-required-keys` (local state when unbound, so the tab views behave as today); the results bind one ref to every group (FR-139-03). | v8 utils, `ConfigGroup.vue` |
| DO-139-03 | Strings `settings.search.placeholder` ("Search settings…"), `settings.search.no_results` ("No setting matches your search."). | `lang/*/settings.php` |
| DO-139-04 | `PENDING_CONFIG_VALUE: InjectionKey<(key: string) => string \| undefined>` in `resources/js/v8/composables/settings/pendingConfigValue.ts` (same pattern as `MOTION_URL_LOADER`). `Settings.vue` provides it from `modified` for the whole page (one provider: `ConfigGroup` in a tab, in All settings and in the results, and `General.vue`); each settings field in `forms/settings/` (all but `ResetField.vue`) injects it (default: no pending value) and uses it for its start value and in its `config` watcher: `load()` after a General-tab save replaces `configs` but keeps `modified`, so the watcher must not put the saved value on screen while an edit is pending; Save removes the entries it stored from `modified` before its own reload (FR-139-17), so fields then show the saved value. `changed` and `reset` keep comparing with and resetting to the saved value. `General.vue` injects it as well for its own config-bound switches and inputs (FR-139-14). | v8 composables, `Settings.vue`, `General.vue`, settings fields |
| DO-139-05 | `CONFIG_WRITE: InjectionKey<(values: { key: string; value: string }[], send: () => Promise<unknown>) => Promise<unknown>>` in `resources/js/v8/composables/settings/configWrite.ts` (same pattern as DO-139-04), provided by `Settings.vue`: queues a write (FR-139-18) and turns pending edits of its keys into the written values; in its turn runs `send` (resolving when the write succeeded, rejecting when it failed), applies FR-139-17, reloads the configs and, once that reload has settled, settles with the outcome of `send` and lets the next write go. `General.vue` uses it for every save, for a field's `reset` while a write of that key is queued or open (FR-139-14 (4)) and for Register, whose `send` also rejects on `success: false`; it emits `filled(key, value)` and `reset(key)` as `ConfigGroup` does for the Dropbox key and licence key inputs and for every other `reset`, and `filled` with the attempted key before Register; it sends no request itself and emits no `refresh`. Save from the Save bar uses the same queue. | `General.vue`, `Settings.vue`, v8 composables |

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
None: the v8 frontend emits no telemetry. The feature adds no new kind of request; it orders the existing config writes and reloads (FR-139-16, FR-139-18).

## Documentation Deliverables
- Roadmap: row 139 in Active Features, added with this spec (status Planning); its status follows the work, and it moves to Completed Features when done.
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
  - id: DO-139-04
    name: PENDING_CONFIG_VALUE
    path: resources/js/v8/composables/settings/pendingConfigValue.ts
  - id: DO-139-05
    name: CONFIG_WRITE
    path: resources/js/v8/composables/settings/configWrite.ts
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
- Written following [AGENTS.md](../../../../../AGENTS.md) and the two-PR SDD workflow in [Contribute.md](../../../../Contribute.md): this is the specification PR; implementation follows once the maintainers approve it.
- The prototype was built and tested as a `custom.js` on one instance before this spec was written.
- Files read for this spec: `Settings.vue`, `ConfigGroup.vue`, `AllSettings.vue`, `ConfirmSave.vue`, `forms/settings/*Field.vue`, `useTranslation.ts`, `SearchPanel.vue`, `SpotlightSearch.vue`, `SettingsController::getAll()`, `ConfigResource`, `lang/en/all_settings.php`, `lang/en/settings.php`; for the revision after review feedback also `InputPassword.vue`, `Fieldset.vue`, `General.vue`, `NsfwConfig.vue`, `LandingConfig.vue` (field users outside `ConfigGroup`) and `motionUrlLoader.ts` (injection key pattern).
- Labels and help texts carry HTML (`<code>`, `<br>`, `<i class="pi …">`); no `all_settings.php` of any locale contains HTML entities, so removing tags is enough.
