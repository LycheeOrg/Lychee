# ADR-121-01: Live photo video is part of the original

- **Status:** Accepted
- **Date:** 2026-12-04
- **Related features/specs:** Feature 121 (docs/specs/4-architecture/features/121-original-path-hardening/spec.md), Feature 070 (full-photo downgrade), Feature 100 (Google Motion Photos)

## Context

A live photo's video is stored next to its original, under the original's random stem. A Google motion photo's MP4 is extracted from the JPEG on import into `original/ab/cd/<stem>.mp4`. An Apple Live Photo's partner video is written to `original/ab/cd/<stem>.mov`.

`Photo::live_photo_url` returns `Storage::url()` of that path, outside `UrlGenerator`, so the URL shows the original's stem under every configuration, secure image links included.

The video is itself part of the original. For Google, it is bytes of the JPEG. For Apple, it is half of the pair the camera produced.

## Decision

The live photo video is original-class content. Its URL and the live photo flags are sent only to viewers with full-photo access to the photo:
- the owner,
- an admin,
- a viewer for whom any album containing the photo grants full-photo access (`ResolvesPhotoGrants::downgradeMap()`).

For everyone else, `live_photo_url` is `null` and `is_livephoto`/`is_live_photos` are `false`, in v2 and v3 alike, on every instance (spec FR-121-01, FR-121-02). A photo whose grants do not resolve counts as downgraded. Files stay where they are.

## Consequences

### Positive
- Viewers without full-photo access receive no URL showing the original's stem through the live video, under every configuration and storage, with no file move or migration.
- Frontends need no logic change: v7 and v8 render a still photo when the flag is `false` and the URL `null`.

### Negative
- Viewers without full-photo access do not see the motion of live photos (badge, hover playback, live mode, live video entry in the download modal).
- The ratio and search tiers resolve grants for pages that contain live photos (one grouped query, none for pages without live photos).

## Alternatives Considered

- **Store the video under the derived variants' stem and keep sending it to everyone.** No visible change, but viewers without full-photo access would receive part of the original, and both import paths would change.
- **Leave the video as it is.** No work, but the live video would keep showing the original's stem to every viewer.

## Security / Privacy Impact

- Viewers without full-photo access receive no URL of the live video.
- No change to secrets, sessions or the `/Asset` and `/image` endpoints.

## Operational Impact

- No migration, no file operation.
- At most one extra grouped query per ratio or search page that contains live photos.

## Links

- Related spec sections: `docs/specs/4-architecture/features/121-original-path-hardening/spec.md#functional-requirements` (FR-121-01..03, NFR-121-01..02)
- Related ADRs: ADR-121-02 (no readable path without full-photo access), ADR-0008 (`/Asset` signing and authorization), ADR-102-01 (direct tile URLs)
