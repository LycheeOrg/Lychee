# Open Questions – Feature 139

Open questions for [Feature 139](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-139-01~~ | 139 | Medium | Expert settings while searching with Expert Mode off: show matches, marked with the expert icon (A); hide them, as the tab views do (B); hide them and show "N more in Expert Mode" with a button to turn it on (C) | Resolved (A, variant: shown greyed out and not editable, switch stays enabled; contributor 2026-12-25, spec FR-139-04, FR-139-09, DO-139-02, S-139-12) | 2026-12-25 | 2026-12-25 |
| ~~Q-139-02~~ | 139 | Medium | Query in the URL: no, the query is page state only (A); yes, `?q=` kept with `router.replace` and read on load (B) | Resolved (A; contributor 2026-12-25, spec FR-139-08, S-139-13) | 2026-12-25 | 2026-12-25 |
| ~~Q-139-03~~ | 139 | High | Where results render: in place of the tab area (sidebar and content), route unchanged (A); switch to the All settings tab and filter there, as the prototype does (B); in the content column only, sidebar kept on wide screens (C) | Resolved (A; contributor 2026-12-25, spec FR-139-03, FR-139-06, UI-139-02) | 2026-12-25 | 2026-12-25 |
| ~~Q-139-04~~ | 139 | Medium | Unsaved edits while the query changes: keep result rows mounted and hide non-matching ones with `v-show` (A); render only matching rows with `v-if` (B); make every settings field start from its pending value (C) | Resolved (A; contributor 2026-12-25, spec FR-139-07, NFR-139-02, DO-139-02, S-139-14; revised 2026-12-25 after review feedback to A and C, spec FR-139-10, DO-139-04, S-139-16) | 2026-12-25 | 2026-12-25 |

## Question Details

### ~~Q-139-01~~ — Expert settings while searching

**Outcome (contributor 2026-12-25): A, variant.** Matching expert settings are shown while searching even with Expert Mode off, greyed out and not editable the way `ConfigGroup` already greys out rows whose `required_keys` are off (`opacity-50 pointer-events-none`), and marked with the expert icon. The Expert Mode switch stays enabled while searching; turning it on makes those rows normal and editable (FR-139-04, FR-139-09, DO-139-02, S-139-12).

**Note (2026-12-25, after review feedback on the spec PR).** `pointer-events-none` blocks only the pointer: the fields render native inputs and buttons that a keyboard user could still reach with Tab and edit. Locked expert rows therefore also put their controls in a disabled `fieldset` (not focusable, announced as unavailable, label and help text still readable) and name the expert icon (FR-139-04, NFR-139-03, S-139-17). The outcome itself is unchanged.

**Context.** `ConfigGroup.vue` hides every setting with `is_expert` while Expert Mode (`LycheeState.is_expert_mode`, switch in `ConfirmSave.vue`) is off. People search for a setting mostly when they do not know where it lives, which is often an expert one.

**Option A (recommended): show matching expert settings, marked with the expert icon.**
- Idea: while searching, expert settings that match are listed even with Expert Mode off, with the graduation-cap icon `ConfigGroup` already shows in front of them. The tab views keep following Expert Mode.
- Spec impact: FR-139-04, FR-139-09; the shared visibility rule (DO-139-02) takes "expert shown" as an input; the results pass `true`; the Expert Mode switch is shown disabled while searching.
- Pros: ✅ a setting that exists is always found; ✅ the icon tells it is an expert setting; ✅ no extra string.
- Cons: ❌ search bypasses the admin's choice to hide expert settings; ❌ the Expert Mode switch has no effect on the results.

**Option B: respect Expert Mode.**
- Idea: results follow the same rule as the tab views.
- Spec impact: FR-139-04; results use the rule unchanged.
- Pros: ✅ one behaviour everywhere; ✅ no change to the rule's inputs.
- Cons: ❌ "No setting found" for a setting that exists; ❌ the admin has to guess that Expert Mode hides it.

**Option C: respect Expert Mode and show a hint.**
- Idea: as B, plus a line "N more settings in Expert Mode" with a button that turns Expert Mode on.
- Spec impact: FR-139-04, FR-139-05; one more string with a count (plural forms in 26 locales); one more UI state.
- Pros: ✅ keeps the admin's choice and still finds the setting.
- Cons: ❌ more UI and one more translated plural string; ❌ two steps to reach the setting.

### ~~Q-139-02~~ — Query in the URL

**Outcome (contributor 2026-12-25): A.** The query is not reflected in the URL; reloading or leaving the page clears it (FR-139-08, S-139-13).

**Context.** The Settings route is `/admin/settings/:tab?` (`resources/js/router/paths.ts`). Nothing on the page writes query parameters today.

**Option A (recommended): no.**
- Idea: the query lives in the page component; reloading or leaving the page drops it.
- Spec impact: FR-139-08.
- Pros: ✅ no router change; ✅ no URL sync to test; ✅ no history entry per keystroke.
- Cons: ❌ docs, forum answers and support cannot link to "Settings filtered by *watermark*".

**Option B: yes, `?q=`.**
- Idea: typing updates `?q=` with `router.replace` (no history entries); opening a Settings URL with `?q=` starts with that query.
- Spec impact: FR-139-08; route handling in `Settings.vue`; tests for the round trip.
- Pros: ✅ shareable deep links; ✅ survives a reload.
- Cons: ❌ two-way sync between the field and the route; ❌ more tests; ❌ a query left in the URL after a tab change must be defined too.

### ~~Q-139-03~~ — Where results render

**Outcome (contributor 2026-12-25): A.** While the query has a word, the results replace the sidebar and the tab content (or the All settings view), full width; the route does not change, and clearing the query shows the same tab again (FR-139-03, FR-139-06, UI-139-02).

**Context.** Grouped tabs show a category sidebar beside the content; below `lg` the sidebar stacks above the content (about 30 category entries plus group headers). The All settings tab (`AllSettings.vue`) shows every category with its own side navigation. The prototype switches to the All settings tab and hides rows there.

**Option A (recommended): in place of the tab area, route unchanged.**
- Idea: while the query has a word, the sidebar and the tab content (or the All settings view) are replaced by the results, full width; clearing the query shows the same tab again.
- Spec impact: FR-139-03, FR-139-06; one results component used on every tab.
- Pros: ✅ results sit right under the field on every width (no stacked sidebar above them on phones); ✅ "back" is just clearing, no navigation; ✅ the same view on every tab.
- Cons: ❌ the sidebar cannot be used while searching (clear first).

**Option B: switch to the All settings tab and filter there.**
- Idea: typing navigates to `/admin/settings/all` and hides non-matching rows and categories; clearing navigates back to the tab that was open.
- Spec impact: FR-139-03, FR-139-06; filtering inside `AllSettings.vue` and its side navigation; remembering the previous tab.
- Pros: ✅ closest to the working prototype; ✅ the side navigation can jump between matching categories.
- Cons: ❌ a navigation on the first keystroke; ❌ "previous view" must be remembered and restored; ❌ the side navigation must also hide categories without matches.

**Option C: in the content column only, sidebar kept on wide screens.**
- Idea: as A, but the sidebar stays visible from `lg` up and choosing an entry (also the current one) clears the query; below `lg` the sidebar is hidden while searching.
- Spec impact: FR-139-03, FR-139-06; one more rule for sidebar clicks (pushing the current route does not navigate, so the click itself must clear).
- Pros: ✅ the sidebar stays usable on desktop.
- Cons: ❌ two layouts by width; ❌ the highlighted sidebar entry suggests the results belong to that tab.

### ~~Q-139-04~~ — Unsaved edits while the query changes

**Outcome (contributor 2026-12-25): A.** Result rows stay mounted for the whole search; non-matching rows and categories are hidden with `v-show`. The existing mismatch after a tab switch stays out of scope (N6) (FR-139-07, NFR-139-02, DO-139-02, S-139-14).

**Revision (contributor 2026-12-25, after review feedback on the spec PR): A and C.** Review pointed out that A covers only query changes inside the search: entering the search mounts every result field from the saved `config.value` while `modified` may still hold an edit made on a tab, so the admin saw the saved value while Save would submit the pending one; leaving the search has the same gap. The contributor chose to add C: every field rendered by `ConfigGroup` starts from its pending value (FR-139-07, FR-139-10, DO-139-04, S-139-16). This also ends the tab-switch mismatch, so N6 was removed from the spec. Reading the fields showed C smaller than the cons below estimate: eleven field components change only their start value and their `config` watcher, and they get the lookup by injection, which `Settings.vue` provides for the whole page (DO-139-04), so no field call site changes; `General.vue` follows FR-139-14. A stays, so changing the query still mounts nothing (NFR-139-02).

**Context.** The settings field components (`resources/js/v8/components/forms/settings/*Field.vue`) keep the value being edited in local state, initialised from the saved `config.value`; the pending value itself lives in the page's `modified` list. A field that is unmounted and mounted again shows the saved value while `modified` (and the save bar) still holds the edit. This already happens today when switching tabs; a search that adds and removes rows on every keystroke would make it frequent.

**Option A (recommended): keep result rows mounted for the whole search.**
- Idea: once a search starts, the results view mounts every category once (as the All settings tab does) and hides non-matching rows and categories with `v-show`; changing the query only toggles visibility. Leaving the search mounts the tab view again, as a tab switch does today.
- Spec impact: FR-139-07, NFR-139-02; `ConfigGroup` gets an optional set of visible keys applied with `v-show`.
- Pros: ✅ an edit stays on screen while the query is narrowed and widened again; ✅ small change to `ConfigGroup`.
- Cons: ❌ the first keystroke mounts all field components (the All settings tab already does this); ❌ the tab-switch mismatch itself stays.

**Option B: render only matching rows (`v-if`).**
- Idea: the results receive filtered categories; rows appear and disappear with the query.
- Spec impact: FR-139-07.
- Pros: ✅ least code; ✅ fewer mounted components for narrow queries.
- Cons: ❌ a field edited in the results shows the saved value again after it was hidden and shown by the query, while the save bar still holds the edit.

**Option C: make every field start from its pending value.**
- Idea: pass the pending value from `modified` into each field so a remounted field shows it, also after a tab switch.
- Spec impact: FR-139-07; all field components and their tests.
- Pros: ✅ fixes the mismatch everywhere.
- Cons: ❌ touches about a dozen field components; ❌ a behaviour change beyond search, better as its own fix.
