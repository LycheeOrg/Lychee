# Feature Plan 145 – System Colour Scheme

_Linked specification:_ [spec.md](spec.md)  
_Status:_ Implementation and browser check (T-145-14) done; Q-145-01 … Q-145-06 resolved (A each)  
_Last updated:_ 2026-12-27

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
Light, Dark or System, set by the admin as the default and by each browser for itself; System follows the device at load and while open, with no flash (G1 … G3). Success: S-145-01 … S-145-19 covered by the tests named in the spec; `vp check --fix`, `vp run typecheck`, `vp test` green; `php artisan test --filter=` the five PHP classes below green; `make phpstan` clean; browser check done.

This plan follows option A of every open question, as resolved on 2026-12-27.

## Scope Alignment
- **In scope:** FR-145-01 … FR-145-09, NFR-145-01 … NFR-145-05 (FR-145-10 dropped).
- **Out of scope:** N1 … N4 (any change in v7, embed and Blade-only pages, per-account sync and a guest control outside Spotlight, clean-up of `vueuse-color-scheme`).

## Dependencies & Interfaces
- Backend: `app/Enum/` (new `ColorScheme`), `database/migrations/` (one plain `Migration`, see Q-145-01 context), `resources/views/vueapp.blade.php`, `config/secure-headers.php`.
- Frontend: `resources/js/stores/` (new `ColorSchemeState.ts`), `resources/js/v8/composables/useDarkMode.ts`, `resources/js/app-v8.ts`, `resources/js/v8/components/settings/General.vue`, `resources/js/v8/components/settings/ConfigGroup.vue`, `resources/js/v8/views/admin/Settings.vue`, `resources/js/v8/composables/spotlight/useSpotlightSystemActions.ts`, `resources/js/v8/components/modals/SpotlightSearch.vue`, `resources/js/v8/composables/insights/useInsightsTheme.ts`, `resources/js/v8/components/forms/settings/ColorField.vue`, `resources/js/config/constants.ts` (select options and `SelectBuilders`), `vite.config.ts` (`colorMode: false`).
- `@vueuse/core` (`usePreferredDark`), Nuxt UI `USelectMenu` through `SelectOptionsField`. No new dependency.
- Tests: Vitest (`resources/js/tests/**/*.test.ts`, jsdom, `matchMedia` stubbed), PHPUnit (`Feature_v3`, `Unit`).

## Assumptions & Risks
- **Assumptions:** an inline script placed right after `<body>` runs before the first paint. Proven wrong by T-145-14: it waits for the head stylesheets, and Chromium painted the server class before it ran (up to 160 ms with the CPU throttled 4×). The script now sits in `<head>` before every stylesheet and sets the class once the parser inserts `<body>`. The `@nuxt/ui/vue-plugin` virtual module resolves under Vitest, since `vite.config.ts` carries both the plugin and the test config.
- **Risks / Mitigations:**
  - Turning off Nuxt UI's colour mode changes what dark-device visitors see on instances set to light (they now get light, as configured) → stated in the PR; admins who liked it pick System.
  - The hash list drifts from the script → `SecureHeadersConfigTest` hashes every inline script of the view (S-145-18).
  - The virtual plugin module does not resolve under Vitest → keep S-145-13 in the browser check and drop `nuxtUiColorMode.test.ts`, noted in tasks.
  - v7 loses its dark-mode switch (Q-145-01 A): it hides itself once `dark_mode_enabled` is gone; v7 is otherwise left as it is (N1) and the PR says so; v7's All settings list still edits `color_scheme`.
  - State in a Pinia store instead of the module ref ildyria wrote in #4656 → follows the maintainer's store rule and gives each test a fresh store (`setActivePinia(createPinia())`) instead of re-importing a module that reads the DOM at import.

## Implementation Drift Gate
After the last task: re-read FR/NFR/S rows against code and tests, record a Requirement → Code → Tests table here, rerun the commands of every increment, and note the browser check.

### Drift gate report – 2026-12-27

Every task of tasks.md is done. The gate below was run on the last commit of I4, the browser check on the fix it led to.

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-145-01 | `App\Enum\ColorScheme`, `2026_12_27_000001_replace_dark_mode_enabled_with_color_scheme` (plain `Migration`), `App.Enum.ColorScheme` in `lychee.d.ts` | `ColorSchemeMigrationTest`, `ConfigTranslationKeysTest` |
| FR-145-02 | `stores/ColorSchemeState.ts` (`browser_scheme`, `scheme`), `useDarkMode().set()` | `ColorSchemeState.test.ts`, `useDarkMode.test.ts` |
| FR-145-03, NFR-145-01, NFR-145-02, NFR-145-04 | `vueapp.blade.php` (`<body>` class and `data-color-scheme`, inline script), its hash in the non-PayPal list of `config/secure-headers.php` | `ColorSchemePageTest`, `vueappColorScheme.test.ts` (3 × 4 × 2 matrix and a throwing `localStorage`), `SecureHeadersConfigTest`; browser check (T-145-14) |
| FR-145-04 | store `is_system_dark` (`usePreferredDark()`), `is_dark`, one `watch` on `<body>` | `ColorSchemeState.test.ts` |
| FR-145-05 | `colorMode: false` in `vite.config.ts` | `nuxtUiColorMode.test.ts` |
| FR-145-06 | `constants.ts` (`colorSchemeOptions`, `SelectBuilders.buildColorScheme`), `General.vue` (settings store `write`, then `applyGlobal()`), `ConfigGroup.vue`, `Settings.vue` (`applyColorScheme()`, `applyGlobal()`) | `General.colorScheme.test.ts`, `General.test.ts`, `Settings.test.ts`, `useDarkMode.test.ts` |
| FR-145-07, NFR-145-05 | `useSpotlightSystemActions.ts`, `SpotlightSearch.vue` | `useSpotlightSystemActions.test.ts`, `General.colorScheme.test.ts` (label); browser check (T-145-14) |
| FR-145-08 | `useInsightsTheme.ts`, `ColorField.vue` | whole `vp test` run (Insights and settings tests green) |
| FR-145-09 | `lang/<26 locales>/{all_settings,settings,search-palette}.php` | `LangTest`, `ConfigTranslationKeysTest` |
| NFR-145-03 | none (`usePreferredDark()` from `@vueuse/core`) | `package.json` unchanged |

**Results of the last runs.** PHP, one class at a time on SQLite: `ColorSchemeMigrationTest` 5 (64 assertions), `ColorSchemePageTest` 4 (43), `SecureHeadersConfigTest` 9 (30), `ConfigTranslationKeysTest` 8 (24), `LangTest` 2 (5), `ClientCacheMetaTest` 2 (20). `phpstan analyse` (whole project): no errors. `rector process --dry-run` and `php-cs-fixer fix --dry-run` on the changed PHP files: nothing to change. Frontend: `vp check` 0 errors, 11 warnings, all in files this feature does not touch; `npm run typecheck` clean; `vp test` 174 files, 1516 tests passed (after the review round on #5205). Nothing under `resources/js/v7` changed (N1).

**Generated types.** `php artisan typescript:transform` throws after writing an unformatted `lychee.d.ts` (its Prettier step, as for Feature 140); that output was discarded and the one line `export type ColorScheme = "light" | "dark" | "system";` added by hand in its alphabetical place.

**Browser check (T-145-14).** Chromium (Playwright 1.48) against a throwaway SQLite instance, the device scheme emulated.
- No flash: every admin default × browser choice × device scheme (24 cases), reloaded with the cache off and the CPU throttled 4×, a `MutationObserver` recording each class change of `<html>` and `<body>` per frame. After the fix the first painted frame has the final scheme in all 24 cases; before it, a browser choice or device that differed from the admin default painted the server class first (see Assumptions).
- While open: with System, flipping the emulated device scheme follows without a reload; Light and Dark stay (6 cases).
- `<html>` never had `dark` and `vueuse-color-scheme` was never written, on every page checked (S-145-13).
- General: the select has the visible label "Colour scheme", is reached by Tab with a visible focus ring, opens with Enter or Arrow Down, and Escape closes it without saving and returns focus. A choice applies at once, clears this browser's choice and survives a reload. All settings shows the same select.
- Spotlight at 390 and 1280 px, as admin and as guest: the two other schemes, each with a label and an icon; a choice applies and closes the palette (admin: saved as the default, guest: kept in this browser); no overflow.
- axe (contrast, labels, names, target size) on General, the gallery and the Spotlight in both schemes: nothing from this feature.
- Seen but older than this feature: the light-theme legend contrast (2.72:1) and the 11 px sideways scroll at 390 px from the closed colour picker, both handled in a separate fix; every `SelectOptionsField` is wider than a 320 px screen; the Spotlight asks `Search::init` for guests without public search (401 in the console).

**Drift found and folded into the code (low impact).**
- The view reads `color_scheme` from I1 on, so the page keeps its scheme between the commits of I1 and I2; it reads the config once with `@php(...)`.
- The `all_settings` entries of `dark_mode_enabled` were replaced in place by those of `color_scheme`; the migration writes plain strings.
- `useDarkMode()` has a third write, `applyGlobal()`, for a `color_scheme` saved through All settings (`Settings.vue`); DO-145-03 updated.
- The Spotlight error toast is raised in `useSpotlightSystemActions`, which gets the toast passed in like `useSpotlightGalleryActions`, so the test covers it; FR-145-07 and T-145-12 updated.
- The store falls back to `light` when `<body>` has no `data-color-scheme` (only `vueapp.blade.php` loads v8, and it always writes the attribute).
- Rebased on Feature 139: General saves `color_scheme` through the settings store (one write at a time, FR-139-18) and applies it with `applyGlobal()` once the write resolves true, as All settings does after a Save; `setGlobal()` is left to the Spotlight. A failed save applies nothing, and the store's reload puts the saved value back in the select.
- Review on #5205 (CodeRabbit): the migration runs each direction in a transaction; the store reads an unknown browser value as `light`, as the inline script does (FR-145-02); `setGlobal()` restores the scheme the server holds, so two queued failures no longer leave the first optimistic scheme, and `applyGlobal()` counts as confirmed, so a pending Spotlight save that fails cannot undo it; an untouched empty `neutral_color` follows a scheme change instead of showing the reset mark (FR-145-08); the `color_scheme` details say that an administrator's pick in the search palette changes the setting (DO-145-04). The test of the inline script finds it with `DOMParser` instead of a regular expression (CodeQL).
- `General.colorScheme.test.ts` mocks `ColorField.vue`: its colour picker imports a stylesheet that Node cannot load.

**Not verified here.** Browsers other than Chromium. MySQL and PostgreSQL runs of the migration test (CI).

## Increment Map

1. **I1 – Config and migration** (FR-145-01, FR-145-09 `all_settings` part)
   - _Preconditions:_ none.
   - _Steps:_ red: `ColorSchemeMigrationTest` (S-145-14, S-145-15); then `App\Enum\ColorScheme`, migration `<date>_replace_dark_mode_enabled_with_color_scheme.php`, `all_settings.php` entries in 26 locales (red first: `ConfigTranslationKeysTest`, `LangTest`); `php artisan typescript:transform`.
   - _Commands:_ `php artisan test --filter=ColorSchemeMigrationTest`, `--filter=ConfigTranslationKeysTest`, `--filter=LangTest`, `vendor/bin/php-cs-fixer fix`, `make phpstan`.
   - _Exit:_ migration both ways green, strings complete.
2. **I2 – Page and first paint** (FR-145-03, NFR-145-01, NFR-145-02)
   - _Preconditions:_ I1.
   - _Steps:_ red: `SecureHeadersConfigTest` reads every inline script; `ColorSchemePageTest` (S-145-16); `resources/js/tests/views/vueappColorScheme.test.ts` (S-145-12). Then `vueapp.blade.php` (`data-color-scheme`, server class from the enum, the script as first child of `<body>`) and its hash in the non-PayPal hash list of `config/secure-headers.php` (with PayPal the list stays empty, NFR-145-02).
   - _Commands:_ `php artisan test --filter=SecureHeadersConfigTest`, `--filter=ColorSchemePageTest`, `vp test resources/js/tests/views/vueappColorScheme.test.ts`.
   - _Exit:_ page renders the scheme before any module script.
3. **I3 – Store, composable, Nuxt UI off** (FR-145-02, FR-145-04, FR-145-05, FR-145-08)
   - _Preconditions:_ I2.
   - _Steps:_ red: `ColorSchemeState.test.ts` (S-145-01 … 05), `useDarkMode.test.ts` (S-145-06 … 10), `nuxtUiColorMode.test.ts` (S-145-13). Then the store, `useDarkMode` (`set`, `setGlobal`; old exports removed), store creation in `app-v8.ts` instead of `applyStoredDarkModePreference()`, `colorMode: false`, `useInsightsTheme` and `ColorField` read `is_dark`.
   - _Commands:_ `vp test` (those files), `vp check --fix`, `vp run typecheck`.
   - _Exit:_ one source for the class, live switching.
4. **I4 – Controls and strings** (FR-145-06, FR-145-07, FR-145-09, NFR-145-05)
   - _Preconditions:_ I3.
   - _Steps:_ red: `useSpotlightSystemActions.test.ts` (S-145-11), `General.colorScheme.test.ts` (S-145-17). Then select options in `constants.ts`, General select, the `ConfigGroup.vue` branch for `color_scheme`, `Settings.vue` hack on `color_scheme`, Spotlight items and `SpotlightSearch.vue` wiring with the error toast; `settings.php` and `search-palette.php` keys in 26 locales (`settings.system.use_dark_mode` kept, v7 reads it).
   - _Commands:_ `vp test` (those files), `php artisan test --filter=LangTest`, `vp check --fix`, `vp run typecheck`.
   - _Exit:_ every control writes the right place.
5. **I5 – Gate and docs**
   - _Steps:_ browser check (spec Test Strategy); knowledge map (Security Headers entry, new "Colour scheme (Feature 145)" entry); roadmap; drift gate.
   - _Commands:_ full gate of AGENTS.md (PHP and frontend).

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-145-01 … S-145-05 | I3 / T-145-06, T-145-07 | `ColorSchemeState.test.ts` |
| S-145-06 … S-145-10 | I3 / T-145-06, T-145-07 | `useDarkMode.test.ts` |
| S-145-11 | I4 / T-145-10, T-145-12 | `useSpotlightSystemActions.test.ts` |
| S-145-12 | I2 / T-145-04, T-145-05 | `vueappColorScheme.test.ts` |
| S-145-13 | I3 / T-145-06, T-145-08 (or I5 / T-145-14) | `nuxtUiColorMode.test.ts` or browser check |
| S-145-14, S-145-15 | I1 / T-145-01, T-145-02 | `ColorSchemeMigrationTest` |
| S-145-16 | I2 / T-145-04, T-145-05 | `ColorSchemePageTest` |
| S-145-17 | I4 / T-145-10, T-145-11 | `General.colorScheme.test.ts` |
| S-145-18 | I2 / T-145-04, T-145-05 | `SecureHeadersConfigTest` |
| S-145-19 | I1, I4 / T-145-03, T-145-13 | `LangTest`, `ConfigTranslationKeysTest` |

## Analysis Gate
2026-12-26, first run (spec author):
1. Specification completeness: pass. Goals, non-goals, FR-145-01 … 09, NFR-145-01 … 05, two mock-ups, scenarios; each FR names the question it depends on.
2. Open questions review: **fail**. Q-145-01 … Q-145-06 open; implementation is blocked until the owner answers them and this gate is rerun.
3. Plan alignment: pass. Increments map to FRs; each names the question it waits for.
4. Tasks coverage: pass. Every FR maps to a task; every increment starts with red tests; success (S-145-01 … 06), validation (S-145-05) and failure branches (S-145-07, S-145-09) listed.
5. Working-agreement compliance: pass. No dependency; no compatibility code beyond the migration's value mapping (existing `dark`/`light` browser entries stay valid because the key and its values are kept, not through a shim); one concern (colour scheme); behaviour is opt-in through the admin default (fresh and migrated installs keep their scheme).
6. Tooling readiness: pass. Commands per increment.

2026-12-27, second run (spec author): open questions review **pass**, Q-145-01 … Q-145-06 resolved as A and struck through, spec, plan and tasks no longer wait on them; items 1 and 3 … 6 unchanged (pass).

## Exit Criteria
- Commands of I1 … I4 green; `make phpstan` clean; `php artisan typescript:transform` rerun after the enum.
- Nothing under `resources/js/v7/` changes (N1).
- Browser check done or listed as left for the maintainer.
- Roadmap and knowledge map updated; drift gate recorded.

## Intent Log
- 2026-12-26: spec-only phase for discussion #3294 ("light, dark, system"; maintainer: good first issue, Tailwind's system theme snippet). Read the discussion, `useDarkMode.ts`, `vueapp.blade.php`, `config/secure-headers.php`, `SecureHeadersConfigTest`, every `dark_mode_enabled` reader in v7 and v8, Spotlight, Settings and the Nuxt UI `ui()` plugin. Found that Nuxt UI's default `colorMode` already sets `dark` on `<html>` from the device (checked in headless Chromium against the built master bundle), which overrides Light on dark devices; FR-145-05 turns it off. Six questions logged, none answered yet.
- 2026-12-27: owner chose A for Q-145-01 … Q-145-06; questions struck through, spec status Ready, open-questions gate rerun (pass). Pre-review: added ADR-145-01 for the two high-impact answers, the `ConfigGroup.vue` branch (All settings would show raw buttons), FR-145-10 (v7 dead code, `use_dark_mode` is still referenced there), the Spotlight error toast, the stale how-to, the script tag without attributes and the `matchMedia` stub that keeps its listener.
- 2026-12-27, CodeRabbit on #5199: NFR-145-02 now names the PayPal case (`'unsafe-inline'` allowed and no hashes, as today; the new hash goes into the non-PayPal list only), likewise FR-145-03, I2 and ADR-145-01; N1 now says that a save in v7's All settings does not remove the browser choice, which still wins (FR-145-02). The ADR stays Proposed in the spec PR, as ADR-140-01 did, and becomes Accepted with the implementation (T-145-15).
- 2026-12-27, maintainer on #5199: "Don't care about v7 with this. Just focus on v8. :)". FR-145-10 (v7 dead-code removal) dropped and N1 reworded: nothing under `resources/js/v7` changes. DO-145-04 keeps `settings.system.use_dark_mode`, which v7's `General.vue` still reads; T-145-13 loses its v7 part. Rule for the implementation: grep `resources/js/v7` before deleting a lang key as dead.

- 2026-12-27: I1 implemented (T-145-01 … T-145-03). `ColorSchemeMigrationTest` red first (no `color_scheme` row), then the enum, the plain migration (up: `0` → light, else dark; down: light → `0`, else `1`) and the `all_settings` strings in 26 locales; the view reader moved to the new key in the same commit.
- 2026-12-27: I2 implemented (T-145-04, T-145-05). `ColorSchemePageTest` red (3 of 3), `vueappColorScheme.test.ts` red (12 of 26), then `vueapp.blade.php` and the hash; `SecureHeadersConfigTest` now hashes every inline script of both views.
- 2026-12-27: I3 implemented (T-145-06 … T-145-09, T-145-12). Store and composable tests red first; `nuxtUiColorMode.test.ts` resolved under Vitest and was red ("expected 'auto' to be null") until `colorMode: false`. Spotlight moved into this commit because `toggle()` and `toggleGlobal()` are removed here; its `system_mode` string came with it.
- 2026-12-27: I4 implemented (T-145-10, T-145-11, T-145-13). `General.colorScheme.test.ts` red (4 of 4), then the options, General, `ConfigGroup.vue`, `Settings.vue` and the `settings.system` strings in 26 locales; `use_dark_mode` kept (v7).
- 2026-12-27: T-145-15. Knowledge map (Security Headers three hashes, new "Colour scheme (Feature 145, v8)" entry), how-to `customize-v8-nuxt-ui.md`, ADR-145-01 Accepted, roadmap row Testing, drift gate report above. T-145-14 left to the owner.
- 2026-12-27: review round on #5205 (CodeRabbit, CodeQL), see the drift list; `ColorField.test.ts` added (red without the watch), `useDarkMode.test.ts` and `ColorSchemeState.test.ts` one case each.

## Follow-ups / Backlog
- A visible scheme control for guests (header or footer), if Spotlight turns out to be too hidden.
- The embed widget's own dark styles (Q-145-05 B), as a separate feature.
