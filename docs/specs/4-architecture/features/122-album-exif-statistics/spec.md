# Feature 122 – Album EXIF Statistics

| Field | Value |
|-------|-------|
| Status | Implemented |
| Last updated | 2026-11-30 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #122 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
The v8 album statistics drawer (`resources/js/v8/components/drawers/AlbumStatistics.vue`) counts lens, shutter, aperture, ISO and camera model over `photosStore.photos`. Since Feature 109 those are Struct-of-Arrays tiles whose EXIF fields stay empty until tier-3 `details` is fetched per photo (`adaptPhotoTile()`), so every table shows "No data". This feature moves the counting to a new v3 endpoint, `GET /api/v3/Albums/{album_id}/Photos/statistics`, which groups the album's photos in SQL, and points the v8 drawer at it (ADR-122-01). v7 is unchanged.

## Goals
- G1: The v8 drawer shows the lens, shutter, aperture, ISO and model counts of every photo directly in the album, without fetching per-photo details.
- G2: The counts are computed by the database, one grouped query per field.
- G3: The labels match what the drawer showed before Feature 109 (for example `ƒ / 2.8`, `1/320 sec`, `ISO 100`).

## Non-Goals
- N-122-01: Counting the photos of sub-albums (Q-122-01, option B rejected).
- N-122-02: Changing the v7 drawer, which keeps `useAlbumsStatistics().getStatistics()` (Q-122-03).
- N-122-03: Caching the response in the managed cache. The drawer is opened rarely and must reflect edits at once.
- N-122-04: Tag, person and smart albums. The drawer stays regular-album only, as before.
- N-122-05: New fields (focal length, make, dates). The duplicated Aperture table is removed and nothing replaces it.
- N-122-06: The raw EXIF values the v3 `details` tier hands the v8 photo panel (for example `ƒ / f/2`). Logged as a follow-up in the plan.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-122-01 | `GET /api/v3/Albums/{album_id}/Photos/statistics` returns `lens`, `shutter`, `aperture`, `iso` and `model`, each a `{ keys: string[], counts: int[] }` pair with index-aligned arrays, ordered by count descending, then key in natural order (`strnatcmp`). | 200 with the five pairs. | `album_id` must be a random ID (422 otherwise) of a regular album (404 for a tag or person album). | – | None. | Q-122-02, ADR-122-01 |
| FR-122-02 | The counts cover the photos directly in the album (`photo_album` rows), filtered like the v3 photo listing (`ResolvesPhotoSource::resolvePhotoQuery()`): a non-admin does not count other users' photos that are not validated. Photos of sub-albums are not counted. | Only direct, visible photos are counted. | – | – | None. | Q-122-01, ADR-122-01 |
| FR-122-03 | Only images are counted: `photos.mime_type` in `FileExtensionService::SUPPORTED_IMAGE_MIME_TYPES`. Videos and raw files are skipped. A photo whose value for a field is `null` or empty is not counted in that field. | Videos, raw files and empty values are absent from the keys. | – | – | None. | Previous client behaviour (`getStatistics()`) |
| FR-122-04 | Keys are formatted as `PreformattedPhotoData` formats them: shutter with `s` replaced by `sec`, aperture without `f/`, ISO through `gallery.photo.details.iso` (`ISO 100`), lens and model as stored. Raw values that format to the same key are merged into one entry. On MySQL and MariaDB the grouping follows the column collation, so lens or model values differing only in case or trailing spaces count as one entry (accepted by the owner on PR #5032). | `f/2` and `2` give one `2` entry counting both. | – | – | None. | G3 |
| FR-122-05 | When `display_exif_data` is off, all five pairs are empty. | 200 with empty arrays. | – | – | None. | Same gate as the v3 `details` tier |
| FR-122-06 | Access requires the Supporter Edition (`support:se`), `features.v8`, a logged-in user, and `AlbumPolicy::CAN_ACCESS` on the album. | 200. | – | 402 without SE, 401 for a guest, 403 when `features.v8` is off or the user cannot access the album. | None. | Same rights as `Statistics::totalAlbumSpace` |
| FR-122-07 | The v8 drawer requests the statistics and the album total each time it is opened, and nothing while it is closed. Each opening hides the previous results until its own responses arrive, and responses of an earlier opening are ignored. It no longer reads EXIF from `photosStore.photos` and never calls `loadPhotoDetails()`. | Tables filled from the latest response. | – | A failed request is reported by the global axios error handling (`axios-config.ts`), like the total request; the tables stay hidden. | None. | Bug report, ADR-122-01 |
| FR-122-08 | The v8 drawer shows five tables, in order: lens, shutter, aperture (keys prefixed `ƒ / `), ISO, model. The duplicated Aperture table is removed. | Five tables. | – | – | None. | G3, N-122-05 |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-122-01 | One grouped query per field (five in total), on the query builder without hydrating `Photo` models. The album is loaded for the access check only, without its covers, thumb, owner or statistics. | Albums of tens of thousands of photos. | Feature test counts the `group by` queries the request runs and checks that no `size_variants` query runs. | `ResolvesPhotoSource` | G2 |
| NFR-122-02 | Runs unchanged on MySQL, PostgreSQL and SQLite. | Supported databases. | CI runs the feature tests on all three. | – | Project policy |

## UI / Interaction Mock-ups

Drawer open on a regular album (v8, logged-in SE user). The first card (total, size-variant meter) is unchanged.

```
┌──────────────────────────────────────────────────────────────────────────────┐
│  [ Total: 1 204 photos · 12 albums · 8.3 GB ]   [ size variant meter ...... ] │
├──────────────────────────────────────────────────────────────────────────────┤
│ Lens            │ Shutter speed   │ Aperture        │ ISO         │ Model     │
│ EF200mm f/2L  812│ 1/320 sec    410│ ƒ / 2        640│ ISO 100  700│ EOS R  900│
│ RF50mm f/1.8  301│ 1/125 sec    388│ ƒ / 4        322│ ISO 400  310│ X-T4   304│
│ ...             │ ...             │ ...             │ ...         │ ...       │
└──────────────────────────────────────────────────────────────────────────────┘
  (each table scrolls on its own; "No data" when its keys are empty)
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-122-01 | Owner requests an album of images: each field lists its values with counts, most frequent first, ties by key in natural order. |
| S-122-02 | Videos and raw files in the album are not counted. |
| S-122-03 | Photos in a sub-album are not counted. |
| S-122-04 | A photo with no lens is absent from `lens` but counted in the other fields. |
| S-122-05 | Raw values `f/2` and `2` are merged into one aperture entry `2`. |
| S-122-06 | Shutter `1/320 s` becomes `1/320 sec`; ISO `100` becomes `ISO 100`. |
| S-122-07 | `display_exif_data` off: all five pairs are empty. |
| S-122-08 | A non-admin does not count another user's photo that is not validated; an admin does. |
| S-122-09 | Without the Supporter Edition: 402. |
| S-122-10 | Guest: 401. |
| S-122-11 | User without access to the album: 403. |
| S-122-12 | `features.v8` off: 403. |
| S-122-13 | Tag album ID: 404. Smart album ID: 422. |
| S-122-14 | The request runs five `group by` queries. |
| S-122-15 | v8 drawer: no request while closed; on open, statistics and total are requested and the tables show the response. |
| S-122-16 | v8 drawer reopened: the previous tables and total are hidden until the new responses arrive. |
| S-122-17 | v8 drawer reopened before the previous load finished: the earlier responses, arriving last, are ignored. |

## Test Strategy
- **Models / Actions:** covered through the feature tests below.
- **REST API (v3):** `tests/Feature_v3/Photo/PhotoStatisticsV3Test.php` (`BaseApiWithDataTest`) covers S-122-01 to S-122-14 on albums and photos it creates, so the shared fixtures stay untouched (ADR-120-02).
- **Frontend (v8):** `resources/js/tests/v8/components/drawers/AlbumStatistics.test.ts` (Vitest) covers S-122-15 to S-122-17 with the services mocked.
- **Docs/Contracts:** `AlbumExifStatisticsResource` and `ExifCountsResource` carry `#[TypeScript()]`; `resources/js/lychee.d.ts` is regenerated.

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-122-01 | `ExifCountsResource`: `keys: string[]`, `counts: int[]`, index-aligned. | REST v3 |
| DO-122-02 | `AlbumExifStatisticsResource`: `lens`, `shutter`, `aperture`, `iso`, `model`, each a `ExifCountsResource`. | REST v3, v8 |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-122-01 | REST GET /api/v3/Albums/{album_id}/Photos/statistics | EXIF counts of the album's direct photos. | `PhotoChildrenController::statistics()`, `GetPhotoStatisticsRequest`, `QueryPhotoExifCounts`, middleware `support:se` |

### CLI Commands / Flags
None.

### Telemetry Events
None.

### Fixtures & Sample Data
None. Tests build their photos with `Photo::factory()`.

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-122-01 | Drawer closed | No statistics request. |
| UI-122-02 | Drawer open | Five tables from API-122-01; "No data" in a table whose keys are empty. |

## Telemetry & Observability
None.

## Documentation Deliverables
- ADR-122-01 (server-side EXIF counts on the v3 photo tier).
- Knowledge map: the new route, action and resources next to the Feature 064 photo tiers.
- Roadmap entry for Feature 122.

## Fixtures & Sample Data
None.

## Spec DSL

```
domain_objects:
  - id: DO-122-01
    name: ExifCountsResource
    fields:
      - name: keys
        type: string[]
      - name: counts
        type: int[]
        constraints: "same length as keys, ordered by count desc then key in natural order"
  - id: DO-122-02
    name: AlbumExifStatisticsResource
    fields:
      - { name: lens, type: ExifCountsResource }
      - { name: shutter, type: ExifCountsResource }
      - { name: aperture, type: ExifCountsResource }
      - { name: iso, type: ExifCountsResource }
      - { name: model, type: ExifCountsResource }
routes:
  - id: API-122-01
    method: GET
    path: /api/v3/Albums/{album_id}/Photos/statistics
    middleware: support:se
ui_states:
  - id: UI-122-01
    description: Drawer closed, nothing requested
  - id: UI-122-02
    description: Drawer open, tables filled from API-122-01
```

## Appendix

Example response:

```json
{
  "lens":     { "keys": ["EF200mm f/2L IS", "RF50mm F1.8 STM"], "counts": [3, 1] },
  "shutter":  { "keys": ["1/320 sec"], "counts": [4] },
  "aperture": { "keys": ["2", "4"], "counts": [3, 1] },
  "iso":      { "keys": ["ISO 100"], "counts": [4] },
  "model":    { "keys": ["Canon EOS R"], "counts": [4] }
}
```
