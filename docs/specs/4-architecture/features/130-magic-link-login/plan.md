# Feature Plan 130 – Magic Link Login

_Linked specification:_ [spec.md](spec.md)  
_Status:_ Complete (#5077 merged 2026-12-06, owner closed the feature)  
_Last updated:_ 2026-12-06

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
A v8 user types their email in the login form, clicks the mail button, opens the mail and lands signed in on the gallery or on the album they were looking at. Success: every scenario S-130-01 … 22 covered by a test; PHP and frontend quality gates green; no token in any log line written by Lychee.

## Scope Alignment
- **In scope:** settings migration, feature gate, mail-configuration helper, token signer (ADR-130-01), request endpoint, mailable, middleware on the `gallery` route, `InitConfig` fields, Diagnostics check, v8 login form button and alerts, v8 toast for rejected links, translations (English text copied to every locale), docs.
- **Out of scope:** N1 … N9 of the spec (v7, signed URLs, single use, remember me, basic-auth-disabled installs, admin-sent links, mail settings UI, case-insensitive matching, other landing pages).

## Dependencies & Interfaces
- `TemporaryLinkSigner::getKey()`: the `app.key` derivation is moved to a shared trait so both signers use it.
- `LycheeVerify\Verify::is_pro()`; tests use `Tests\Traits\RequirePro`.
- `ConfigIntegrity::PRO_FIELDS`, `BaseConfigMigration`.
- Laravel `Mail` (`Mail::fake()` in tests), `RateLimiter`, `Cache`, `dispatch(...)->afterResponse()`.
- `AlbumIDRule`, `route('gallery')`.
- v8: `LoginForm.vue`, `useLycheeStateStore` (`InitConfig`), `useAppToast`, the album store for the current album id.

## Assumptions & Risks
- **Assumptions:** feature tests run with `features.v8` on or set it per test; `log` channel `login` exists (used by `AuthController`).
- **Risks / Mitigations:**
  - `afterResponse()` closures in tests: Laravel's test client calls `Kernel::terminate`, so `Mail::fake()` sees the mail. Covered by S-130-01.
  - Email comparison is the database's (case-insensitive on MySQL, case-sensitive on SQLite/PostgreSQL), same as email login (Feature 091). The cooldown key lowercases the address.
  - Terminating callbacks pile up across requests within one test, so a test that sends two requests turns after-response dispatching off (`Dispatcher::withoutDispatchingAfterResponses()`).
  - The album route param may be a slug: the form sends the album store's resolved id, not the route param.

## Implementation Drift Gate
After I7, rerun every test class listed in the tasks, map each S-130 scenario to a passing test in the table below, and record the result in this plan.

2026-12-06 result: PHP classes green on PHP 8.6 (and the four new Feature/Unit magic-link classes on 8.4): `MailConfigurationTest` 17, `MagicLinkFeatureTest` 7, `MagicLinkTokenTest` 17, `MagicLinkSignerTest` 16, `MagicLinkRequestTest` 12, `MagicLinkLoginMiddlewareTest` 13, `MagicLinkInitConfigTest` 2, `MagicLinkLoginCheckTest` 4; neighbours green: `TemporaryLinkSignerTest`, `SecureImageLinksTest`, `TemporaryLinkMacConfigTest`, `SecurePathControllerTest`, `ConfigTranslationKeysTest`, `LangTest`, `Diagnostics\ErrorsTest`, `EmailLoginTest`, `AuthTest`, `PagesTest`, `SecurityHeadersTest`, `OpenApiTest`, `CoverageTest`, `ConfigIntegrity*`, `GetAllSettingsTest`, `UpdateSettingsTest`, `ImportSettingsTest`. Vitest: 38 in four files. `php-cs-fixer`, `make phpstan`, `vp check` (changed files), `vp run typecheck` clean. S-130-05 withdrawn (unique emails); every other scenario maps to a test below.

## Increment Map

1. **I1 – Settings and gate** (FR-130-01, FR-130-02, S-130-06, S-130-20)
   - Tests first: `MailConfigurationTest` (Unit), the gate cases of `MagicLinkSignerTest` (Unit; first written as `MagicLinkFeatureTest`, merged by T-130-16).
   - Config migration `magic_link_enabled`, `magic_link_lifetime` (level 2, `PRO_FIELDS`), `all_settings.php` in every locale; `MailConfiguration`, `MagicLinkFeature`.
   - _Commands:_ `php artisan test --filter=MailConfigurationTest`, `--filter=MagicLinkSignerTest`, `--filter=ConfigTranslationKeysTest`, `make phpstan`.
2. **I2 – Token signer** (FR-130-07, FR-130-10, NFR-130-03, NFR-130-04)
   - Tests first: `MagicLinkTokenTest` (Unit, parser), `MagicLinkSignerTest` (Feature_v2: round trip, expiry, tamper, email change, LDAP, deleted user, domain separation).
   - Shared `app.key` trait; `MagicLinkToken`, `MagicLinkRejection`, `MagicLinkCheck`, `MagicLinkSigner`.
   - _Commands:_ `php artisan test --filter=MagicLinkTokenTest`, `--filter=MagicLinkSignerTest`, `--filter=TemporaryLink`, `make phpstan`.
3. **I3 – Request endpoint and mail** (FR-130-04 … 06, FR-130-08, NFR-130-01, S-130-01 … 09)
   - Tests first: `MagicLinkRequestTest` (Feature_v2).
   - `RequestMagicLinkRequest`, `MagicLinkController::request()`, route, `MagicLinkLogin` mailable and view, mail strings in `dialogs.php`.
   - _Commands:_ `php artisan test --filter=MagicLinkRequestTest`, `--filter=LangTest`, `make phpstan`.
4. **I4 – Middleware** (FR-130-09, FR-130-10, NFR-130-02, S-130-10 … 19)
   - Tests first: `MagicLinkLoginMiddlewareTest` (Feature_v2, GET on `/gallery`).
   - `LoginWithMagicLink` middleware, alias `magic_link_login`, on the `gallery` web route.
   - _Commands:_ `php artisan test --filter=MagicLinkLoginMiddlewareTest`, `make phpstan`.
5. **I5 – InitConfig and Diagnostics** (FR-130-01, FR-130-12, S-130-22)
   - Tests first: `MagicLinkLoginCheckTest`, `InitConfig` assertions.
   - `InitConfig::$is_magic_link_enabled`, `$magic_link_lifetime`; `MagicLinkLoginCheck` in `Errors`; `php artisan typescript:transform`.
   - _Commands:_ `php artisan test --filter=MagicLinkLoginCheckTest`, `make phpstan`.
6. **I6 – v8 front end** (FR-130-03, FR-130-11, NFR-130-05, S-130-21)
   - Tests first: Vitest for `shouldOfferMagicLink`.
   - `AuthService.requestMagicLink`, `LoginForm.vue` trailing button and alerts, toast for `magic_link_status=invalid`, translations.
   - _Commands:_ `vp test …`, `vp check --fix <changed files>`, `vp run typecheck`.
7. **I7 – Docs and quality gate**
   - Knowledge map, roadmap, `.env.example`, `_current-session.md`; `php-cs-fixer`, `make phpstan`, all test classes.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-130-01, 02 | I3 / T-130-05 | `MagicLinkRequestTest::testSendsLinkToTheGallery`, `testSendsLinkToTheAlbum` |
| S-130-03, 04 | I3 / T-130-05 | `testUnknownAddressSendsNothing`, `testLdapAccountSendsNothing` |
| S-130-05 | — | withdrawn: `users.email` is unique |
| S-130-06 | I1, I3, I5 | `MagicLinkSignerTest` (gate cases), `MagicLinkRequestTest::testRefusedWith*`, `MagicLinkInitConfigTest` |
| S-130-07 … 09 | I3 / T-130-05 | `testInvalidInput`, `testOneMailPerAddressPerMinute`, `testThrottledPerIp` |
| S-130-10 … 19 | I2, I4 / T-130-04, T-130-07, T-130-08 | `MagicLinkSignerTest`, `MagicLinkLoginMiddlewareTest` |
| S-130-20 | I1 / T-130-01 | `MailConfigurationTest` |
| S-130-21 | I6 / T-130-11 | `magicLink.test.ts`, `loginFormMagicLink.test.ts` |
| S-130-22 | I5 / T-130-09 | `MagicLinkLoginCheckTest` |

## Analysis Gate
2026-12-06: spec, ADR-130-01, plan and tasks agree; all six questions resolved; no dependency added; no persistence change besides two config rows. Passed.

## Exit Criteria
- All tasks `[x]`; test classes above green; `vendor/bin/php-cs-fixer fix`, `make phpstan`, `vp check` (changed files), `vp run typecheck` clean; `lychee.d.ts` regenerated; roadmap and knowledge map updated.

## Follow-ups / Backlog
- None.

## Intent Log
- 2026-12-06: owner request (v8-only, Pro, mail button next to the username field when it holds `@`, MAC as for images, setting with a lifetime, mail configured). Spec draft and Q-130-01 … 06; owner answers "1 B, 2 middleware on /gallery or an album, 3 A + front-end feedback, 4 A, 5 B with `log` in debug only, 6 B". Spec, ADR-130-01, plan and tasks written.
- 2026-12-06: implementation showed `users.email` is unique (`users_email_unique`, created by `2021_12_04_181200_refactor_models`; the drop seen while drafting Q-130-03 is in a `down()` method). The shared-address case cannot happen, so the 409 branch was removed from spec, code and tests; Q-130-03 annotated. `config/mail.php` gained Laravel's `log` mailer, without which `MAIL_DRIVER=log` (Q-130-05) fails.
- 2026-12-06: T-130-01 … 13 done test-first (component test after the form). Commands: `php artisan test --filter=<class>` per class, `php8.4 artisan test` for the new classes, `vendor/bin/php-cs-fixer fix`, `make phpstan`, `php artisan typescript:transform` then `vp check --fix resources/js/lychee.d.ts`, `vp check --fix <changed files>`, `vp run typecheck`, `vp test run <files>`. Migration run on the dev DB. Not committed.
- 2026-12-06: owner asked to treat the token as bytes and base64-encode it. `MagicLinkToken` now packs the user id and expiry (`J`, 8 bytes each) and the raw 32-byte MAC, base64url without padding (64 characters); spec FR-130-07, DO-130-02 and ADR-130-01 updated first, T-130-14.
- 2026-12-06: owner asked for the translations: T-130-15, all 23 other locales, applied by a scratch script that sets each string by section and key (the `fr` `details` section comes first, which the earlier insertion had swapped).
- 2026-12-06: owner asked to merge `MagicLinkSigner` and `MagicLinkFeature`: the gate moved into `MagicLinkSigner`, `MagicLinkFeature` and its test removed, its cases moved to `MagicLinkSignerTest`; T-130-16.
- 2026-12-06: owner on the `MagicLinkDisabledException` throw: "People are not supposed to use this endpoint if it is disabled." `authorize()` now returns the bool (401 for a guest, 403 signed in); T-130-17. The exception class is unused, awaiting approval to delete.
- 2026-12-06: owner chose exceptions over the `MagicLinkCheck` result record ("Exception it is"): `check()` returns the `User` or throws `MagicLinkRejectedException`, the middleware catches it; `MagicLinkCheck` removed; T-130-18.
- 2026-12-06: PR #5077 CodeRabbit review (6212581849, on db3591706): 14 inline findings plus one unverified. All taken: link on `app.url` (Host header), SQL debug log redaction, `album_id` must be a string, cooldown per account, Diagnostics before the migration, form ignores stale replies and reports network failures, v8 in the settings details, softer `magic_link_sent`, spec and ADR clarifications (email restored, timing, `log` mailer, shared cache), roadmap table, stale filters. T-130-19 … 21.
- 2026-12-06: PR #5077 CodeRabbit review (6212893433, on 14facd4fa), two findings on `MagicLinkController::link()`, both taken: `route(..., false)` drops the request's base path, so `APP_DIR` installs got links outside the gallery (now `app.url` + `app.dir_url`); a literal `http://` `app.url` ignored `APP_FORCE_HTTPS` (now upgraded). Spec FR-130-07, S-130-27, S-130-28 and ADR-130-01 first; T-130-22.
