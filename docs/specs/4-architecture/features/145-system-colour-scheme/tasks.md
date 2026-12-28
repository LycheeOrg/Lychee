# Feature 145 Tasks – System Colour Scheme

_Status: I1 … I4 and T-145-14 done_  
_Last updated: 2026-12-27_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist

### I1 – Config and migration

- [x] T-145-01 – Migration test, red (FR-145-01, S-145-14, S-145-15).  
  _Intent:_ `tests/Feature_v3/Settings/ColorSchemeMigrationTest.php` (as `TimelineDateFormatDefaultsMigrationTest`): `up()` turns `dark_mode_enabled` `1`/`0` into `color_scheme` `dark`/`light` and removes the old key; `down()` maps `dark`/`system` → `1`, `light` → `0`. Read values with `Configs::query()`, invalidate the `ConfigManager` cache in `tearDown()`.  
  _Verification commands:_ `php artisan test --filter=ColorSchemeMigrationTest` (fails: no migration).

- [x] T-145-02 – Enum and migration (FR-145-01, DO-145-01, DO-145-02).  
  _Intent:_ `app/Enum/ColorScheme.php` (`LIGHT`, `DARK`, `SYSTEM`); `database/migrations/<date>_replace_dark_mode_enabled_with_color_scheme.php`, a plain `Migration` (`BaseConfigMigration` cannot carry a value over): insert `color_scheme` (`cat` `config`, order 0, `type_range` `light|dark|system`, `description` "Colour scheme of Lychee", `details` as DO-145-04, `level` 0, not expert), delete `dark_mode_enabled`; `down()` the reverse. Run `php artisan typescript:transform`.  
  _Verification commands:_ `php artisan test --filter=ColorSchemeMigrationTest`, `vendor/bin/php-cs-fixer fix`, `make phpstan`.

- [x] T-145-03 – Settings strings (FR-145-09, S-145-19).  
  _Intent:_ `all_settings.documentation.color_scheme` and `all_settings.details.color_scheme` in all 26 `lang/*/all_settings.php` with the English text; both `dark_mode_enabled` entries removed. Red before: `ConfigTranslationKeysTest` after T-145-02.  
  _Verification commands:_ `php artisan test --filter=ConfigTranslationKeysTest`, `php artisan test --filter=LangTest`, `vendor/bin/php-cs-fixer fix`.

### I2 – Page and first paint

- [x] T-145-04 – Page, CSP and script tests, red (FR-145-03, NFR-145-01, NFR-145-02, S-145-12, S-145-16, S-145-18).  
  _Intent:_ `SecureHeadersConfigTest::testScriptHashesMatchTheInlineScripts` hashes every `<script>` block of each view (`preg_match_all`); `tests/Feature_v3/ColorScheme/ColorSchemePageTest.php` (as `ClientCacheMetaTest`): `GET /gallery` per admin default shows `<body class="antialiased dark" data-color-scheme="dark">`, no `dark` for `light` and `system`, and the script; `resources/js/tests/views/vueappColorScheme.test.ts` cuts the script from `resources/views/vueapp.blade.php` and runs it in jsdom for default × choice × device and a throwing `localStorage`.  
  _Verification commands:_ `php artisan test --filter=ColorSchemePageTest`, `vp test resources/js/tests/views/vueappColorScheme.test.ts` (both fail). `SecureHeadersConfigTest` stays green until T-145-05 adds the script, then fails until the hash is listed.

- [x] T-145-05 – View and hash (FR-145-03).  
  _Intent:_ `vueapp.blade.php`: one `<body>` tag with the server class from the enum and `data-color-scheme`, the static script (spec appendix) as its first child; its SHA-256 in `config/secure-headers.php` with a comment line like the other two.  
  _Verification commands:_ `php artisan test --filter=SecureHeadersConfigTest`, `php artisan test --filter=ColorSchemePageTest`, `vp test resources/js/tests/views/vueappColorScheme.test.ts`.

### I3 – Store, composable, Nuxt UI off

- [x] T-145-06 – Store and composable tests, red (FR-145-02, FR-145-04, FR-145-05, S-145-01 … S-145-10, S-145-13).  
  _Intent:_ `resources/js/tests/stores/ColorSchemeState.test.ts` (scheme from `data-color-scheme`, browser choice wins, `system` with a stubbed `matchMedia` and a `change` event, `light`/`dark` ignore the device, `<body>` class follows `is_dark`); `resources/js/tests/v8/composables/useDarkMode.test.ts` (`set`, throwing `localStorage`, `setGlobal` sends `color_scheme` and clears the choice, failure restores, two calls in order; `SettingsService` mocked); `resources/js/tests/v8/nuxtUiColorMode.test.ts` (installing `@nuxt/ui/vue-plugin` writes no `vueuse-color-scheme` and leaves `<html>` without `dark`).  
  _Verification commands:_ `vp test resources/js/tests/stores/ColorSchemeState.test.ts resources/js/tests/v8/composables/useDarkMode.test.ts resources/js/tests/v8/nuxtUiColorMode.test.ts` (fail).  
  _Notes:_ if the virtual plugin module does not resolve under Vitest, drop `nuxtUiColorMode.test.ts` and keep S-145-13 in T-145-14.

- [x] T-145-07 – Store and composable (FR-145-02, FR-145-04, DO-145-03).  
  _Intent:_ `resources/js/stores/ColorSchemeState.ts` (`default_scheme`, `browser_scheme`, `scheme`, `is_system_dark` via `usePreferredDark()`, `is_dark`, one `watch` on `<body>`); `useDarkMode.ts` keeps `set()` and `setGlobal()` (today's serialisation and rollback, key `color_scheme`), `applyStoredDarkModePreference`, `toggle`, `toggleGlobal` removed; `app-v8.ts` creates the store before mount.  
  _Verification commands:_ `vp test resources/js/tests/stores/ColorSchemeState.test.ts resources/js/tests/v8/composables/useDarkMode.test.ts`, `vp check --fix`, `vp run typecheck`.

- [x] T-145-08 – Nuxt UI colour mode off (FR-145-05, S-145-13).  
  _Intent:_ `colorMode: false` in the `ui()` options of `vite.config.ts`, with a one-line comment (Lychee sets the class itself).  
  _Verification commands:_ `vp test resources/js/tests/v8/nuxtUiColorMode.test.ts`, `vp build`.

- [x] T-145-09 – Readers (FR-145-08).  
  _Intent:_ `useInsightsTheme` reads `is_dark` from the store; `ColorField`'s neutral default reads `is_dark` instead of `document.body.classList`.  
  _Verification commands:_ `vp test resources/js/tests/v8` (Insights and settings tests still green), `vp run typecheck`.

### I4 – Controls and strings

- [x] T-145-10 – Control tests, red (FR-145-06, FR-145-07, NFR-145-05, S-145-11, S-145-17).  
  _Intent:_ `resources/js/tests/v8/composables/spotlight/useSpotlightSystemActions.test.ts` (two inactive schemes with label and icon; admin → `setGlobal`, guest → `set`); `resources/js/tests/v8/components/settings/General.colorScheme.test.ts` (select shows the three options, a change calls `setGlobal`, failure keeps the previous value; `ConfigGroup` renders `color_scheme` as the select); the Spotlight test also covers a failing `setGlobal` (error toast).  
  _Verification commands:_ `vp test resources/js/tests/v8/composables/spotlight/useSpotlightSystemActions.test.ts resources/js/tests/v8/components/settings/General.colorScheme.test.ts` (fail).

- [x] T-145-11 – Settings controls (FR-145-06).  
  _Intent:_ options and `SelectBuilders.buildColorScheme` in `resources/js/config/constants.ts`; General: `SelectOptionsField` for `color_scheme` instead of the `BoolField`, saved through the settings store with the usual toast, then applied with `applyGlobal()`; `ConfigGroup.vue`: a `SelectOptionsField` branch for `color_scheme` before the generic `|` branch; `Settings.vue`: `applyColorScheme()` replaces the dark-mode hack and applies a saved `color_scheme` with `applyGlobal()`.  
  _Verification commands:_ `vp test resources/js/tests/v8/components/settings/General.colorScheme.test.ts`, `vp check --fix`, `vp run typecheck`.

- [x] T-145-12 – Spotlight (FR-145-07).  
  _Intent:_ `useSpotlightSystemActions` takes the scheme and `set`/`setGlobal` and builds the two items; `SpotlightSearch.vue` passes them and the toast; the composable catches a failing `setGlobal` with an error toast.  
  _Verification commands:_ `vp test resources/js/tests/v8/composables/spotlight/useSpotlightSystemActions.test.ts`, `vp run typecheck`.

- [x] T-145-13 – UI strings (FR-145-09, DO-145-04, S-145-19).  
  _Intent:_ `settings.system.color_scheme`, `color_scheme_light`, `color_scheme_dark`, `color_scheme_system` and `search-palette.system_mode` in all 26 locales with English text (scripted copy); `settings.system.use_dark_mode` kept, v7's `General.vue` still reads it (N1). No rewording of other locales. Nothing under `resources/js/v7` changes (FR-145-10 dropped).  
  _Verification commands:_ `php artisan test --filter=LangTest`, `vendor/bin/php-cs-fixer fix`.

### I5 – Gate and docs

- [x] T-145-14 – Browser check (NFR-145-01, NFR-145-05, S-145-13).  
  _Intent:_ Chromium with emulated light and dark: each admin default × browser choice, reload with cache off and CPU throttled (no flash), flip the emulated scheme while open (System follows, Light/Dark stay), `<html>` never gets `dark`, General select by keyboard, Spotlight at 390 px.  
  _Verification commands:_ manual or Playwright script; result noted in the plan.  
  _Result:_ passed after one fix: the inline script after `<body>` waited for the head stylesheets and let the server class paint first, so it moved into `<head>` (FR-145-03). Details in the plan's drift gate report.

- [x] T-145-15 – Docs and drift gate.  
  _Intent:_ knowledge map (Security Headers: three hashes; new "Colour scheme (Feature 145)" entry), how-to `customize-v8-nuxt-ui.md` (dark-mode check and colour-mode paragraph), ADR-145-01 status to Accepted, roadmap row, drift gate table in the plan.  
  _Verification commands:_ full gate of AGENTS.md: `vendor/bin/php-cs-fixer fix`, `vp check --fix`, `vp run typecheck`, `php artisan test --filter=` each class above, `make phpstan`.

## Notes / TODOs
- Q-145-01 … Q-145-06 resolved as A on 2026-12-27; no task is blocked.
- 2026-12-27: FR-145-10 and the v7 part of T-145-13 dropped (maintainer on #5199: v8 only); see the plan's Intent Log.
