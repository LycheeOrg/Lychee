# Feature 145 – System Colour Scheme

| Field | Value |
|-------|-------|
| Status | In review – I1 … I4 and the browser check (T-145-14) done, [#5205](https://github.com/LycheeOrg/Lychee/pull/5205) |
| Last updated | 2026-12-27 |
| Owners | Siddo987 |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #145 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
Discussion [#3294](https://github.com/LycheeOrg/Lychee/discussions/3294) asks for three colour schemes, light, dark and system, where system follows the device ("light during the day, dark during the night"). The maintainer left it as a good first issue and pointed to Tailwind's [system theme support](https://tailwindcss.com/docs/dark-mode#with-system-theme-support): a tiny inline script that sets the `dark` class before the first paint.

Today (master `71688b25`) the scheme comes from three places:
- the admin setting `dark_mode_enabled` (boolean, `config`, default `1`), which `vueapp.blade.php` bakes into the page as `<body class="antialiased dark">`;
- a per-browser override in `localStorage` (`lychee-dark-mode-override`, `dark` or `light`), applied by `applyStoredDarkModePreference()` in `app-v8.ts`, which runs in a deferred module script, after the browser may already have painted, so a browser whose override differs from the admin setting can flash the wrong scheme on load;
- Nuxt UI's own colour mode: the `ui()` Vite plugin defaults to `colorMode: true`, and its Vue plugin calls vueuse's `useDark()` on install. That sets `dark` on `<html>` whenever the device prefers dark, stores `vueuse-color-scheme=auto` and follows device changes. Since the Tailwind variant is `&:where(.dark, .dark *)`, v8 is dark on every dark device, whatever the admin or the browser chose (checked in headless Chromium against the built master bundle: emulated dark gives `<html class="dark">`, the zinc neutrals and `vueuse-color-scheme: auto`, with no `dark` on `<body>`). Lychee's own code never reads `prefers-color-scheme`.

This feature makes the scheme one three-way choice (light, dark, system) that Lychee alone sets on `<body>`, applies it before the first paint and follows device changes while the page is open (ADR-145-01). Layers: one config migration and enum, `vueapp.blade.php` and its CSP hash, the v8 frontend (a small Pinia store, `useDarkMode`, Settings › General, Settings › All settings, Spotlight, two readers), Vite config, strings in every locale. v7 is left as it is (N1).

Each requirement names the question it settles (all resolved as option A).

## Goals
- G1: an admin sets the default scheme to Light, Dark or System; every browser can pick its own.
- G2: System follows the device at load and while the page is open, without a flash of the other scheme.
- G3: Light and Dark mean what they say on every device (the Nuxt UI colour mode no longer overrides them).

## Non-Goals
- N1: any change under `resources/js/v7`; v7 is left as it is (maintainer on [#5199](https://github.com/LycheeOrg/Lychee/pull/5199): "Don't care about v7 with this. Just focus on v8."). v8 does not depend on it (`app-v8.ts` imports nothing from `resources/js/v7`). v7 shares `vueapp.blade.php`, so it renders the scheme at load. Its dark-mode switch hides itself once `dark_mode_enabled` is gone (`v-if="dark_mode_enabled !== undefined"` in `v7/components/settings/General.vue`); its code stays, as does the `settings.system.use_dark_mode` string it reads. Its All settings list still edits `color_scheme`, with the generic choice buttons labelled with the raw values `light`, `dark`, `system`. A save there changes only the admin default: it does not remove this browser's own choice (the clearing of FR-145-06 is v8 code), so where one is stored it still wins, by design (FR-145-02).
- N2: the embed widget (`resources/js/embed`, own bundle on third-party pages, no dark styles today) and the Blade-only pages (install, update, error), Q-145-05.
- N3: a scheme per user account synced across devices; a visible scheme control for guests outside Spotlight.
- N4: clean-up of `vueuse-color-scheme` left in browsers by the Nuxt UI colour mode (no longer read, harmless).

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-145-01 | Admin default: config `color_scheme` (`cat` `config`, order 0, `type_range` `light\|dark\|system`, enum `App\Enum\ColorScheme` with `LIGHT`, `DARK`, `SYSTEM`) replaces `dark_mode_enabled`. A migration inserts it with `dark` where `dark_mode_enabled` is `1` and `light` where it is `0`, then deletes `dark_mode_enabled`; `down()` restores `1` for `dark` and `system`, `0` for `light`. | Existing installs keep their scheme; fresh installs get `dark` (the old default). | Values outside the range are rejected by the existing `setConfigs` validation of `type_range`. | — | — | Q-145-01 A; ADR-145-01; maintainer checklist (enums, `*_enabled` only for booleans). |
| FR-145-02 | Browser choice: `light`, `dark` or `system` in `localStorage` under the existing key `lychee-dark-mode-override`; it wins over the admin default; no entry means the admin default. | Existing `dark`/`light` entries keep working. | Only Lychee writes the key; any other value counts as light, as today (`readStoredPreference`). | `localStorage` unavailable (private mode): the choice applies to the open page only. | — | Q-145-01 A; `useDarkMode.ts` (#4656). |
| FR-145-03 | First paint: the server renders `<body class="antialiased[ dark]" data-color-scheme="<admin default>">` (`dark` only for the admin default `dark`). A static inline `<script>` in `<head>`, before every stylesheet, sets `dark` on `<body>` in the microtask after the parser inserts it (a script after a stylesheet waits for it, and Chromium can paint the server class meanwhile) from the browser choice or else the admin default, using `matchMedia("(prefers-color-scheme: dark)")` for `system`. Its SHA-256 joins the list `secure-headers.csp.script-src.hashes.sha256` uses without PayPal (NFR-145-02). The tag has no attributes (`SecureHeadersConfigTest` finds the scripts by the literal `<script>`). | No flash in any combination of default, choice and device (NFR-145-01). | — | Script blocked (custom CSP): the server class still shows the admin's light or dark. | — | Q-145-02 A; ADR-145-01; discussion #3294. |
| FR-145-04 | Live switching: while the scheme is `system`, a device change (`matchMedia` `change`) flips `dark` on `<body>` without reload; Insights charts follow (`is_dark` is reactive). | — | `light`/`dark` ignore device changes. | — | — | Q-145-03 A. |
| FR-145-05 | Single source: the Nuxt UI colour mode is turned off (`colorMode: false` in the `ui()` options of `vite.config.ts`), so nothing writes `dark` on `<html>`. | Light stays light on a dark device. | — | — | — | G3; Overview. |
| FR-145-06 | Settings › General: the "Use dark mode" switch becomes a select "Colour scheme" (Light, Dark, System). Settings › All settings: `ConfigGroup.vue` renders `color_scheme` with the same `SelectOptionsField` (the generic branch for `|` types would show the raw values as buttons). Saving `color_scheme` in either place applies it at once and removes this browser's own choice, as the admin Spotlight action does today (replaces the `dark_mode_enabled` hack in `Settings.vue`). | Toast as for other General settings. | — | Save fails: the scheme stays as it was; the error is reported as for every other setting. | — | Q-145-04 A. |
| FR-145-07 | Spotlight: the actions group lists the two schemes that are not active ("Switch to light mode", "Switch to dark mode", "Follow the system theme"). Admins (`settings.can_edit`) save the admin default, as today; everyone else saves the browser choice. | Choice applied at once, palette closes. | — | Admin save fails: previous scheme restored, error toast (`useSpotlightSystemActions` catches the rejection with the toast `SpotlightSearch.vue` passes in, as `useSpotlightGalleryActions` does; unhandled today). | — | Q-145-04 A. |
| FR-145-08 | Readers: `useInsightsTheme` and `ColorField` (default swatch of `neutral_color`) read `is_dark` from the store instead of the `<body>` class or the old module ref; an empty `neutral_color` the admin has not touched follows a scheme change. Landing, login and the photo frame get no special case: they render inside `#app` and follow `<body>`; the frame keeps its fixed `bg-neutral-950`. | — | — | — | — | Q-145-05 A. |
| FR-145-09 | Strings: new keys with English text in all 26 locales; dead keys removed in all locales, keys v7 still reads kept (DO-145-04). | `LangTest`, `ConfigTranslationKeysTest` green. | — | — | — | Q-145-06 A; maintainer checklist (lang). |
| ~~FR-145-10~~ | Dropped (2026-12-27): v7 is left as it is, its dark-mode code included (N1). | — | — | — | — | Maintainer on #5199. |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-145-01 | No flash of the other scheme at first paint for every admin default × browser choice × device scheme. | G2 | Vitest runs the inline script for the matrix (S-145-12); browser check in Chromium with emulated `prefers-color-scheme`, cache disabled, slow CPU. | `vueapp.blade.php` | Discussion #3294 (maintainer's link). |
| NFR-145-02 | Without PayPal, `script-src` keeps no `'unsafe-inline'`; the new script is allowed by hash only, so its hash goes into the hash list of the non-PayPal branch (Lychee uses hashes, `add-generated-nonce` is `false`). With `PAYPAL_CLIENT_ID` set, `config/secure-headers.php` allows `'unsafe-inline'` and lists no hashes, as today, so the script runs there under `'unsafe-inline'`. | Security | `SecureHeadersConfigTest` hashes every inline script of `vueapp.blade.php` (S-145-18); `testPayPalDropsTheScriptHashes` stays green. | `config/secure-headers.php` | Knowledge map, Security Headers. |
| NFR-145-03 | No new dependency: device tracking uses `usePreferredDark()` from `@vueuse/core` (already a dependency). | AGENTS.md | `package.json` unchanged. | — | AGENTS.md. |
| NFR-145-04 | A throwing `localStorage` never breaks the page or the script. | Private browsing | S-145-07, S-145-12. | — | `useDarkMode.ts` today. |
| NFR-145-05 | The select has a visible label; each Spotlight action has a text label and an icon (`lucide:sun`, `lucide:moon`, `lucide:monitor`). | Accessibility | Vitest on labels; keyboard pass in the browser check. | — | — |

## UI / Interaction Mock-ups

UI-145-01 – Settings › General, System section (admin):

```
+----------------------------------------------------------------------+
| System                                                               |
|                                                                      |
|  Colour scheme                               [ System           v ]  |
|                                               ┌──────────────────┐   |
|                                               │   Light          │   |
|                                               │   Dark           │   |
|                                               │ ✓ System         │   |
|                                               └──────────────────┘   |
|  Primary color                               [ ■ #00a6f4         ]   |
|  Language used by Lychee                     [ English          v ]  |
+----------------------------------------------------------------------+
   ✓ saved: applied at once, this browser's own choice cleared
```

UI-145-02 – Spotlight, actions group (scheme currently Dark):

```
+------------------------------------------------------+
| (search) Search albums, photos or jump to a page…    |
|------------------------------------------------------|
| Actions                                              |
|   (sun)      Switch to light mode                    |
|   (monitor)  Follow the system theme                 |
|   (gear)     Settings                                |
|   ...                                                |
+------------------------------------------------------+
   Light active  → shows: Switch to dark mode, Follow the system theme
   System active → shows: Switch to light mode, Switch to dark mode
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-145-01 | No browser choice: the store's scheme is the `data-color-scheme` of `<body>`. |
| S-145-02 | Browser choice `light` with admin default `dark`: light. |
| S-145-03 | Scheme `system`, device dark: `is_dark` true, `<body>` has `dark`. |
| S-145-04 | Scheme `system`, device turns light while open: `dark` removed without reload. |
| S-145-05 | Scheme `light` or `dark`: a device change does nothing. |
| S-145-06 | `set('system')` stores `system` and applies it. |
| S-145-07 | `localStorage` throws: `set()` still applies to the page, no error. |
| S-145-08 | Admin `setGlobal('system')`: one `setConfigs` with `color_scheme=system`, browser choice removed. |
| S-145-09 | `setGlobal()` fails: the scheme the server holds is restored, also when two queued saves both fail; error passed on. |
| S-145-10 | Two quick `setGlobal()` calls reach the server in order. |
| S-145-11 | Spotlight lists the two inactive schemes; an admin's pick calls `setGlobal`, a guest's `set`; a failing `setGlobal` shows an error toast. |
| S-145-12 | Inline script, every admin default × choice (none, light, dark, system) × device: `dark` exactly when expected; throwing `localStorage` falls back to the admin default. |
| S-145-13 | Installing the Nuxt UI plugin writes no `vueuse-color-scheme` and leaves `<html>` without `dark`. |
| S-145-14 | Migration up: `1` → `dark`, `0` → `light`, `dark_mode_enabled` gone. |
| S-145-15 | Migration down: `dark`/`system` → `1`, `light` → `0`, `color_scheme` gone. |
| S-145-16 | `GET /gallery` with each admin default: `<body>` class and `data-color-scheme` as FR-145-03, script present. |
| S-145-17 | Settings › General select saves `color_scheme` and applies; failure restores (UI-145-01). Settings › All settings renders `color_scheme` as the same select. |
| S-145-18 | `SecureHeadersConfigTest`: the listed hashes equal the hashes of every inline script in `vueapp.blade.php` and `update/error.blade.php`. |
| S-145-19 | `LangTest` and `ConfigTranslationKeysTest`: new keys present in every locale, removed keys gone. |

## Test Strategy
Tests are written first and fail before the code they cover (plan, increments I1 … I5).
- **Migration (PHP):** `tests/Feature_v3/Settings/ColorSchemeMigrationTest.php`, modelled on `TimelineDateFormatDefaultsMigrationTest` (S-145-14, S-145-15).
- **Page (PHP):** `tests/Feature_v3/ColorScheme/ColorSchemePageTest.php`, modelled on `ClientCacheMetaTest` (S-145-16).
- **CSP (PHP):** `tests/Unit/Config/SecureHeadersConfigTest.php`, `testScriptHashesMatchTheInlineScripts` reads every `<script>` block, not only the first (S-145-18).
- **Strings (PHP):** existing `tests/Unit/LangTest.php`, `tests/Unit/ConfigTranslationKeysTest.php` (S-145-19).
- **Frontend (Vitest, `vp test`):** `resources/js/tests/stores/ColorSchemeState.test.ts` (S-145-01 … 05), `resources/js/tests/v8/composables/useDarkMode.test.ts` (S-145-06 … 10), `resources/js/tests/v8/composables/spotlight/useSpotlightSystemActions.test.ts` (S-145-11), `resources/js/tests/views/vueappColorScheme.test.ts` (runs the script cut from the Blade view, S-145-12), `resources/js/tests/v8/nuxtUiColorMode.test.ts` (S-145-13), `resources/js/tests/v8/components/settings/General.colorScheme.test.ts` (S-145-17). `matchMedia` is stubbed as in `AlbumCommentColumn.test.ts`, but the stub keeps the `change` listener so S-145-04 can fire it.
- **Browser check:** Chromium with emulated light/dark, admin default × browser choice, flip the emulated scheme while open, 390 px Spotlight, keyboard in the select.

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-145-01 | `App\Enum\ColorScheme: string` (`LIGHT='light'`, `DARK='dark'`, `SYSTEM='system'`), transformed to `App.Enum.ColorScheme`. | backend, TS types |
| DO-145-02 | Config `color_scheme` (FR-145-01), read in the view with `request()->configs()->getValueAsEnum('color_scheme', ColorScheme::class)`. | migration, view |
| DO-145-03 | Pinia store `resources/js/stores/ColorSchemeState.ts` (`useColorSchemeStore`, created in `app-v8.ts` before mount): state `default_scheme` (from `data-color-scheme`; a `data-` attribute and not `InitConfig`, because the script needs it before the first paint and before any request), `browser_scheme` (`localStorage` value, an empty value read as `null` like the script does); `scheme`, `is_system_dark` (`usePreferredDark()`), `is_dark`; one `watch` toggles `dark` on `<body>`. `useDarkMode()` keeps the writes: `set(scheme)` and `setGlobal(scheme)` (serialised `setConfigs`, rollback, clears the browser choice), plus `applyGlobal(scheme)` for a `color_scheme` already saved through the settings store by General or All settings (applies it and clears the browser choice); `applyStoredDarkModePreference()`, `toggle()` and `toggleGlobal()` are removed. | v8 |
| DO-145-04 | Strings. New: `settings.system.color_scheme` "Colour scheme", `settings.system.color_scheme_light` "Light", `…_dark` "Dark", `…_system` "System"; `search-palette.system_mode` "Follow the system theme"; `all_settings.documentation.color_scheme` "Colour scheme of Lychee", `all_settings.details.color_scheme` "System follows the light or dark setting of each visitor's device. Visitors can still pick their own scheme in the search palette; an administrator's pick there changes this setting.". Removed: `all_settings.*.dark_mode_enabled` (no config left to describe; `ConfigTranslationKeysTest` rejects orphans). Kept: `settings.system.use_dark_mode`, which v8 no longer reads but v7's `General.vue` still does (N1). Reused: `search-palette.dark_mode`, `search-palette.light_mode`. | `lang/*` |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-145-01 | REST `POST /api/v2/Settings::setConfigs` | Unchanged endpoint; writes `color_scheme`. | Existing validation of `type_range`. |

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-145-01 | General select | FR-145-06, mock-up above. |
| UI-145-02 | Spotlight actions | FR-145-07, mock-up above. |

## Telemetry & Observability
None: a display preference, no logs or events.

## Documentation Deliverables
- Roadmap row (Planning now; status updates during implementation).
- Knowledge map at implementation: Security Headers entry ("two `script-src` hashes" becomes three) and a short "Colour scheme (Feature 145)" entry (config, inline script, store, Nuxt UI colour mode off).
- How-to `docs/specs/2-how-to/customize-v8-nuxt-ui.md` at implementation: the dark-mode check ("Settings → General → dark mode") and the paragraph saying no colour mode is wired up (today already wrong, the `colorMode` default is on) describe the store, the select and `colorMode: false`.
- ADR-145-01 (Q-145-01, Q-145-02), added with this spec.

## Fixtures & Sample Data
None.

## Spec DSL

```
domain_objects:
  - id: DO-145-01
    name: App\Enum\ColorScheme
    values: [light, dark, system]
  - id: DO-145-02
    name: config color_scheme
    type_range: "light|dark|system"
    replaces: dark_mode_enabled
  - id: DO-145-03
    name: useColorSchemeStore
    state: [default_scheme, browser_scheme]
    derived: [scheme, is_system_dark, is_dark]
routes:
  - id: API-145-01
    method: POST
    path: /api/v2/Settings::setConfigs
ui_states:
  - id: UI-145-01
    description: Colour scheme select in Settings › General
  - id: UI-145-02
    description: Two inactive schemes as Spotlight actions
```

## Appendix
Inline script proposed for FR-145-03 (static text, so its hash is stable; no Blade inside):

```
<script>
new MutationObserver(function (records, observer) {
	var body = document.body;
	if (body === null) {
		return;
	}
	observer.disconnect();
	var scheme = body.dataset.colorScheme;
	try {
		scheme = localStorage.getItem("lychee-dark-mode-override") || scheme;
	} catch (e) {}
	body.classList.toggle("dark", scheme === "dark" || (scheme === "system" && matchMedia("(prefers-color-scheme: dark)").matches));
}).observe(document.documentElement, { childList: true });
</script>
```

The store (DO-145-03) uses the same rule, so script and store never disagree: `dark` for `dark`, the device for `system`, light otherwise.
