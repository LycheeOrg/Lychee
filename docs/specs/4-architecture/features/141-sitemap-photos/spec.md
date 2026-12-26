# Feature 141 – Sitemap Photos

| Field | Value |
|-------|-------|
| Status | Implemented |
| Last updated | 2026-12-26 |
| Owners | SerenaButler |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #141 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
`GET /sitemap.xml` (Feature 117) lists albums only, so search engines find photo pages and images only by running the single-page app. This feature adds two settings, both off by default: one lists the page of every photo a guest can see in a listed album, the other adds the image of each photo whose album grants full photo access. Layers: a config migration plus translations, one action with `toBase()` queries, the existing controller and Blade view. No Vue change, no new route.

It lifts N-117-01 and FR-117-05 of [Feature 117](../117-google-sitemap/spec.md) when the new settings are on. With both off, the document is identical to the one Feature 117 produces.

## Goals
- An admin can add photo pages to the sitemap (`sitemap_photos`, default off).
- An admin can add images to these photo pages (`sitemap_images`, default off).
- No image URL is listed that is protected, secured or temporary.

## Non-Goals
- N-141-01: photos that are only in tag, smart or person albums, and these albums themselves (Q-141-02 A, Q-117-04 B).
- N-141-02: a sitemap index over several files. The cap of 50,000 URLs stays (Q-141-03 A).
- N-141-03: video sitemap extensions (`<video:video>`). A video is listed as a page, without an image.
- N-141-04: image titles, captions, licences or locations. Google no longer reads these tags.
- N-141-05: any change to photo or album URLs, or to how images are served.
- N-141-06: originals. An image entry never points at an original or RAW file.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-141-01 | `sitemap_photos` setting: `0\|1`, default `0`, level 0, category Basics (`config`), `required_keys = sitemap_enable`. | On: one `<url>` per listed photo after the albums. | Standard config validation. | Off: no photo is listed. | None. | Q-141-01 A. |
| FR-141-02 | `sitemap_images` setting: `0\|1`, default `0`, level 0, category Basics, `required_keys = sitemap_enable,sitemap_photos`. | On: `<image:image>` inside the `<url>` of each photo that qualifies (FR-141-06). | Standard config validation. | Off, or `sitemap_photos` off: no image. | None. | Q-141-01 A. |
| FR-141-03 | A photo is listed when it is in an album the sitemap lists. `sitemap_root_only`, `hide_nsfw_in_sitemap` and the guest view (FR-117-02, FR-117-03, FR-117-04, FR-117-10) therefore apply to photos too, whoever sends the request. | Photos of listed albums only. | — | — | None. | FR-117-03, FR-117-04. |
| FR-141-04 | Photos a guest does not see in that album are left out: in the trash (`NotTrashedScope`), not validated (`photos.is_validated`), or rejected while rejects are hidden from guests (`RejectedPhotosScope`, judged per album). | — | — | — | None. | Features 119 and 129, upload moderation. |
| FR-141-05 | The photo URL is `route('gallery', ['albumId' => …, 'photoId' => …])`, with the album's slug when it has one and its ID otherwise. A photo in several listed albums appears once, under the first of them in tree order (`albums._lft`). | One canonical `<url>` per photo. | — | — | None. | FR-117-06. |
| FR-141-06 | A photo gets an image only when the album it is listed under grants full photo access to guests, and it is not a video. The image is the first existing variant of `medium`, `medium2x`, `small`. | `<image:loc>` with a plain, stable, absolute URL. | — | No such variant, or no full photo access: the photo page is listed without an image. | None. | Q-141-01 A, ADR-141-01. |
| FR-141-07 | No image is listed while `secure_image_link_enabled` or `temporary_image_link_enabled` is on, or for a file on an S3 bucket that is not public. These URLs are encrypted, expire, or change on each request. | — | — | Photo pages stay, without images. | None. | Q-141-01 A, ADR-141-01. |
| FR-141-08 | When guests get watermarked images (`watermark_enabled` and `watermark_public`), the image URL is the watermarked file if there is one. | — | — | No watermarked file: the plain variant, as on the gallery pages. | None. | `Watermarker::get_path()`. |
| FR-141-09 | `<lastmod>` of a photo is `photos.updated_at` as a W3C datetime in UTC, left out when it is `NULL`. | — | — | — | None. | FR-117-12. |
| FR-141-10 | The cap of FR-117-08 covers root, albums and photos together: at most 50,000 `<url>` entries. Albums come first, then photos ordered by `albums._lft` and `photos.id`, so the cut is deterministic. | — | — | Above the cap, the remaining photos are left out and a warning is logged when the list is computed. | `Log::warning` with the cap. | Q-141-03 A, sitemaps.org limit. |
| FR-141-11 | The `xmlns:image` namespace is declared only when images are listed. All URLs are XML-escaped. | Well-formed XML. | — | — | None. | Google image sitemap format. |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-141-01 | Photos are read with `toBase()` from the IDs of the listed albums, at most `QueryLimits::ID_CHUNK_SIZE` per query. The albums' full-photo grants are one more query per chunk. No model is hydrated, no query runs per photo, and the browsability filter does not run again. `is_validated` is checked while reading, not in the query: without table statistics, SQLite would start from its index and test every photo against every album. | Large galleries. | Query count in a feature test. Load test with 602 albums and 49,397 photos on SQLite: 0.4 s for the rows, 1.9 s for the response. | `ListSitemapAlbums`. | NFR-117-01. |
| NFR-141-02 | Photo rows are cached like album rows (ADR-117-01 point 3): own key per combination of `sitemap_root_only`, `hide_nsfw_in_sitemap`, images on/off, watermark on/off and set of listed albums, tagged `sitemapTag()`, `albumListingGlobalTag()` and `photoListingGlobalTag()` (flushed when the settings that hide rejects change). File paths are cached, not URLs. FR-141-07 is checked on every request. | Public endpoint. | Feature tests on cache hits and flushes. | `ManagedCacheService`, `CacheKeyProvider`. | ADR-117-01. |
| NFR-141-03 | No new event listener. Adding, deleting, moving or rejecting a photo recomputes the album's stats, and `AlbumComputedDataUpdated` already flushes `sitemapTag()`. A moderation decision fires no such event, so it shows after at most `managed_cache_ttl` (default one hour). | Keep invalidation in one place. | Feature test: a new photo flushes the entry. | `RecomputeAlbumStatsJob`. | — |
| NFR-141-04 | A full sitemap (50,000 URLs with images) stays below the protocol limit of 50 MB uncompressed. | sitemaps.org limit. | Load test: 13.4 MB for 50,000 URLs with 49,395 images. | — | sitemaps.org protocol. |

## UI / Interaction Mock-ups
The settings are rendered by the generic admin settings page. No Vue changes.

```
Admin › Settings › Basics
┌──────────────────────────────────────────────────────────────┐
│ Enable the sitemap for search engines                  [ on  ]│
│ Only list the gallery root and top-level albums        [ off ]│
│ List photos in the sitemap                             [ on  ]│
│   (shown only when the sitemap is enabled)                   │
│ Add images to the photos in the sitemap                [ off ]│
│   Only for albums with full photo access. None while         │
│   secure or temporary image links are on.                    │
│   (shown only when photos are listed)                        │
└──────────────────────────────────────────────────────────────┘
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-141-01 | Both settings off: same document as Feature 117. |
| S-141-02 | `sitemap_photos` on: photos of listed albums follow the albums, without images. |
| S-141-03 | Photo only in a private, password-protected or link-only album, or below one: not listed. |
| S-141-04 | `sitemap_root_only` on: photos of nested albums are left out. |
| S-141-05 | `hide_nsfw_in_sitemap` on: photos of sensitive albums are left out. Off: listed. |
| S-141-06 | Trashed photo, unvalidated photo, reject hidden from guests: not listed. |
| S-141-07 | Unsorted photo, or photo only in a public tag album: not listed. |
| S-141-08 | Photo in two listed albums: listed once, under the first in tree order. |
| S-141-09 | Album with a slug: the photo URL uses the slug. |
| S-141-10 | `sitemap_images` on, album with full photo access: image of `medium`, else `medium2x`, else `small`. |
| S-141-11 | Album without full photo access: page listed, no image, no file path in the document. |
| S-141-12 | Video: page listed, no image. Photo with none of the three variants: page listed, no image, original never used. |
| S-141-13 | Secure links on, or temporary links on: no image. |
| S-141-14 | Private S3 bucket: no image. Public bucket: bucket URL. |
| S-141-15 | Watermarks for guests on: watermarked file, plain variant when there is none. |
| S-141-16 | Requested by an admin: same XML as a guest, images included. |
| S-141-17 | `sitemap_images` on with `sitemap_photos` off: no photo, no image. |
| S-141-18 | More URLs than the cap: albums first, photos cut, warning logged. |
| S-141-19 | A photo is added: the cached entry is flushed. Secure links are switched on: images disappear on the next request. |
| S-141-20 | `xmlns:image` only when images are listed. `&` in an image URL is escaped. |

## Test Strategy
- **Unit:** `SitemapEntriesTest` and `SitemapViewTest` extended (S-141-09, S-141-20). `ProtectedPhotoUrlGuardTest` lists the new reader of image URLs.
- **Feature_v2:** `SitemapPhotosTest` on the action (S-141-02 … S-141-08, S-141-10 … S-141-12, S-141-15, S-141-18, S-141-19). `SitemapTest` extended over HTTP (S-141-01, S-141-13, S-141-14, S-141-16, S-141-17).
- **Frontend:** none.

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-141-01 | Sitemap photo row: `id`, `album_key` (slug or ID), `updated_at`, `image_path`, `image_disk`, `image_type`. The image fields are `null` when no image applies. | actions, cache |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-117-01 | `GET /sitemap.xml` | Extended with photos and images. | Route, gating and headers unchanged. |

### Configuration
| ID | Key | Default | Category | Notes |
|----|-----|---------|----------|-------|
| CFG-141-01 | `sitemap_photos` | `0` | Basics (`config`), order 105 | requires `sitemap_enable` |
| CFG-141-02 | `sitemap_images` | `0` | Basics (`config`), order 106 | requires `sitemap_enable,sitemap_photos` |

## Telemetry & Observability
The `Log::warning` of FR-117-08, now for albums and photos together.

## Documentation Deliverables
- Spec 117: N-117-01, FR-117-05 and S-117-10 point to this feature.
- `lang/*/all_settings.php`: both keys in all 26 languages. The `sitemap_enable` details text drops "without photos".
- Roadmap row 141, knowledge map entry of the sitemap, ADR-141-01.

## Spec DSL

```
routes:
  - id: API-117-01
    method: GET
    path: /sitemap.xml
configs:
  - id: CFG-141-01
    key: sitemap_photos
    default: 0
    cat: config
    requires: sitemap_enable
  - id: CFG-141-02
    key: sitemap_images
    default: 0
    cat: config
    requires: sitemap_enable,sitemap_photos
domain_objects:
  - id: DO-141-01
    name: sitemap photo row
    fields: [id, album_key, updated_at, image_path, image_disk, image_type]
```
