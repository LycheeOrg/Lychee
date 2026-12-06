# Open Questions – Feature 130

Open questions for [Feature 130](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-130-01~~ | 130 | High | Can a link be used more than once before it expires: single use, marked in the cache (A); reusable until expiry, fully stateless (B); single use plus a newer link cancels older ones (C) | Resolved (B, owner 2026-12-06: simpler; spec FR-130-10, N3, ADR-130-01) | 2026-12-06 | 2026-12-06 |
| ~~Q-130-02~~ | 130 | High | What opening the link does: v8 page that signs in by itself through JavaScript (A); v8 page with a "Sign in" button (B); server signs in on the GET and redirects (C) | Resolved (owner 2026-12-06, none of A–C: a middleware signs in on the gallery route, so the link can open the gallery or an album; spec FR-130-07, FR-130-09, ADR-130-01) | 2026-12-06 | 2026-12-06 |
| ~~Q-130-03~~ | 130 | High | `users.email` is not unique. Address shared by several accounts: send nothing (A); one mail with one link per account (B); link for the oldest account (C) | Resolved (A + feedback, owner 2026-12-06; moot: `users.email` is unique, see correction; spec FR-130-05) | 2026-12-06 | 2026-12-06 |
| ~~Q-130-04~~ | 130 | Medium | Which accounts may use it: all but LDAP accounts (A); all but LDAP and admin accounts (B); all accounts (C) | Resolved (A, owner 2026-12-06, spec FR-130-05) | 2026-12-06 | 2026-12-06 |
| ~~Q-130-05~~ | 130 | Medium | When mail counts as configured: sender address set and the mailer's own settings filled, `log`/`array` excluded (A); same but `log` counts (B); `MAIL_FROM_ADDRESS` and `MAIL_HOST` set (C) | Resolved (B, `log` only in debug mode, owner 2026-12-06, spec FR-130-02, S-130-20) | 2026-12-06 | 2026-12-06 |
| ~~Q-130-06~~ | 130 | Medium | Remember me: carry the checkbox into the link (A); never remember (B); always remember (C) | Resolved (B, owner 2026-12-06, spec N4, FR-130-09) | 2026-12-06 | 2026-12-06 |

## Question Details

### ~~Q-130-01~~ — Single use or reusable until expiry

**Context.** The image codes (`TemporaryLinkSigner`) are stateless: any holder can reuse a code until its time step ends. A sign-in link is more sensitive: whoever holds it gets a session. It can leak through a forwarded mail, browser history, a proxy log, or a mail scanner that follows links. Single use needs a little state; the cache (`CACHE_STORE`, `file` by default) is enough: `Cache::add()` on a hash of the nonce, kept until the expiry.

**Option A (recommended): single use, marked in the cache.**
- Idea: payload gets a random nonce; the first successful login stores `magic-link-used:<hash>` until the expiry; a second use → 401 (`used`).
- Pros: replay closed; the mail can say "works once"; no table, no migration.
- Cons: multi-server installs need a shared cache (Redis); a mail scanner that triggers the login uses up the link (see Q-130-02).

**Option B: reusable until expiry, fully stateless.**
- Idea: exactly the image-code model; the MAC alone decides.
- Pros: no state at all; scanners cannot break the link.
- Cons: anyone who sees the link in the next minutes can sign in; a scanner that runs the page gets a session.

**Option C: single use, and a newer link cancels the older ones.**
- Idea: A, plus the cache keeps the latest nonce per user; only that one is accepted.
- Pros: tightest; clicking "send" twice leaves one valid link.
- Cons: the user who clicks the first mail after asking twice gets "expired"; one more cache key per user.

Owner selected B on 2026-12-06 ("simpler"). Normative outcome: spec FR-130-10, N3, ADR-130-01.

### ~~Q-130-02~~ — What opening the link does

**Context.** The owner asked that clicking the link logs the user in. Some mail systems (Microsoft 365 Safe Links, antivirus gateways) open every link before the user does. If the GET itself signs in, they either use up a single-use link (Q-130-01 A) or get a session (Q-130-01 B). Most of them do not run JavaScript.

**Option A (recommended): v8 page that signs in by itself.**
- Idea: `GET /login/magic/{token}` serves the v8 app; the view posts the token to `Auth::magic-link-login` on load, then goes to `/gallery`.
- Pros: one click for the user, as asked; scanners that only fetch the HTML do nothing.
- Cons: scanners that run JavaScript still sign in; one API route and one view more than C.

**Option B: v8 page with a "Sign in as alice" button.**
- Idea: same page, but the user presses a button to post the token.
- Pros: no scanner can trigger it; the user sees which account they enter.
- Cons: a second click, which is not what was asked.

**Option C: the server signs in on the GET and redirects to `/gallery`.**
- Idea: a web controller, like the OAuth callback.
- Pros: simplest; no frontend view.
- Cons: any scanner that follows links signs in or uses up the link.

Owner chose none of the three on 2026-12-06: "We use a middleware to do the auth, so that the link can just be to /gallery but also to a specific album." The link is the gallery or album URL with a `magic_link` query parameter; a middleware on the `gallery` web route signs in and redirects without the token. Normative outcome: spec FR-130-07, FR-130-09, FR-130-11, ADR-130-01.

### ~~Q-130-03~~ — Address shared by several accounts

**Context.** `users.email` has no unique index and no request rule enforces one, so two accounts (a couple, parent and child) can carry the same address. Email login (Feature 091) takes whichever account `Auth::attempt` finds first.

**Option A (recommended): send nothing.**
- Idea: more than one account → no mail, logged as `shared`; the API still answers 204.
- Pros: never opens an account the person did not mean; no hidden ordering rule.
- Cons: those users cannot use magic links until an admin gives each account its own address, and they are not told why.

**Option B: one mail, one link per account.**
- Idea: the mail lists each username with its own sign-in button.
- Pros: works for shared family addresses.
- Cons: longer mail; one request hands out links to several accounts.

**Option C: link for the oldest account (lowest id).**
- Pros: simple.
- Cons: arbitrary; the second account can never use it.

Owner selected A plus feedback on the front end on 2026-12-06: no mail, the endpoint answers 409 and the form says several accounts use the address. This one case tells the caller that the address is registered. Normative outcome: spec FR-130-05, NFR-130-01, S-130-05.

**Correction (2026-12-06, implementation).** The premise was wrong: `users.email` is unique (index `users_email_unique`, created by `2021_12_04_181200_refactor_models`; the drop read while drafting is in a `down()` method). With an exact comparison at most one account matches, so the shared case cannot happen; the 409 branch and its alert were removed. Spec FR-130-05 records this.

### ~~Q-130-04~~ — Which accounts may use it

**Context.** LDAP accounts (`is_ldap`) check their password against the directory on each login; a magic link would let a directory-disabled account in. Admin accounts are the most valuable target: with magic links, whoever controls the admin's mailbox controls the gallery.

**Option A (recommended): every account except LDAP accounts.**
- Pros: the directory stays in charge of its accounts; admins get the same convenience.
- Cons: an admin's mailbox becomes a way into the admin account.

**Option B: every account except LDAP and admin accounts.**
- Pros: admin access always needs the password, a passkey or OAuth.
- Cons: admins cannot use it at all, and see nothing telling them why.

**Option C: every account with an email.**
- Pros: one rule.
- Cons: LDAP accounts bypass the directory.

Owner selected A on 2026-12-06. Normative outcome: spec FR-130-05, S-130-04, S-130-16.

### ~~Q-130-05~~ — When mail counts as configured

**Context.** `config/mail.php` defaults to `smtp` with an empty `MAIL_HOST`, so a fresh install has a mailer but no server. Nothing in Lychee checks mail today (`PhotosAddedNotification` just sends). The `log` mailer writes mails, links included, into `storage/logs`.

**Option A (recommended): sender address and the mailer's own settings.**
- Idea: `mail.from.address` set, and per default mailer: `smtp` → host; `sendmail` → path; `mailgun` → domain and secret; `postmark` → token; `ses` → key and secret; `log`, `array` and unknown → not configured.
- Pros: catches the fresh-install case; links never end up in a log file.
- Cons: a dev box needs a real mailer (Mailpit) to try it.

**Option B: as A, but `log` counts as configured.**
- Pros: easy to try on a dev box.
- Cons: on a server, anyone who can read the logs (admins through the log viewer) can sign in as any user who asks for a link.

**Option C: `MAIL_FROM_ADDRESS` and `MAIL_HOST` set.**
- Pros: one line.
- Cons: wrong for `sendmail`, `mailgun`, `postmark`, `ses`.

Owner selected B on 2026-12-06, with the `log` mailer counting only while `app.debug` is on. Normative outcome: spec FR-130-02, S-130-20.

### ~~Q-130-06~~ — Remember me

**Context.** The login form has a "Remember me" checkbox, and password logins honour it. The link may be opened on another device than the one that asked for it.

**Option A (recommended): carry the checkbox into the link.**
- Idea: `remember` is part of the MAC-covered payload; the login uses it.
- Pros: same behaviour as a password login.
- Cons: a link asked for on a laptop with the box ticked remembers the phone that opens it.

**Option B: never remember.**
- Pros: the magic-link session ends with the browser session.
- Cons: users who tick the box are not remembered, without being told.

**Option C: always remember.**
- Pros: fewest links to ask for.
- Cons: ignores the checkbox; a shared computer stays signed in.

Owner selected B on 2026-12-06. Normative outcome: spec N4, FR-130-09.
