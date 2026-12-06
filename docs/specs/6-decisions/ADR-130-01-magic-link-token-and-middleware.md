# ADR-130-01: Magic sign-in links: a stateless HMAC token on the gallery URL, checked by a middleware

- **Status:** Accepted
- **Date:** 2026-12-06
- **Related features/specs:** Feature 130 (docs/specs/4-architecture/features/130-magic-link-login/spec.md), Feature 056 and Feature 121 (`TemporaryLinkSigner`)
- **Related open questions:** Q-130-01, Q-130-02

## Context

Feature 130 lets a v8 user ask, from the login form, for a mailed link that signs the account in. The owner ruled out Laravel signed URLs: they sign the whole URL, host included, which breaks behind proxies that rewrite the host or scheme. The owner asked instead for "a MAC similar to the way images are being authorized": `TemporaryLinkSigner` computes an HMAC-SHA256 keyed from `app.key`, with no state on the server.

Two questions shaped the design: whether a link may be used more than once (Q-130-01), and what opening the link does (Q-130-02). Mail scanners that open links before the user does argued for a landing page that posts the token; the owner preferred the link to open the gallery or an album directly, with a middleware signing in on the way.

## Decision

- **Token.** One base64url value without padding of 48 bytes, 64 characters: the user id and `expires_at` (a Unix time, issue time + `magic_link_lifetime` minutes) as unsigned 64-bit big-endian integers, then the raw 32-byte HMAC-SHA256. The owner preferred one opaque blob to the readable `{user_id}.{expires_at}.{mac}` first drafted; it is encoding, not encryption, so the id and expiry still decode back, and the MAC alone protects them. 48 bytes leave no spare bits in base64, so each token has a single spelling. The MAC is keyed by the raw `app.key` bytes (the derivation `TemporaryLinkSigner` uses, now shared), over `lychee-magic-link-v1`, the user id, the expiry and the account's current email, separated by `|`. The prefix keeps it apart from image codes; the email makes an email change cancel outstanding links. Nothing is stored: a link works until it expires, any number of times (Q-130-01 B).
- **Explicit expiry instead of time steps.** The image codes rotate by time step with a one-step grace, so a code lives between one and two steps. A sign-in link carries its own expiry instead, so it lives exactly the configured lifetime.
- **Link and middleware (Q-130-02).** The link is the `gallery` route (`/gallery`, or `/gallery/{albumId}` when the login form was opened from an album) with `?magic_link={token}`. Middleware `magic_link_login`, the first after `migration:complete` on that route, checks the token when the parameter is present: feature active, IP throttle, well-formed, not expired, user exists, user not LDAP, MAC (`hash_equals`). On success it signs the user in (never remembered) and regenerates the session. In every case it redirects to the same URL without the token; on failure it adds `magic_link_status=invalid`, which the v8 front end turns into a toast.
- **Gate.** `MagicLinkSigner` also decides whether the feature is active: `features.v8`, Pro, `magic_link_enabled`, and a mail configuration (`MailConfiguration`). The request endpoint, the middleware, `InitConfig` and Diagnostics all ask it, so gate, eligibility and token live in one class.

## Consequences

### Positive
- Token validation needs no table and no per-token storage, so it works the same on one server or many. The email cooldown and the two rate limits do live in the cache: with a per-server cache (the default `file` store) each server keeps its own budget, so consistent limits across servers need a shared cache (Redis, database).
- The link opens where the user was (gallery or album) with no extra page or click.
- The token leaves the address bar at once (redirect), so it does not stay in what the user copies or bookmarks.

### Negative
- A link can be replayed until it expires by anyone who sees it: a forwarded mail, a proxy log, web server access logs (the token is a query parameter), or a mail scanner that follows links, which then gets a session of its own.
- Restoring an account's previous email revives the links issued before the change until they expire: the MAC only sees the current email.
- Only the gallery route carries the middleware; a token on any other URL is ignored.

## Alternatives Considered

- **Single use, marked in the cache (Q-130-01 A):** closes replay, but needs a shared cache on multi-server installs and lets a link scanner use up the link. Rejected as more complex.
- **Single use, newest link only (Q-130-01 C):** tightest, but the first of two mails stops working. Rejected.
- **v8 landing page that posts the token, by script or button (Q-130-02 A, B):** keeps scanners that do not run scripts out, but adds a route, a view and an API endpoint, and cannot land on an album without carrying the target. Rejected for the middleware.
- **Web controller on a dedicated `/login/magic/{token}` route (Q-130-02 C):** same exposure to scanners as the middleware, and a fixed landing page. Rejected.
- **Laravel signed URLs:** ruled out by the owner.

## Security / Privacy Impact

- The secret stays `app.key`; rotating it cancels every outstanding link (and every image code).
- The link is built on `app.url` and `app.dir_url`, never on the request's `Host` header, so a forged header cannot send the token to another host. `APP_FORCE_HTTPS` upgrades an `http://` `app.url`, so the token never travels in clear.
- Tokens are not written to Lychee's logs: the `login` channel logs reasons, the SQL debug log drops `magic_link` from the URL. The `log` mailer, accepted only in debug mode (Q-130-05), is the one deliberate exception: it writes the mail.
- Tokens are never logged or stored by Lychee; web server access logs may hold them until they expire.
- LDAP accounts are excluded so the directory stays in charge of them.
- The request endpoint answers 204 for known, unknown, LDAP and cooling-down addresses alike and sends mail after the response, so neither the answer nor the mail transport time tells whether an address is registered. The synchronous work still differs a little for an eligible account (cache write, HMAC, route), so response times are not guaranteed equal.
- Throttles: 10 requests per hour per IP and one mail per account per minute on the endpoint; 10 tokens per minute per IP in the middleware.

## Operational Impact

- Needs a working mailer (`MAIL_*`); Diagnostics says when the setting is on but mail, Pro or v8 is missing.
- No new background work: the mail is sent after the response in the same PHP process.

## Links

- Related spec sections: `docs/specs/4-architecture/features/130-magic-link-login/spec.md#functional-requirements` (FR-130-01, FR-130-07, FR-130-09, FR-130-10)
- Related ADRs: ADR-121-01 (v8 `/image` paths checked by the temporary-link code)
