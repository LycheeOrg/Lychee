# How-To: Hand Protected Files to the Web Server (X-Accel-Redirect)

**Author:** Lychee Team
**Last Updated:** 2026-12-04
**Feature:** 127-x-accel-file-offload
**Related:** [Feature 127 Spec](../4-architecture/features/127-x-accel-file-offload/spec.md), [ADR-127-01](../6-decisions/ADR-127-01-x-accel-file-offload.md)

## Overview

Protected files go through PHP: `/image/...` (secure or temporary image links), `/api/v3/Asset/...` (v8 thumbnails that need the access code) and the face photos. Without this setting, PHP sends the whole file, and the PHP worker stays busy until the visitor has downloaded the last byte. A few slow downloads of originals or videos can then make every other page wait.

With `X_ACCEL_REDIRECT_ENABLED=true`, PHP still checks who may see the file, then answers with an empty body and an `X-Accel-Redirect: /_lychee_files/<absolute path>` header. The web server sends the file itself (byte ranges and caching included) and removes the header, and the PHP worker is free again in about a millisecond.

The web server must know the internal location `/_lychee_files/`. If it does not, every protected file arrives empty: the Diagnostics page reports it.

## LycheeOrg Docker Images

Nothing to do. Both images (FrankenPHP and `-legacy`) serve `/_lychee_files/` and the entrypoint sets `X_ACCEL_REDIRECT_ENABLED=true` when you have not set it or left it empty.

To turn it off, set it in the container environment (not in a mounted `.env` file):

```yaml
environment:
  X_ACCEL_REDIRECT_ENABLED: "false"
```

A reverse proxy in front of the container (Traefik, nginx, Caddy) needs no change: the hand-over happens inside the container.

## Bare-Metal nginx (PHP-FPM)

Add this location to Lychee's `server` block, then set `X_ACCEL_REDIRECT_ENABLED=true` in `.env` and run `php artisan config:cache` if you cache the configuration:

```nginx
location ^~ /_lychee_files/ {
    internal;
    alias /;
}
```

`internal` makes the location unreachable from clients; only a response of Lychee can lead there. `^~` keeps regex locations, such as a `\.php` denial, from taking over a path with a directory ending in `.php`. nginx must be able to read Lychee's uploads (it runs as its own user, often `www-data` or `nginx`).

## Bare-Metal FrankenPHP / Caddy

Add this block inside the same `route` (or site block) as `php_server`, before it:

```caddyfile
intercept {
	@accel header X-Accel-Redirect *
	handle_response @accel {
		root * /
		rewrite * {resp.header.X-Accel-Redirect}
		uri strip_prefix /_lychee_files
		header -X-Accel-Redirect
		file_server
	}
}
```

With Laravel Octane, start it with your own Caddyfile (`php artisan octane:start --server=frankenphp --caddyfile=...`): Octane's default Caddyfile has no slot for this block. Lychee's [docker/Caddyfile](../../../docker/Caddyfile) is Octane's stub with the block added. Tested with FrankenPHP 1.13.6 (Caddy 2.11).

Then set `X_ACCEL_REDIRECT_ENABLED=true` in `.env`.

## Apache

Not supported: Apache uses `X-Sendfile` (`mod_xsendfile`), which Lychee does not send. Leave `X_ACCEL_REDIRECT_ENABLED` unset.

## Checking the Setup

Open **Diagnostics** as an admin, or run `php artisan lychee:diagnostics`. With the setting on, Lychee asks the web server for a small probe file (`/x-accel-probe`, signed link valid 60 s):

- No X-Accel-Redirect entry: the web server sends the files.
- **Error** "the web server does not handle X-Accel-Redirect": the location or block above is missing. Add it, or set `X_ACCEL_REDIRECT_ENABLED=false`.
- **Error** "did not send the probe file (HTTP …)": the location exists but does not map to the filesystem root, or the web server cannot read the file.
- **Warning** "could not verify": Lychee could not reach the web server. In the LycheeOrg images it calls `http://127.0.0.1:8000`, elsewhere `APP_URL`: check that this address answers from the server itself.

## Troubleshooting

| Symptom | Cause | Fix |
|---------|-------|-----|
| Protected thumbnails and photos stay blank, files download as 0 bytes | The web server passes `X-Accel-Redirect` on instead of handling it | Add the location / block, or set `X_ACCEL_REDIRECT_ENABLED=false` |
| `404` on protected files only | Location maps to another folder than `/` | Use `alias /;` (nginx) or `root * /` with `uri strip_prefix /_lychee_files` (Caddy) |
| Setting changed but nothing happens | Cached configuration | `php artisan config:cache` (the Docker entrypoint does it at start) |
