# Open Questions – Feature 127

Open questions for [Feature 127](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-127-01~~ | 127 | High | Who decides the redirect type and the path mapping: Lychee (A, recommended) or the web server through request headers (B) | Resolved (A, 2026-12-04: Lychee owns type and mapping, FR-127-02/04, ADR-127-01) | 2026-12-04 | 2026-12-04 |
| ~~Q-127-02~~ | 127 | Medium | Caching validators of offloaded files: accept the web server's ETag (A, recommended) or forward Lychee's (B) | Resolved (A, 2026-12-04: web server validators, FR-127-06, FR-102-04 amended, ADR-127-01) | 2026-12-04 | 2026-12-04 |
| ~~Q-127-03~~ | 127 | High | What the internal location maps to: filesystem root (A, recommended), uploads root with PHP fallback (B), uploads root without fallback (C) | Resolved (A, 2026-12-04: filesystem root, FR-127-02/07/08, ADR-127-01) | 2026-12-04 | 2026-12-04 |
| ~~Q-127-04~~ | 127 | Medium | How the web-server side is verified: CI smoke test (A, recommended), manual checklist (B), Diagnostics self-check (C) | Resolved (C, 2026-12-04: Diagnostics self-check, FR-127-10/11, NFR-127-03) | 2026-12-04 | 2026-12-04 |
| ~~Q-127-05~~ | 127 | Medium | URL the Diagnostics self-check calls: loopback in LycheeOrg images, `APP_URL` elsewhere (A, recommended), always `APP_URL` (B), loopback in LycheeOrg images only (C) | Resolved (A, 2026-12-04: FR-127-10) | 2026-12-04 | 2026-12-04 |
| ~~Q-127-06~~ | 127 | Medium | Apache support (`X-Sendfile`, `mod_xsendfile`): follow-up feature with its own `X_SENDFILE_ENABLED` flag (A, recommended), fold into 127 with one `FILE_OFFLOAD` setting (B), not supported (C) | Resolved (C, 2026-12-05: not supported, `mod_xsendfile` unmaintained upstream, spec Non-Goals) | 2026-12-05 | 2026-12-05 |

## Question Details

### ❓ Q-127-01 · Who decides the redirect type and the path mapping

**Status:** Resolved (Option A, 2026-12-04)  
**Feature:** F-127 – X-Accel File Offload  
**Preferred option:** 🅰️ (**recommended**) Option A – Lychee owns them  

**Question**  
When the flag is on, where do the redirect type (`X-Accel-Redirect`) and the mapping from a file path to the internal URI come from, and are request headers ever trusted?

---

#### 🅰️ (**recommended**) Option A – Lychee owns them
- **Idea:** With the flag on, every eligible file response gets `X-Accel-Redirect` built from Lychee's fixed internal prefix (`/_lychee_files/`). `X-Sendfile-Type` and `X-Accel-Mapping` request headers are ignored. The web server config only declares the internal location.
- **Spec impact:** FR-127-02 and FR-127-04 as drafted. Lychee writes the header value itself, percent-encoding each path segment but keeping the slashes.
- **Pros:**  
  - ✅ A client can never switch the type, for example to `X-Sendfile`, which puts the file's absolute path in a response header.  
  - ✅ One mapping, in Lychee, same behaviour in both images and on bare metal.  
  - ✅ Lychee controls the encoding: Symfony's built-in support encodes the slashes too (`%2F_lychee_files%2F…`), which Caddy's `rewrite` may not accept.
- **Cons:**  
  - ❌ Flag on without the matching web server location: every offloaded file is an empty `200`.  
  - ❌ Fixed internal prefix (bare-metal admins must use the same one).

---

#### 🅱️ Option B – The web server owns them (Symfony / FrankenPHP recipe)
- **Idea:** The flag only calls `BinaryFileResponse::trustXSendfileTypeHeader()`. The Caddyfile and `nginx.conf` set `X-Sendfile-Type` and `X-Accel-Mapping` on every request, and Symfony builds the header.
- **Spec impact:** FR-127-02 depends on request headers. FR-127-04 becomes a deployment requirement ("the web server must overwrite both headers").
- **Pros:**  
  - ✅ The upstream-documented pattern.  
  - ✅ A request without those headers is streamed by PHP as today.  
  - ✅ Apache `mod_xsendfile` works too.
- **Cons:**  
  - ❌ Flag on behind a server that does not overwrite the header: a client sending `X-Sendfile-Type: X-Sendfile` gets the absolute path of the file in the response.  
  - ❌ The mapping is duplicated in two server configs.  
  - ❌ Symfony's full-path encoding (see A).

---

### ❓ Q-127-02 · Caching validators of offloaded files

**Status:** Resolved (Option A, 2026-12-04)  
**Feature:** F-127 – X-Accel File Offload  
**Preferred option:** 🅰️ (**recommended**) Option A – Accept the web server's validators  

**Question**  
With offload, the web server writes the file response, and both Caddy and nginx set their own `ETag` and `Last-Modified` from the file's mtime and size. FR-102-04 derives the `ETag` from path, mtime and size. Do we accept the web server's validators?

---

#### 🅰️ (**recommended**) Option A – Accept the web server's validators
- **Idea:** PHP still evaluates `If-None-Match` / `If-Modified-Since` against its own validators after authorization and answers `304` itself when they match. Otherwise it hands over, the web server's `ETag` and `Last-Modified` replace Lychee's, and the web server answers later conditional requests. `Cache-Control: private, max-age=3600` must still reach the client.
- **Spec impact:** FR-127-06. FR-102-04 is amended for offloaded responses.
- **Pros:**  
  - ✅ No header changes on the web server side, conditional requests and `304` handled natively.  
  - ✅ A watermarked file and its plain original differ in size and mtime, so they practically never share an `ETag`.
- **Cons:**  
  - ❌ FR-102-04's "path in the ETag" guarantee drops to mtime + size.  
  - ❌ Two `ETag` formats depending on deployment.

---

#### 🅱️ Option B – Keep Lychee's ETag
- **Idea:** Configure both servers to drop their own `ETag` and forward PHP's (nginx `etag off` + `add_header ETag $upstream_http_etag`, a header copy in Caddy).
- **Spec impact:** FR-102-04 unchanged. Server configs carry the copy.
- **Pros:**  
  - ✅ Same validators on every deployment.
- **Cons:**  
  - ❌ Fragile per-server config, to re-check on every Caddy/nginx upgrade.  
  - ❌ Bare-metal admins must copy it too.

---

### ❓ Q-127-03 · What the internal location maps to

**Status:** Resolved (Option A, 2026-12-04)  
**Feature:** F-127 – X-Accel File Offload  
**Preferred option:** 🅰️ (**recommended**) Option A – The filesystem root  

**Question**  
Which part of the filesystem may the web server send through the internal location? Originals imported as symbolic links (`import_via_symlink`) have a real path outside the uploads folder, and `LYCHEE_UPLOADS` can move the uploads folder.

---

#### 🅰️ (**recommended**) Option A – The filesystem root
- **Idea:** `X-Accel-Redirect: /_lychee_files/<absolute path>`. Caddy uses root `/` with the prefix stripped, nginx `alias /`.
- **Spec impact:** FR-127-02, FR-127-07, FR-127-08. No PHP fallback.
- **Pros:**  
  - ✅ Independent of `LYCHEE_UPLOADS`: nothing to template in `nginx.conf`.  
  - ✅ Symlinked originals, the largest files, are offloaded too.
- **Cons:**  
  - ❌ The web server sends any file it can read once PHP names it. PHP's existing checks (traversal check in `SecurePathController`, size-variant lookup) stay the only gate, as they are today when PHP streams.  
  - ❌ Absolute paths travel in an internal header (removed before the client).

---

#### 🅱️ Option B – The uploads root, PHP streams what lies outside
- **Idea:** The location maps to the `images` disk root. Files whose real path lies outside are streamed by PHP as today.
- **Spec impact:** Adds a fallback requirement. `nginx.conf` is templated from `LYCHEE_UPLOADS` at start.
- **Pros:**  
  - ✅ The web server can only reach the uploads (defence in depth).
- **Cons:**  
  - ❌ A fallback path stays, and symlinked originals keep blocking workers.  
  - ❌ The entrypoint templates `nginx.conf`.

---

#### 🅲 Option C – The uploads root, no fallback
- **Idea:** As B, but files outside fail.
- **Spec impact:** Adds a failure path.
- **Pros:**  
  - ✅ Simplest and narrowest.
- **Cons:**  
  - ❌ Symlinked originals cannot be viewed with the flag on.

---

### ❓ Q-127-04 · How the web-server side is verified

**Status:** Resolved (Option C, 2026-12-04)  
**Feature:** F-127 – X-Accel File Offload  
**Preferred option:** 🅰️ (**recommended**) Option A – CI smoke test  

**Question**  
Our images turn the flag on by default, so a broken Caddyfile or `nginx.conf` (or a FrankenPHP/Octane bump changing the Caddyfile stub we copied) turns every protected image into an empty response. PHP tests cannot see this. How do we check it?

---

#### 🅰️ (**recommended**) Option A – CI smoke test
- **Idea:** In `docker_build.yml`, before pushing, run the freshly built amd64 image with a throwaway database, request one offloaded file, compare bytes and headers. Publishing stops on failure.
- **Spec impact:** NFR-127-03 measured in CI.
- **Pros:**  
  - ✅ Catches breakage before users see it, for both images and every FrankenPHP bump.
- **Cons:**  
  - ❌ Setup effort (database, a stored file, a signed or open route).  
  - ❌ Longer image builds.

---

#### 🅱️ Option B – Manual checklist
- **Idea:** A how-to under `docs/specs/2-how-to/`, run before each Docker release and on FrankenPHP/Octane bumps.
- **Spec impact:** Documentation only.
- **Pros:**  
  - ✅ No CI work.
- **Cons:**  
  - ❌ Relies on people. Dependabot bumps merge without it.

---

#### 🅲 Option C – Diagnostics self-check
- **Idea:** With the flag on, Diagnostics requests one of Lychee's own files through the web server and reports a mismatch.
- **Spec impact:** New Diagnostics check.
- **Pros:**  
  - ✅ Also catches misconfigured bare-metal installs.
- **Cons:**  
  - ❌ A request from the server to itself (URL, proxy, TLS issues).  
  - ❌ Runs only when an admin opens Diagnostics.

---

### ❓ Q-127-05 · URL the Diagnostics self-check calls

**Status:** Resolved (Option A, 2026-12-04)  
**Feature:** F-127 – X-Accel File Offload  
**Preferred option:** 🅰️ (**recommended**) Option A – Loopback in LycheeOrg images, `APP_URL` elsewhere  

**Question**  
The check (FR-127-10) asks Lychee's own web server for the probe file (FR-127-11). From inside the PHP process, which base URL does it call?

---

#### 🅰️ (**recommended**) Option A – Loopback in LycheeOrg images, `APP_URL` elsewhere
- **Idea:** In a LycheeOrg image (`frankenphp_target` or `docker_target`, `DockerVersionInfo::isLycheeOrgImage()`), call `http://127.0.0.1:8000`, where both images listen. Elsewhere, call `APP_URL`.
- **Spec impact:** FR-127-10 names both base URLs.
- **Pros:**  
  - ✅ In our images: no TLS, no outer proxy (Traefik), no hairpin NAT or split DNS, so no false warnings.  
  - ✅ Bare-metal installs are still checked.
- **Cons:**  
  - ❌ Two code paths.  
  - ❌ In our images it skips the outer proxy (which plays no part in the offload).

---

#### 🅱️ Option B – Always `APP_URL`
- **Idea:** One base URL everywhere, the one Lychee builds its links from.
- **Spec impact:** FR-127-10 names `APP_URL`.
- **Pros:**  
  - ✅ One code path, tests the path users take.
- **Cons:**  
  - ❌ From inside a container, `APP_URL` often goes out through the host and back through the proxy: TLS, hairpin NAT or split DNS failures show as "could not verify" warnings.

---

#### 🅲 Option C – Loopback in LycheeOrg images only
- **Idea:** As A, but no check outside our images.
- **Spec impact:** FR-127-10 runs only in LycheeOrg images.
- **Pros:**  
  - ✅ One reliable code path.
- **Cons:**  
  - ❌ Bare-metal admins who turn the flag on get no check.

### ❓ Q-127-06 · Apache support

**Status:** Resolved (Option C, 2026-12-05)  
**Feature:** F-127 – X-Accel File Offload  
**Preferred option:** 🅰️ (**recommended**) Option A – Follow-up feature with its own `X_SENDFILE_ENABLED` flag  

**Question**  
The how-to says Apache is not supported, because Apache hands files over with `X-Sendfile` (third-party `mod_xsendfile`, packaged as `libapache2-mod-xsendfile`, last upstream release around 2012), and Lychee only sends `X-Accel-Redirect`. Owner, 2026-12-05: "could we support Apache? what is needed?"

**Answer (owner, 2026-12-05):** "Drop it. You said it : no upstream release since 2012". Option C: Apache stays unsupported; recorded in the spec Non-Goals and the how-to.

What it needs, whatever the option:
- PHP: `OffloadedFileResponse::prepare()` sends `X-Sendfile: <real path>` instead of `X-Accel-Redirect: /_lychee_files<real path>`. No prefix and no internal location: `mod_xsendfile` reads a filesystem path and only serves under the directories listed in `XSendFilePath`. The same header also works for lighttpd.
- Diagnostics: the probe and `XAccelRedirectCheck` check whichever header is on (a leaked `X-Sendfile` means the module is missing).
- How-to: an Apache section with `a2enmod xsendfile`, `XSendFile On`, and `XSendFilePath` for the uploads folder, Lychee's `resources/` (probe file) and the targets of symlinked originals.
- Hand-check in Docker (Debian `apache2` with php-fpm through `mod_proxy_fcgi`, and with `mod_php`): bytes served, header removed, `HEAD`, `Range`, `304`, and whether the percent-encoded path is decoded (`XSendFileUnescape`). Biggest unknown: `mod_xsendfile` acting on `mod_proxy_fcgi` responses.
- No Docker image change: neither LycheeOrg image runs Apache.

---

#### 🅰️ (**recommended**) Option A – Follow-up feature with its own `X_SENDFILE_ENABLED` flag
- **Idea:** New feature after #5070 merges. `X_SENDFILE_ENABLED` (unset = off) sits beside `X_ACCEL_REDIRECT_ENABLED`; each variable names the header it turns on. If both are on, `X-Accel-Redirect` wins and Diagnostics reports a warning.
- **Spec impact:** New feature spec; Feature 127 unchanged; ADR-127-01 extended or a new ADR for the header choice.
- **Pros:**  
  - ✅ #5070 merges as reviewed, green CI kept.  
  - ✅ No rename: the Docker entrypoint and existing `.env` files keep working.
- **Cons:**  
  - ❌ Two booleans for one choice; both on is a state to handle.

---

#### 🅱️ Option B – Fold into 127 with one `FILE_OFFLOAD` setting
- **Idea:** Before #5070 merges, replace `X_ACCEL_REDIRECT_ENABLED` with `FILE_OFFLOAD` = `x-accel-redirect` | `x-sendfile` (unset = off), while the variable is still unreleased.
- **Spec impact:** FR-127-01, FR-127-09, FR-127-10, ADR-127-01, how-to, `.env.example`, entrypoint and every flag test change.
- **Pros:**  
  - ✅ One setting, no impossible state.
- **Cons:**  
  - ❌ Grows a reviewed PR and delays its merge; renames a variable across code, Docker and docs.

---

#### 🅲 Option C – Not supported
- **Idea:** Keep the how-to as is.
- **Spec impact:** None.
- **Pros:**  
  - ✅ Nothing to maintain around an unmaintained third-party module.
- **Cons:**  
  - ❌ Apache with php-fpm keeps a PHP-FPM child busy for as long as a slow client downloads, the problem Feature 127 fixes for nginx and Caddy.
