# Feature 131 Tasks – Photo GPS Edit

_Status: In progress_  
_Last updated: 2026-12-20_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist

### I1 – Storage and hydration

- [x] T-131-01 – Failing tests: `tests/Unit/Services/GpsModificationTest.php` (null/equal/differs, rounding), `tests/ImageProcessing/Photo/PhotoGpsHydrationTest.php` (upload `mongolia.jpeg` → `initial_*` = current; duplicate resync does not refill a removed or edited position, fills a photo without any) and `tests/Feature_v2/Photo/InitialGpsBackfillTest.php` (backfill, re-run keeps an existing backup) (FR-131-01, FR-131-02, FR-131-07, S-131-10, S-131-11).  
  _Verification commands:_ `php artisan test --filter=GpsModificationTest`, `php artisan test --filter=PhotoGpsHydrationTest`, `php artisan test --filter=InitialGpsBackfillTest` (red 2026-12-13: 9, 4 and 2 failures)
- [x] T-131-02 – Migrations `2026_12_13_000001_add_initial_gps_to_photos` (three nullable decimals after `altitude`, `down()` drops them) and `2026_12_13_000002_backfill_initial_gps_of_photos` (single `UPDATE` of rows without any backup, so it can be re-run by the test) (FR-131-01, S-131-11).  
  _Verification commands:_ `php artisan test --filter=InitialGpsBackfillTest`
- [x] T-131-03 – `Photo` casts/phpdoc for `initial_*`; `PhotoFactory::with_GPS_coordinates()`/`with_subGPS_coordinates()` set `initial_*` too (FR-131-01).  
  _Verification commands:_ `make phpstan`
- [x] T-131-04 – `App\Services\GpsModification`; `HydrateMetadata` writes current + initial only while `latitude` and `initial_latitude` are null (FR-131-02, FR-131-07, S-131-10).  
  _Verification commands:_ `php artisan test --filter=GpsModificationTest`, `php artisan test --filter=PhotoGpsHydrationTest`, `make phpstan`

### I2 – Request and update()

- [x] T-131-05 – Failing `tests/Feature_v3/Photo/PhotoGpsEditTest.php` (extends `Tests\Feature_v3\Base\BaseApiWithDataTest`): set, remove, reset, absent flag untouched (S-131-01 … 04).  
  _Verification commands:_ `php artisan test --filter=PhotoGpsEditTest` (expected red)
- [x] T-131-06 – Failing validation/authorisation cases: latitude 91, longitude −181, one-sided pair, altitude without position, non-numeric, non-boolean flag, non-editor 403, guest 401 (S-131-05, S-131-06).  
  _Verification commands:_ `php artisan test --filter=PhotoGpsEditTest` (expected red)
- [x] T-131-07 – `HasGpsEdit` contract and `App\DTO\GpsEdit` (`reset()`/`set()`, rounding); `EditPhotoRequest` rules (`sometimes` flag, values `exclude_unless` the flag is true, ranges, pairing via `required_with`, altitude `prohibited_if` latitude is null) (FR-131-03, NFR-131-01).  
  _Verification commands:_ `php artisan test --filter=PhotoGpsEditTest`, `make phpstan`
- [x] T-131-08 – `PhotoController::update()` applies the change through `App\Actions\Photo\SetPosition::do()` (null edit = untouched, reset, set), no new branch in `update()` (FR-131-03, NFR-131-04).  
  _Verification commands:_ `php artisan test --filter=PhotoGpsEditTest`, `php artisan test --filter=PhotoEditTest`, `php artisan test --filter=Photo360EditTest`, `make phpstan`

### I3 – Side effects

- [x] T-131-09 – Failing tests: location cleared and job queued (decoding on, also on reset), cleared without job (off, removal), altitude-only and no-flag keep it; `PhotoSaved` dispatched for a move, an altitude-only change and a removal, not for an edit that changes nothing (S-131-07, S-131-08). The job-side cases (S-131-09) are in T-131-12.  
  _Verification commands:_ `php artisan test --filter=PhotoGpsEditTest`, `php artisan test --filter=GeodecodeLocationJobTest` (expected red)
- [x] T-131-10 – `update()`: on latitude/longitude change set `location = null`, queue `GeodecodeLocationJob` when `location_decoding` and position not null (dispatch failure logged) (FR-131-04).  
  _Verification commands:_ `php artisan test --filter=PhotoGpsEditTest`
- [x] T-131-11 – `update()`: `PhotoSaved` condition includes `latitude`, `longitude`, `altitude`, `location` (FR-131-06).  
  _Verification commands:_ `php artisan test --filter=PhotoGpsEditTest`, `php artisan test --filter=PhotoSortingBucketDispatchTest`
- [x] T-131-12 – `PhotoLocationDecoded` event (Q-131-10 A): failing tests first in `GeodecodeLocationJobTest` (dispatched when written, not when kept or nothing decoded), `ManagedCachePhotoListingInvalidatorTest` (album and Timeline bucket evicted, empty ids no-op, only the two cache invalidators listen) and `ManagedCacheSearchListingInvalidatorTest` (registered); then the event, `handlePhotoLocationDecoded()` sharing `evictPhotos()` with `handlePhotoSaved()`, the two registrations and the job dispatch (FR-131-05, S-131-09).  
  _Verification commands:_ `php artisan test --filter=GeodecodeLocationJobTest`, `php artisan test --filter=ManagedCachePhotoListingInvalidatorTest`, `php artisan test --filter=ManagedCacheSearchListingInvalidatorTest`, `make phpstan`  
  _Verification commands:_ `php artisan test --filter=GeodecodeLocationJobTest`, `make phpstan`

### I4 – Resources and types

- [x] T-131-13 – Failing tests: `precomputed.is_gps_modified` (set, reset, removal, hidden with the coordinates) and `has_location` without altitude (S-131-12) in `PhotoGpsEditTest`; `is_gps_modifieds` and its guest gate in `PhotoDetailsV3Test` (S-131-15); `is_gps_coordinate_display_enabled` in the new `tests/Feature_v3/Photo/GpsCoordinateDisplayInitTest.php`.  
  _Verification commands:_ `php artisan test --filter=PhotoGpsEditTest`, `php artisan test --filter=PhotoDetailsV3Test` (expected red)
- [x] T-131-14 – `PreComputedPhotoData::$is_gps_modified`, `has_location` = latitude and longitude (FR-131-07, FR-131-08).  
  _Verification commands:_ `php artisan test --filter=PhotoGpsEditTest`
- [x] T-131-15 – `QueryPhotoDetails` + `PhotoDetailResource::$is_gps_modifieds`; `InitConfig::$is_gps_coordinate_display_enabled` (FR-131-07, FR-131-09).  
  _Verification commands:_ `php artisan test --filter=PhotoDetailsV3Test`, `make phpstan`
- [x] T-131-16 – Regenerate `resources/js/lychee.d.ts`; fix `adaptPhotoTile.ts` initial tile shape (`is_gps_modified: false`).  
  _Verification commands:_ `npx vp run typecheck`

### I5 – Shared map picker

- [x] T-131-17 – Failing then green `resources/js/tests/utils/gpsInput.test.ts` for `resources/js/utils/gpsInput.ts`: parse decimal text, range checks, 6-decimal rounding of map picks, payload builder (flag omitted when row hidden) (FR-131-10 … 12, S-131-14, NFR-131-03).  
  _Verification commands:_ `npx vp test resources/js/tests/utils/gpsInput.test.ts`
- [x] T-131-18 – `resources/js/services/location-picker-map.ts` (element-based Leaflet map, click + draggable marker callbacks, `setMarker` (null removes)/`showWorld`/`setEnabled`/`destroy`, `invalidateSize` + `ResizeObserver`, tile provider from `AlbumService.getMapProvider()`); extend `PhotoUpdateRequest` in `photo-service.ts` (FR-131-11, FR-131-12, NFR-131-02).  
  _Verification commands:_ `npx vp run typecheck`

### I6a – v8

- [x] T-131-19 – Failing then green `resources/js/tests/v8/components/drawers/PhotoEdit.test.ts` cases (flag sent ticked/unticked, omitted when hidden, invalid input blocks save, remove clears) and `adaptPhotoTile` merge of `is_gps_modifieds` (S-131-13 … 15).  
  _Verification commands:_ `npx vp test resources/js/tests/v8`
- [x] T-131-20 – `v8/components/forms/basic/LocationPicker.vue`; Location row in `v8/components/drawers/PhotoEdit.vue`; `LycheeState` stores the init flag; `mergePhotoDetail()`; star in `v8/components/drawers/PhotoDetails.vue` (FR-131-09 … 13).  
  _Verification commands:_ `npx vp test resources/js/tests/v8`, `npx vp check --fix`, `npx vp run typecheck`

### I6b – v7

- [x] T-131-21 – `v7/components/forms/basic/LocationPicker.vue` (PrimeVue), Location row in `v7/components/drawers/PhotoEdit.vue`, star in `v7/components/drawers/PhotoDetails.vue`; v7 test when a drawer test pattern exists (FR-131-09 … 13, S-131-13).  
  _Verification commands:_ `npx vp test resources/js/tests/v7`, `npx vp check --fix`, `npx vp run typecheck`

### I7 – Strings, fixes, docs, gate

- [x] T-131-22 – Strings in all 24 `lang/*/gallery.php` (`set_location`, `remove_location`, `modify_location`, `set_location_info`; field labels reuse `gallery.photo.details.latitude|longitude|altitude`) (NFR-131-06). Done with I6a.  
  _Verification commands:_ the existing locale-completeness test (`php artisan test --filter=LangTest` or equivalent)
- [x] T-131-23 – `sidebar-map.ts`: null checks instead of truthy so 0° positions render.  
  _Verification commands:_ `npx vp run typecheck` (+ `npx vp test resources/js/tests/services/sidebar-map.test.ts`)
- [x] T-131-24 – Knowledge map, roadmap, full quality gate, drift gate report in plan.md.  
  _Verification commands:_ `vendor/bin/php-cs-fixer fix`, `npx vp check --fix`, `npx vp run typecheck`, all scoped tests above, `make phpstan`

### I8 – PR #5116 review fixes

- [x] T-131-25 – Failing tests: resync keeps a removed altitude backed up in `initial_altitude` only (`PhotoGpsHydrationTest`); a decode finishing after the position moved or was removed writes nothing and dispatches nothing (`GeodecodeLocationJobTest`); the `PATCH` response carries the place name of a synchronous decode (`PhotoGpsEditTest`); `formatCoordinate()` of values below 0.000001 (`gpsInput.test.ts`); typing back the last picked point pans (v8 `LocationPicker.test.ts`) (FR-131-02, FR-131-04, FR-131-05, FR-131-10, FR-131-12, S-131-07, S-131-09, S-131-10, S-131-14).  
  _Verification commands:_ `php artisan test --filter='PhotoGpsHydrationTest|GeodecodeLocationJobTest|PhotoGpsEditTest'`, `vp test resources/js/tests/utils/gpsInput.test.ts resources/js/tests/v8/components/forms/basic/LocationPicker.test.ts` (red 2026-12-20: 4 PHP and 2 Vitest failures, each on the reviewed defect)
- [x] T-131-26 – `HydrateMetadata` guard also checks `altitude` and `initial_altitude`; backfill migration limited to rows with a position (FR-131-01, FR-131-02, NFR-131-05, S-131-10, S-131-11).  
  _Verification commands:_ `php artisan test --filter='PhotoGpsHydrationTest|InitialGpsBackfillTest'` (7 passed), migration `up()` run twice on a scratch SQLite copy inside a rolled-back transaction: 2 rows written (full position, altitude only), photo without GPS and backed-up photo untouched, re-run writes 0
- [x] T-131-27 – `GeodecodeLocationJob` writes only while the decoded latitude/longitude are still stored; `SetPosition::decodeLocation()` re-reads `location` after the dispatch (FR-131-04, FR-131-05, S-131-07, S-131-09).  
  _Verification commands:_ `php artisan test --filter='GeodecodeLocationJobTest|PhotoGpsEditTest'` (52 passed), `vendor/bin/phpstan analyse` on the touched `app/` and migration files (clean)
- [x] T-131-28 – `formatCoordinate()` writes plain decimals; `useLocationPicker` forgets the pick once its field update ran (FR-131-10, FR-131-12, S-131-14).  
  _Verification commands:_ `vp test resources/js/tests/utils/gpsInput.test.ts resources/js/tests/v8/components/forms/basic/LocationPicker.test.ts resources/js/tests/v7/components/forms/basic/LocationPicker.test.ts` (with both `PhotoEdit.test.ts`: 63 passed), `vp run typecheck`
- [x] T-131-29 – Quality gate for I8.  
  _Verification commands:_ `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <files>`, `vp check --fix <files>`, `vp run typecheck`, the scoped tests above, `make phpstan`
  _Result 2026-12-20:_ see Notes (I8).
- Q-131-11 (v8 form placeholder values), Q-131-12 (GPS row while EXIF display is off), Q-131-13 (ID-scoped Timeline details after a decode): answered 2026-12-20, see I9.

### I9 – Review decisions

- [x] T-131-30 – Failing tests: `GpsCoordinateDisplayInitTest` flag false with `display_exif_data` off; `ManagedCachePhotoListingInvalidatorTest` coarse Timeline tag evicted on `PhotoLocationDecoded`; v8 `PhotoEdit.test.ts` placeholder photo → row hidden, no GPS in the save; details merged in place → real position shown, title-only save keeps it (FR-131-05, FR-131-09, FR-131-10, S-131-09, S-131-13, S-131-16).  
  _Verification commands:_ `php artisan test --filter='GpsCoordinateDisplayInitTest|ManagedCachePhotoListingInvalidatorTest'`, `vp test resources/js/tests/v8/components/drawers/PhotoEdit.test.ts` (red 2026-12-20: 2 PHP, 2 Vitest; the v8 fixture gained `size_variants`, merged by default)
- [x] T-131-31 – `InitConfig::$is_gps_coordinate_display_enabled` also requires `display_exif_data` (Q-131-12 B, FR-131-09).  
  _Verification commands:_ `php artisan test --filter=GpsCoordinateDisplayInitTest`
- [x] T-131-32 – `handlePhotoLocationDecoded()` also evicts the coarse Timeline tag (Q-131-13 A, FR-131-05).  
  _Verification commands:_ `php artisan test --filter=ManagedCachePhotoListingInvalidatorTest`
- [x] T-131-33 – v8 `PhotoEdit.vue`: GPS row only while `!photoStore.isDetailPending`; reload when it turns false (Q-131-11 A, FR-131-10).  
  _Verification commands:_ `vp test resources/js/tests/v8/components/drawers/PhotoEdit.test.ts`
- [x] T-131-34 – Quality gate for I9.  
  _Verification commands:_ as T-131-29

### I10 – Second review fixes

- [x] T-131-35 – Failing tests: stale name of the old position cleared by the save (`PhotoGpsEditTest`); no place name in the response when the stored position moved meanwhile (`PhotoGpsEditTest`); `lychee:video_data` keeps a removed position and backs up a position it fills (`VideoDataTest`); `GpsModification::fillFromFile()` (`GpsModificationTest`) (FR-131-02, FR-131-04, S-131-07, S-131-10).  
  _Verification commands:_ `php artisan test --filter='PhotoGpsEditTest|VideoDataTest|GpsModificationTest'` (red 2026-12-20: 10 failures, each on the reviewed defect)
- [x] T-131-36 – `SetPosition::afterSave()` (was `decodeLocation()`): clear by query, dispatch, read back only for the same position; `PhotoController::update()` call site (FR-131-04).  
  _Verification commands:_ `php artisan test --filter=PhotoGpsEditTest`
- [x] T-131-37 – `GpsModification::fillFromFile()`; `HydrateMetadata` and `VideoData` use it (FR-131-02).  
  _Verification commands:_ `php artisan test --filter='GpsModificationTest|PhotoGpsHydrationTest|VideoDataTest'`
- [x] T-131-38 – `useLocationPicker` without `async`/`await`; a test for a failed map build first (NFR-131-03, coding conventions v7).  
  _Verification commands:_ `vp test resources/js/tests/v8/components/forms/basic/LocationPicker.test.ts resources/js/tests/v7/components/forms/basic/LocationPicker.test.ts` (the failed-build test passed before and after the rewrite, as intended for a refactor)
- [x] T-131-39 – Knowledge map and ADR-131-01 match FR-131-01/02/04/05/09/10 (done with the spec update).  
  _Verification commands:_ review
- [x] T-131-40 – Quality gate for I10.  
  _Verification commands:_ as T-131-29
- Q-131-14 (caches a GPS change does not reach), Q-131-15 (draft kept when the v8 details arrive): answered 2026-12-20, see I11.

### I11 – Second review decisions

- [x] T-131-41 – Failing tests: `ManagedCachePhotoListingInvalidatorTest` (`PhotoPositionChanged` and `PhotoLocationDecoded` evict smart, overlapping tag and person albums, spare unrelated ones; empty ids no-op; registration); `PhotoGpsEditTest` (`PhotoPositionChanged` for move, altitude only, removal, not for an unchanged position); v8 `PhotoEdit.test.ts` (typed title kept, untouched fields refreshed) (FR-131-05, FR-131-06, FR-131-10, S-131-09, S-131-16, S-131-17).  
  _Verification commands:_ `php artisan test --filter='ManagedCachePhotoListingInvalidatorTest|PhotoGpsEditTest'`, `vp test resources/js/tests/v8/components/drawers/PhotoEdit.test.ts` (red 2026-12-20: 7 PHP, 1 Vitest)
- [x] T-131-42 – `App\Events\PhotoPositionChanged`, its registration, dispatch in `PhotoController::update()` after `afterSave()` (Q-131-14 A, FR-131-06).  
  _Verification commands:_ `php artisan test --filter=PhotoGpsEditTest`
- [x] T-131-43 – `ManagedCachePhotoListingInvalidator::handlePhotoPositionChanged()` and `handlePhotoLocationDecoded()` share `evictSmartTagAndPersonAlbums()` (Q-131-14 A, FR-131-05).  
  _Verification commands:_ `php artisan test --filter=ManagedCachePhotoListingInvalidatorTest`
- [x] T-131-44 – v8 `PhotoEdit.vue`: snapshot of the loaded values, refresh of untouched fields on a same-photo merge (Q-131-15 A, FR-131-10).  
  _Verification commands:_ `vp test resources/js/tests/v8/components/drawers/PhotoEdit.test.ts`
- [x] T-131-45 – Knowledge map (event, eviction, v8 refresh).  
  _Verification commands:_ review
- [x] T-131-46 – Quality gate for I11.  
  _Verification commands:_ as T-131-29

## Notes / TODOs

- I11 (2026-12-20): owner answered Q-131-14 A, Q-131-15 A. New tests red (7 PHP, 1 Vitest), then green. `testPhotoLocationDecodedEvictsTimelineCoarseTag` used the `highlighted` smart album as its "unrelated" cache, which Q-131-14 A now evicts on purpose: it uses an unrelated regular album instead, its other assertions unchanged. Gate: `php-cs-fixer` (6 files, 1 fixed), `vp check --fix` on the 2 changed frontend files (clean), `vp run typecheck` (pass), `make phpstan` and `php8.4 vendor/bin/phpstan analyse` (no errors), `vp test resources/js/tests` (140 files, 1008 passed). PHP on the scratch SQLite DB, I10 list plus `ManagedCacheAlbumListingInvalidatorTest|AlbumTagPersonSavedEventTest|PhotoBucketsV3Test|PhotoDeleteFanOutTest`: 271 passed, 3 failed, the known local-timezone cases (`PhotoBucketsV3Test::testCacheInvalidatedOnAlbumPhotoSortingChange`, two `ImageProcessing\PhotoEditTest`), 42/42 with `TIMEZONE=UTC`.

- I10 (2026-12-20): second CodeRabbit review on 036493cef. New tests red (10: 6 `fillFromFile` cases, 2 `PhotoGpsEditTest`, 2 `VideoDataTest` on `train.mov`, which carries GPS; ffmpeg present locally), then green. The stale-name race is simulated by a `Photo::saving` listener writing the old name before the update; the concurrent edit by the `Bus::map()` decode handler moving the photo. `SetPosition::decodeLocation()` renamed `afterSave()` (one caller, `PhotoController::update()`). `VideoData` now also fills the altitude and the backup, through the same `GpsModification::fillFromFile()` as `HydrateMetadata`. Gate: `php-cs-fixer` (8 files, 0 fixed), `vp check --fix` on the 2 changed frontend files (clean), `vp run typecheck` (pass), `make phpstan` and `php8.4 vendor/bin/phpstan analyse` (no errors), `vp test resources/js/tests` (140 files, 1007 passed). PHP on the scratch SQLite DB, I8 list plus `VideoDataTest|TakeDateTest|PhotoAddTest|UploadVideoTest`: 198 passed, 2 failed, the known `ImageProcessing\PhotoEditTest` `created_at` timezone cases (5/5 with `TIMEZONE=UTC`).

- I9 (2026-12-20): owner answered Q-131-11 A, Q-131-12 B, Q-131-13 A. New tests red (2 PHP, 2 Vitest), then green. The v8 signal is the existing `PhotoState.isDetailPending` (FR-103-07), so no store changed; the `PhotoEdit.test.ts` fixture gained `size_variants` (merged by default, `pending` for a placeholder tile). Gate: `php-cs-fixer` (4 files, 0 fixed), `vp check --fix` on the 2 changed frontend files (clean), `vp run typecheck` (pass), `make phpstan` and `php8.4 vendor/bin/phpstan analyse` (no errors), `vp test resources/js/tests` (140 files, 1006 passed). PHP on the scratch SQLite DB, I8 list plus `ConfigTest|MagicLinkInitConfigTest|PlaceholderInitTest|PanZoomConfigTest|PhotoBucketsV3Test|PhotoDeleteFanOutTest`: 265 passed, 3 failed, all known local-timezone failures (`PhotoBucketsV3Test::testCacheInvalidatedOnAlbumPhotoSortingChange`, the two `ImageProcessing\PhotoEditTest` `created_at` cases), 42/42 with `TIMEZONE=UTC`.

- I8 (2026-12-20): PR #5116 review fixes. New tests red (4 PHP, 2 Vitest), then green. `php-cs-fixer` (7 files, 0 fixed), `vp check --fix` on the changed frontend files (clean), `vp run typecheck` (pass, after giving the `adaptPhotoTile.test.ts` details helper the `has_lightroom_edits` field master made required: a merge fallout), `make phpstan` and `php8.4 vendor/bin/phpstan analyse` (no errors), `vp test resources/js/tests` (140 files, 1004 passed). PHP run on a scratch SQLite DB (`database/database.sqlite` predates master's `culling_enabled` migration): `PhotoGpsEditTest|GpsCoordinateDisplayInitTest|PhotoDetailsV3Test|GeodecodeLocationJobTest|ManagedCachePhotoListingInvalidatorTest|ManagedCacheSearchListingInvalidatorTest|ManagedCacheMapListingInvalidatorTest|GpsModificationTest|PhotoGpsHydrationTest|InitialGpsBackfillTest|LangTest|PhotoEditTest|Photo360EditTest|PhotoTakenAtTest|EventServiceProviderTest|GeodecodeLocationTest|UploadWithMetadataTest|SkippedDuplicateJobTest|TakeDateTest`: 175 passed, 2 failed, both `ImageProcessing\PhotoEditTest` `created_at` +01:00 (local `TIMEZONE`, pre-existing; 5/5 with `TIMEZONE=UTC`). The synchronous-decode test swaps the job's handler with `Bus::map()`, so no geocoder request leaves the suite. No migration test added (owner preference): the backfill was run on a scratch copy instead.

- Owner sign-off on the `photos` migration (ADR-131-01) given 2026-12-13.
- 2026-12-13: local `vendor/` was behind `composer.lock` (no `laravel/mcp`, tests could not boot); synced with `composer install`, lockfile unchanged.
- I5 (2026-12-13): `gpsInput.test.ts` red (module missing) then 19/19. `location-picker-map.ts` (class `LocationPickerMap` + `createLocationPickerMap()`) got `resources/js/tests/services/location-picker-map.test.ts` (Leaflet mocked, 8 tests) written after the code: checked by removing the disabled guard, which fails the "ignores clicks and marker drags while disabled" test, then restored. While disabled the map stays pannable and zoomable (spec UI-131-02 updated). `npx vp run typecheck`, `npx vp fmt` on the new files, `npx vp check` (0 errors, the 11 warnings are in untouched files).
- I4 (2026-12-13): tests red (4, 2, 3 failures) then green; `is_gps_modified` gated like the coordinates (false in v2, absent in v3 while hidden) so the flag never tells a guest a hidden position exists. `lychee.d.ts` regenerated with `php artisan typescript:transform`, then `npx vp fmt resources/js/lychee.d.ts` (the transformer's own wrapping differs, only the three new fields remain in the diff). `node_modules` was behind `package-lock.json` (no `@videojs/html`, typecheck build failed): synced with `npm ci`, lockfile unchanged. Regression run green: `AssetMiddlewareV3Test`, `ConfigTest`, `CullingSwitchV3Test`, `QuerySearchPhotoDetailsTest`, `PanZoomConfigTest`, `PlaceholderInitTest`, `MagicLinkInitConfigTest`, `PhotoResourceCullingTest`, `PhotoEditTest`, `UploadWithMetadataTest`, `McpPhotoReadToolsTest`; `npx vp test resources/js/tests/v8/utils resources/js/tests/v8/components/drawers` 103/103; `npx vp run typecheck` and `make phpstan` clean.
- I3 (2026-12-13): `SetPosition::do()` clears `location` when latitude/longitude are dirty, `SetPosition::decodeLocation()` queues the job after the save; `PhotoSaved` condition extended. `PhotoGpsEditTest` red 7 of 31 then green 31/31. The first draft of the `PhotoSaved` test failed on its baseline: factory photos lack `title_base`/`title_index`, so the first edit always changes them; the test now runs one normalising edit before faking events. Writing T-131-12 showed `PhotoSaved` from the job would recompute album stats/size for every decoded upload: logged Q-131-10, T-131-12 held back. Owner chose A; T-131-12 done the same day: new tests red (missing event class), then green; `ManagedCacheMapListingInvalidatorTest`, `ManagedCacheAlbumListingInvalidatorTest`, `GeodecodeLocationTest`, `PhotoBucketsV3Test`, `PhotoDeleteFanOutTest` still green. Map-cache eviction itself is covered by the existing `ManagedCacheMapListingInvalidator` tests, this feature asserts the `PhotoSaved` dispatch.
- I2 (2026-12-13): `PhotoGpsEditTest` red (19 of 22; the 3 passing cover existing behaviour: no flag, 403, 401), then green 22/22. Regression run green: `PhotoEditTest`, `Photo360EditTest`, `PhotoKeysWriteTest`, `PhotoResourceCullingTest`, `TitleSplitIntegrityTest`, `PhotoTitleSyncTest`, `PhotoSortingBucketDispatchTest`, `CopyrightTest`; `make phpstan` clean.
- I1 regression run (all green): `AlbumMapHeaderTest`, `EmbedAlbumTest`, `EmbedStreamTest`, `PhotoDetailsV3Test`, `SkippedDuplicateJobTest`, `PhotoEditTest`, `UploadWithMetadataTest`, `MapListingV3Test`, `MapAlbumPointsTest`, `TakeDateTest`, `CopyrightTest`, `GeodecodeLocationTest`, `GeodecodeLocationJobTest`; `make phpstan` clean.
