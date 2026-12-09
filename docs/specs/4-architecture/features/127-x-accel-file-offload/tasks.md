# Feature 127 Tasks – X-Accel File Offload

_Status: Done (#5070 merged 2026-12-05)_  
_Last updated: 2026-12-05_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist

### I1 – Web server prototype
- [x] T-127-01 – Prototype the Caddy `intercept` block in `dunglas/frankenphp:1.13.6-php8-trixie` (FR-127-02, FR-127-05, FR-127-06, FR-127-07, S-127-09, S-127-10, S-127-12).  
  _Intent:_ Confirm the header format (segments percent-encoded, slashes kept) with names holding a space, `%`, `#`, `?` and a non-ASCII character; header removed; `Cache-Control` kept; Caddy's `ETag`/`Last-Modified` and `304`; `206` on `Range`; `HEAD`; symlink target served; direct `/_lychee_files/...` not served.  
  _Verification commands:_  
  - `docker run …` + `curl -sD - …` (scratchpad only)  
  _Notes:_ Recorded in plan.md "Prototype Results" (run on the local `lychee-frankenphp:latest` build, same FrankenPHP/Caddy versions). No new question.

- [x] T-127-02 – Prototype the nginx internal location with PHP-FPM (FR-127-02, FR-127-05, FR-127-06, FR-127-08, S-127-09, S-127-11, S-127-12).  
  _Intent:_ Same checks as T-127-01 for `location /_lychee_files/ { internal; alias /; }`.  
  _Verification commands:_  
  - `docker run …` + `curl -sD - …` (scratchpad only)  
  _Notes:_ Recorded in plan.md "Prototype Results". Ran nginx 1.26.3 with `proxy_pass` to a plain `php_server` instead of PHP-FPM: X-Accel goes through the same `ngx_http_upstream` code for proxy and FastCGI. The legacy image's FastCGI path is checked in T-127-15.

### I2 – Flag, header helper, response class
- [x] T-127-03 – Failing Unit tests for `XAccelRedirect::headerValue()` and `OffloadedFileResponse` (FR-127-01, FR-127-02, FR-127-04, FR-127-06, S-127-01, S-127-05, S-127-07, S-127-09).  
  _Intent:_ `XAccelRedirectTest` (prefix, `realpath`, per-segment `rawurlencode`, symlink target) and `OffloadedFileResponseTest` (flag off → bytes; flag on → header, empty body, `200` without `Content-Range` on a `Range` request, `304` without header, request `X-Sendfile-Type`/`X-Accel-Mapping` ignored, never `X-Sendfile`). Base class `AbstractTestCase`.  
  _Verification commands:_  
  - `php artisan test --filter=XAccelRedirectTest` (red)  
  - `php artisan test --filter=OffloadedFileResponseTest` (red)

- [x] T-127-04 – Implement the flag, `XAccelRedirect` and `OffloadedFileResponse` (FR-127-01, FR-127-02, FR-127-04).  
  _Intent:_ `features.x-accel-redirect` (`X_ACCEL_REDIRECT_ENABLED`, unset = off) in `config/features.php`; helper; `BinaryFileResponse` subclass overriding `prepare()`.  
  _Verification commands:_  
  - `php artisan test --filter=XAccelRedirectTest`  
  - `php artisan test --filter=OffloadedFileResponseTest`  
  - `make phpstan` and `php8.4 vendor/bin/phpstan`  
  - `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <files>`

### I3 – Wire the three routes
- [x] T-127-05 – Failing tests for `/Asset` and face photos with the flag on and off (FR-127-02, FR-127-03, FR-127-06, S-127-01, S-127-02, S-127-04, S-127-05, S-127-06, S-127-08).  
  _Intent:_ Extend `PhotoAssetV3Test` and `FacePhotoAssetTest`: header value, empty body, `Cache-Control`, `304` from PHP, errors and S3 JSON unchanged.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoAssetV3Test` (red)  
  - `php artisan test --filter=FacePhotoAssetTest` (red)

- [x] T-127-06 – Failing tests for `/image/{path}` with the flag on and off (FR-127-02, FR-127-03, FR-127-04, S-127-01, S-127-03, S-127-06, S-127-07).  
  _Intent:_ Extend `SecureImageLinksTest` and/or `SecurePathControllerTest`: signed and encrypted paths, traversal and signature errors unchanged, request headers ignored.
  _Notes:_ Done in `SecureImageLinksTest` (a stored file on a faked uploads disk); `SecurePathControllerTest` unchanged and green. After the master merge of 2026-12-05 (Feature 121 split `/image` into `SecurePathController` for v8 and `SecurePathControllerLegacy`), the signed and encrypted tests live in `SecureImageLinksLegacyTest` and `SecureImageLinksTest` has v8 versions (encrypted path with the `x-mac` code, secure link, `401` on a wrong code, traversal, missing file).  
  _Verification commands:_  
  - `php artisan test --filter=SecureImageLinksTest` (red)  
  - `php artisan test --filter=SecurePathControllerTest` (red)

- [x] T-127-07 – `ServesSizeVariantAssetTrait::responseFile()`, `SecurePathController` and `SecurePathControllerLegacy` build `OffloadedFileResponse` (FR-127-02, FR-127-03).  
  _Verification commands:_  
  - `php artisan test --filter=PhotoAssetV3Test`  
  - `php artisan test --filter=FacePhotoAssetTest`  
  - `php artisan test --filter=SecureImageLinksTest`  
  - `php artisan test --filter=SecureImageLinksLegacyTest`  
  - `php artisan test --filter=SecurePathControllerTest`  
  - `php artisan test --filter=AssetMiddlewareV3Test`  
  - `php artisan test --filter=ZipChunkedDownloadTest`  
  - `make phpstan`

### I4 – Probe route
- [x] T-127-08 – Failing `XAccelProbeTest` (FR-127-11, S-127-20).  
  _Intent:_ Signed relative URL → bytes (flag off) or header (flag on); missing, tampered or expired signature → `403`. Base class `BaseApiWithDataTest` (Feature_v2).  
  _Verification commands:_  
  - `php artisan test --filter=XAccelProbeTest` (red)

- [x] T-127-09 – Probe file, controller and route (FR-127-11).  
  _Intent:_ `resources/x-accel-probe.txt`, `XAccelProbeController`, route `x-accel-probe` in `routes/web_v2.php` with `ValidateSignature::relative()` (no `signed` alias in the kernel) and the `image/{path}` middleware exemptions, without `ReadOnlyStartSession`.  
  _Verification commands:_  
  - `php artisan test --filter=XAccelProbeTest`  
  - `make phpstan`

### I5 – Diagnostics check
- [x] T-127-10 – Failing `XAccelRedirectCheckTest` (FR-127-10, NFR-127-03, S-127-15, S-127-16, S-127-17, S-127-18, S-127-19).  
  _Intent:_ `Http::fake` for each outcome; base URL `http://127.0.0.1:8000` in a LycheeOrg image and `APP_URL` otherwise (`DockerVersionInfo` mocked); non-admin web request skipped. Base class `BaseApiWithDataTest`.  
  _Verification commands:_  
  - `php artisan test --filter=XAccelRedirectCheckTest` (red)

- [x] T-127-11 – `XAccelRedirectCheck` with a pure outcome helper, registered in `Errors` (FR-127-10).  
  _Verification commands:_  
  - `php artisan test --filter=XAccelRedirectCheckTest`  
  - `php artisan test --filter=DiagnosticsTest`  
  - `make phpstan`

### I6 – FrankenPHP image
- [x] T-127-12 – `docker/Caddyfile`, `Dockerfile` CMD and entrypoint default (FR-127-07, FR-127-09).  
  _Intent:_ Octane v2.26.0 stub + T-127-01 block; `--caddyfile=/app/docker/Caddyfile`; `export X_ACCEL_REDIRECT_ENABLED="${X_ACCEL_REDIRECT_ENABLED:-true}"` before any `artisan` call, echoed.  
  _Verification commands:_  
  - `sh -n docker/scripts/entrypoint.sh`

- [x] T-127-13 – Build and check the FrankenPHP image (S-127-10, S-127-12, S-127-13, S-127-14, S-127-15, NFR-127-01, NFR-127-02).  
  _Intent:_ Protected thumbnail and original bytes, no header, `206`, direct `/_lychee_files/...` → `404`, ZIP download, `false` kept, Diagnostics page clean, throttled-download measurement with and without the flag.  
  _Verification commands:_  
  - `docker build -t lychee-xaccel .`  
  - `curl -sD - …`  
  _Notes:_ Recorded in plan.md "Docker Results". ZIP download not checked by hand (no `OffloadedFileResponse` on that path, `ZipChunkedDownloadTest` green).

### I7 – Legacy image
- [x] T-127-14 – Internal location in `docker/nginx.conf` (FR-127-08).  
  _Verification commands:_  
  - `docker run --rm --entrypoint nginx lychee-legacy-xaccel:test -t` (syntax, inside the built image: the stock nginx image has no `www-data` user)

- [x] T-127-15 – Build and check the legacy image (S-127-11, S-127-12, S-127-15, NFR-127-01, NFR-127-02).  
  _Intent:_ Same checks as T-127-13.  
  _Verification commands:_  
  - `docker build -f Dockerfile-legacy -t lychee-legacy-xaccel .`  
  - `curl -sD - …`  
  _Notes:_ Record in plan.md "Docker Results".

### I8 – Documentation and gates
- [x] T-127-16 – Documentation (Documentation Deliverables).  
  _Intent:_ `.env.example`, `docs/specs/2-how-to/configure-x-accel-redirect.md`, knowledge map, roadmap.

- [x] T-127-17 – Quality gate and drift gate.  
  _Verification commands:_  
  - `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <files>`  
  - every test class above  
  - `make phpstan` and `php8.4 vendor/bin/phpstan`  
  _Notes:_ Drift gate report in plan.md, commit prepared for the operator.

### I9 – PR #5070 review (2026-12-05)
- [x] T-127-18 – Flag-off tests pin the flag; the test suites pin `X_ACCEL_REDIRECT_ENABLED=false` (S-127-01).  
  _Intent:_ `XAccelProbeTest`, `SecureImageLinksTest` and `SecureImageLinksLegacyTest` flag-off tests set `features.x-accel-redirect` to `false`; `phpunit.xml`, `phpunit.ci.xml`, `phpunit.pgsql.xml` add `<server name="X_ACCEL_REDIRECT_ENABLED" value="false" force="true"/>` (`<env>` loses to a real environment variable, which Laravel reads from `$_SERVER` first).  
  _Verification commands:_  
  - `X_ACCEL_REDIRECT_ENABLED=true php artisan test --filter='XAccelProbeTest|SecureImageLinks'` (red: 3 flag-off tests, then green)  
  - `X_ACCEL_REDIRECT_ENABLED=true php artisan test --filter='PhotoAssetV3Test|FacePhotoAssetTest|OffloadedFileResponseTest'` (red with `<env>`, green with `<server>`)

- [x] T-127-19 – `docker/nginx.conf` and the how-to use `location ^~ /_lychee_files/` (FR-127-08).  
  _Verification commands:_  
  - `nginx:1.26` with the internal location, the `.php` denial and an upstream sending `X-Accel-Redirect: /_lychee_files/data/archive.php/photo.jpg`: `403` without `^~`, `200` with it; a direct `/_lychee_files/...` request stays `404`  
  - `nginx -t` on `docker/nginx.conf` in `lychee-legacy-xaccel:test`

- [x] T-127-20 – `docker/Caddyfile` and the how-to drop `method * GET` (FR-127-07).  
  _Verification commands:_  
  - `frankenphp run` (`lychee-xaccel:test`, Caddy 2.11.9) with the intercept block in front of an upstream naming a 1 GiB file: `HEAD` read 252 MiB with the rewrite, 0 without; both `200` with `Content-Length` and no body; `GET` with `Range` `206`  
  - `frankenphp adapt` on `docker/Caddyfile` (no `GET` method rewrite left)

- [x] T-127-21 – Entrypoint keeps `${X_ACCEL_REDIRECT_ENABLED:-true}`; spec, ADR-127-01 and how-to say "unset or empty" (FR-127-09, S-127-14).  
  _Verification commands:_  
  - `bash -n docker/scripts/entrypoint.sh`

## Notes / TODOs
- Image builds compile ImageMagick; reuse the build cache between T-127-13 and later rebuilds.
