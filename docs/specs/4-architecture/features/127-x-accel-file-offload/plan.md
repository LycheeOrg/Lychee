# Feature Plan 127 – X-Accel File Offload

_Linked specification:_ [spec.md](spec.md)  
_Linked tasks:_ [tasks.md](tasks.md)  
_Status:_ Complete (#5070 merged 2026-12-05, owner closed the feature)  
_Last updated:_ 2026-12-05

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
A PHP worker serving `/image/{path}`, `/api/v3/Asset/...` or `/api/v3/Faces/{face_id}/photo/{variant}` is busy for the authorization only; the web server sends the bytes (ADR-127-01).
- Flag on: the three routes answer with an empty body and `X-Accel-Redirect: /_lychee_files<real path>`; flag unset or off: unchanged (FR-127-01 … 04).
- Both LycheeOrg images send the file, `206` on `Range`, never leak the header or the internal prefix (FR-127-05, FR-127-07 … 09).
- NFR-127-01 measured in both images: throttled downloads of an original do not slow an API request.
- The Diagnostics page reports a web server that does not handle the header (FR-127-10, NFR-127-03).

## Scope Alignment
- **In scope:** feature flag, header helper and response class, the three routes, signed probe route, Diagnostics check, Lychee's own Caddyfile, `nginx.conf` internal location, entrypoint default, documentation.
- **Out of scope:** ZIP downloads, S3, Apache `X-Sendfile`, LinuxServer.io image, CI runs of the built images, worker counts (spec Non-Goals).

## Dependencies & Interfaces
- `Symfony\Component\HttpFoundation\BinaryFileResponse` (subclassed, not its `trustXSendfileTypeHeader()` path).
- `App\Http\Controllers\Traits\ServesSizeVariantAssetTrait::responseFile()`, `App\Http\Controllers\SecurePathController` (v8) and `App\Http\Controllers\SecurePathControllerLegacy` (v8 off), split by Feature 121 and merged from master on 2026-12-05.
- `App\Actions\Diagnostics\Errors` pipeline, `App\Actions\Diagnostics\Pipes\Infos\DockerVersionInfo::isLycheeOrgImage()`, `Illuminate\Support\Facades\Http` (as `LocalGeoDecodingServiceCheck`).
- Octane's Caddyfile stub (`vendor/laravel/octane/src/Commands/stubs/Caddyfile`, Octane v2.26.0) copied to `docker/Caddyfile`; `octane:start --caddyfile`.
- `docker/nginx.conf`, `docker/scripts/entrypoint.sh`, `Dockerfile`, `Dockerfile-legacy`.
- No new library.

## Assumptions & Risks
- **Assumptions:** both images listen on `8000` inside the container; FrankenPHP 1.13.6 bundles a Caddy with `intercept`; nginx unescapes `X-Accel-Redirect`.
- **Risks / Mitigations:**
  - Caddy's `rewrite` may not decode percent-encoded segments, or `intercept` may drop `Cache-Control` → I1 prototypes both servers before any code; a failure becomes a new open question.
  - PHP's own `Range` handling would turn the response into `206` with `Content-Range` before the hand-over → the response class resets to `200` and removes `Content-Range` when it offloads (I2 tests).
  - Octane changes its stub → the copy names its source version; Diagnostics reports a broken result.
  - Image builds are slow (ImageMagick stage) → build each image once per increment, reuse the build cache.

## Implementation Drift Gate
Run 2026-12-04 with T-127-17. Final rerun green: `XAccelRedirectTest` 5, `OffloadedFileResponseTest` 8, `PhotoAssetV3Test` 58, `FacePhotoAssetTest` 15, `SecureImageLinksTest` 13, `SecurePathControllerTest` 8, `AssetMiddlewareV3Test` 18, `ZipChunkedDownloadTest` 6, `TrashVisibilityTest` 8, `McpPhotoImageToolTest` 7, `XAccelProbeTest` 6, `XAccelRedirectCheckTest` 12, Diagnostics `ErrorsTest` 1, `DiagnosticsTest` 1; php-cs-fixer 0 of 16 files changed; `make phpstan` and `php8.4 vendor/bin/phpstan` clean.

| Requirement | Code | Evidence |
|-------------|------|----------|
| FR-127-01 | `config/features.php` `x-accel-redirect`, `XAccelRedirect::isEnabled()` | `XAccelRedirectTest` (on, off, unset), `OffloadedFileResponseTest` (off, unset) |
| FR-127-02 | `OffloadedFileResponse::prepare()`, `XAccelRedirect::headerValue()`, `ServesSizeVariantAssetTrait::responseFile()`, `SecurePathController`, `SecurePathControllerLegacy` | `OffloadedFileResponseTest`, `PhotoAssetV3Test` (incl. watermarked path), `FacePhotoAssetTest`, `SecureImageLinksTest` (v8: code, secure link), `SecureImageLinksLegacyTest` (signed, encrypted), `XAccelProbeTest`; I1 prototype (special names, symlink) |
| FR-127-03 | unchanged controllers / requests | `PhotoAssetV3Test`, `FacePhotoAssetTest`, `SecureImageLinksTest`, `SecureImageLinksLegacyTest` (errors with flag on), S3 JSON with flag on |
| FR-127-04 | `trustXSendfileTypeHeader()` never called | `OffloadedFileResponseTest`, `PhotoAssetV3Test`, `SecureImageLinksTest`, `SecureImageLinksLegacyTest` (client `X-Sendfile-Type`/`X-Accel-Mapping`) |
| FR-127-05 | `header -X-Accel-Redirect` (Caddy), `internal` (nginx) | I1 prototype, Docker Results (direct `/_lychee_files/...` → `404`, no leaked header) |
| FR-127-06 | `prepare()` leaves `304` alone, `Content-Length: 0` | `OffloadedFileResponseTest`, `PhotoAssetV3Test::testFlagOnNotModifiedStaysWithPhp`; I1 and Docker `If-None-Match` → `304` |
| FR-127-07 | `docker/Caddyfile`, `Dockerfile` CMD | Docker Results (FrankenPHP) |
| FR-127-08 | `docker/nginx.conf` | Docker Results (legacy) |
| FR-127-09 | `docker/scripts/entrypoint.sh` | Docker Results (unset → `true`, `false` kept) |
| FR-127-10 | `XAccelRedirectCheck`, `Errors` | `XAccelRedirectCheckTest` (12 cases), Docker Results (clean run, leaked-header error on a real server) |
| FR-127-11 | `XAccelProbeController`, route `x-accel-probe`, `resources/x-accel-probe.txt` | `XAccelProbeTest` (6 cases) |
| NFR-127-01 | — | Docker Results measurements (FrankenPHP: 13.9 s stall gone; legacy: no stall either way, nginx buffers FastCGI) |
| NFR-127-02 | — | Docker Results, I1 prototype |
| NFR-127-03 | — | `XAccelRedirectCheckTest`, Docker Results |

Divergences: none of high or medium impact. Low-impact adjustments made in place: FR-127-06 / ADR-127-01 / FR-102-04 narrowed after I1 (Caddy keeps Lychee's `ETag`); T-127-02 used nginx with `proxy_pass` instead of PHP-FPM (the legacy image covers FastCGI); T-127-06 tests live in `SecureImageLinksTest` only; the probe route uses `ValidateSignature::relative()` (no `signed` alias); `OffloadedFileResponse` sets `Content-Length: 0` so a misconfigured server answers a clean empty `200` instead of a truncated body (found while designing the Diagnostics check, confirmed in the FrankenPHP image). S-127-13 (ZIP) checked by test only.

Lessons: the Caddy/nginx prototype before any code settled the header format in minutes and found the `ETag` difference early; a negative run of the real image (Octane's stock Caddyfile) is a cheap way to prove the Diagnostics check.

## Increment Map

1. **I1 – Web server prototype** (T-127-01, T-127-02)
   - _Goal:_ settle the header format and both server configs before code.
   - _Steps:_ throwaway containers from `dunglas/frankenphp:1.13.6-php8-trixie` (Caddyfile with the `intercept` block) and nginx + PHP-FPM (internal location `alias /`), each with a tiny PHP script answering `X-Accel-Redirect`, `Cache-Control` and an `ETag`. Files named with a space, `%`, `#`, `?` and a non-ASCII character.
   - _Checks:_ bytes served, header removed, `Cache-Control` kept, web server `ETag`/`Last-Modified`, `304` on its own validators, `206` on `Range`, `HEAD`, direct `/_lychee_files/...` not served.
   - _Commands:_ `docker run …`, `curl -sD - …` (scratchpad only, nothing committed).
   - _Exit:_ working Caddy block and nginx location recorded below; spec/ADR unchanged or a new open question.
2. **I2 – Flag, header helper, response class** (T-127-03, T-127-04)
   - _Goal:_ FR-127-01, FR-127-02 (value), FR-127-04, FR-127-06 (PHP side).
   - _Steps:_ failing Unit tests first: `XAccelRedirect::headerValue()` (prefix, `realpath`, `rawurlencode` per segment, symlink target); `OffloadedFileResponse` with the flag off (bytes) and on (header, no body, `200` and no `Content-Range` with a `Range` request, `304` untouched, request `X-Sendfile-Type`/`X-Accel-Mapping` ignored). Then `features.x-accel-redirect` in `config/features.php`, the helper and the response class (`prepare()` override, straight-line).
   - _Commands:_ `php artisan test --filter=XAccelRedirectTest`, `php artisan test --filter=OffloadedFileResponseTest`, `make phpstan`, `php8.4 vendor/bin/phpstan`, `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <files>`.
   - _Exit:_ both test classes green.
3. **I3 – Wire the three routes** (T-127-05 … T-127-07)
   - _Goal:_ FR-127-02, FR-127-03 on the real routes.
   - _Steps:_ failing tests first in `PhotoAssetV3Test`, `FacePhotoAssetTest`, `SecureImageLinksTest` / `SecurePathControllerTest` (flag on and off, errors, `304`, S3 JSON where covered). Then `ServesSizeVariantAssetTrait::responseFile()` and `SecurePathController` build `OffloadedFileResponse`.
   - _Commands:_ `php artisan test --filter=PhotoAssetV3Test`, `--filter=FacePhotoAssetTest`, `--filter=SecureImageLinksTest`, `--filter=SecurePathControllerTest`, `--filter=AssetMiddlewareV3Test`, `make phpstan`.
   - _Exit:_ all green, ZIP tests untouched (`ZipChunkedDownloadTest`).
4. **I4 – Probe route** (T-127-08, T-127-09)
   - _Goal:_ FR-127-11.
   - _Steps:_ failing Feature test (`XAccelProbeTest`, `BaseApiWithDataTest`): signed relative URL → bytes (off) / header (on); missing, tampered, expired → `403`. Then `resources/x-accel-probe.txt`, `XAccelProbeController`, route `x-accel-probe` (`signed:relative`, same middleware exemptions as `image/{path}`).
   - _Commands:_ `php artisan test --filter=XAccelProbeTest`, `make phpstan`.
   - _Exit:_ green.
5. **I5 – Diagnostics check** (T-127-10, T-127-11)
   - _Goal:_ FR-127-10, NFR-127-03.
   - _Steps:_ failing tests first (`XAccelRedirectCheckTest`, `Http::fake`): flag off → no request; header leaked → error; wrong status/bytes → error; connection failure → warning; match → nothing; base URL `http://127.0.0.1:8000` in a LycheeOrg image, `APP_URL` otherwise (`DockerVersionInfo` mocked); non-admin web request → skipped. Then `XAccelRedirectCheck` with a pure outcome helper returning an enum, registered in `Errors` after `LocalGeoDecodingServiceCheck`.
   - _Commands:_ `php artisan test --filter=XAccelRedirectCheckTest`, `--filter=DiagnosticsTest`, `make phpstan`.
   - _Exit:_ green.
6. **I6 – FrankenPHP image** (T-127-12, T-127-13)
   - _Goal:_ FR-127-07, FR-127-09, S-127-10/12/14, NFR-127-01.
   - _Steps:_ `docker/Caddyfile` (Octane v2.26.0 stub + I1 block), `Dockerfile` CMD `--caddyfile=/app/docker/Caddyfile`, entrypoint `export X_ACCEL_REDIRECT_ENABLED="${X_ACCEL_REDIRECT_ENABLED:-true}"` before any `artisan` call, with an echo. Build, run with the minimal compose file, check by hand: protected thumbnail and original bytes, no header, `206`, `/_lychee_files/...` → `404`, ZIP download, flag `false` kept, Diagnostics page clean; NFR-127-01 measurement with and without the flag.
   - _Commands:_ `docker build -t lychee-xaccel .`, `docker compose -f docker-compose.minimal.yaml up`, `curl …`.
   - _Exit:_ results recorded below.
7. **I7 – Legacy image** (T-127-14, T-127-15)
   - _Goal:_ FR-127-08, S-127-11/12, NFR-127-01.
   - _Steps:_ `location /_lychee_files/ { internal; alias /; }` in `docker/nginx.conf`; build `Dockerfile-legacy`; same manual checks as I6.
   - _Commands:_ `docker build -f Dockerfile-legacy -t lychee-legacy-xaccel .`, `curl …`.
   - _Exit:_ results recorded below.
8. **I8 – Documentation and gates** (T-127-16, T-127-17)
   - _Goal:_ Documentation Deliverables, quality gate, drift gate.
   - _Steps:_ `.env.example`, `docs/specs/2-how-to/configure-x-accel-redirect.md` (bare-metal nginx and Caddy, the flag, the Diagnostics check), knowledge map, roadmap; full PHP quality gate; drift gate report.
   - _Commands:_ `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <files>`, every test class above, `make phpstan`, `php8.4 vendor/bin/phpstan`.
   - _Exit:_ green, drift gate written, commit prepared.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-127-01 | I2, I3 / T-127-03, T-127-05, T-127-06 | flag off in each test class |
| S-127-02 | I3 / T-127-05 | `PhotoAssetV3Test` |
| S-127-03 | I3 / T-127-06 | `SecureImageLinksTest`, `SecureImageLinksLegacyTest`, `SecurePathControllerTest` |
| S-127-04 | I3 / T-127-05 | `FacePhotoAssetTest` |
| S-127-05 | I2, I3 / T-127-03, T-127-05 | `OffloadedFileResponseTest`, `PhotoAssetV3Test` |
| S-127-06 | I3 / T-127-05, T-127-06 | |
| S-127-07 | I2, I3 / T-127-03, T-127-06 | |
| S-127-08 | I3 / T-127-05 | where S3 is covered in `PhotoAssetV3Test` |
| S-127-09 | I2 / T-127-03 | `XAccelRedirectTest` with a temporary symlink; served in I1 prototype |
| S-127-10 | I1, I6 / T-127-01, T-127-13 | manual |
| S-127-11 | I1, I7 / T-127-02, T-127-15 | manual |
| S-127-12 | I1, I6, I7 / T-127-01, T-127-02, T-127-13, T-127-15 | manual |
| S-127-13 | I6 / T-127-13 | manual ZIP download; `ZipChunkedDownloadTest` stays green |
| S-127-14 | I6 / T-127-13 | manual |
| S-127-15 … 19 | I5 / T-127-10 | `XAccelRedirectCheckTest`; S-127-15 also on each image's Diagnostics page |
| S-127-20 | I4 / T-127-08 | `XAccelProbeTest` |

## Analysis Gate
Run 2026-12-04 by the agent, before implementation.

1. **Specification completeness** – pass. Goals, FR-127-01 … 11 and NFR-127-01 … 03 populated; Q-127-01 … 05 answers folded into FR-127-02/04/06/07/08/10/11 and the Non-Goals. No UI change (Diagnostics adds text entries to the existing list), so no mock-up.
2. **Open questions review** – pass. No open entry; ADR-127-01 records Q-127-01 … 05 and is linked from the spec and the log; FR-102-04 amended.
3. **Plan alignment** – pass. Plan links spec and tasks; success criteria use the spec's FR/NFR wording.
4. **Tasks coverage** – pass. FR-127-01 T-127-03/04; FR-127-02 T-127-01 … 07; FR-127-03 T-127-05 … 07; FR-127-04 T-127-03/06; FR-127-05 T-127-01/02/13/15; FR-127-06 T-127-01/03/05; FR-127-07 T-127-01/12/13; FR-127-08 T-127-02/14/15; FR-127-09 T-127-12/13; FR-127-10 T-127-10/11; FR-127-11 T-127-08/09. Tests precede code in every increment; success, validation and failure branches listed in I2 … I5.
5. **Working-agreement compliance** – pass. Spec first, no new dependency, header value and probe outcome in small pure helpers. ADRs reviewed: ADR-127-01, ADR-102-01, ADR-102-02, ADR-113-01.
6. **Tooling readiness** – pass. Commands listed per increment; `php8.4 vendor/bin/phpstan` added for the local PHP version mismatch.

## Prototype Results (I1)
Run 2026-12-04 in throwaway containers (scratchpad only): Caddy from the local `lychee-frankenphp:latest` build (FrankenPHP v1.13.6, Caddy v2.11.9, the pinned versions), nginx from `nginx:1.26` (1.26.3) proxying to a plain `php_server`. A PHP script answered `X-Accel-Redirect: /_lychee_files` + `implode('/', array_map('rawurlencode', explode('/', realpath(...))))`, `Cache-Control: private, max-age=3600`, `ETag: "lychee-etag"`, a `Content-Type` and (or not) `Content-Length`, with an empty body.

| Check | Caddy | nginx |
|-------|-------|-------|
| Names with space, `%`, `#`, `?`, `ünï` | bytes served | bytes served |
| Symlink to a file outside the folder (S-127-09) | target served | target served |
| `X-Accel-Redirect` reaching the client | never | never |
| 2 MB file, full | sha256 match | sha256 match |
| `Range: bytes=100-109` | `206`, `Content-Range`, bytes match | same |
| `HEAD` | `200`, `Content-Length`, no body | same |
| `Cache-Control` from PHP | kept | kept |
| `Content-Type` from PHP | kept | kept |
| `ETag` | PHP's kept (`"lychee-etag"`), `Last-Modified` from the file | replaced by nginx's (`"6b133448-6"`) |
| `If-None-Match` with the served `ETag` | `304` | `304` |
| PHP `Content-Length` set or not | no difference | no difference |
| Direct `GET /_lychee_files/...` | goes to PHP (`404` there) | nginx `404` (`internal`) |

Working Caddy block (inside Octane's `route { }`, after `encode`, before `php_server`):

```
intercept {
	@accel header X-Accel-Redirect *
	handle_response @accel {
		root * /
		rewrite * {resp.header.X-Accel-Redirect}
		uri strip_prefix /_lychee_files
		method * GET
		header -X-Accel-Redirect
		file_server
	}
}
```

Working nginx location:

```
location /_lychee_files/ {
	internal;
	alias /;
}
```

Outcome: per-segment `rawurlencode` works on both servers, no new question. FR-127-06, ADR-127-01 and FR-102-04 narrowed: Caddy keeps Lychee's `ETag`, nginx replaces it.

## Docker Results (I6, I7)

### FrankenPHP image (T-127-13, 2026-12-04)
`docker build -t lychee-xaccel:test .`, run with SQLite (`DB_CONNECTION=sqlite`), a mounted uploads folder and the flag unset. Protected files reached through `/image/{encrypted path}` (`secure_image_link_enabled` set in the database, path encrypted with the container's `APP_KEY`).

| Check | Result |
|-------|--------|
| Entrypoint default (S-127-14) | flag unset → log `X_ACCEL_REDIRECT_ENABLED=true`, `config:show features.x-accel-redirect` → `true`; `-e X_ACCEL_REDIRECT_ENABLED=false` kept (`false` in the log) |
| Caddyfile in use (FR-127-07) | `frankenphp run -c /app/docker/Caddyfile` |
| `small.txt`, `with space.txt` (S-127-10) | `200`, bytes served, no `X-Accel-Redirect` |
| 20 MB file | sha256 identical to the container's copy |
| `Range: bytes=1000-1999` | `206`, `Content-Range: bytes 1000-1999/20971520`, bytes match |
| `HEAD` | `200`, `Content-Length`, no body |
| `If-None-Match` with the returned `ETag` | `304` (no PHP `ETag` on `/image`, so Caddy's) |
| Broken payload | `403`, no header |
| Direct `/_lychee_files/app/public/uploads/small.txt`, `/_lychee_files/etc/passwd` (S-127-12) | `404`, no content (before an admin exists: `307` to `/setup-admin`, no content either) |
| `php artisan lychee:diagnostics` (S-127-15) | no X-Accel-Redirect entry |
| Same image started with Octane's own Caddyfile (S-127-16 on a real server) | `200`, `Content-Length: 0`, `X-Accel-Redirect` leaked, empty body; Diagnostics: "the web server does not handle X-Accel-Redirect, offloaded files are sent empty." |

NFR-127-01, `--workers=4`, 12 parallel `curl --limit-rate 500k` downloads of the 20 MB file, then 5 sequential `GET /up` after 3 s:

| | `/up` before | `/up` during downloads |
|-|--------------|------------------------|
| Flag on | 4 ms | 6, 7, 6, 6, 10 ms |
| Flag off | 5 ms | **13.9 s**, then 6, 5, 6, 9 ms |

With the flag off the first `/up` waited behind the four streaming workers; on loopback the kernel socket buffers absorb most of each file, so the workers came free after ~17 s instead of the full 40 s a remote slow client would take.

### Legacy image (T-127-15, 2026-12-04)
`docker build -f Dockerfile-legacy -t lychee-legacy-xaccel:test .`; `nginx -t` inside the image passes. Same data, uploads and checks as above, nginx 1.26.3 with PHP-FPM over FastCGI (pool `pm.max_children = 5`).

| Check | Result |
|-------|--------|
| Entrypoint default (S-127-14) | log `X_ACCEL_REDIRECT_ENABLED=true`, `config:show` → `true`; `false` kept |
| `small.txt`, `with space.txt` (S-127-11) | `200`, bytes served, no `X-Accel-Redirect` |
| 20 MB file | sha256 identical |
| `Range: bytes=1000-1999` | `206`, `Content-Range`, bytes match |
| `HEAD` | `200`, `Content-Length` |
| `If-None-Match` with nginx's `ETag` (`"6b133fa8-c"`) | `304` |
| Broken payload | `403`, no header |
| Direct `/_lychee_files/app/public/uploads/small.txt`, `/_lychee_files/etc/passwd` (S-127-12) | `404`, no content |
| `php artisan lychee:diagnostics` (S-127-15) | no X-Accel-Redirect entry |

NFR-127-01, default pool, same 12 throttled downloads:

| | `/up` before | `/up` during downloads |
|-|--------------|------------------------|
| Flag on | 15 ms | 24, 19, 18, 20, 16 ms |
| Flag off | 23 ms | 20, 16, 17, 19, 17 ms |

No stall with the flag off: nginx's default `fastcgi_buffering` reads the whole response from PHP-FPM (memory, then temporary files up to 1 GB), so slow clients never held a child. In this image the offload saves PHP copying each file through FastCGI and nginx's temporary files, and nginx answers `Range` itself; the worker pool problem is the FrankenPHP image's. Spec overview and ADR-127-01 context corrected accordingly.

Not checked by hand: a ZIP download (S-127-13). The ZIP path (`StreamedResponse`) does not use `OffloadedFileResponse`; `ZipChunkedDownloadTest` stays green.

## PR #5070 Review (2026-12-05)
Prompt: "check comments" on PR #5070. CodeRabbit review 6203525290 on a920e6cf3 (5 minor). Threads read with the `reviewThreads` GraphQL query.

| Finding | Outcome |
|---------|---------|
| Caddy: `method * GET` makes a `HEAD` read the whole file | Fixed (T-127-20): measured 252 MiB read for one `HEAD` on a 1 GiB file with the rewrite, 0 without. Removed from `docker/Caddyfile` and the how-to; FR-127-07 and the spec appendix updated. |
| nginx: a directory ending in `.php` returns `403` | Fixed (T-127-19): reproduced on `nginx:1.26` (`403`), `location ^~` serves it (`200`). FR-127-08, ADR-127-01 and the how-to updated. |
| Entrypoint: `X_ACCEL_REDIRECT_ENABLED=""` becomes `true` | Kept `:-true` (T-127-21): the image's other variables and `docker-compose.yaml` (`${VAR:-default}`) treat empty as unset, so a blank line in `.env` keeps the image default; `false` turns it off. Spec FR-127-09, S-127-14, ADR-127-01 and the how-to now say "unset or empty". |
| `XAccelProbeTest` flag-off test reads the environment | Fixed (T-127-18): the three flag-off tests pin `false`, and the phpunit configs force it for every test (the asset tests that compare streamed bytes failed with the variable set to `true`). |
| Roadmap "Awaiting PR" | Thread resolved by the owner; the roadmap row now links PR #5070. |

## Exit Criteria
- All tasks `[x]`, every listed test class green, `make phpstan` and `php8.4 vendor/bin/phpstan` clean, php-cs-fixer applied.
- Manual Docker results recorded for both images.
- Knowledge map, roadmap, `.env.example` and how-to updated; drift gate report written.

## Follow-ups / Backlog
- ZIP downloads: build the archive in a job and offload the finished file.

## Intent Log
- 2026-12-04: owner asked to explore why PHP file sending blocks the site; exploration found the worker held for the whole transfer (Octane `FrankenPhpClient::respond()` → `BinaryFileResponse::sendContent()`). Owner chose X-Accel-Redirect behind a flag, on by default in both images via the entrypoint; answers Q-127-01 … 05: A A A C A.
- 2026-12-05: master merged (Feature 121 split of `/image`, Feature 126); owner asked to "check comments" on PR #5070; four CodeRabbit findings fixed, the entrypoint one answered by documenting "unset or empty" (see PR #5070 Review). Owner asked about Apache support: Q-127-06 resolved C, not supported (`mod_xsendfile` unmaintained upstream).
