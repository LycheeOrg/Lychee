# Feature 130 Tasks – Magic Link Login

_Status: Done_  
_Last updated: 2026-12-06_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.

## Checklist
- [x] T-130-01 – Settings and mail configuration (FR-130-02, FR-130-12 settings, S-130-20).  
  _Intent:_ `MailConfigurationTest` red first; config migration (two keys, level 2), `PRO_FIELDS`, `all_settings.php` in every locale, `MailConfiguration`.  
  _Verification commands:_ `php artisan test --filter=MailConfigurationTest`, `--filter=ConfigTranslationKeysTest`, `make phpstan`.

- [x] T-130-02 – Feature gate (FR-130-01, S-130-06).  
  _Intent:_ `MagicLinkFeatureTest` red first; `MagicLinkFeature::isActive()` (both merged into `MagicLinkSigner` / `MagicLinkSignerTest` by T-130-16).  
  _Verification commands:_ `php artisan test --filter=MagicLinkSignerTest`, `make phpstan`.

- [x] T-130-03 – Token parser (FR-130-07, NFR-130-04).  
  _Intent:_ `MagicLinkTokenTest` red first; `MagicLinkToken::tryParse()`.  
  _Verification commands:_ `php artisan test --filter=MagicLinkTokenTest`.

- [x] T-130-04 – Signer (FR-130-07, FR-130-10, NFR-130-03, S-130-12 … 16).  
  _Intent:_ `MagicLinkSignerTest` red first; shared `app.key` trait (also used by `TemporaryLinkSigner`), `MagicLinkRejection`, `MagicLinkCheck`, `MagicLinkSigner`.  
  _Verification commands:_ `php artisan test --filter=MagicLinkSignerTest`, `--filter=TemporaryLink`, `make phpstan`.

- [x] T-130-05 – Request endpoint (FR-130-04, FR-130-05, FR-130-08, NFR-130-01, S-130-01 … 09).  
  _Intent:_ `MagicLinkRequestTest` red first; request, controller, route.  
  _Verification commands:_ `php artisan test --filter=MagicLinkRequestTest`, `make phpstan`.

- [x] T-130-06 – Mail (FR-130-06).  
  _Intent:_ assertions on the mailable (recipient, link, username) in `MagicLinkRequestTest` red first; `MagicLinkLogin` mailable, view, strings.  
  _Verification commands:_ `php artisan test --filter=MagicLinkRequestTest`, `--filter=LangTest`.

- [x] T-130-07 – Middleware success paths (FR-130-09, S-130-10, S-130-11, S-130-12, S-130-18).  
  _Intent:_ `MagicLinkLoginMiddlewareTest` red first; `LoginWithMagicLink`, alias, gallery route.  
  _Verification commands:_ `php artisan test --filter=MagicLinkLoginMiddlewareTest`, `make phpstan`.

- [x] T-130-08 – Middleware rejections (FR-130-09, S-130-13 … 17, S-130-19).  
  _Intent:_ rejection tests red first; throttle and redirect with `magic_link_status=invalid`.  
  _Verification commands:_ `php artisan test --filter=MagicLinkLoginMiddlewareTest`.

- [x] T-130-09 – InitConfig and Diagnostics (FR-130-01, FR-130-12, S-130-22).  
  _Intent:_ `MagicLinkLoginCheckTest` and `MagicLinkInitConfigTest` red first; fields, `MagicLinkLoginCheck` in `Errors`, `typescript:transform`.  
  _Verification commands:_ `php artisan test --filter=MagicLinkLoginCheckTest`, `--filter=MagicLinkSignerTest`, `make phpstan`.

- [x] T-130-10 – Front-end service and strings (FR-130-03).  
  _Intent:_ `AuthService.requestMagicLink`, `dialogs.login.magic_link_*` in every locale.  
  _Verification commands:_ `php artisan test --filter=LangTest`, `vp run typecheck`.

- [x] T-130-11 – Login form button (FR-130-03, NFR-130-05, S-130-21).  
  _Intent:_ `magicLink.test.ts` (helpers) and the magic-link cases of `login-rate-limit.test.ts` red first; trailing button, alerts for 204/422/429, `axios-config` lets the form report 422/429 inline; `loginFormMagicLink.test.ts` (component).  
  _Verification commands:_ `vp test run resources/js/tests/v8/utils/magicLink.test.ts resources/js/tests/v8/components/loginFormMagicLink.test.ts resources/js/tests/config/login-feedback.test.ts resources/js/tests/config/login-rate-limit.test.ts`, `vp check --fix <files>`, `vp run typecheck`.

- [x] T-130-12 – Rejected-link toast (FR-130-11).  
  _Intent:_ toast and query cleanup on `magic_link_status=invalid`.  
  _Verification commands:_ `vp check --fix <files>`, `vp run typecheck`.

- [x] T-130-13 – Docs and full gate.  
  _Intent:_ knowledge map, roadmap, `.env.example`, `_current-session.md`; `php-cs-fixer`, phpstan, every class above.  
  _Verification commands:_ `vendor/bin/php-cs-fixer fix`, `make phpstan`.

- [x] T-130-14 – Token as one base64url value (FR-130-07, DO-130-02).  
  _Intent:_ `MagicLinkTokenTest` and `MagicLinkSignerTest` red first; `MagicLinkToken` packs `J` user id, `J` expiry and the raw MAC into 48 bytes, base64url without padding (64 characters); the signer compares raw MACs.  
  _Verification commands:_ `php artisan test --filter=MagicLinkTokenTest`, `--filter=MagicLinkSignerTest`, `--filter=MagicLinkLoginMiddlewareTest`, `--filter=MagicLinkRequestTest`, `make phpstan`.

- [x] T-130-15 – Translations (FR-130-03, FR-130-06, FR-130-11).  
  _Intent:_ the 14 strings in the 23 other locales, register matched to each locale (formal in de, es, nl, pt, fr), `min` abbreviation where the noun inflects by count (bg, cz, pl, ru, sk); `magic_link_enabled` details no longer mention shared addresses (en and migration). In `fr` the `details` section comes first, so the strings are set by section, which also fixed the swapped `fr` entries.  
  _Verification commands:_ `php artisan test --filter=LangTest`, `--filter=ConfigTranslationKeysTest`, `--filter=MagicLinkRequestTest`; placeholder check (same `:placeholders` as English in every locale).

- [x] T-130-16 – One magic link service (DO-130-01, DO-130-05).  
  _Intent:_ the `MagicLinkFeature` cases moved into `MagicLinkSignerTest` against `MagicLinkSigner` (red first); gate moved into `MagicLinkSigner`, callers (request, controller, middleware, `InitConfig`, `MagicLinkLoginCheck`) updated, `MagicLinkFeature` and `MagicLinkFeatureTest` removed.  
  _Verification commands:_ `php artisan test --filter=MagicLinkSignerTest`, `--filter=MagicLinkRequestTest`, `--filter=MagicLinkLoginMiddlewareTest`, `--filter=MagicLinkInitConfigTest`, `--filter=MagicLinkLoginCheckTest`, `make phpstan`.

- [x] T-130-17 – Plain authorization when inactive (FR-130-01, FR-130-04, S-130-06).  
  _Intent:_ `MagicLinkRequestTest::testRefusedWith*` expect 401 for a guest (red first); `RequestMagicLinkRequest::authorize()` returns `isActive()` and leaves the status to the base request (owner: nobody calls the endpoint while the button is hidden).  
  _Verification commands:_ `php artisan test --filter=MagicLinkRequestTest`, `make phpstan`.

- [x] T-130-18 – Rejections as an exception (DO-130-01, DO-130-03, NFR-130-04).  
  _Intent:_ `MagicLinkSignerTest` and `MagicLinkRequestTest` expect `check()` to return the user or throw `MagicLinkRejectedException` with its reason (red first); signer and middleware throw and catch it; `MagicLinkCheck` removed.  
  _Verification commands:_ `php artisan test --filter=MagicLinkSignerTest`, `--filter=MagicLinkRequestTest`, `--filter=MagicLinkLoginMiddlewareTest`, `make phpstan`.

- [x] T-130-19 – PR #5077 review, back end (FR-130-04, FR-130-07, FR-130-08, FR-130-12, NFR-130-02, S-130-08, S-130-23 … 25).  
  _Intent:_ tests red first: link built on `app.url` whatever the `Host` header; `album_id` array → 422; cooldown per account; Diagnostics with the setting row missing; SQL debug log URL without `magic_link`. Then `MagicLinkController`, `RequestMagicLinkRequest`, `MagicLinkLoginCheck`, `AppServiceProvider::logSQLStart()`.  
  _Verification commands:_ `php artisan test --filter=MagicLinkRequestTest`, `--filter=MagicLinkLoginCheckTest`, `--filter=SqlLogRedactionTest`, `make phpstan`.

- [x] T-130-20 – PR #5077 review, v8 form (FR-130-03, UI-130-05, S-130-26).  
  _Intent:_ `loginFormMagicLink.test.ts` red first: a reply for an address the field no longer holds is ignored; no HTTP response → `magic_link_failed` alert.  
  _Verification commands:_ `vp test run resources/js/tests/v8/components/loginFormMagicLink.test.ts`, `vp check --fix <files>`, `vp run typecheck`.

- [x] T-130-21 – PR #5077 review, strings and docs.  
  _Intent:_ `magic_link_enabled` details name v8; `magic_link_sent` no longer promises a mail to every account; new `magic_link_failed`; 24 locales. Spec FR-130-10 (email restored), NFR-130-01 (timing), NFR-130-02 (`log` mailer exception), ADR-130-01 (shared cache, host, logs), roadmap table, stale `MagicLinkFeatureTest` filters.  
  _Verification commands:_ `php artisan test --filter=LangTest`, `--filter=ConfigTranslationKeysTest`; placeholder check.

- [x] T-130-22 – PR #5077 review, link root (FR-130-07, S-130-23, S-130-27, S-130-28).  
  _Intent:_ `MagicLinkRequestTest` red first: link keeps `APP_DIR` for a request served under the install path; `APP_FORCE_HTTPS` turns an `http://` `app.url` into `https://`; the `Host` test uses `app.url` without a sub-path (`AppUrlMatchCheck` rejects one). Then `MagicLinkController::link()`.  
  _Verification commands:_ `php artisan test --filter=MagicLinkRequestTest`, `vendor/bin/php-cs-fixer fix`, `make phpstan`.

## Notes / TODOs
- `MagicLinkSharedEmailException` was removed with the shared-address branch (`users.email` is unique); never committed.
- The component test `loginFormMagicLink.test.ts` was written after `LoginForm.vue`; the helper and interceptor tests were red first.
