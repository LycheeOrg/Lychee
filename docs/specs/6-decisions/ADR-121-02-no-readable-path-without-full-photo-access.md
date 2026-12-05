# ADR-121-02: No readable path without full-photo access

- **Status:** Accepted
- **Date:** 2026-12-04
- **Related features/specs:** Feature 121 (docs/specs/4-architecture/features/121-original-path-hardening/spec.md), Feature 070 (full-photo downgrade), Feature 102 (direct tile URLs)

## Context

Every size variant of a photo shares one random stem (`original/ab/cd/<stem>.jpg`, `medium/ab/cd/<stem>.jpg`, …), and the `images` disk is served as static files from `public/uploads`. A medium, small or thumb URL that shows its path therefore shows the original's path too, apart from the type folder and the extension. The full-photo downgrade (Feature 070) withholds the original's URL from viewers without full-photo access, but not the paths of the other variants. The live photo video is covered by ADR-121-01.

## Decision

On a v8 instance, a viewer receives no URL with a readable path for any size variant of a photo protected for them.
- **Protected:** the viewer lacks full-photo access (owner, admin, or an album containing the photo granting it), the photo is not a video, and it has a medium (`App\Assets\ProtectedPhoto::isProtected()`).
- **Readable:** `/uploads/…` and `/image/<plain path>`.
- **Replacement:** on local disk, those URLs are `/image/<encrypted path>` for every derived variant (`SizeVariant::urlFor(true)`, `UrlGenerator::pathToUrl(..., $hide_path)`). A variant served from a watermarked file with its own random path keeps its static URL. `raw` never gets a URL. For the same photos, `/Albums/{album_id}/Photos/urls` returns `null`, so v8 loads those tiles through `/Asset`.
- **No Laravel signed image URL on v8:** `UrlGenerator` returns `/image/<encrypted path>` whenever a local-disk URL goes through `/image` (secure links on, a temporary link applies, or the path is hidden), whatever `secure_image_link_enabled` says, `original` included for viewers with full-photo access. When a temporary link applies, the URL carries the `TemporaryLinkSigner` code as `?x-mac=`. `X-Mac` stays on `/Asset` and face crops (ADR-0008).
- **One rule for the code:** `TemporaryLinkSigner::isRequiredFor()` decides whether the code is needed, for `/Asset`, `/image` and the URLs alike.
- **`/image` routing:** `features.v8` picks the controller when routes load.
  - v8 on: `SecurePathController` decrypts the path, applies the traversal and disk-root checks (`ResolvesLocalImagePathTrait`) and serves the file. When a temporary link applies, it requires the code, from the `X-Mac` header or the `x-mac` query parameter (`SecureImagePathRequest`). The encrypted path is the credential: no Laravel signature, no rights check.
  - v8 off: `SecurePathControllerLegacy`, with Laravel signatures.
- **Scope:** v8 instances. Instances with v8 off keep static paths and the legacy `/image`; the release notes point them to secure links or v8. The live photo rule (ADR-121-01) applies everywhere.
- **Which responses:** each response applies the rule (spec Appendix A.2). Responses without a downgrade decision use one grouped grants query (`App\Actions\Photo\ResolveProtectedPhotos`). Album covers use a request-scoped `App\Services\ThumbProtection`: a cover counts as protected unless its list decided otherwise. An architecture test (`ProtectedPhotoUrlGuardTest`) fails when a new read of an image URL bypasses the rule.

Stems and files stay as they are. Viewers with full-photo access, videos and photos without medium get static URLs and direct tiles, unless secure or temporary links route them through `/image`.

## Consequences

### Positive
- Viewers without full-photo access never learn a stem from what they receive, whatever the web server.
- No file rename, no migration and no new route. `/image` serves files and Range requests.
- No authorization query per image, and photos visible only through override smart or tag albums are served like any other.
- RSS readers, link-preview crawlers and mail clients receive working links, since they need no session.
- No change for viewers with full-photo access or unprotected photos.
- On v8, temporary links no longer depend on Laravel's signature of the whole URL (sensitive to `APP_URL`, scheme and proxies).

### Negative
- An encrypted URL is a bearer link to one variant, never to the original. Removing album access does not revoke URLs already sent, unless temporary links are on.
- Every response that emits a size variant URL must apply the rule; the architecture test enforces it.
- Galleries with full-photo access off serve protected photos through PHP and give them no direct tile URLs. Laravel's encryption uses a random IV, so each response gives the same file a new URL and the browser cache misses across page loads.
- `/image` serves the local disk only, so protected photos on a public S3 bucket keep readable bucket URLs.
- Instances with v8 off keep static paths unless secure links or v8 are turned on.
- On v8, `/image/<plain path>` URLs do not work, and `/image` URLs under temporary links expire with the code's time step.

## Alternatives Considered

- **A separate random stem for the original.** Fixes every storage by construction, but renames every existing original.
- **Originals served only by PHP behind web server rules.** Depends on web server configuration Lychee does not control.
- **Originals on a private disk.** The largest persistence and deployment change.
- **A photo-scoped endpoint with a rights check per request.** Revocation on the next request and S3 streaming, at the cost of a second serving path, an authorization query per image and special handling for override albums.

## Security / Privacy Impact

- Viewers without full-photo access receive no readable path of a protected photo, on local storage and private S3 buckets.
- On v8, `/image` accepts only paths that decrypt with the application key, so only URLs built by the server can be served. The traversal and disk-root checks apply.
- The original's URL is emitted only to viewers with full-photo access, and `raw` never gets a URL. `/image` itself does not check rights.
- The `TemporaryLinkSigner` code appears in URLs (server logs, referrers). It is public through `Gallery::getMac`.

## Operational Impact

- More PHP requests on v8 galleries with full-photo access off: one per protected image.
- Toggling `V8_ENABLED` needs the route cache rebuilt, as the config cache does.
- No migration, no maintenance command.

## Links

- Related spec sections: `docs/specs/4-architecture/features/121-original-path-hardening/spec.md#functional-requirements` (FR-121-04..08, NFR-121-03..04)
- Related ADRs: ADR-121-01 (live photo video), ADR-102-01 (direct tile URLs), ADR-0008 (`/Asset` signing and authorization)
