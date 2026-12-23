# Feature 121 – Original Path Hardening

| Field | Value |
|-------|-------|
| Status | Implemented |
| Last updated | 2026-12-04 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #121 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
Every size variant of a photo shares one random file stem (`original/ab/cd/<stem>.jpg`, `medium/ab/cd/<stem>.jpg`, …), and the `images` disk lives in `public/uploads`, served as static files. This feature hardens the full-photo downgrade (Feature 070): a viewer without full-photo access never receives a path from which the original's URL can be derived.

Three parts:
1. **The live photo video.** It sits next to the original under the original's stem, so it counts as part of the original: only viewers with full-photo access receive it, on every instance (ADR-121-01).
2. **The shared stem of the size variants.** Stems stay shared. On a v8 instance, a viewer without full-photo access never receives a URL that shows the path of a photo protected for them: those URLs are `/image/<encrypted path>`. Each response applies the rule (Appendix A.2), and an architecture test keeps new responses from bypassing it (ADR-121-02).
3. **`/image` on v8.** On a v8 instance, `/image/{path}` takes only an encrypted path and checks the temporary-link code instead of a Laravel signature. The code travels in the `X-Mac` header or as `?x-mac=`, so the same link works in RSS, embed, link previews and e-mail. Instances with v8 off keep the signed `/image` route.

Layers: REST API v2 (`PhotoResource` and the other surfaces of Appendix A.2) and v3 (photo details, ratio, search and URL tiers), RSS, embed, link previews, e-mail, the `/image` route, v7 and v8. No storage change, no migration.

## Goals
- G1: A viewer without full-photo access never receives a live photo video URL (FR-121-01).
- G2: The live photo flags match what the viewer receives, so the UI never offers a motion it cannot play (FR-121-02, FR-121-03).
- G3: On v8, a viewer without full-photo access never receives a readable path of a photo protected for them (FR-121-04, FR-121-05, FR-121-08).
- G4: On v8, image URLs carry no Laravel signature: temporary links rely on the temporary-link code (FR-121-06, FR-121-07).

## Non-Goals
- N1: Download rights (`grants_download`, `ZipRequest`) are unchanged. Downloads are gated by `CAN_DOWNLOAD` alone.
- N2: `live_photo_url` is built as before (`Storage::url()` of `photos.live_photo_short_path`); only who receives it is restricted. Since [Feature 137](../137-live-video-size-variant/spec.md) the live video is the size variant `size_variants.live`, its URL built like the other variants' (`SizeVariant::urlFor()`); who receives it is unchanged.
- N3: Live photo videos are stored next to the original (`videoPathNextTo()`, `GetVideoPath`).
- N4: No file is renamed. A URL handed out earlier keeps leading to the file it names.
- N5: Public S3 buckets keep readable bucket URLs: `/image` serves the local disk only. Private buckets use presigned URLs, which show no path.
- N6: Viewers with full-photo access receive static URLs; a URL they hold keeps working after their access is removed.
- N7: Instances with v8 off (`V8_ENABLED=false`, the default) keep static paths for the size variants and the legacy `/image` route. The release notes point them to `secure_image_link_enabled` or to v8. The live photo rule (FR-121-01..03) applies on every instance.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-121-01 | `live_photo_url` is sent only to a viewer with full-photo access to the photo: the owner, an admin, or a viewer for whom any album containing the photo grants full-photo access (`ResolvesPhotoGrants::downgradeMap()`, the predicate behind `PhotoPolicy::CAN_ACCESS_FULL_PHOTO`). Everyone else receives `null`. It applies to `PhotoResource::$live_photo_url` (v2: album, photo, search, timeline, tag album, frame) and `PhotoDetailResource::$live_photo_urls` (v3 photo details of albums, search and timeline), whether or not the original's URL is sent. | A viewer with full-photo access receives the URL. | None: no input. | A photo whose grants do not resolve counts as downgraded (NFR-121-01). | None. | ADR-121-01 |
| FR-121-02 | The live photo flags follow FR-121-01: `PreComputedPhotoData::$is_livephoto` (v2), `PhotoRatioResource::$is_live_photos` (`QueryPhotoRatios`: album and timeline tiers) and `SearchPhotoResource::$is_live_photos` (`QuerySearchPhotos`) are `false` for a viewer without full-photo access. | A viewer with full-photo access sees `true` for a photo with a live video. | None. | Same as FR-121-01. | None. | ADR-121-01 |
| FR-121-03 | v7 and v8 show a live photo as a still photo to a viewer without full-photo access: no live badge on tiles and list rows, no hover playback, the photo view opens in the plain medium or original mode, and the download modal lists no live video entry. Both frontends key these on `is_livephoto` and `live_photo_url`. | Viewers with full-photo access get the badge, hover playback, live mode and download entry. | None. | None. | None. | ADR-121-01 |
| FR-121-04 | On a v8 instance, a viewer receives no URL with a readable path for any size variant of a photo **protected** for them. Protected (`App\Assets\ProtectedPhoto::isProtected()`): the viewer lacks full-photo access (as in FR-121-01), the photo is not a video, and it has a medium (otherwise the original is the display file). Readable: `/uploads/…` and `/image/<plain path>`. Not readable: `/image/<encrypted>` and presigned URLs of private S3 buckets. Readable local-disk URLs of a protected photo are `/image/<encrypted path>` (`SizeVariant::urlFor(true)`, `UrlGenerator::pathToUrl(..., $hide_path)`), with `?x-mac=` when a temporary link applies to the viewer (FR-121-06). A variant served watermarked from a file whose random middle path differs from the variant's own (made under `watermark_random_path`) shows no stem and keeps its static URL (`ProtectedPhoto::showsStem()`, A.2 X1). Public S3 bucket URLs are unchanged (N5). Each response applies the rule: FR-121-08. | A guest without full-photo access gets `/image/<encrypted>` URLs for medium, medium2x, small, small2x, thumb and thumb2x. v8 tiles use `/Asset`. | None. | Grants that do not resolve count as no full-photo access (NFR-121-01). | None. | ADR-121-02 |
| FR-121-05 | `GET /api/v3/Albums/{album_id}/Photos/urls` returns `null` grid and thumb URLs for photos protected for the viewer, so v8 loads those tiles through `/Asset`. Local files are direct only when secure links are off and no temporary-link code is required (`TemporaryLinkSigner::isRequiredFor()`); grants are resolved in one grouped query, only then. | Unprotected photos get their direct URLs. | None. | Same as FR-121-04. | None. | ADR-121-02, ADR-102-01 |
| FR-121-06 | On a v8 instance (`config('features.v8') === true`), no response contains a Laravel signed image URL, whatever the temporary-link settings. `UrlGenerator::pathToUrl()` returns, for the local disk, `/image/<encrypted path>` when secure links are on, a temporary link applies to the viewer, or the path must stay hidden (FR-121-04); otherwise the static URL. When a temporary link applies, the URL carries the current `TemporaryLinkSigner` code as `?x-mac=<code>`. "Applies" is `TemporaryLinkSigner::isRequiredFor()`: temporary links enabled, then always for guests, `temporary_image_link_when_logged_in` for users and `temporary_image_link_when_admin` for admins; the same rule `/Asset` and `/image` check, so a URL and its check never disagree. RSS, embed, link previews and e-mail use the same URL. A URL stops working one time step plus one grace step (`temporary_image_link_life_in_seconds`) after it was built. `X-Mac` on `/Asset` and `/Faces/{face_id}/photo/{variant}` is unchanged (ADR-0008). Instances with v8 off keep signed `/image` URLs. | Temporary links on: every local-disk image URL is `/image/<encrypted>?x-mac=<code>`, with no `signature=` or `expires=` parameter. Secure links on, temporary links off: `/image/<encrypted>` with no `x-mac`. | None. | None. | None. | ADR-121-02 |
| FR-121-07 | `GET /image/{path}` is routed by `features.v8` when routes load: `SecurePathController` on v8, `SecurePathControllerLegacy` (Laravel signatures, decryption only with secure links on) otherwise. `SecurePathController` runs three steps: (1) when a temporary link applies to the viewer (`TemporaryLinkSigner::isRequiredFor()`), it requires a valid code, read from the `X-Mac` header, else from the `x-mac` query parameter (the header wins when both are present; `SecureImagePathRequest`); (2) it decrypts `{path}` with `Crypt::decryptString()`, whatever `secure_image_link_enabled` says; (3) it applies the path checks shared with the legacy controller (`ResolvesLocalImagePathTrait`: traversal sequences, `realpath` under the local disk root or `/pictures/` on the LinuxServer image, file exists) and serves the file, Range requests included. No Laravel signature, no `expires`, and no gate on the link settings: only the server can produce a payload that decrypts. A route cache must be rebuilt after toggling `V8_ENABLED`, as the config cache must. | Valid payload, and a valid code when one is required: 200 with the file (206 for a Range request). A code from the previous time step is accepted (grace). | Payload that does not decrypt, a plain path included: 403 (`InvalidPayloadException`). | Temporary link applies and the code is missing or invalid: 401. Traversal sequence: 418 (`PathTraversalException`). Path outside the disk root or missing file: 404 (`WrongPathException`). | None. | ADR-121-02 |
| FR-121-08 | On a v8 instance, every response of Appendix A.2 "Protected" (C1..C9) applies FR-121-04 to every size variant URL it emits. The decision comes from the downgrade decision the response already has (C1, C7), otherwise from one grouped grants query per response (`App\Actions\Photo\ResolveProtectedPhotos`), with the photo's type and whether it has a medium. Album cover thumbs (C2) count as protected unless the response decided otherwise (request-scoped `App\Services\ThumbProtection`, one grants query per list), so a list that does not decide hides paths. The "photos added" e-mail (C9) decides for its recipient. | A guest without full-photo access receives `/image/<encrypted>` for every variant of a protected photo on each surface. A viewer with full-photo access receives static URLs. | None. | Grants that do not resolve count as no full-photo access (NFR-121-01). | None. | ADR-121-02 |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-121-01 | Deny by default: a photo id missing from the grants result, an unknown photo, an undecided cover or a path layout that is not recognised counts as protected or downgraded. | A rights rule must not fail open (same rule as NFR-070-03). | `ProtectedPhotoTest`; the absent-id case of `downgradeMap()` (Feature 070). | `ResolvesPhotoGrants` | ADR-121-01, ADR-121-02 |
| NFR-121-02 | No extra query where nothing is live. `QueryPhotoDetails` reuses its downgrade map. `QueryPhotoRatios` and `QuerySearchPhotos` resolve grants only for the page's rows that carry a live video (`ResolvesPhotoGrants::liveVideoIds()`): no query when there are none, one grouped query otherwise. | Ratio pages are the hottest v3 endpoints (one per scroll window). | Query-count assertions (S-121-07). | `owner_id` on the rows. | Tier performance (Feature 102) |
| NFR-121-03 | No PHP cost where nothing is protected: viewers with full-photo access, videos and photos without medium get static URLs and direct tiles. | The PHP path is paid only where the original needs protecting. | Feature_v3 tests assert static URLs (S-121-11, S-121-12). | FR-121-04 predicate. | ADR-121-02 |
| NFR-121-04 | A response cannot add an image URL without going through the rule. `tests/Unit/ProtectedPhotoUrlGuardTest` fails when `app/` reads a size variant `url`, calls `UrlGenerator::pathToUrl()` or reads `live_photo_url` outside a reviewed allow-list (A.2), and when an allow-listed file no longer needs its entry. | Each response applies the rule on its own. | The architecture test (S-121-22). | None. | ADR-121-02 |

## UI / Interaction Mock-ups
Grid tile and photo view of the same live photo, for a viewer with full-photo access and for a guest on a public album without it.

```
With full-photo access                       Without full-photo access
+---------------------------+               +---------------------------+
| (o) LIVE                  |               |                           |
|                           |               |                           |
|       [ tile image ]      |               |       [ tile image ]      |
|   hover: motion plays     |               |   hover: nothing plays    |
+---------------------------+               +---------------------------+

Photo view                                   Photo view
+---------------------------+               +---------------------------+
|  live mode:               |               |  medium image only        |
|  video plays over medium  |               |                           |
+---------------------------+               +---------------------------+
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-121-01 | Owner, live photo: `live_photo_url` set, `is_livephoto`/`is_live_photos` `true` (v2 `PhotoResource`, v3 details, ratios, search). |
| S-121-02 | Admin, live photo of another user: same as S-121-01. |
| S-121-03 | Guest, public album with full-photo access: same as S-121-01. |
| S-121-04 | Guest, public album without full-photo access: `live_photo_url` `null`, flags `false` on every listed surface. |
| S-121-05 | Logged-in user, album shared without full-photo access: same as S-121-04. |
| S-121-06 | Photo in two albums, only one granting full-photo access to the viewer: same as S-121-01 (grants OR across albums). |
| S-121-07 | Ratio and search pages with no live photo: no grants query. A page with live photos: one grants query. |
| S-121-08 | Downgraded viewer, live photo without medium: original URL sent as display file, `live_photo_url` `null`. |
| S-121-09 | v8 grid, list row, hover and photo view of a downgraded viewer render the still photo (no badge, no playback, no live mode, no live video entry in the download modal). |
| S-121-10 | v8, guest, public album without full-photo access, photo with medium, local disk, default settings: no `/uploads/` URL for any variant in photo details or `PhotoResource`; every variant URL is `/image/<encrypted>`, served by FR-121-07. `/Photos/urls` returns `null` for the photo. |
| S-121-11 | Same guest, video or photo without medium: static URLs and direct tiles. |
| S-121-12 | Viewer with full-photo access: static URLs and direct tiles. |
| S-121-13 | v8, secure links on: every local-disk URL is `/image/<encrypted>`. |
| S-121-14 | v8, temporary links on, secure links off, downgraded viewer: every variant URL is `/image/<encrypted>?x-mac=<code>`, with no Laravel signature. |
| S-121-15 | Each surface C1..C9 of Appendix A.2, v8, downgraded guest, protected photo: only `/image/<encrypted>` URLs. Same surface, viewer with full-photo access: static URLs. |
| S-121-16 | v8, temporary links on, viewer with full-photo access: every local-disk variant URL, `original` included, is `/image/<encrypted>?x-mac=<code>` in v3 and v2 responses, RSS and embed; tiles use `/Asset`. v8 off, same settings: signed `/image` URLs. `/Asset` requires `X-Mac`. |
| S-121-17 | v8 `/image`, no temporary link: a valid encrypted payload is served (200), with secure links on or off. A plain path, or a payload that does not decrypt: 403. `signature=` and `expires=` parameters are ignored. A Range request answers 206. |
| S-121-18 | v8 `/image`, temporary link applies (guest): no code 401; current code in `X-Mac` 200; current code in `x-mac` 200; code of the previous time step 200 (grace); older or wrong code 401; valid header with a wrong query parameter 200 (header wins). Logged-in user with `temporary_image_link_when_logged_in` off: served without a code. |
| S-121-19 | v8 `/image`: a decrypted path with a traversal sequence 418; outside the disk root or missing file 404. |
| S-121-20 | v8 off: `/image` uses `SecurePathControllerLegacy` with Laravel signatures (`SecureImageLinksLegacyTest`, `SecurePathControllerLegacyTest`, `ImageRouteTest`). |
| S-121-21 | Watermarked variant served from a random watermark path to a downgraded guest: static URL. Watermarked variant sharing the variant's stem: `/image/<encrypted>`. |
| S-121-22 | Architecture test: a read of a size variant `url` outside the allow-list fails (NFR-121-04). |
| S-121-23 | `UrlGenerator` on v8 and `/image` agree on when the code is needed: an admin with `temporary_image_link_when_admin` on and `_when_logged_in` off gets `x-mac` in the URL, `/image` requires it, and `/Photos/urls` returns no direct URL. |

## Test Strategy
- **Live photos (Feature_v2, Feature_v3):** S-121-01..08 in `LivePhotoAccessTest` (v2 `PhotoResource`) and `LivePhotoAccessV3Test` (ratios, details, search, timeline, query counts), with a live photo fixture (`live_photo_short_path` set) in an album with and without `grants_full_photo_access`.
- **Protected photos (Unit, Feature_v3):** `ProtectedPhotoTest` (predicate, stem check), `UrlGeneratorV8Test`, `ProtectedPhotoUrlsTest` (S-121-10..12, S-121-21), `PhotoUrlsProtectedV3Test` (`/Photos/urls`, S-121-23).
- **`/image` (Unit, Feature_v2):** `SecurePathControllerTest` (S-121-17..19, S-121-23), `SecureImageLinksTest` (S-121-16), `TemporaryLinkSignerTest`, and for v8 off `SecurePathControllerLegacyTest`, `SecureImageLinksLegacyTest`, `ImageRouteTest` (S-121-20). The suite runs with `V8_ENABLED=true`.
- **Surfaces (Feature_v2, Feature_v3, Webshop):** S-121-15, one test per surface: `ProtectedPhotoUrlsTest` (C1), `ProtectedCoverThumbsTest` (C2), `ProtectedHeaderTest` (C3), `ProtectedLandingTest` (C4), `ProtectedFrameTest` (C5), `ProtectedOpenGraphTest` (C6), `RssTest` (C7), `ProtectedOrderThumbTest` (C8), `ProtectedPhotosAddedMailTest` (C9).
- **Guard (Unit):** `ProtectedPhotoUrlGuardTest` (S-121-22).
- **Frontend (v8):** `useMotionHover.test.ts`, `photoView.test.ts` and `DownloadPhoto.test.ts` cover `is_livephoto = false` and `live_photo_url = null` (S-121-09).
- **Docs/Contracts:** no type change (`live_photo_url` is nullable, the flags are boolean).

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-121-01 | `PhotoResource::$live_photo_url` and `PreComputedPhotoData::$is_livephoto`: null/false without full-photo access | REST v2, v7, v8 |
| DO-121-02 | `PhotoDetailResource::$live_photo_urls`: null entries without full-photo access | REST v3, v8 |
| DO-121-03 | `PhotoRatioResource::$is_live_photos`, `SearchPhotoResource::$is_live_photos`: false entries without full-photo access | REST v3, v8 |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-121-01 | REST GET `/api/v3/Albums/{album_id}/Photos`, `/Photos/details` | Ratio and detail tiers of albums and the timeline | `QueryPhotoRatios`, `QueryPhotoDetails` |
| API-121-02 | REST GET `/api/v3/Search/Photos`, `/Search/Photos/details` | Search tiers | `QuerySearchPhotos`, `QueryPhotoDetails` |
| API-121-03 | REST v2 endpoints returning `PhotoResource` | Album, photo, search, timeline, tag album, frame | Shape unchanged |
| API-121-04 | REST GET `/api/v3/Albums/{album_id}/Photos/urls` | `null` URLs for protected photos (FR-121-05) | `QueryPhotoUrls`, ADR-102-01 |
| API-121-05 | Web GET, binary `/image/{path}` | v8: `SecurePathController`, encrypted path only, `X-Mac` header or `x-mac` query when a temporary link applies (FR-121-07). v8 off: `SecurePathControllerLegacy`. | Route chosen by `features.v8` when routes load |

### Telemetry Events
None.

### Fixtures & Sample Data
| ID | Path | Purpose |
|----|------|---------|
| FX-121-01 | Test-built photo with `live_photo_short_path` set | No file needed: only the emitted URL and flags are asserted. |

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-121-01 | Live photo shown as still | Viewer without full-photo access: no badge, no hover playback, no live mode. |

## Telemetry & Observability
None.

## Documentation Deliverables
- ADR-121-01 (live photo video is part of the original), ADR-121-02 (no readable path without full-photo access). ADR-102-01 notes FR-121-05 and FR-121-06.
- Roadmap row 121. Knowledge map entry "Image URLs on v8 and protected photos".
- Release notes:
  - viewers without full-photo access no longer see the motion of live photos;
  - on v8, their images of protected photos are served through PHP, from `/image/<encrypted>`;
  - on v8, temporary links no longer produce Laravel signed URLs: image URLs carry the temporary-link code (`?x-mac=`) and stop working one to two `temporary_image_link_life_in_seconds` steps after they were built; `/image/<plain path>` URLs no longer work on v8;
  - instances with v8 off can turn on `secure_image_link_enabled`, or enable v8 (N7);
  - private S3 buckets are recommended (N5);
  - rebuild the route cache after toggling `V8_ENABLED`.

## Spec DSL

```
domain_objects:
  - id: DO-121-01
    name: PhotoResource
    fields:
      - name: live_photo_url
        type: string|null
        constraints: "null unless the viewer has full-photo access"
      - name: precomputed.is_livephoto
        type: boolean
        constraints: "false unless the viewer has full-photo access"
  - id: DO-121-02
    name: PhotoDetailResource
    fields:
      - name: live_photo_urls
        type: (string|null)[]
        constraints: "null entry unless the viewer has full-photo access"
  - id: DO-121-03
    name: PhotoRatioResource, SearchPhotoResource
    fields:
      - name: is_live_photos
        type: boolean[]
        constraints: "false entry unless the viewer has full-photo access"
routes:
  - id: API-121-01
    method: GET
    path: /api/v3/Albums/{album_id}/Photos(/details)
  - id: API-121-02
    method: GET
    path: /api/v3/Search/Photos(/details)
  - id: API-121-04
    method: GET
    path: /api/v3/Albums/{album_id}/Photos/urls
  - id: API-121-05
    method: GET
    path: /image/{path}
fixtures:
  - id: FX-121-01
    path: test-built photo with live_photo_short_path
ui_states:
  - id: UI-121-01
    description: Live photo shown as still to a viewer without full-photo access
```

## Appendix

### A.1 Where the live video sits
- Google motion photo: the MP4 embedded in the JPEG (`micro_video_offset`) is extracted on import (`ExtractGoogleMotionPictures`) and written to `GoogleMotionPictureHandler::videoPathNextTo()` of the original, `original/ab/cd/<stem>.mp4` (`PlaceGoogleMotionVideo`).
- Apple Live Photo: the partner video is written to the photo's original path with the video's extension, `original/ab/cd/<stem>.mov` (`GetVideoPath`, `PlaceVideo`, `UpdateLivePartner`).
- `Photo::getLivePhotoUrlAttribute()` returns `Storage::disk()->url()` of that path, outside `UrlGenerator`.

### A.2 Surfaces that emit size variant URLs
Every response of `app/` that emits a size variant URL, with its treatment. Normative through FR-121-04, FR-121-05, FR-121-08 and NFR-121-04; the allow-list of `ProtectedPhotoUrlGuardTest` mirrors it.

On a v8 instance, when the photo is protected for the viewer (FR-121-04), each derived variant URL of a "Protected" row is `/image/<encrypted>`, with `x-mac` when a temporary link applies (FR-121-06, FR-121-07).

**Live video and tiles**

| # | Surface | Rule |
|---|---------|------|
| D1 | `Photo::live_photo_url` through `PhotoResource` and `QueryPhotoDetails` | FR-121-01, FR-121-02 |
| D2 | `QueryPhotoUrls` (`/Albums/{id}/Photos/urls`) | FR-121-05 (`null`) |

**No path to protect**

| # | Surface | Why |
|---|---------|-----|
| N1 | v3 album list, flow, map, people, live metrics (`AlbumListResource`, `FlowListResource`, `MapPhotoResource`, `LiveMetricsListResource`) | Ids only: v8 loads covers and thumbs through `/Asset`. |
| N2 | `/Faces/{face_id}/photo/{variant}` (`FacePhotoAssetController`) | Binary response, no path. |
| N3 | Moderation (`ModerationResource`, `ModerationEventResource`), NSFW findings (`NsfwFindingResource`), duplicates (`Duplicate`), shop management (`EditablePurchasableResource`) | Admins only, who have full-photo access. |
| N4 | Insights (`ResolveInsightsThumbs`), v2 live metrics (`LiveMetricsResource`) | Owner or admin only (own albums and photos). |
| N5 | Webhooks (`WebhookListener`) | Sent to receivers the admin configures, not to viewers. |
| N6 | `/image/<encrypted>`, presigned private S3 URLs, placeholder `data:` URLs | No path in the URL. |

**Protected**

| # | Surface | Who receives it | Variants | Decision |
|---|---------|-----------------|----------|----------|
| C1 | `SizeVariantsResouce`: v3 photo details (`QueryPhotoDetails`: album, search, timeline), v2 `PhotoResource` (album, photo, search, timeline, smart and tag albums, tag page), embed (`EmbedPhotoResource`), v2 flow covers (`FlowItemResource`) | Anyone who can see the photo | All derived | The downgrade decision the resource receives. |
| C2 | Album cover thumbs: `Thumb` (`thumbUrl`, `thumb2xUrl`) through `ThumbAlbumResource` (v2 album lists, search, tag page) and `ListAlbums` (move and copy targets) | Anyone who can list the album | small, small2x; thumb, thumb2x when there is no small | `ThumbProtection::decideForAlbums()`, one grants query per list; undecided covers count as protected. |
| C3 | Album headers: `HasHeaderUrl::headerUrlOf()` (`HeadAlbumResource`, `HeadTagAlbumResource`, `HeadSmartAlbumResource`, `HeadPersonAlbumResource`) | Anyone who can open the album | medium2x to small | `ResolveProtectedPhotos::isProtectedById()`. |
| C4 | Landing page: `LandingPageResource` backgrounds (medium, else original), `LandingFeaturedContentResource` (small, else thumb; small2x) | Guests | as listed | One decision per background; one grouped decision for the featured items. |
| C5 | Frame: `FrameController::get()` (`src`, `srcset`) | Anyone who can open the frame | medium, medium2x | `ResolveProtectedPhotos::isProtected()`. |
| C6 | Link previews: `View\Components\Meta` (`og:image` of album, photo and default card) | Crawlers and guests, no session | medium2x to small | `headerUrlOf()` for albums, `ResolveProtectedPhotos` for photos. |
| C7 | RSS: `RSS\Generate` enclosure | RSS readers, no session | medium2x or medium when downgraded, else original | The feed's downgrade map. |
| C8 | Shop orders: `OrderItemResource` through `OrderResource` | Buyers, guests included | thumb | One grouped decision per order. |
| C9 | "Photos added" e-mail: `PhotosAddedNotification` | Subscribed users, in a mail client | thumb | One grouped decision per recipient. |

**Cross-cutting**

| # | Point | Treatment |
|---|-------|-----------|
| X1 | Watermarked variants. With `watermark_random_path`, each watermarked file gets its own random path (`WatermarkGroupedWithRandomSuffixNamingStrategy::setFromSizeVariant()`), so its URL shows no stem. | A variant served from a watermarked file whose random middle path differs from the variant's own keeps its static URL (FR-121-04). |
| X2 | Future surfaces. | NFR-121-04: the architecture guard and its allow-list. |
