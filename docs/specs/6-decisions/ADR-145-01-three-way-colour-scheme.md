# ADR-145-01: One three-way `color_scheme` config, applied before the first paint by a hashed inline script

- **Status:** Accepted
- **Date:** 2026-12-27
- **Related features/specs:** Feature 145 (docs/specs/4-architecture/features/145-system-colour-scheme/spec.md)
- **Related open questions:** Q-145-01, Q-145-02

## Context

Discussion #3294 asks for light, dark and system, where system follows the device. Today the scheme comes from the boolean admin config `dark_mode_enabled`, baked into `<body>` by `vueapp.blade.php`, and from a per-browser override in `localStorage` that `app-v8.ts` applies in a deferred module script, after the browser may have painted. On top of that, Nuxt UI's colour mode (on by default in the `ui()` Vite plugin) puts `dark` on `<html>` whenever the device prefers dark, so v8 is dark on dark devices whatever the admin or the browser chose.

A system scheme has to be decided in the browser, because only the browser knows the device setting. Deciding it in a module script flashes the other scheme on load. The CSP allows inline scripts only by SHA-256 hash (`config/secure-headers.php`; no nonces).

Affected modules: configs (migration, `App\Enum\ColorScheme`), `vueapp.blade.php`, `config/secure-headers.php`, the v8 frontend (store, `useDarkMode`, Settings, Spotlight), `vite.config.ts`, `lang/*`.

## Decision

1. The admin default is one config `color_scheme` (`light|dark|system`, enum `App\Enum\ColorScheme`) that replaces `dark_mode_enabled`. A plain `Migration` carries the value over (`1` → `dark`, `0` → `light`) and maps it back in `down()` (`dark`, `system` → `1`); `BaseConfigMigration` cannot carry a value (its `up()` and `down()` are final), and `2026_05_30_000001_add_timeline_albums_root_enabled.php` is the precedent. The browser choice keeps its key and gains `system`.
2. A static inline script in `<head>`, before every stylesheet, sets `dark` on `<body>` as soon as the parser inserts it (a `MutationObserver`; a script placed after a stylesheet waits for it, and Chromium can paint the server class meanwhile) from the browser choice or else the admin default (read from `data-color-scheme` on `<body>`), with `matchMedia` for `system`. It contains no Blade, so its hash is stable, and its SHA-256 joins the existing `script-src` hash list. The server still renders `dark` for the admin default `dark`, so the page is right without JavaScript too.
3. The class stays on `<body>`, where Lychee and its readers expect it; nothing writes `dark` on `<html>` (Nuxt UI `colorMode: false`).

## Consequences

### Positive
- One setting for one choice, in the enum shape used for other choices; existing installs keep their scheme.
- No flash in any combination of admin default, browser choice and device, including today's flash for a browser override.
- Light and Dark mean what they say on every device.
- Without PayPal, `script-src` keeps no `'unsafe-inline'`; with PayPal it allows `'unsafe-inline'` and lists no hashes, as today.

### Negative
- One more hash to keep in sync; `SecureHeadersConfigTest` then checks every inline script of the view, not only the first.
- v7's dark-mode switch hides itself (its config is gone); v7 is otherwise left as it is and still edits `color_scheme` in its All settings list.
- Visitors on dark devices who saw dark on an instance set to light now see light, as configured.

## Alternatives Considered

- Q-145-01 B, per browser only: no migration, but guests never follow their device unless each opens Spotlight.
- Q-145-01 C, a second boolean `dark_mode_follow_system_enabled`: two settings for one choice, one ignored while the other is on.
- Q-145-01 D, Nuxt UI's own colour mode: no admin default, the class on `<html>`, and it runs after the first paint.
- Q-145-02 B, the script in `<head>` with the class on `<html>`: `.dark` and `<x-style />`'s `:root` then target the same element, and an admin-picked neutral palette replaces the dark neutrals.
- Q-145-02 C, CSS only: every `dark:` utility generated twice, and browser choices still flash.
- Q-145-02 D, no first-paint handling: a flash on every load in System mode on a dark device.

## Security / Privacy Impact

- The CSP stays hash-only for inline scripts. The script reads only `localStorage` and `matchMedia` and writes one class.
- No new data leaves the browser; the browser choice stays in `localStorage`.

## Operational Impact

- One migration, reversible.
- One `matchMedia` listener per page while the scheme is System; no server cost.

## Links

- Related spec sections: `docs/specs/4-architecture/features/145-system-colour-scheme/spec.md` (FR-145-01 … FR-145-05, NFR-145-01, NFR-145-02)
- Related issues / PRs: discussion #3294, #4656 (`useDarkMode`)
