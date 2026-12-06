# Feature 130 – Magic Link Login

| Field | Value |
|-------|-------|
| Status | Implemented, not committed (ADR-130-01) |
| Last updated | 2026-12-06 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #130 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
On the v8 login form, a user who types an email address in the username field can ask for a sign-in link instead of typing a password. Lychee mails a link to that address: the gallery, or the album the login form was opened from, with a `magic_link` query parameter. A middleware on the `gallery` web route checks the token, signs the account in and redirects to the same page without the token. The token carries no Laravel signature: it is authenticated by an HMAC-SHA256 keyed from `app.key`, as the v8 image codes are (`TemporaryLinkSigner`), and is stateless: it works until it expires (ADR-130-01). The feature is a Pro feature, off by default, and only active on v8 with a working mail configuration. Layers: one config migration (two keys), a token signer, a mail-configuration helper, a feature gate, one middleware, one v2 API endpoint, one mailable and its Markdown view, a Diagnostics check, `InitConfig`, the v8 `LoginForm.vue` and a toast for rejected links, translations.

## Goals
- G1: An account holder who has access to the mailbox of the account's email can sign in without the password.
- G2: The link is short-lived (setting, default 5 minutes) and cannot be forged or altered: the account, the expiry and the account's current email are covered by the MAC.
- G3: The link lands where the user asked for it: the gallery, or the album the login form was opened from.
- G4: Admins control the feature from the settings page; it stays off and invisible unless Pro, v8 and mail are all in place.

## Non-Goals
- N1: v7: no button. The request endpoint and the middleware refuse while `features.v8` is off.
- N2: Laravel signed URLs (`URL::signedRoute`, `ValidateSignature`): not used (owner directive, ADR-130-01).
- N3: Single-use links, or a newer link cancelling older ones: a link works until it expires (Q-130-01 B).
- N4: Remember me: a magic-link session is never remembered, whatever the checkbox says (Q-130-06 B).
- N5: Installs with `features.disable-basic-auth` on: the button lives in the username field of the password form, which they do not show.
- N6: Magic links for registration, as a second factor, or sent by an admin from the user list.
- N7: Mail configuration from the settings page: mail stays configured through `.env` (`MAIL_*`).
- N8: Case-insensitive address matching: the address is compared as the database compares it, as for email login (Feature 091).
- N9: Links to a photo, a search, the timeline or any page other than the gallery and an album.

## Settings

| Key | Category | Type | Default | Meaning |
|-----|----------|------|---------|---------|
| `magic_link_enabled` | Users Management | boolean | `0` | Let users sign in with a link sent to their email address. Needs v8, Lychee Pro and a mail configuration. |
| `magic_link_lifetime` | Users Management | positive integer (minutes) | `5` | How long a sign-in link stays valid. |

Both: `level` 2 (Pro, listed in `ConfigIntegrity::PRO_FIELDS`), `magic_link_lifetime` with `required_keys` `magic_link_enabled`, not expert, not secret, description and details in `lang/*/all_settings.php`.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-130-01 | The feature is **active** when all four hold: `features.v8` is on, the install is Pro (`Verify::is_pro()`), `magic_link_enabled` is on, and mail is configured (FR-130-02). `MagicLinkSigner` decides it for the endpoint, the middleware, `InitConfig` and Diagnostics. | `InitConfig::is_magic_link_enabled` is `true`. | — | Any condition false → `is_magic_link_enabled` `false`; the endpoint refuses the request (`authorize()` is false: 401 for a guest, 403 for a signed-in user, the base request's rule; the form never calls it then); the middleware rejects the token (FR-130-09). | — | Owner: "Pro version", "only if the mail configuration is set", "V8 only". |
| FR-130-02 | Mail is configured when `mail.from.address` is set and the default mailer has its own settings: `smtp` → host; `sendmail` → path; `mailgun` → domain and secret; `postmark` → token; `ses` → key and secret; `log` → only while `app.debug` is on; `array`, any other or unknown mailer → not configured. | — | — | Not configured → feature inactive. | — | Q-130-05 (B, `log` only in debug mode). |
| FR-130-03 | On the v8 login form, while the feature is active and the username field contains `@`, a mail button sits at the end of the field (inside it: right in LTR, left in RTL). | Clicking it sends `POST Auth::magic-link` with the field value, and the id of the album the form was opened from, if any. | No `@` in the field → no button. | Feature inactive → no button. Network failure (no HTTP response) → error alert asking to try again. A reply for an address the field no longer holds is ignored. | — | Owner: "contains a @ … button at the right/left of the input field". |
| FR-130-04 | `POST /api/v2/Auth::magic-link` accepts `email` (required, email format, ≤100 chars) and `album_id` (optional, `bail`, string, `AlbumIDRule`, format only: the album is not looked up). | An eligible account (FR-130-05) carries the address → 204, one mail sent to that address after the response is sent. | Invalid email or album id → 422. | Feature inactive → refused (401 for a guest, FR-130-01). Throttled → 429 (FR-130-08). | TE-130-01, TE-130-02. | — |
| FR-130-05 | Matching: the account whose `email` equals the input (`users.email` is unique, index `users_email_unique`, so at most one). Eligible: an account with `is_ldap` false (Q-130-04 A). | Eligible account → mail. | — | No account, or an LDAP account → 204, no mail. | TE-130-02 with reason `unknown` or `ineligible`. | Q-130-03 (moot, see open-questions), Q-130-04. |
| FR-130-06 | The mail holds the link as a button and as plain text, the site title, the account's username and the lifetime in minutes, plus a line telling the reader to ignore it if they did not ask. Locale: the request's locale (`SetLocale`). | Mail delivered through the default mailer. | — | Transport error → caught and logged; the API answer is unchanged (it was already sent). | TE-130-05. | Owner. |
| FR-130-07 | The link is `app.url`, then `app.dir_url` (`APP_DIR`, the install path), then the path of `route('gallery')`, or `route('gallery', albumId)` when an album id was sent (never the request's host: a forged `Host` header must not redirect the token; `APP_URL` must therefore be the public address, `.env.example` says so), with the query parameter `magic_link={token}`. With `APP_FORCE_HTTPS` set, an `http://` `app.url` becomes `https://`, so the token is never sent in clear before a redirect. `token` = base64url without padding of 48 bytes: the user id and the expiry (Unix seconds, now + `magic_link_lifetime` minutes at issue time) as unsigned 64-bit big-endian integers, then the raw 32-byte HMAC-SHA256 over `lychee-magic-link-v1`, the user id, the expiry and the account's current email, keyed from `app.key` with the same derivation as `TemporaryLinkSigner`. Always 64 characters; one opaque value, but not encrypted: the id and the expiry decode back. | — | — | — | — | Owner: "MAC similar to the way images are being authorized", "the link can just be to /gallery but also to a specific album", "look at this as a string of bytes and base64 encode it"; ADR-130-01. |
| FR-130-08 | Throttling. | `Auth::magic-link`: 10 requests per 60 minutes per IP (`throttle:10,60,magic_link`); and at most one mail per account per 60 seconds (cache key on the user id, so every spelling the database matches to the account shares it): another request for that account in that minute → 204, no mail. | — | Over the IP limit → 429, shown with the existing "too many attempts" alert. | TE-130-02 with reason `cooldown`. | Mailbox flooding. |
| FR-130-09 | Middleware `magic_link_login`, first after `migration:complete` on the `gallery` web route (`/gallery/{albumId?}/{photoId?}`). Without a `magic_link` query parameter it does nothing. With one, it checks, in order: feature active; at most 10 tokens per IP per minute; token well-formed; not expired; account exists; account eligible (FR-130-05); MAC matches (`hash_equals`). | All pass → `Auth::login($user)` (never remembered, Q-130-06 B), session regenerated, a signed-in user of another account replaced; 302 to the same URL without `magic_link`. | — | Any check fails → not signed in; 302 to the same URL without `magic_link` and with `magic_link_status=invalid`. | TE-130-03 on success, TE-130-04 with the reason code on failure. | Owner: "We use a middleware to do the auth." |
| FR-130-10 | A link works any number of times until it expires (Q-130-01 B). Changing the account's email invalidates it (FR-130-07); restoring the previous email revives links issued before the change until they expire, since nothing is stored (Q-130-01 B). | — | — | — | — | Q-130-01. |
| FR-130-11 | v8: on any page whose URL holds `magic_link_status=invalid`, an error toast says the sign-in link is invalid or has expired, and the parameter is removed from the URL. | — | — | — | — | — |
| FR-130-12 | Diagnostics warns when `magic_link_enabled` is on but the install is not Pro, v8 is off, or mail is not configured, naming which. | No entry when the setting is off, the feature is active, or the setting does not exist yet (migration pending, so `lychee:diagnostics` still reaches `MigrationCheck`). | — | — | — | Admin feedback. |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-130-01 | No account enumeration by answer: the request endpoint gives the same answer (204, no body) for known, unknown, LDAP and cooling-down addresses, and sends mail after the response (`dispatch(...)->afterResponse()`), so the mail transport time does not show. The synchronous work still differs a little (an eligible account adds a cache write, an HMAC and a route), so response times are not guaranteed equal. | Privacy | Feature test asserts 204 for each case; `Mail::fake()` assertions. | Laravel mail, queue | PR #5077 review |
| NFR-130-02 | Tokens are never stored, never sent to the browser except inside the mailed URL, and never written to a log by Lychee: the `login` channel logs reasons only, and the SQL debug log (`DB_LOG_SQL`) records the URL without `magic_link`. One deliberate exception: with the `log` mailer, allowed only while `app.debug` is on (FR-130-02, Q-130-05), the mail and its link go to the log. The middleware removes the token from the address bar by redirecting. | Security | Code review; middleware test asserts the redirect URL has no `magic_link`; `AppServiceProvider` SQL log test. | — | Q-130-05, PR #5077 review |
| NFR-130-03 | Domain separation: the HMAC input starts with `lychee-magic-link-v1`, so neither an image code nor a token of another scheme verifies as a link MAC. | Security | Unit test. | key derivation shared with `TemporaryLinkSigner` | ADR-130-01 |
| NFR-130-04 | Token parsing is a pure helper returning a record or `null`; a refused token is reported by `MagicLinkRejectedException` carrying the reason, caught in one place by the middleware (owner choice over a result record). | Code quality | Code review. | — | Owner, 2026-12-06 |
| NFR-130-05 | Frontend: `vp check` and `vp run typecheck` clean; the mail button has an `aria-label` and a tooltip. | Accessibility | Lint, manual check. | Nuxt UI `UInput` trailing slot | — |

## UI / Interaction Mock-ups

Login form, feature active, username without `@` (unchanged):
```
+--------------------------------------------------+
|  Username or email                               |
|  ┌────────────────────────────────────────────┐  |
|  │ alice                                      │  |
|  └────────────────────────────────────────────┘  |
|  Password                                        |
|  ┌────────────────────────────────────────────┐  |
|  │ ••••••                                  👁 │  |
|  └────────────────────────────────────────────┘  |
|  ☐ Remember me                                   |
|        [ Cancel ]            [ Sign in ]         |
+--------------------------------------------------+
```

Username contains `@`: mail button at the end of the field (left in RTL):
```
|  Username or email                               |
|  ┌────────────────────────────────────────────┐  |
|  │ alice@example.com                     [✉]  │  |   ← tooltip "Email me a sign-in link"
|  └────────────────────────────────────────────┘  |
```

After clicking ✉ — 204:
```
|  ┌────────────────────────────────────────────┐  |
|  │ ✓ If this address can sign in with a link, │  |
|  │   a sign-in link is on its way. It expires │  |
|  │   in 5 minutes.                            │  |
|  └────────────────────────────────────────────┘  |
```
422 → "Enter a valid email address." 429 → the existing "too many attempts" alert. No response → "The sign-in link could not be requested. Check your connection and try again." The button shows a spinner and is disabled while the request runs.

Rejected link, after the middleware redirect (`?magic_link_status=invalid`):
```
+--------------------------------------------------+
|   gallery / album page as a guest                |
|                          ┌─────────────────────┐ |
|                          │ ✕ This sign-in link │ |
|                          │ is invalid or has   │ |
|                          │ expired.            │ |
|                          └─────────────────────┘ |
+--------------------------------------------------+
```

Mail (Markdown mailable):
```
Sign in to <site title>

Someone asked to sign in to <site title> as "alice".

            [ Sign in ]

The link expires in 5 minutes.
If you did not ask for it, ignore this mail.

If the button does not work, open: https://…/gallery?magic_link=<64 characters>
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-130-01 | Active, one local account with the address → 204, one mail to that address, link to `/gallery?magic_link=…`. |
| S-130-02 | As S-130-01 with `album_id` → link to `/gallery/{album_id}?magic_link=…`. |
| S-130-03 | Unknown address → 204, no mail. |
| S-130-04 | Address on one LDAP account → 204, no mail. |
| S-130-05 | (withdrawn: `users.email` is unique) |
| S-130-06 | Not Pro / setting off / v8 off / mail not configured → request refused (401 for a guest); `is_magic_link_enabled` false. |
| S-130-07 | Invalid email or album id → 422. |
| S-130-08 | Second request for the same account within 60 s → 204, one mail in total. |
| S-130-09 | 11th request from one IP within 60 min → 429. |
| S-130-10 | Valid token on `/gallery` → signed in, not remembered, 302 to `/gallery`. |
| S-130-11 | Valid token on `/gallery/{album}` with another query parameter → 302 to `/gallery/{album}` keeping the other parameter. |
| S-130-12 | Same token used twice → signed in both times (FR-130-10). |
| S-130-13 | Expired token → not signed in, 302 with `magic_link_status=invalid`. |
| S-130-14 | Tampered token (other user id, later expiry, altered MAC), garbage → as S-130-13. |
| S-130-15 | Account email changed after the mail → as S-130-13. |
| S-130-16 | Account deleted, or LDAP → as S-130-13. |
| S-130-17 | Feature inactive while a valid token is used → as S-130-13. |
| S-130-18 | Another user signed in when the link is opened → signed in as the link's account. |
| S-130-19 | 11th token within a minute from one IP → as S-130-13 without checking the token. |
| S-130-20 | Mail configured: each mailer per FR-130-02, `log` with and without debug. |
| S-130-21 | v8 form: button only with `@` in the field and the feature active. |
| S-130-22 | Diagnostics: setting on with mail missing, v8 off, or not Pro → warning; setting off → nothing. |
| S-130-23 | `Host: evil.example` on the request → the mailed link still starts with `app.url`. |
| S-130-24 | `album_id` an array → 422. |
| S-130-25 | Setting row missing (migration pending) → Diagnostics adds nothing and does not fail. |
| S-130-26 | v8 form: the reply to a request for an address the field no longer holds is ignored; no HTTP response → error alert. |
| S-130-27 | `APP_DIR=/lychee`, request served under `/lychee` → the mailed link starts with `app.url` + `/lychee/gallery`. |
| S-130-28 | `APP_FORCE_HTTPS` set, `app.url` on `http://` → the mailed link starts with `https://`. |

## Test Strategy
- **Unit (`AbstractTestCase`):** `MagicLinkTokenParser` (well-formed, garbage), `MailConfiguration` (S-130-20), the frontend-independent parts of the signer that need no database.
- **Feature_v2 (`BaseApiWithDataTest`):** signer round trip and rejections against real users (S-130-10 … 17 at service level); `Auth::magic-link` (S-130-01 … 09, with `Mail::fake()`, Pro via `RequirePro`); middleware on the `gallery` route (S-130-10 … 19); `InitConfig` flag; Diagnostics check (S-130-22); config migration levels (`ConfigIntegrity`), `ConfigTranslationKeysTest`, `LangTest`.
- **Frontend (Vitest):** button visibility helper (S-130-21).
- **Contracts:** `lychee.d.ts` regenerated for the `InitConfig` fields.

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-130-01 | `MagicLinkSigner`, the one magic link service: the gate (`isActive()`, `isEnabled()`, `unmetPrerequisites()` returning `NEEDS_V8` / `NEEDS_PRO` / `NEEDS_MAIL`, `lifetimeInSeconds()`, FR-130-01), `isEligible(User)` (FR-130-05), `issue(User): string` (token) and `check(string): User`, which throws `MagicLinkRejectedException` on any failure. | Services/Auth |
| DO-130-02 | `MagicLinkToken` (record: `user_id`, `expires_at`, raw 32-byte `mac`): `toString()` packs `J J` + MAC and base64url-encodes the 48 bytes; `tryParse()` accepts exactly 64 base64url characters and returns `null` otherwise or for a user id below 1 or a negative expiry. | DTO |
| DO-130-03 | `MagicLinkRejectedException` (401, `reason`: a `MagicLinkRejection`); `MagicLinkRejection` enum: `inactive`, `throttled`, `malformed`, `expired`, `unknown_user`, `ineligible`, `bad_mac`. Thrown by `MagicLinkSigner::check()` and by the middleware's own checks, caught by the middleware. | Exceptions, Enum |
| DO-130-04 | `MailConfiguration::isConfigured(): bool` (FR-130-02). | Services |
| DO-130-05 | (merged into DO-130-01: the gate is part of `MagicLinkSigner`) | — |
| DO-130-06 | `MagicLinkLogin` mailable + `resources/views/emails/magic-link.blade.php`. | Mail |
| DO-130-07 | `InitConfig::$is_magic_link_enabled`, `InitConfig::$magic_link_lifetime`. | Resources |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-130-01 | REST POST `/api/v2/Auth::magic-link` | Request a link (FR-130-04, FR-130-05). | `RequestMagicLinkRequest`, `throttle:10,60,magic_link`, without `gallery_password`. 204 / 401 / 403 / 422 / 429. |
| API-130-02 | Web GET `/gallery/{albumId?}/{photoId?}?magic_link=…` | Middleware `magic_link_login` (FR-130-09). | 302 in every case where the parameter is present. |

### Telemetry Events
| ID | Event name | Fields / Redaction rules |
|----|-----------|---------------------------|
| TE-130-01 | `login` channel notice: magic link sent | user id, IP; no token. |
| TE-130-02 | `login` channel notice: magic link not sent | reason (`unknown`, `ineligible`, `cooldown`), IP. |
| TE-130-03 | `login` channel notice: login via magic link | user id, IP. |
| TE-130-04 | `login` channel error: magic link rejected | reason (DO-130-03), IP; no token. |
| TE-130-05 | `login` channel error: magic link mail failed | user id, exception class and message; no token. |

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-130-01 | Button hidden | Feature inactive, or no `@` in the field. |
| UI-130-02 | Button shown | Feature active and `@` in the field. |
| UI-130-03 | Sending | Button disabled with a spinner. |
| UI-130-04 | Sent | Success alert with the lifetime (204). |
| UI-130-05 | Invalid email / throttled / no response | Error alerts (422 / 429 / network failure). |
| UI-130-06 | Rejected link | Error toast, `magic_link_status` removed (FR-130-11). |

## Telemetry & Observability
All events go to the existing `login` log channel (TE-130-01 … 05). Tokens and MACs are never logged.

## Documentation Deliverables
- Roadmap row, knowledge map entry (magic link signer next to `TemporaryLinkSigner`), ADR-130-01, `_current-session.md`.
- `.env.example`: comment next to `MAIL_*` that magic link login needs them.

## Fixtures & Sample Data
None.

## Spec DSL
```
domain_objects:
  - id: DO-130-01
    name: MagicLinkSigner
  - id: DO-130-02
    name: MagicLinkToken
    fields: [user_id, expires_at, mac]
    encoding: base64url(pack('J', user_id) . pack('J', expires_at) . mac), 64 chars
  - id: DO-130-03
    name: MagicLinkRejectedException / MagicLinkRejection
  - id: DO-130-04
    name: MailConfiguration
  - id: DO-130-05
    name: (merged into MagicLinkSigner)
  - id: DO-130-06
    name: MagicLinkLogin (mailable)
  - id: DO-130-07
    name: InitConfig.is_magic_link_enabled, InitConfig.magic_link_lifetime
routes:
  - id: API-130-01
    method: POST
    path: /api/v2/Auth::magic-link
  - id: API-130-02
    method: GET
    path: /gallery/{albumId?}/{photoId?}?magic_link={token}
    middleware: magic_link_login
settings:
  - key: magic_link_enabled
    default: 0
    level: 2
  - key: magic_link_lifetime
    default: 5
    type: positive
    level: 2
telemetry_events: [TE-130-01, TE-130-02, TE-130-03, TE-130-04, TE-130-05]
ui_states: [UI-130-01, UI-130-02, UI-130-03, UI-130-04, UI-130-05, UI-130-06]
```
