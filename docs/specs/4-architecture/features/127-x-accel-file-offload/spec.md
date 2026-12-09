# Feature 127 – X-Accel File Offload

| Field | Value |
|-------|-------|
| Status | Implemented (#5070; ADR-127-01) |
| Last updated | 2026-12-05 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #127 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
Lychee sends protected files through PHP: `GET /image/{path}` (`SecurePathController` on v8, `SecurePathControllerLegacy` otherwise), `GET /api/v3/Asset/...` and `GET /api/v3/Faces/{face_id}/photo/{variant}` (`ServesSizeVariantAssetTrait`) return a `BinaryFileResponse`, which copies the file to the client 16 KB at a time. Under FrankenPHP/Octane each download holds a worker thread until the client has received the last byte, so slow clients and large files (originals, videos) fill the pool and stall every other request. Behind nginx (legacy image), `fastcgi_buffering` frees the PHP-FPM child once nginx has read the file, but every byte still goes through PHP and nginx's temporary files. With a new feature flag on, PHP still authorizes the request and sets the caching headers, then answers with an empty body and an `X-Accel-Redirect` header; the web server (Caddy inside FrankenPHP, nginx in the legacy image) sends the file (ADR-127-01). Both LycheeOrg Docker images turn the flag on when the operator has not set it, and the Diagnostics page checks that the web server handles the header.

## Goals
- Release the PHP worker right after authorization for local files served by the three routes.
- Both LycheeOrg images (FrankenPHP and legacy nginx + PHP-FPM) serve offloaded files, flag on by default there.
- Byte ranges (video seeking) handled by the web server.
- Same authorization, statuses and error bodies as today.
- A Diagnostics check that reports a web server not handling the header.

## Non-Goals
- ZIP downloads (`StreamedResponse`, built while sent).
- S3 size variants (already a URL hand-over, ADR-113-01).
- Apache `X-Sendfile`: it needs the third-party `mod_xsendfile`, with no upstream release since about 2012 (Q-127-06 C).
- The LinuxServer.io image (third party: the flag stays unset there).
- A CI job running the built images (Q-127-04: the Diagnostics check is the verification).
- Changing the worker count.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-127-01 | Feature flag `features.x-accel-redirect`, read from `X_ACCEL_REDIRECT_ENABLED`. Unset (`null`) means off, like `false`. | Off: the three routes and the probe route stream the file from PHP exactly as today. | — | — | — | Owner directive 2026-12-04 |
| FR-127-02 | With the flag on, a successful file response of `/image/{path}`, `/api/v3/Asset/...`, `/api/v3/Faces/{face_id}/photo/{variant}` and the probe route (FR-127-11) for a local file carries `X-Accel-Redirect: /_lychee_files<real path>` and an empty body. `<real path>` is the file's absolute path with symbolic links resolved (`realpath`), each segment percent-encoded (`rawurlencode`), slashes kept. Lychee builds the value itself (ADR-127-01). Status, `Content-Type` and `Cache-Control` are as today. | Web server sends the file. Originals imported as symbolic links are offloaded with their target's path. | — | — | — | Owner directive 2026-12-04, Q-127-01 A, Q-127-03 A |
| FR-127-03 | Authorization, signature and MAC checks, the size fallback chain, `401`/`403`/`404` bodies and the S3 JSON answer are unchanged and carry no `X-Accel-Redirect`. | — | — | Same error responses as Feature 056 / `SecurePathController`. | — | Feature 056, Feature 102 |
| FR-127-04 | `X-Sendfile-Type` and `X-Accel-Mapping` request headers never change a response. Lychee never calls `BinaryFileResponse::trustXSendfileTypeHeader()`. | A client sending `X-Sendfile-Type: X-Sendfile` and an `X-Accel-Mapping` gets the FR-127-02 response (flag on) or the file bytes (flag off), never an `X-Sendfile` header. | — | — | — | Q-127-01 A |
| FR-127-05 | `X-Accel-Redirect` never reaches the client, and a client request to `/_lychee_files/...` never returns a file. | — | — | Direct request → Lychee's `404`. | — | Security, ADR-127-01 |
| FR-127-06 | PHP evaluates `If-None-Match` / `If-Modified-Since` against its own validators (FR-102-04) after authorization and answers `304` itself when they match, without `X-Accel-Redirect`. Otherwise it hands over, and the web server answers the client's later conditional requests: Caddy keeps Lychee's `ETag` and sends the file's `Last-Modified`; nginx replaces the `ETag` with its own (mtime and size). Both keep `Content-Type` from PHP. `Cache-Control: private, max-age=3600` reaches the client. FR-102-04 is amended accordingly. | Reload within the hour sends no request; later ones get `304` from PHP or the web server. | — | — | — | Q-127-02 A |
| FR-127-07 | FrankenPHP image: Lychee ships its own Caddyfile (Octane's stub plus an `intercept` block before `php_server`) and starts Octane with `--caddyfile`. On a response carrying `X-Accel-Redirect`, the block rewrites to the header's path, strips `/_lychee_files`, serves it from root `/` with `file_server`, and removes the header. The request method is kept: a `HEAD` is answered without reading the file. | Client receives the file bytes, `206` on a `Range` request. | — | Missing file → web server `404`. | — | Owner directive 2026-12-04, Q-127-03 A |
| FR-127-08 | Legacy image: `docker/nginx.conf` declares `location ^~ /_lychee_files/ { internal; alias /; }`; `^~` keeps regex locations (the `.php` denial) from taking over a path with a directory ending in `.php`. | Client receives the file bytes, `206` on a `Range` request. | — | Missing file → nginx `404`. | — | Owner directive 2026-12-04, Q-127-03 A |
| FR-127-09 | `docker/scripts/entrypoint.sh` sets `X_ACCEL_REDIRECT_ENABLED=true` when the variable is unset or empty (as for the image's other variables), before `config:cache`. An operator value (`false` included) is kept. | Both images run with the flag on by default. | — | — | Entrypoint prints the resulting value. | Owner directive 2026-12-04 |
| FR-127-10 | Diagnostics check `XAccelRedirectCheck` (errors pipeline). With the flag on, for an admin or from the console, it requests a fresh probe URL (FR-127-11) through the web server with a 5 s timeout. Base URL: `http://127.0.0.1:8000` inside a LycheeOrg image (`DockerVersionInfo::isLycheeOrgImage()`, both images listen there), `APP_URL` elsewhere. | Bytes equal to the probe file and no `X-Accel-Redirect` header → no entry. | Flag off → no request, no entry. | Response carries `X-Accel-Redirect` → error ("the web server does not handle X-Accel-Redirect: files are sent empty"). Other status or different bytes → error with the status. Connection failure or timeout → warning ("could not verify"). | — | Q-127-04 C, Q-127-05 A |
| FR-127-11 | Probe route `GET /x-accel-probe`: a signed, relative URL valid 60 s, without session, cookies or CSRF, serving the fixed file `resources/x-accel-probe.txt` through the FR-127-02 response. | Signed request → the file (offloaded when the flag is on). | Missing, invalid or expired signature → `403`. | — | — | Q-127-04 C |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-127-01 | With the flag on, a PHP worker is busy for the authorization only, whatever the file size and client speed. | Pool exhaustion by slow downloads. | In each image: several `curl --limit-rate 50k` downloads of an original while an API request answers within its usual time. Numbers recorded in the plan. | Docker images | Owner directive 2026-12-04 |
| NFR-127-02 | No absolute path or internal URI is visible to clients (headers or bodies). | Encrypted `/image` paths hide the storage layout; the header carries absolute paths. | Checked in each image (S-127-10 … 12) and by the Diagnostics check (FR-127-10). | — | Security, Q-127-03 A |
| NFR-127-03 | A web server that does not handle `X-Accel-Redirect` while the flag is on is reported on the Diagnostics page. | The flag is on by default in the images; a broken config sends every protected file empty. | FR-127-10 tests (`Http::fake`), and the check run once against each built image. | Diagnostics pipeline | Q-127-04 C |

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-127-01 | Flag unset or off: the three routes return the file bytes from PHP, as today. |
| S-127-02 | Flag on, `/Asset` of a local size variant: `200`, empty body from PHP, `X-Accel-Redirect: /_lychee_files<real path>`, `Cache-Control: private, max-age=3600`. |
| S-127-03 | Flag on, `/image/{path}` (signed and/or encrypted): `200`, empty body, `X-Accel-Redirect` set. |
| S-127-04 | Flag on, `/Faces/{face_id}/photo/{variant}`: as S-127-02. |
| S-127-05 | Flag on, request validators match Lychee's: `304` from PHP, no `X-Accel-Redirect`. |
| S-127-06 | Flag on, `401` / `403` / `404`: bodies unchanged, no `X-Accel-Redirect`. |
| S-127-07 | Flag on or off, client sends `X-Sendfile-Type: X-Sendfile` and `X-Accel-Mapping`: no `X-Sendfile` header, response as S-127-02 or S-127-01. |
| S-127-08 | Flag on, S3 size variant: JSON URL as today. |
| S-127-09 | Flag on, original imported as a symbolic link: header carries the target's real path, web server sends it. |
| S-127-10 | FrankenPHP image: client gets the bytes, no `X-Accel-Redirect`, `206` on `Range`. |
| S-127-11 | Legacy image: as S-127-10. |
| S-127-12 | Either image: direct request to `/_lychee_files/...` → `404`, no file. |
| S-127-13 | ZIP download: streamed by PHP as today. |
| S-127-14 | Entrypoint: unset or empty → `true`; operator `false` kept. |
| S-127-15 | Diagnostics, flag on, web server configured: no entry. |
| S-127-16 | Diagnostics, flag on, web server passes `X-Accel-Redirect` through: error. |
| S-127-17 | Diagnostics, flag on, wrong status or bytes: error with the status. |
| S-127-18 | Diagnostics, flag on, probe unreachable: warning. |
| S-127-19 | Diagnostics, flag off: no request, no entry. |
| S-127-20 | Probe route: valid signature → file; missing, invalid or expired → `403`. |

## Test Strategy
- **REST API (v2/v3):** extend the existing tests of `/Asset`, `/Faces/{face_id}/photo/{variant}` and `/image/{path}` with the flag on (S-127-02 … 09) and off (S-127-01): header value, empty body, unchanged errors, ignored request headers. Probe route tests (S-127-20).
- **Unit:** the path → `X-Accel-Redirect` value helper (real path, segment encoding, prefix). `XAccelRedirectCheck` with `Http::fake` (S-127-15 … 19).
- **Docker:** S-127-10 … 12 and S-127-14 checked by hand once per image, together with the NFR-127-01 measurement and the Diagnostics page; results recorded in the plan.
- **Frontend:** none (no UI change; the Diagnostics page lists the new entries as text).

## Interface & Contract Catalogue

### Configuration
| ID | Key | Behaviour |
|----|-----|-----------|
| CFG-127-01 | `features.x-accel-redirect` / `X_ACCEL_REDIRECT_ENABLED` | Unset or `false`: PHP streams. `true`: FR-127-02. Docker entrypoint default `true`. |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-127-01 | `GET /x-accel-probe` | Signed (relative, 60 s) probe file for the Diagnostics check. | FR-127-11 |

### HTTP headers
| ID | Header | Direction | Notes |
|----|--------|-----------|-------|
| HDR-127-01 | `X-Accel-Redirect: /_lychee_files<real path>` | PHP → web server | Removed before the client (FR-127-05). |

### Diagnostics
| ID | Check | Outcome |
|----|-------|---------|
| DIAG-127-01 | `XAccelRedirectCheck` | Error when the header leaks or bytes differ, warning when the probe is unreachable (FR-127-10). |

### Fixtures & Sample Data
| ID | Path | Purpose |
|----|------|---------|
| FX-127-01 | `resources/x-accel-probe.txt` | Fixed probe content served by API-127-01. |

## Telemetry & Observability
No log line per request. The entrypoint prints the flag value at start (FR-127-09). The Diagnostics check reports the web-server side (FR-127-10).

## Documentation Deliverables
- ADR-127-01 (Lychee-built header, filesystem-root mapping, web server validators).
- Feature 102 spec: FR-102-04 amended for offloaded responses.
- Knowledge map: file serving entry (flag, header, both web server configs, probe, Diagnostics check).
- Roadmap row.
- `.env.example`: `X_ACCEL_REDIRECT_ENABLED` with the web server requirement.
- How-to for bare-metal nginx and Caddy (`docs/specs/2-how-to/`).

## Spec DSL

```
config:
  - id: CFG-127-01
    key: features.x-accel-redirect
    env: X_ACCEL_REDIRECT_ENABLED
    default: null   # off; Docker entrypoint sets true when unset or empty
headers:
  - id: HDR-127-01
    name: X-Accel-Redirect
    value: /_lychee_files<realpath, segments rawurlencoded>
    audience: web server only
routes:
  - id: API-127-01
    method: GET
    path: /x-accel-probe
    auth: signed relative URL, 60 s
routes_affected:
  - GET /image/{path}
  - GET /api/v3/Asset/{album_id}/{photo_id}/{size_variant}
  - GET /api/v3/Faces/{face_id}/photo/{variant}
diagnostics:
  - id: DIAG-127-01
    class: App\Actions\Diagnostics\Pipes\Checks\XAccelRedirectCheck
fixtures:
  - id: FX-127-01
    path: resources/x-accel-probe.txt
```

## Appendix
- Symfony's built-in support (`BinaryFileResponse::trustXSendfileTypeHeader()` + `X-Accel-Mapping`) was checked on 2026-12-04: it empties the body, but percent-encodes the whole path including slashes (`%2F_x%2Fab%2Fcd%2Fef%20gh.jpg`), and it trusts request headers. Lychee builds the header itself instead (FR-127-02, FR-127-04).
- FrankenPHP's documented recipe: `intercept { @accel header X-Accel-Redirect *; handle_response @accel { root …; rewrite * {resp.header.X-Accel-Redirect}; method * GET; header -X-Accel-Redirect; file_server } }` before `php_server`. Lychee leaves out `method * GET` (FR-127-07): only GET routes are offloaded, and a `HEAD` rewritten to `GET` makes Caddy read the whole file (252 MiB of a 1 GiB file read for one `HEAD`, 0 without, measured 2026-12-05).
- Octane's Caddyfile stub (`vendor/laravel/octane/src/Commands/stubs/Caddyfile`) has no slot for this block (`CADDY_SERVER_EXTRA_DIRECTIVES` is filled by Octane with the Mercure config), hence FR-127-07.
