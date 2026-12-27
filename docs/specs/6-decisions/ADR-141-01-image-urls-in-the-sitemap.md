# ADR-141-01: Image URLs in the sitemap

- **Status:** Proposed
- **Date:** 2026-12-26
- **Related features/specs:** Feature 141 (docs/specs/4-architecture/features/141-sitemap-photos/spec.md), Feature 117, Feature 121
- **Related open questions:** Q-141-01

## Context

The sitemap is public, cached and shared. ADR-121-02 forbids readable image paths for photos protected for the viewer, and replaces them with encrypted URLs that differ on every response. A search engine needs a URL that stays the same.

`ProtectedPhoto::isProtected()` treats a photo without a medium as not protected, even without full photo access, because its original is the display file. A small variant of such a photo would then show the original's path. Feature 117 also serves the sitemap without a session, while `ResolvesPhotoGrants` reads the unlocked albums from the session.

## Decision

1. An image is listed only when the album its photo is listed under grants full photo access to guests. This is stricter than `ProtectedPhoto::isProtected()`.
2. The grant is read from the public permission of the listed albums (`access_permissions` without user and group), one query per chunk of albums. `ResolvesPhotoGrants` is not used.
3. No image is listed while secure or temporary links are on, or for a private S3 bucket. This is checked on every request, whatever is cached.
4. Only `medium`, `medium2x` or `small` are listed, never the original or a RAW file.
5. File paths are cached, URLs are built per request.

## Consequences

### Positive
- The document holds no path a guest does not already receive on the gallery pages.
- Listed image URLs stay valid as long as the file exists.
- Switching secure or temporary links on takes effect at once.

### Negative
- A photo in two listed albums, where only the second grants full photo access, has no image.
- `ProtectedPhotoUrlGuardTest` gets one more allowed file.
- Proxies may keep an old document for up to an hour (`Cache-Control`, ADR-117-01).

## Alternatives Considered

- Encrypted URLs for protected photos. Rejected: they change with every generated sitemap.
- `ProtectedPhoto::isProtected()` as the only rule. Rejected: see Context.
- A grant from any album that contains the photo. Rejected: a link-only album would then decide about a public page.

## Security / Privacy Impact

- Photos without full photo access appear as a page URL only. No path, no file stem.

## Links

- Related spec sections: `docs/specs/4-architecture/features/141-sitemap-photos/spec.md#functional-requirements` (FR-141-06, FR-141-07)
- Related ADRs: ADR-117-01, ADR-121-02
