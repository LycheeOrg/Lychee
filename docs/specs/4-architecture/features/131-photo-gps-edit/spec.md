# Feature 131 – Photo GPS Edit

| Field | Value |
|-------|-------|
| Status | In progress |
| Last updated | 2026-12-20 |
| Owners | mlapaglia |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #131 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview

A photo's GPS position (`photos.latitude`, `longitude`, `altitude`) is read once from the file at upload and can never be changed afterwards. This feature lets a user who may edit a photo set, change, remove or reset its position from the photo edit form of both the v7 and v8 frontends, the same way the taken date can be changed today: a "modify" checkbox, the coordinates read from the file kept in `initial_*` columns, and unticking the checkbox restores them (ADR-131-01). Input is a small map and decimal fields kept in sync both ways. Affected layers: `photos` schema, the upload metadata pipe, `PATCH /api/v2/Photo`, the v2 photo resource, the v3 photo details tier, `GeodecodeLocationJob`, the gallery init config, and the v7/v8 edit and details drawers.

## Goals

- G1: Set, change, remove and reset the latitude, longitude and optional altitude of one photo from the edit form (v7 and v8).
- G2: Never lose the coordinates read from the file: they stay in `initial_latitude`/`initial_longitude`/`initial_altitude` and a reset restores them.
- G3: Everything derived from the coordinates follows an edit: the decoded `location` text, the Map page and album map caches, the v3 details cache, and the details drawer.
- G4: Picking a point on the map fills the decimal fields; typing valid decimal coordinates places the marker on the map.

## Non-Goals

- N1: Bulk "set location" for a selection of photos (later feature, Q-131-07).
- N2: Editing `img_direction`; it is neither edited, cleared nor reset by this feature (Q-131-02).
- N3: Place-name search / forward geocoding (Q-131-03).
- N4: A free-text `location` field (Q-131-04).
- N5: Writing edited coordinates into the original or RAW file through `EmbedMetadataJob` (Q-131-09).
- N6: An MCP tool for the position.
- N7: Editing coordinates while `gps_coordinate_display` or `display_exif_data` is off (Q-131-05, Q-131-12).

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-131-01 | `photos` gains `initial_latitude` decimal(10,8), `initial_longitude` decimal(11,8), `initial_altitude` decimal(10,4), all nullable, backfilled from the current columns by a separate migration that only touches rows with a position (latitude, longitude or altitude set) and without any backup (re-runnable). | After migration every row with a position has `initial_* = current`; rows without one are not written. | – | Migration failure rolls back (`down()` drops the three columns). | – | Q-131-01 A, ADR-131-01 |
| FR-131-02 | At upload, `HydrateMetadata` writes latitude, longitude and altitude **and** their `initial_*` copies from the file. On a duplicate with metadata resync, and in `lychee:video_data` (videos without thumb), they are filled only while `latitude`, `altitude` and their `initial_*` copies are all null, so an edited or removed position is never refilled, nor an altitude read from a file without coordinates; one rule, `GpsModification::fillFromFile()`. | Uploading `mongolia.jpeg` stores equal current and initial values. | – | – | – | Q-131-01 A, ADR-131-01 |
| FR-131-03 | `PATCH /api/v2/Photo` accepts an optional `is_gps_modified` boolean. Absent: latitude, longitude, altitude, `initial_*` and `location` are left untouched. `false`: the three columns are reset to their `initial_*` values. `true`: they take the sent `latitude`, `longitude`, `altitude`; `null` latitude and longitude remove the position. | See S-131-01 … 05. | `latitude` numeric −90…90, `longitude` numeric −180…180, sent together (both null or both set); `altitude` nullable numeric within ±999999.9999 (`Extractor::ABSOLUTE_ALTITUDE_BOUNDS`) and only with a latitude/longitude; values ignored unless `is_gps_modified` is `true`. Violations → 422. Sent values are rounded to the column precision (8, 8, 4 decimals). | Unauthorised → 403 (`PhotoPolicy::CAN_EDIT`, unchanged). | – | Q-131-01 A, Q-131-02 A |
| FR-131-04 | When latitude or longitude changes on save (`SetPosition::do()`), `location` is set to null; after the save (`SetPosition::afterSave()`) it is cleared again by an explicit query, because the save writes changed attributes only and a decode of the old position may have stored its name since the photo was loaded; then, when `location_decoding` is on and the new position is not null, `GeodecodeLocationJob` is queued for the photo. An altitude-only change leaves `location` alone. When the job already ran (sync queue), the response carries the place name it wrote, provided the stored position is still the saved one (a concurrent edit gives no name). | New place name appears once the job ran, in the response itself on the sync queue. | – | Job dispatch failure is logged, the save still succeeds (as `GeodecodeLocation` pipe). | Existing job history row. | Q-131-04 A |
| FR-131-05 | `GeodecodeLocationJob` writes the decoded place name only while the photo has no place name and still has the latitude and longitude it decoded, so a decode that finishes after the position was moved or removed writes nothing. Once it wrote a non-null place name it dispatches `PhotoLocationDecoded([photo_id])`, which only the caches holding the name handle: the photo listings with their details of every album of the photo, its Timeline bucket and the coarse Timeline tag, which the ID-scoped Timeline details v8 requests carry (Q-131-13 A), every smart album, the tag albums whose tags overlap the photo's and the person albums of the persons of its faces (`ManagedCachePhotoListingInvalidator`, Q-131-14 A), and search (`ManagedCacheSearchListingInvalidator`). No album recompute runs, so decoded uploads cost nothing more. | – | – | – | – | Q-131-04 A |
| FR-131-06 | `PhotoController::update()` dispatches `PhotoSaved` when `latitude`, `longitude`, `altitude` or `location` changed, which evicts the Map listing caches (root and the photo's albums) and the v3 photo listing/details caches. When `latitude`, `longitude` or `altitude` changed it also dispatches `PhotoPositionChanged([photo_id])`, which only `ManagedCachePhotoListingInvalidator` handles: the coarse Timeline tag (ID-scoped Timeline details), every smart album, the overlapping tag albums and the person albums of the photo, which `PhotoSaved` does not reach, so a removed position is not served from them until expiry (Q-131-14 A). | Map page and album map header show the new pin after the save. | – | – | – | G3 |
| FR-131-07 | `is_gps_modified` is exposed as `PreComputedPhotoData::$is_gps_modified` (v2) and `PhotoDetailResource::$is_gps_modifieds[]` (v3 details). It is true when any of latitude, longitude, altitude differs from its `initial_*` value (`GpsModification::isModified()`), and gated like the coordinates: false (v2) or absent (v3) while they are hidden from the viewer. | – | – | – | – | Q-131-01 A |
| FR-131-08 | `PreComputedPhotoData::$has_location` is true when latitude and longitude are not null; altitude is no longer required. | Photo with latitude/longitude and no altitude shows the location section. | – | – | – | Q-131-08 A |
| FR-131-09 | `InitConfig` gains `is_gps_coordinate_display_enabled` = `gps_coordinate_display` and `display_exif_data` and (logged in or `gps_coordinate_display_public`). `display_exif_data` is needed because the v2 photo resource, which the v7 form and every `PATCH /Photo` response read, sends the coordinates only while it is on (Q-131-12 B). The edit forms show the GPS row only when it is true and then send `is_gps_modified`; when false they omit it, so the position is untouched. | – | – | – | – | Q-131-05 A, Q-131-12 B |
| FR-131-10 | v7 and v8 edit forms show a "Location" row after the taken date (UI-131-01): modify checkbox, latitude, longitude, altitude fields, a "Remove location" button, a map picker and an info line. Unticked: fields, button and map are disabled and show the current values; saving sends `is_gps_modified: false`. The fields show saved values as plain decimals (never exponent notation such as `1e-7`), so a saved value always passes the field check. v8: the row shows only once the open photo's details are merged (`PhotoState.isDetailPending` false); until then the save sends no GPS fields, so the placeholder tile can never reset a position (Q-131-11 A). When the details of the same photo are merged, each field the user has not changed since the last load takes the merged value and an edited field is kept (a serialized snapshot of the loaded values tells them apart); another photo, or a save, loads every field (Q-131-15 A). | – | Latitude/longitude fields that do not parse or are out of range are marked invalid and the Save button does not send the request. | API 422 → the existing error toast. | – | Q-131-03 A, Q-131-06 B, Q-131-11 A, Q-131-15 A |
| FR-131-11 | Map → fields: clicking the map (when enabled) moves the marker there and fills latitude/longitude rounded to 6 decimals, longitudes picked on a repeated world copy wrapped into ±180; the marker is draggable and dragging does the same. Altitude is not changed. | – | – | – | – | Q-131-03 A (owner: "clicking a spot on the map should populate the decimal fields") |
| FR-131-12 | Fields → map: whenever latitude and longitude both parse to in-range numbers (plain decimals, dot or comma), the marker is placed (or moved) there and the map pans to it, zooming in to level 13 when further out; only the field update of a map pick itself skips the pan (the point is already under the cursor), so typed coordinates pan even when they equal the last pick; while either is empty or invalid the marker stays where it was. "Remove location" empties the three fields and removes the marker. | – | – | – | – | Q-131-03 A (owner: "typing in decimal fields manually should add a spot to the map") |
| FR-131-13 | The details drawers (v7, v8) show a warning star after the "Location" heading when `is_gps_modified` is true, as for a modified taken date. After a save the open photo takes the saved position, `has_location` and `is_gps_modified` from the response, so the drawer shows them without a reload (the place name follows once re-decoded). The details map shows positions on the equator or the prime meridian (0°). | – | – | – | – | Q-131-01 A |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-131-01 | Requests without `is_gps_modified` behave exactly as before this feature. | Other API clients and existing tests. | `PhotoGpsEditTest::testRequestWithoutFlagLeavesGpsUnchanged`; existing `PhotoEditTest`/`Photo360EditTest` stay green. | `EditPhotoRequest` | FR-131-03 |
| NFR-131-02 | The map picker reuses the configured tile provider (`GET /api/v2/Map::provider`) and adds no npm dependency. | Dependency policy (AGENTS.md). | `package.json` unchanged. | `leaflet` (already a dependency) | AGENTS.md |
| NFR-131-03 | Map-picking and the field↔marker sync live in one shared framework-agnostic service used by thin v7 (PrimeVue) and v8 (Nuxt UI) components; the pure parse/validate/round helpers are unit tested. | No duplicated logic across frontends. | Vitest on the helper module. | `resources/js/services/` | Q-131-06 B |
| NFR-131-04 | The modified check and the request normalisation are small pure helpers returning simple values, so `update()` stays straight-line. | AGENTS.md straight-line increments. | Unit test of the helper; phpstan. | – | AGENTS.md |
| NFR-131-05 | The backfill is one `UPDATE photos SET initial_* = …` statement (rows with a position and without any backup only), as `2025_01_24_200235_add_initial_taken_at.php`. | Precedent; acceptable once-off cost. | Migration runs in tests on SQLite. | – | ADR-131-01 |
| NFR-131-06 | New strings added under `gallery.photo.edit` / `gallery.photo.details` in all 24 locales (English text where untranslated). | Locale completeness check. | Existing language tests. | `lang/*/gallery.php` | – |

## UI / Interaction Mock-ups (required for UI-facing work)

UI-131-01 — edit form, Location row (v7 drawer and v8 modal share the layout; 200 px label column as the existing grid).

```
 Set Taken Date      [x] [ 2024-03-12 10:20:30        ] [ +01:00 v ]
                     When set, a star * will be displayed ... original EXIF date.

 Set Location        [x]  Latitude [ 46.898392   ]  Longitude [ 102.768631  ]
                          Altitude [ 1633.0      ] m              [ Remove location ]
                          +--------------------------------------------------+
                          |                 .                                |
                          |       ~~~~~        (tiles from Map::provider)    |
                          |                    [o] <- draggable marker       |
                          |                                                  |
                          +--------------------------------------------------+
                     When set, a star * shows that the location is not the one
                     from the file. Untick the checkbox and save to reset it.

 Set License         [ None                v ]
 [                              Save                                         ]
```

UI-131-02 — unticked: inputs and button disabled (dashed borders on v7, as the taken date); the map can still be panned and zoomed but clicks and marker drags do nothing; marker at the current position, or a world view without marker when there is none.

UI-131-03 — details drawer: `Location *` heading (star in `text-warning-600`) when `is_gps_modified`.

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-131-01 | `is_gps_modified: true` with latitude/longitude/altitude → columns updated, `initial_*` unchanged, `precomputed.is_gps_modified` true. |
| S-131-02 | `is_gps_modified: true` with latitude/longitude null → position removed, `has_location` false, `is_gps_modified` true when the file had a position. |
| S-131-03 | `is_gps_modified: false` after an edit → columns equal `initial_*`, `is_gps_modified` false. |
| S-131-04 | No `is_gps_modified` → nothing GPS-related changes (NFR-131-01). |
| S-131-05 | Invalid input → 422: latitude 91, longitude −181, only one of latitude/longitude, altitude without latitude/longitude, non-numeric values, non-boolean flag. |
| S-131-06 | User without edit right → 403; guest → 401. |
| S-131-07 | Latitude/longitude change with `location_decoding` on → `location` null and `GeodecodeLocationJob` queued; off → `location` null and no job; altitude-only change → `location` kept, no job. A decode that ran synchronously → the response carries the new place name. A decode of the old position stored between the load and the save → the name is cleared. A read-back whose stored position differs (concurrent edit) → no place name in the response. |
| S-131-08 | Position change → `PhotoSaved` dispatched; warm Map listing cache for the photo's album is evicted. |
| S-131-09 | `GeodecodeLocationJob` writing a location dispatches `PhotoLocationDecoded`, which evicts the photo's album listings, its Timeline bucket, the coarse Timeline tag, every smart album, the overlapping tag albums, the person albums of its faces and search, and reaches no other listener; writing nothing (location kept, nothing decoded) dispatches nothing. A decode that finishes after the position was moved or removed writes nothing and dispatches nothing. |
| S-131-10 | Upload of a file with GPS → `initial_*` equal to the current values; duplicate resync does not refill a removed position, nor a removed altitude whose only backup is `initial_altitude`; `lychee:video_data` follows the same rule and fills the backup with the position. |
| S-131-11 | Migration backfill → `initial_*` equal current for existing rows with a position; rows without one are not written. |
| S-131-12 | `has_location` true with latitude/longitude and null altitude. |
| S-131-13 | `is_gps_coordinate_display_enabled` false (coordinates hidden, or `display_exif_data` off) → GPS row hidden, save payload has no `is_gps_modified` (v7, v8). |
| S-131-16 | v8, open photo still the placeholder tile (details not merged) → GPS row hidden, save payload has no `is_gps_modified`; once the details are merged into it → the form shows the real position and flag, and a title-only save keeps an edited position; a title typed before the merge is kept while the untouched fields (license, GPS) take the merged values. |
| S-131-17 | Latitude, longitude or altitude change → `PhotoPositionChanged` dispatched (not for an edit that leaves the position alone), which evicts every smart album listing (Timeline's coarse tag included), the tag albums sharing a tag with the photo and the person albums of its faces, and leaves unrelated tag and regular albums cached. |
| S-131-14 | Map click fills fields (6 decimals); typing valid coordinates moves the marker and pans, also back to the last picked point; invalid input leaves the marker and marks the field invalid; values below 0.000001 load as plain decimals. |
| S-131-15 | v3 details return `is_gps_modifieds[]`; v8 `mergePhotoDetail()` copies it to `precomputed.is_gps_modified`. |

## Test Strategy

- **Models / Actions:** Unit test for the `GpsModification` helper (modified check with nulls and rounding) and for request normalisation. `HydrateMetadata` via an ImageProcessing upload of `tests/Samples/mongolia.jpeg` (S-131-10).
- **REST API (v2/v3):** `tests/Feature_v3/Photo/PhotoGpsEditTest.php` (extends `Tests\Feature_v3\Base\BaseApiWithDataTest`) covers S-131-01 … 09, 12 with `Queue::fake()`/`Event::fake([PhotoSaved::class])` where appropriate; `PhotoDetailsV3Test` gains `is_gps_modifieds` (S-131-15); `GeodecodeLocationJobTest` gains the `PhotoSaved` cases (S-131-09); a migration test for the backfill (S-131-11) if the suite has a pattern for it, otherwise covered by the factory/hydration tests.
- **Artisan commands:** none.
- **Frontend (v7/v8):** Vitest for the shared helper (parse, range, rounding), `resources/js/tests/v8/components/drawers/PhotoEdit.test.ts` extended (payload with/without flag, hidden row, invalid input blocks save), `adaptPhotoTile` merge test; `vp run typecheck`.
- **Docs/Contracts:** `php artisan typescript:transform` (via `scripts/generate-js-types.sh`) after resource changes; `lychee.d.ts` regenerated.

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-131-01 | `photos.initial_latitude`, `initial_longitude`, `initial_altitude` (nullable decimals, precision as the current columns) | migration, `Photo` model casts/phpdoc, `PhotoFactory::with_GPS_coordinates()` |
| DO-131-02 | `EditPhotoRequest`: `is_gps_modified` (`sometimes`, boolean), `latitude`, `longitude`, `altitude` (nullable numeric, ranges per FR-131-03, excluded unless the flag is true); exposed as `?App\DTO\GpsEdit $gps_edit` through the `HasGpsEdit` contract and applied by `App\Actions\Photo\SetPosition` | REST, actions |
| DO-131-03 | `App\Services\GpsModification`: `isModified(Photo)`; rounding helpers; `fillFromFile(Photo, …)` writes the file's position and its backup to a photo with neither (FR-131-02) | services |
| DO-131-05 | `App\Events\PhotoLocationDecoded(array $photo_ids)` (Q-131-10 A) | events, listeners |
| DO-131-06 | `App\Events\PhotoPositionChanged(array $photo_ids)` (Q-131-14 A) | events, listeners |
| DO-131-04 | `PreComputedPhotoData::$is_gps_modified`, `PhotoDetailResource::$is_gps_modifieds`, `InitConfig::$is_gps_coordinate_display_enabled` | resources, TS types |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-131-01 | REST PATCH /api/v2/Photo | Existing edit endpoint, extended per FR-131-03 | `EditPhotoRequest`, `PhotoResource` |
| API-131-02 | REST GET /api/v2/Map::provider | Existing, read by the map picker | unchanged |

### CLI Commands / Flags
None.

### Telemetry Events
None new. `GeodecodeLocationJob` keeps its job history row.

### Fixtures & Sample Data
| ID | Path | Purpose |
|----|------|---------|
| FX-131-01 | `tests/Samples/mongolia.jpeg` | Existing sample with GPS (46.898392, 102.768631, 1633 m) for S-131-10. |

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-131-01 | Location row, modify ticked | Fields, button, map enabled; map ↔ fields sync (FR-131-11/12). |
| UI-131-02 | Location row, unticked | All disabled, current values shown; save resets to file values. |
| UI-131-03 | Details drawer star | `Location *` when `is_gps_modified`. |
| UI-131-04 | Row hidden | `is_gps_coordinate_display_enabled` false, or (v8) the open photo's details not merged yet. |

## Telemetry & Observability

No new events. The job history entry of `GeodecodeLocationJob` records each re-decode.

## Documentation Deliverables

- ADR-131-01 (GPS backup columns and the three-state `is_gps_modified`).
- Roadmap entry #131; knowledge-map entries for `initial_*` GPS columns, `GpsModification`, the shared map-picker service and composable, and the `PhotoLocationDecoded` dispatch in `GeodecodeLocationJob` (Q-131-10).

## Fixtures & Sample Data

No new files (FX-131-01 exists).

## Spec DSL

```
domain_objects:
  - id: DO-131-01
    name: photos.initial_gps
    fields:
      - { name: initial_latitude, type: decimal(10,8), nullable: true }
      - { name: initial_longitude, type: decimal(11,8), nullable: true }
      - { name: initial_altitude, type: decimal(10,4), nullable: true }
  - id: DO-131-02
    name: EditPhotoRequest (GPS fields)
    fields:
      - { name: is_gps_modified, type: boolean, constraints: "sometimes; absent = untouched, false = reset, true = use values" }
      - { name: latitude, type: number, constraints: "nullable; -90..90; with longitude" }
      - { name: longitude, type: number, constraints: "nullable; -180..180; with latitude" }
      - { name: altitude, type: number, constraints: "nullable; ±999999.9999; only with latitude/longitude" }
  - id: DO-131-04
    name: resource flags
    fields:
      - { name: PreComputedPhotoData.is_gps_modified, type: boolean }
      - { name: PhotoDetailResource.is_gps_modifieds, type: boolean[] }
      - { name: InitConfig.is_gps_coordinate_display_enabled, type: boolean }
routes:
  - id: API-131-01
    method: PATCH
    path: /api/v2/Photo
ui_states:
  - id: UI-131-01
    description: Location row with modify ticked, map and fields in sync
  - id: UI-131-02
    description: Location row unticked, disabled
  - id: UI-131-03
    description: Details drawer star when modified
  - id: UI-131-04
    description: Location row hidden when coordinates are not displayed
```

## Appendix

Payload examples (`PATCH /api/v2/Photo?photo_id=…&from_id=…`, other fields as today):

```
{ ..., "is_gps_modified": true,  "latitude": 46.898392, "longitude": 102.768631, "altitude": 1633 }
{ ..., "is_gps_modified": true,  "latitude": null, "longitude": null, "altitude": null }   // remove
{ ..., "is_gps_modified": false }                                                        // reset to file
{ ... }                                                                                  // untouched
```

Why `is_gps_modified` is three-state while `taken_at` is two-state: the forms hide the GPS row when coordinates are not displayed (FR-131-09) and then do not know the current values, so "absent" must mean "untouched", not "reset" (ADR-131-01).
