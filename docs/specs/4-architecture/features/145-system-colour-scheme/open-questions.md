# Open Questions – Feature 145

Open questions for [Feature 145](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-145-01~~ | 145 | High | Where the choice lives: admin default becomes a three-way `color_scheme` replacing `dark_mode_enabled`, browser choice gains System (A); admin stays boolean, System only per browser (B); a second admin boolean `dark_mode_follow_system_enabled` (C); per browser only through Nuxt UI's own colour mode (D) | Resolved (A; contributor 2026-12-27, spec FR-145-01, FR-145-02, DO-145-01, DO-145-02, S-145-14 … 16; ADR-145-01) | 2026-12-26 | 2026-12-27 |
| ~~Q-145-02~~ | 145 | High | No flash at first paint: static inline script as the first child of `<body>`, class stays on `<body>`, hash in `script-src` (A); same script in `<head>` with the class moved to `<html>` (B); CSS only (C); no first-paint handling (D) | Resolved (A; contributor 2026-12-27, spec FR-145-03, NFR-145-01, NFR-145-02, S-145-12, S-145-16, S-145-18; ADR-145-01) | 2026-12-26 | 2026-12-27 |
| ~~Q-145-03~~ | 145 | Medium | Device changes while the page is open: follow at once with `usePreferredDark()` (A); only at the next load (B) | Resolved (A; contributor 2026-12-27, spec FR-145-04, S-145-03 … 05) | 2026-12-26 | 2026-12-27 |
| ~~Q-145-04~~ | 145 | Medium | Controls: select in General + the two inactive schemes in Spotlight (A); segmented control + one cycling Spotlight action (B); select + three Spotlight actions with a check (C) | Resolved (A; contributor 2026-12-27, spec FR-145-06, FR-145-07, NFR-145-05, S-145-11, S-145-17) | 2026-12-26 | 2026-12-27 |
| ~~Q-145-05~~ | 145 | Medium | Landing, login, frame, embed: no special case, embed and Blade-only pages out of scope (A); embed follows the device too (B); landing and frame always dark (C) | Resolved (A; contributor 2026-12-27, spec FR-145-08, N2) | 2026-12-26 | 2026-12-27 |
| ~~Q-145-06~~ | 145 | Medium | Strings: new keys in every locale (English), dead keys removed, Spotlight keys reused (A); reuse `settings.system.use_dark_mode` with new English text (B) | Resolved (A; contributor 2026-12-27, spec FR-145-09, DO-145-04, S-145-19) | 2026-12-26 | 2026-12-27 |

## Question Details

### ~~Q-145-01~~ — Where the choice lives

**Outcome (contributor 2026-12-27): A.** New admin config `color_scheme` (light, dark, system) replaces `dark_mode_enabled`; each browser can still choose its own, now including System (FR-145-01, FR-145-02, DO-145-01, DO-145-02, S-145-14 … 16, ADR-145-01).

**Context.** The admin setting `dark_mode_enabled` (boolean, default `1`) is baked into `<body>`; each browser can override it with `dark` or `light` (`lychee-dark-mode-override`, written by the Spotlight action for non-admins). The discussion asks for "three options for Lychee". Config conventions: booleans are `is_*`/`*_enabled`, choices are a `type_range` like `date_prefix|alphabetical` with an enum in `app/Enum` read through `getValueAsEnum()`. `BaseConfigMigration` only inserts and deletes rows (`up()`/`down()` are final), so carrying a value over from another key is a plain `Migration`, as `2026_05_30_000001_add_timeline_albums_root_enabled.php` does.

**Option A (recommended): both, admin default three-way.**
- Idea: new config `color_scheme` (`light|dark|system`, `App\Enum\ColorScheme`, `cat` `config`, order 0). A migration inserts it from `dark_mode_enabled` (`1` → `dark`, `0` → `light`) and deletes `dark_mode_enabled`; `down()` maps back (`dark` and `system` → `1`, `light` → `0`). The browser choice accepts `system` as a third value under the same key.
- Spec impact: FR-145-01, FR-145-02, DO-145-01, DO-145-02, DO-145-04; S-145-14 … 16.
- Pros: ✅ an admin can make every visitor follow their device, which is what most public galleries want from the request; ✅ the shape the maintainer uses for choices (enum + `type_range`); ✅ existing installs keep their scheme.
- Cons: ❌ a config migration and lang changes in 26 locales; ❌ v7's dark-mode switch disappears (it reads `dark_mode_enabled`; the scheme stays editable in v7's All settings list).

**Option B: per browser only.**
- Idea: `dark_mode_enabled` stays; `system` is only a browser choice (Spotlight).
- Spec impact: FR-145-01 dropped; no migration, no enum, no `all_settings` keys.
- Pros: ✅ frontend only, smallest diff; ✅ v7 untouched.
- Cons: ❌ guests never follow their device unless each opens Spotlight; ❌ the admin page still offers only on/off.

**Option C: a second admin boolean.**
- Idea: keep `dark_mode_enabled` and add `dark_mode_follow_system_enabled`; when on, the device decides and `dark_mode_enabled` only applies without JavaScript.
- Spec impact: FR-145-01 becomes a `BaseConfigMigration` adding one boolean; two switches in General.
- Pros: ✅ `BaseConfigMigration` as is; ✅ v7's switch keeps working.
- Cons: ❌ two settings for one choice, one of which is ignored while the other is on; the maintainer prefers enums for choices.

**Option D: Nuxt UI's own colour mode.**
- Idea: keep the `colorMode` plugin, drop `dark_mode_enabled` and Lychee's override, use Nuxt UI's `useColorMode()` and `UColorModeSelect`.
- Spec impact: FR-145-01 … 03, FR-145-05 replaced.
- Pros: ✅ ready-made select and state.
- Cons: ❌ no admin default: vueuse writes `vueuse-color-scheme=auto` on the first visit, so every browser starts on System; ❌ the class sits on `<html>` (see Q-145-02 B); ❌ the plugin runs after the first paint, so the flash stays.


### ~~Q-145-02~~ — No flash at first paint

**Outcome (contributor 2026-12-27): A.** Static inline script as the first child of `<body>`, class stays on `<body>`, its hash in `script-src` (FR-145-03, NFR-145-01, NFR-145-02, S-145-12, S-145-16, S-145-18, ADR-145-01).

**Context.** Module scripts (`@vite`) run after the first paint, so a scheme decided in `app-v8.ts` flashes; this already happens today for a browser override. The CSP allows inline scripts only by SHA-256 hash (`config/secure-headers.php`, `script-src.hashes.sha256` lists the legacy v4 redirect in `vueapp.blade.php` and the form in `update/error.blade.php`; no nonces, `add-generated-nonce` is `false`; with PayPal configured the hashes are dropped and `'unsafe-inline'` is allowed). `SecureHeadersConfigTest::testScriptHashesMatchTheInlineScripts` compares the list with the scripts, but reads only the first `<script>` of each view. `<x-style />` sets admin-picked palettes as `--ui-color-*` on `:root`, while `app-v8.css` sets the dark neutral palette under `.dark` with the same specificity.

**Option A (recommended): inline script first in `<body>`, class on `<body>`.**
- Idea: the static script of the spec appendix as the first child of `<body>`; the admin default in `data-color-scheme` on `<body>`, the server still renders `dark` for the admin default `dark`; hash added to the list; the test reads every inline script.
- Spec impact: FR-145-03, NFR-145-01, NFR-145-02; S-145-12, S-145-16, S-145-18.
- Pros: ✅ no flash (the script runs before anything in `<body>` is parsed, after the head stylesheets); ✅ the class stays where Lychee and its readers (`ColorField`, PrimeVue's `.dark` in v7) expect it; ✅ the dark neutrals keep winning over an admin-picked neutral palette, as today; ✅ fixes today's flash for browser overrides too.
- Cons: ❌ one more hash to keep in sync (the test catches drift); ❌ differs in placement from the Tailwind snippet the maintainer linked (same logic, `<body>` instead of `<html>`).

**Option B: inline script in `<head>`, class on `<html>`.**
- Idea: the Tailwind snippet as linked: `document.documentElement.classList.toggle(…)` in `<head>`; the server bakes `dark` on `<html>`.
- Spec impact: FR-145-03 and every `<body>` reader move to `<html>`.
- Pros: ✅ exactly the linked approach; Nuxt UI and vueuse use `<html>` as well.
- Cons: ❌ changes the cascade: `.dark` and `<x-style />`'s `:root` then target the same element and the admin's custom neutral palette replaces the dark neutrals; ❌ more readers to move (`ColorField`, v7's toggles, which add and remove the class on `<body>`).

**Option C: CSS only.**
- Idea: extend the `dark` variant with a `@media (prefers-color-scheme: dark)` branch for `[data-color-scheme=system]`, no script.
- Spec impact: FR-145-03 replaced; `app-v8.css` (and v7's `app.css`) change.
- Pros: ✅ no script, no CSP change.
- Cons: ❌ every `dark:` utility and the `.dark` block are generated twice; ❌ browser choices still need JavaScript, so their flash stays; ❌ JavaScript readers (Insights, `ColorField`) still need `matchMedia`.

**Option D: no first-paint handling.**
- Idea: decide in `app-v8.ts`, as the override does today.
- Spec impact: FR-145-03 and NFR-145-01 dropped.
- Pros: ✅ no Blade or CSP change.
- Cons: ❌ a flash of the wrong scheme on every load in System mode on a dark device.


### ~~Q-145-03~~ — Device changes while the page is open

**Outcome (contributor 2026-12-27): A.** System follows device changes at once through `usePreferredDark()` (FR-145-04, S-145-03 … 05).

**Context.** Devices switch between light and dark at sunset or by schedule; a gallery tab can stay open for hours.

**Option A (recommended): follow at once.**
- Idea: `usePreferredDark()` from `@vueuse/core` (already a dependency) in the store; it registers the `matchMedia` `change` listener for the life of the page.
- Spec impact: FR-145-04; S-145-03 … 05.
- Pros: ✅ what the request describes; ✅ one line, no new dependency; ✅ Insights charts follow through `is_dark`.
- Cons: ❌ one listener per page (negligible).

**Option B: next load only.**
- Idea: only the inline script reads the device.
- Spec impact: FR-145-04 dropped.
- Pros: ✅ no listener.
- Cons: ❌ an open tab keeps the old scheme until reload.


### ~~Q-145-04~~ — Controls

**Outcome (contributor 2026-12-27): A.** Select in Settings › General, the two inactive schemes as Spotlight actions (FR-145-06, FR-145-07, NFR-145-05, S-145-11, S-145-17).

**Context.** Today: a switch "Use dark mode for Lychee" in Settings › General (admin, writes `dark_mode_enabled` and toggles the `<body>` class directly), the `dark_mode_enabled` hack in `Settings.vue` for the All settings list, and one Spotlight action showing the opposite scheme ("Switch to light mode" / "Switch to dark mode"; admins write the admin default, others the browser override). General shows every other enumerated setting with `SelectOptionsField` (options in `resources/js/config/constants.ts`). No header, landing or login control exists.

**Option A (recommended): select + two Spotlight actions.**
- Idea: General: `SelectOptionsField` "Colour scheme" with Light, Dark, System (UI-145-01). Spotlight: the two schemes that are not active, with sun, moon and monitor icons (UI-145-02). Admin/guest split as today.
- Spec impact: FR-145-06, FR-145-07, NFR-145-05; S-145-11, S-145-17.
- Pros: ✅ the same control as every other choice on the General tab; ✅ Spotlight keeps today's "switch to the other one" pattern, now with two targets, each one step away.
- Cons: ❌ the actions group gains one item.

**Option B: segmented control + one cycling action.**
- Idea: General: three buttons in a `UFieldGroup`; Spotlight: one action cycling Light → Dark → System.
- Spec impact: FR-145-06/07 rewritten, mock-ups redrawn.
- Pros: ✅ all three schemes visible at a glance in General; ✅ Spotlight keeps one item.
- Cons: ❌ a new pattern on the settings page; ❌ the cycle can take two steps and its label must name the next state.

**Option C: select + three actions with a check.**
- Idea: as A, but Spotlight always lists all three, the active one checked.
- Spec impact: FR-145-07, UI-145-02.
- Pros: ✅ shows the current scheme.
- Cons: ❌ three permanent items, one of which does nothing.


### ~~Q-145-05~~ — Landing, login, frame and embed

**Outcome (contributor 2026-12-27): A.** No special case for landing, login and frame (frame stays black); embed widget and Blade-only pages out of scope (FR-145-08, N2).

**Context.** Landing (`Landing.vue` and its four layouts), login (`LoginPage.vue`) and the photo frame (`Frame.vue`) are routes of the same v8 page, so they follow the `<body>` class; none uses a `dark:` variant, the frame draws a fixed `bg-neutral-950`. The embed widget (`resources/js/embed`, built by `vite.embed.config.ts`) runs on third-party pages with its own styles and has no dark styles at all. Install, update and error pages are plain Blade.

**Option A (recommended): no special case.**
- Idea: landing, login and frame follow the scheme like every other route; the frame stays black; the embed widget and the Blade-only pages stay as they are.
- Spec impact: FR-145-08, N2.
- Pros: ✅ no code; ✅ one rule everywhere.
- Cons: ❌ an embed on a dark third-party site stays as it is today.

**Option B: the embed widget follows the device too.**
- Idea: `prefers-color-scheme` styles in the embed bundle.
- Spec impact: new FR for `resources/js/embed`.
- Pros: ✅ embeds match dark host pages.
- Cons: ❌ new behaviour on sites Lychee does not control; a separate feature with its own question (host page vs device).

**Option C: landing and frame always dark.**
- Idea: force `dark` on those routes.
- Spec impact: new FR, route-specific class handling.
- Pros: ✅ photo-first pages look the same everywhere.
- Cons: ❌ changes today's landing page on light instances; ❌ special cases in the scheme logic.


### ~~Q-145-06~~ — Strings

**Outcome (contributor 2026-12-27): A.** New keys in every locale with English text, dead keys removed, Spotlight keys reused (FR-145-09, DO-145-04, S-145-19).

**Context.** New keys go into every `lang/<locale>` with the English text (translation happens on Weblate); `LangTest` fails when a key is missing in a locale, `ConfigTranslationKeysTest` when a config has no `all_settings` entry. Existing: `settings.system.use_dark_mode` ("Use dark mode for Lychee"), `search-palette.dark_mode`, `search-palette.light_mode`, `all_settings.documentation.dark_mode_enabled`, `all_settings.details.dark_mode_enabled`.

**Option A (recommended): new keys, dead keys removed.**
- Idea: add the keys of DO-145-04 in all 26 locales with English text, remove `settings.system.use_dark_mode` and the two `dark_mode_enabled` entries everywhere, reuse the two Spotlight keys.
- Spec impact: FR-145-09, DO-145-04; S-145-19.
- Pros: ✅ no translation keeps saying "Use dark mode" above a three-way select; ✅ no dead keys.
- Cons: ❌ about 10 changed lines in each of 26 locales (scripted copy).

**Option B: reuse `use_dark_mode`.**
- Idea: keep the key as the select's label with new English text.
- Spec impact: DO-145-04 smaller.
- Pros: ✅ fewer lines.
- Cons: ❌ 25 locales show the old "use dark mode" meaning until Weblate catches up; ❌ key name no longer matches its text.
