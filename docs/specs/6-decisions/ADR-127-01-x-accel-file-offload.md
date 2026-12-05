# ADR-127-01: Lychee builds the X-Accel-Redirect header, mapped from the filesystem root

- **Status:** Accepted
- **Date:** 2026-12-04 (amended 2026-12-05: `^~` on the nginx location, no `method * GET` in Caddy, empty flag counts as unset)
- **Related features/specs:** Feature 127 (docs/specs/4-architecture/features/127-x-accel-file-offload/spec.md), Feature 102 (docs/specs/4-architecture/features/102-asset-endpoint-speedup/spec.md), Feature 056 (docs/specs/4-architecture/features/056-api-v3-asset-retrieval/spec.md)
- **Related open questions:** Q-127-01, Q-127-02, Q-127-03, Q-127-04, Q-127-05

## Context

`/image/{path}`, `/api/v3/Asset/...` and `/api/v3/Faces/{face_id}/photo/{variant}` return a `BinaryFileResponse`. Under Octane, `FrankenPhpClient::respond()` calls `send()`, and `BinaryFileResponse::sendContent()` writes the file to `php://output` 16 KB at a time, so the worker is held until the client has the last byte. Slow clients, originals and videos fill the pool (2 workers per CPU by default) and stall every other request. In the legacy image nginx buffers the FastCGI response, so a PHP-FPM child is freed once nginx has read the file, but every byte still goes through PHP and nginx's temporary files (measured 2026-12-04, plan.md "Docker Results").

The usual fix is `X-Accel-Redirect`: PHP authorizes, answers with an empty body and a header naming the file, and the web server sends it. Symfony supports it through `BinaryFileResponse::trustXSendfileTypeHeader()`, reading the type (`X-Sendfile-Type`) and the path mapping (`X-Accel-Mapping`) from request headers the web server is expected to set. Checked on 2026-12-04, that path also percent-encodes the slashes of the header value (`%2F_x%2Fab…`), which Caddy's `rewrite` may not decode.

## Decision

1. A feature flag (`X_ACCEL_REDIRECT_ENABLED`, unset = off) turns offloading on. The LycheeOrg Docker entrypoint sets it to `true` when the operator has not set it or left it empty.
2. Lychee builds `X-Accel-Redirect` itself: `/_lychee_files` followed by the file's real path, each segment `rawurlencode`d, slashes kept. `X-Sendfile-Type` and `X-Accel-Mapping` request headers are ignored; `trustXSendfileTypeHeader()` is never called.
3. The internal location maps to the filesystem root: Caddy (`intercept` block in Lychee's own Caddyfile, passed to Octane with `--caddyfile`) strips the prefix and serves from `/`; nginx declares `location ^~ /_lychee_files/ { internal; alias /; }`, so no regex location takes over. Both remove the header before the client.
4. PHP keeps answering `304` itself when the request's validators match its own (FR-102-04). For responses it hands over, the web server answers conditional requests: Caddy keeps Lychee's `ETag`, nginx replaces it with its own (mtime and size). `Cache-Control` and `Content-Type` pass through (prototype, 2026-12-04).
5. A Diagnostics check requests a signed probe file through the web server (`http://127.0.0.1:8000` inside a LycheeOrg image, `APP_URL` elsewhere) and reports a header passed through or wrong bytes as an error, an unreachable probe as a warning. No CI job runs the images.

## Consequences

### Positive
- A worker is busy for the authorization only; large files and slow clients no longer stall other requests.
- The web server handles byte ranges (video seeking) and sends from the kernel (`sendfile`).
- One mapping, independent of `LYCHEE_UPLOADS`: nothing to template in `nginx.conf`, and originals imported as symbolic links are offloaded too.
- A client cannot switch the type to `X-Sendfile` and read absolute paths from a response header.

### Negative
- With the flag on and no matching web server location, every offloaded file is an empty `200`. The Diagnostics check is the only detection.
- Lychee keeps its own copy of Octane's Caddyfile stub, to re-check on Octane upgrades.
- Behind nginx, offloaded responses carry nginx's `ETag` (mtime + size) instead of Lychee's (path + mtime + size).

## Alternatives Considered

- **Web server sets `X-Sendfile-Type` / `X-Accel-Mapping` (Symfony and FrankenPHP recipe):** standard and falls back to PHP streaming when the headers are missing; but a server that does not overwrite them lets a client choose `X-Sendfile` and read the file's absolute path, the mapping lives in two server configs, and Symfony encodes the slashes.
- **Map only the uploads folder, PHP streams the rest:** the web server can reach only the uploads; but `nginx.conf` must be generated from `LYCHEE_UPLOADS`, and symlinked originals, the largest files, keep holding workers.
- **Map only the uploads folder, no fallback:** narrowest; symlinked originals cannot be viewed.
- **Forward Lychee's `ETag` through the web server:** keeps FR-102-04 unchanged; fragile per-server header copies on every upgrade.
- **CI smoke test of the built images / manual release checklist:** catch breakage earlier or without code; rejected for the Diagnostics check, which also covers bare-metal installs.

## Security / Privacy Impact

- The web server can send any file it can read once PHP names it. PHP's existing checks (`SecurePathController` traversal check, size-variant lookup and authorization) remain the only gate, as they are today when PHP streams the file.
- Absolute paths travel only in the internal header; both web server configs remove it, and the internal prefix is not reachable from clients (nginx `internal`, Caddy only acts on the response header).
- Request headers can no longer influence file serving.

## Operational Impact

- Docker images: on by default; operators can set `X_ACCEL_REDIRECT_ENABLED=false`.
- Bare metal: off unless the admin sets the flag and adds the internal location (how-to).
- Diagnostics reports a misconfiguration.

## Links

- Related spec sections: `docs/specs/4-architecture/features/127-x-accel-file-offload/spec.md#functional-requirements` (FR-127-02 … 11)
- Related ADRs: ADR-102-01, ADR-113-01
- Related issues / PRs: —
