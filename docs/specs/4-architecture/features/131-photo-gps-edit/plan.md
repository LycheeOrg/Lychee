# Feature Plan 131 – Photo GPS Edit

_Linked specification:_ [spec.md](spec.md)  
_Status:_ In progress  
_Last updated:_ 2026-12-20

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria

A user who may edit a photo can set, move, remove or reset its GPS position from the v7 or v8 edit form, using a map or decimal fields that stay in sync. Success: every scenario S-131-01 … 15 has a passing test; the Map page, album map header, details drawer and decoded place name all reflect an edit without a manual cache flush; requests without `is_gps_modified` behave exactly as before.

## Scope Alignment

- **In scope:** FR-131-01 … 13: `initial_*` columns and backfill, upload hydration, `PATCH /Photo` GPS fields, location re-decode, cache eviction, resource flags, `has_location` rule, init-config flag, shared map-picker service, v7 and v8 edit rows, details stars, translations.
- **Out of scope:** N1 … N7 (bulk edit, `img_direction`, place search, free-text location, writing into files, MCP tool, editing while coordinates are hidden).

## Dependencies & Interfaces

- `App\Http\Requests\Photo\EditPhotoRequest`, `App\Http\Controllers\Gallery\PhotoController::update()`.
- `App\Actions\Photo\Pipes\Shared\HydrateMetadata`, `App\Jobs\GeodecodeLocationJob`, `App\Events\PhotoSaved` and its listeners (`ManagedCacheMapListingInvalidator`, `ManagedCachePhotoListingInvalidator`).
- `App\Http\Resources\Models\Utils\PreComputedPhotoData`, `App\Actions\Photo\StructOfArrays\QueryPhotoDetails`, `App\Http\Resources\V3\PhotoDetailResource`, `App\Http\Resources\GalleryConfigs\InitConfig`.
- Frontend: `resources/js/services/photo-service.ts`, `resources/js/services/sidebar-map.ts` (pattern), `resources/js/v8/utils/adaptPhotoTile.ts`, `resources/js/stores/LycheeState.ts`, v7/v8 `drawers/PhotoEdit.vue` and `drawers/PhotoDetails.vue`.
- Existing npm `leaflet`; no new dependency (NFR-131-02).
- ADR-131-01.

## Assumptions & Risks

- **Assumptions:** `tests/Samples/mongolia.jpeg` keeps its GPS tags (46.898392, 102.768631, 1633 m). `Map::provider` stays ungated so the picker works for every editor.
- **Risks / Mitigations:**
  - Backfill `UPDATE` on large MySQL tables is slow → single statement as the `initial_taken_at` precedent; called out in ADR-131-01 and the release notes.
  - Float comparison of decimals in the modified check → compare values rounded to the column precision (`GpsModification`).
  - Two Leaflet maps in the same page (details drawer minimap uses the fixed id `leaflet_map_single_photo`) → the picker gets its own element ref, never an id.
  - Leaflet measures a zero-size container inside a modal/drawer → `invalidateSize()` on open and a `ResizeObserver`, as `sidebar-map.ts`.
  - `GeodecodeLocationJob` dispatching `PhotoSaved` triggers album stats/size/thumb recomputes, and the job also runs for every geotagged upload → raised as Q-131-10 during I3; resolved with the narrow `PhotoLocationDecoded` event.
  - `sidebar-map.ts` skips coordinates equal to 0 (truthy check) → fixed in I7 since the picker makes such positions easy to set.

## Implementation Drift Gate

Run after T-131-24. Evidence: a traceability table FR/S → test class/method in this file, the final quality-gate command outputs, and any divergence logged in `open-questions.md`. Commands: `vendor/bin/php-cs-fixer fix`, `npx vp check --fix`, `npx vp run typecheck`, the scoped `php artisan test --filter=…` list from tasks.md, `npx vp test resources/js/tests/…`, `make phpstan`.

## Increment Map

1. **I1 – Storage and hydration** (FR-131-01, FR-131-02, FR-131-07 helper)
   - _Goal:_ `initial_*` columns exist, are backfilled and written at upload; pure modified check.
   - _Steps:_ failing tests first (`GpsModificationTest` unit, hydration upload test with `mongolia.jpeg`, duplicate-resync test, backfill test); schema migration and a separate backfill migration (re-runnable, as Feature 060's backfills); `Photo` casts and phpdoc; `PhotoFactory::with_GPS_coordinates()`/`with_subGPS_coordinates()` also set `initial_*`; `HydrateMetadata` rule; `App\Services\GpsModification`.
   - _Commands:_ `php artisan test --filter=GpsModificationTest`, `php artisan test --filter=PhotoGpsHydrationTest`, `php artisan test --filter=InitialGpsBackfillTest`, `make phpstan`.
   - _Exit:_ tests green. Done 2026-12-13.
2. **I2 – Request and update()** (FR-131-03, NFR-131-01, NFR-131-04)
   - _Goal:_ `PATCH /Photo` sets, removes and resets the position.
   - _Steps:_ failing `PhotoGpsEditTest` cases S-131-01 … 06; `HasGpsEdit` contract and `GpsEdit` DTO; `EditPhotoRequest` rules and normalisation (rounding); `update()` assignment through `SetPosition`.
   - _Exit:_ done 2026-12-13.
   - _Commands:_ `php artisan test --filter=PhotoGpsEditTest`, `php artisan test --filter=PhotoEditTest`, `php artisan test --filter=Photo360EditTest`, `make phpstan`.
3. **I3 – Side effects** (FR-131-04 … 06)
   - _Goal:_ location cleared and re-decoded, caches evicted.
   - _Steps:_ failing tests S-131-07 … 09; `update()` clears `location` and queues `GeodecodeLocationJob`; `PhotoSaved` condition includes `latitude`, `longitude`, `altitude`, `location`; job dispatches `PhotoSaved` when it wrote a row.
   - _Commands:_ `php artisan test --filter=PhotoGpsEditTest`, `php artisan test --filter=GeodecodeLocationJobTest`, `php artisan test --filter=PhotoSortingBucketDispatchTest`.
   - _Exit:_ done 2026-12-13 (T-131-12 after Q-131-10 A).
4. **I4 – Resources and types** (FR-131-07 … 09)
   - _Steps:_ failing tests S-131-12, S-131-15 and init-config flag; `PreComputedPhotoData::$is_gps_modified`, `has_location` rule; `QueryPhotoDetails`/`PhotoDetailResource::$is_gps_modifieds`; `InitConfig::$is_gps_coordinate_display_enabled`; regenerate `lychee.d.ts`.
   - _Commands:_ `php artisan test --filter=PhotoGpsEditTest`, `php artisan test --filter=PhotoDetailsV3Test`, `php artisan test --filter=GpsCoordinateDisplayInitTest`, `php artisan typescript:transform` then `npx vp fmt resources/js/lychee.d.ts`, `npx vp run typecheck`, `make phpstan`.
   - _Exit:_ done 2026-12-13.
5. **I5 – Shared map picker** (FR-131-11, FR-131-12, NFR-131-02, NFR-131-03)
   - _Steps:_ failing Vitest for `resources/js/utils/gpsInput.ts` (parse, range, 6-decimal rounding, payload builder); implement; `resources/js/services/location-picker-map.ts` (Leaflet on an element, click/drag callbacks, `setMarker` (null removes), `showWorld`, `setEnabled`, `destroy`, provider from `AlbumService.getMapProvider()`); `PhotoUpdateRequest` type extended.
   - _Commands:_ `npx vp test resources/js/tests/utils/gpsInput.test.ts resources/js/tests/services/location-picker-map.test.ts`, `npx vp run typecheck`, `npx vp fmt <new files>`, `npx vp check` (not `--fix`).
   - _Exit:_ done 2026-12-13.
6. **I6a – v8 form and details** (FR-131-09 … 13, S-131-13 … 15)
   - _Steps:_ failing `PhotoEdit.test.ts` cases (payload with/without flag, hidden row, invalid blocks save) and `adaptPhotoTile` merge test; `v8/components/forms/basic/LocationPicker.vue`; Location row in `v8/components/drawers/PhotoEdit.vue`; `mergePhotoDetail()` copies `is_gps_modifieds`; star in `v8/components/drawers/PhotoDetails.vue`; `LycheeState` reads the init flag.
   - _Commands:_ `npx vp test resources/js/tests/v8`, `npx vp fmt <changed files>`, `npx vp check` (not `--fix`), `npx vp run typecheck`.
   - _Exit:_ done 2026-12-13. Also: `LocationPicker.test.ts` (map mocked); after a save the open photo takes the saved position and flag, so the details drawer shows them without a reload; the picker is keyed by photo id so switching photos rebuilds the map.
7. **I6b – v7 form and details** (FR-131-09 … 13)
   - _Steps:_ `v7/components/forms/basic/LocationPicker.vue` (PrimeVue `InputNumber`/`InputGroup`, same service); Location row in `v7/components/drawers/PhotoEdit.vue`; star in `v7/components/drawers/PhotoDetails.vue`; v7 test if a PhotoEdit test pattern exists under `resources/js/tests/v7`.
   - _Commands:_ `npx vp test resources/js/tests/v7`, `npx vp fmt <changed files>`, `npx vp check` (not `--fix`), `npx vp run typecheck`.
   - _Exit:_ done 2026-12-13. The fields are PrimeVue `InputText`, not `InputNumber`, so a comma decimal point parses as in v8. The picker behaviour moved from the v8 component into `composables/photo/useLocationPicker.ts` so both components only lay out fields, button and map (NFR-131-03); `gpsFieldsOf()` and `copySavedPosition()` joined `gpsInput.ts` for both forms. No v7 drawer test existed, so `tests/v7/components/drawers/PhotoEdit.test.ts` and `tests/v7/components/forms/basic/LocationPicker.test.ts` start that pattern.
8. **I7 – Strings, fixes, docs, gate**
   - _Steps:_ `gallery.photo.edit.set_location`, `remove_location`, `modify_location`, `set_location_info` in all 24 (field labels reuse `gallery.photo.details.latitude|longitude|altitude`; done in I6a) `lang/*/gallery.php`; `sidebar-map.ts` null checks instead of truthy; knowledge map; roadmap; full quality gate; drift gate.
   - _Commands:_ `php artisan test --filter=LangTest` (or the existing locale-completeness test), full quality gate.
9. **I8 – PR #5116 review fixes** (FR-131-01, 02, 04, 05, 10, 12; NFR-131-05; S-131-07, 09, 10, 11, 14)
   - _Goal:_ the review findings checked on 2026-12-20 that need no decision.
   - _Steps:_ failing tests first: resync keeps a removed altitude whose only backup is `initial_altitude` (`PhotoGpsHydrationTest`); a decode that finishes after the position moved or was removed writes nothing (`GeodecodeLocationJobTest`); the `PATCH` response carries the place name of a decode that ran synchronously (`PhotoGpsEditTest`, the job's handler swapped through `Bus::map()` so no request leaves the test); `formatCoordinate(1e-7)` is plain decimal text (`gpsInput.test.ts`); typing back the last picked point pans (v8 `LocationPicker.test.ts`). Then: `HydrateMetadata` guard also checks `altitude`/`initial_altitude`; `GeodecodeLocationJob` update matches the decoded latitude/longitude; `SetPosition::decodeLocation()` re-reads `location` after dispatching; `formatCoordinate()` writes fixed 8 decimals without trailing zeros; `useLocationPicker` forgets the pick once its own field update ran; backfill migration limited to rows with a position (owner review comment; verified by running the migration on a scratch SQLite DB, no new migration test).
   - _Held:_ Q-131-11 (v8 placeholder values), Q-131-12 (EXIF gate), Q-131-13 (ID-scoped Timeline details) wait for the owner.
   - _Exit:_ done 2026-12-20 (T-131-25 … 29); Q-131-11 … 13 answered the same day, carried out in I9.
10. **I9 – Review decisions** (Q-131-11 A, Q-131-12 B, Q-131-13 A; FR-131-05, FR-131-09, FR-131-10; S-131-09, S-131-13, S-131-16)
   - _Steps:_ failing tests first: `GpsCoordinateDisplayInitTest` (flag false with `display_exif_data` off); `ManagedCachePhotoListingInvalidatorTest` (`PhotoLocationDecoded` evicts the coarse Timeline tag); v8 `PhotoEdit.test.ts` (row hidden and no GPS sent while the open photo is the placeholder; once the details are merged in place, the form shows them and a title-only save keeps the edited position). Then `InitConfig` flag, `handlePhotoLocationDecoded()` coarse tag, v8 `PhotoEdit.vue` (`is_gps_shown` also needs `!photoStore.isDetailPending`; the reload watch also watches it).
   - _Commands:_ `php artisan test --filter='GpsCoordinateDisplayInitTest|ManagedCachePhotoListingInvalidatorTest|PhotoGpsEditTest'`, `vp test resources/js/tests/v8/components/drawers/PhotoEdit.test.ts`, then the I8 gate.
   - _Exit:_ done 2026-12-20 (T-131-30 … 34). No open questions remain (Q-131-01 … 13 resolved).
11. **I10 – Second review fixes** (FR-131-02, FR-131-04; S-131-07, S-131-10)
   - _Goal:_ the second PR #5116 review findings that need no decision (CodeRabbit on 036493cef, checked 2026-12-20).
   - _Steps:_ failing tests first: a decode of the old position stored between load and save is cleared (`PhotoGpsEditTest`, simulated in a `Photo::saving` listener); a read-back whose stored position moved (concurrent edit, simulated in the `Bus::map()` handler) gives no place name (`PhotoGpsEditTest`); `lychee:video_data` keeps a removed position and backs up a position it fills (`VideoDataTest`, `train.mov` carries GPS); `GpsModification::fillFromFile()` cases (`GpsModificationTest`). Then `SetPosition::decodeLocation()` becomes `afterSave()` (explicit clear by query, read-back only for the same position); `GpsModification::fillFromFile()` shared by `HydrateMetadata` and `VideoData`; `useLocationPicker` with `.then()` (v7 convention for shared modules; existing picker tests cover it, plus one for a failed map build); knowledge map and ADR-131-01 brought up to date.
   - _Held:_ Q-131-14 (caches a GPS change does not reach), Q-131-15 (draft kept when the v8 details arrive).
   - _Exit:_ done 2026-12-20 (T-131-35 … 40); Q-131-14 and Q-131-15 answered the same day, carried out in I11.
12. **I11 – Second review decisions** (Q-131-14 A, Q-131-15 A; FR-131-05, FR-131-06, FR-131-10; S-131-09, S-131-16, S-131-17)
   - _Steps:_ failing tests first: `ManagedCachePhotoListingInvalidatorTest` (`PhotoPositionChanged` and `PhotoLocationDecoded` evict every smart album, the overlapping tag album and the person album of the photo's face, not unrelated ones; empty ids no-op; `PhotoPositionChanged` reaches only this listener); `PhotoGpsEditTest` (`PhotoPositionChanged` dispatched for a move, an altitude-only change and a removal, not for an unchanged position); v8 `PhotoEdit.test.ts` (title typed before the merge kept, untouched license and GPS take the merged values). Then the event, its registration, the controller dispatch, a shared `evictSmartTagAndPersonAlbums()` in the listener, and the v8 form snapshot/refresh.
   - _Commands:_ `php artisan test --filter='ManagedCachePhotoListingInvalidatorTest|PhotoGpsEditTest|EventServiceProviderTest'`, `vp test resources/js/tests/v8/components/drawers/PhotoEdit.test.ts`, then the I8 gate.
   - _Exit:_ done 2026-12-20 (T-131-41 … 46). No open questions remain (Q-131-01 … 15 resolved).
   - _Commands:_ `php artisan test --filter='PhotoGpsEditTest|VideoDataTest|GpsModificationTest|PhotoGpsHydrationTest'`, `vp test resources/js/tests/v8/components/forms/basic/LocationPicker.test.ts resources/js/tests/v7/components/forms/basic/LocationPicker.test.ts`, then the I8 gate.
   - _Commands:_ `php artisan test --filter='PhotoGpsHydrationTest|GeodecodeLocationJobTest|PhotoGpsEditTest|InitialGpsBackfillTest'`, `vp test resources/js/tests/utils/gpsInput.test.ts resources/js/tests/v8/components/forms/basic/LocationPicker.test.ts resources/js/tests/v7/components/forms/basic/LocationPicker.test.ts`, `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <files>`, `vp check --fix <files>`, `vp run typecheck`, `make phpstan`.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-131-01 … 06 | I2 / T-131-05 … 08 | `PhotoGpsEditTest` |
| S-131-07 | I3 / T-131-09, T-131-10 | `PhotoGpsEditTest` with `Queue::fake()` |
| S-131-08 | I3 / T-131-09, T-131-11 | `PhotoGpsEditTest` with warm map cache |
| S-131-09 | I3 / T-131-09, T-131-12 | `GeodecodeLocationJobTest` |
| S-131-10 | I1 / T-131-01, T-131-04 | `PhotoGpsHydrationTest` (ImageProcessing) |
| S-131-11 | I1 / T-131-01, T-131-02 | `InitialGpsBackfillTest` (Feature_v2), runs the backfill migration as `TitleBackfillTest` |
| S-131-12 | I4 / T-131-13, T-131-14 | `PhotoGpsEditTest` |
| S-131-13 | I4, I6a, I6b / T-131-15, T-131-19, T-131-21 | `PhotoEdit.test.ts` |
| S-131-14 | I5, I6a / T-131-17, T-131-19 | `gpsInput.test.ts`, `PhotoEdit.test.ts` |
| S-131-15 | I4, I6a / T-131-13, T-131-19 | `PhotoDetailsV3Test`, `adaptPhotoTile.test.ts` |

## Analysis Gate

2026-12-13, agent self-review:

1. Specification completeness — pass: FR/NFR tables filled; Q-131-01 … 09 folded into FR/N sections; ASCII mock-up UI-131-01 … 04.
2. Open questions — pass: no `Open` rows; ADR-131-01 covers the persistence and request-contract decision and is linked from the spec and Q-131-01/05.
3. Plan alignment — pass: links to spec/tasks; dependencies match the spec.
4. Tasks coverage — pass: every FR-131-01 … 13 maps to a task (see tasks.md); tests precede implementation in each increment; validation branches (S-131-05/06) are their own task.
5. Working agreements — pass: no new dependency; helpers `GpsModification`, request normalisation and `gpsInput.ts` keep `update()` and the forms straight-line; ADRs reviewed: ADR-131-01 (new), ADR-082 `is_360` optional-field precedent, Feature 067 map caches, Feature 059 embed (excluded).
6. Tooling readiness — pass: commands listed per increment.

Owner sign-off on the migration (ADR-131-01, escalation policy): given 2026-12-13.

### Drift Gate Report — 2026-12-13

Agent self-review after T-131-24, on `feat/photo-gps-edit` at 2cd09251e plus the I7 changes.

**Traceability**

| Requirement / scenario | Evidence |
|------------------------|----------|
| FR-131-01, S-131-11 | `InitialGpsBackfillTest::testBackfillCopiesCurrentPosition`, `testBackfillKeepsExistingBackup`; factory states set `initial_*` |
| FR-131-02, S-131-10 | `PhotoGpsHydrationTest::testUploadKeepsFilePositionAsInitial`, `testResyncDoesNotRefillRemovedPosition`, `testResyncDoesNotOverwriteEditedPosition`, `testResyncFillsPhotoWithoutAnyPosition` |
| FR-131-03, S-131-01 … 04 | `PhotoGpsEditTest::testSetPosition`, `testSetPositionOnPhotoWithoutOne`, `testRangeLimitsAreAccepted`, `testValuesAreRoundedToColumnPrecision`, `testRemovePosition`, `testResetToFilePosition`, `testResetIgnoresSentValues`, `testRequestWithoutFlagLeavesGpsUnchanged` |
| S-131-05 | `PhotoGpsEditTest::testInvalidPositionIsRejected` (data provider) |
| S-131-06 | `PhotoGpsEditTest::testUserWithoutEditRightIsForbidden`, `testGuestIsUnauthorized` |
| FR-131-04, S-131-07 | `PhotoGpsEditTest::testPositionChangeQueuesDecodingWhenEnabled`, `testResetQueuesDecodingWhenEnabled`, `testPositionChangeClearsLocationWithoutDecodingWhenDisabled`, `testRemovalClearsLocationWithoutDecoding`, `testAltitudeOnlyChangeKeepsLocation`, `testRequestWithoutFlagKeepsLocation` |
| FR-131-05, S-131-09 | `GeodecodeLocationJobTest::testHandleDispatchesPhotoLocationDecodedWhenLocationWritten`, `…WhenLocationKept`, `…WhenNothingDecoded`; `ManagedCachePhotoListingInvalidatorTest::testPhotoLocationDecodedEvictsItsAlbumsAndTimelineBucket`, `testPhotoLocationDecodedWithEmptyIdsIsNoOp`, `testPhotoLocationDecodedOnlyReachesPhotoListingAndSearchCaches`; `ManagedCacheSearchListingInvalidatorTest` |
| FR-131-06, S-131-08 | `PhotoGpsEditTest::testPositionChangeDispatchesPhotoSaved`; Map eviction on `PhotoSaved` is the existing `ManagedCacheMapListingInvalidatorTest` |
| FR-131-07 | `GpsModificationTest` (9 cases); `PhotoGpsEditTest::testResponseFlagsModifiedPosition`, `testRemovedPositionIsFlaggedModified`, `testModifiedFlagIsHiddenWithTheCoordinates`; `PhotoDetailsV3Test::testGpsModifiedFlagsMatchPreComputedPhotoData` |
| FR-131-08, S-131-12 | `PhotoGpsEditTest::testHasLocationWithoutAltitude` |
| FR-131-09, S-131-13 | `GpsCoordinateDisplayInitTest` (3 cases); v7 and v8 `PhotoEdit.test.ts` "hides the row and leaves the position untouched when coordinates are not shown" |
| FR-131-10 | v7 and v8 `PhotoEdit.test.ts` (current position, disabled while unticked, reset, typed values, removal, invalid blocks save); `gpsInput.test.ts` (`buildGpsPayload`, `gpsFieldsState`) |
| FR-131-11, FR-131-12, S-131-14 | `gpsInput.test.ts` (parse, range, 6-decimal picks, longitude wrap); `location-picker-map.test.ts` (8 cases); v7 and v8 `LocationPicker.test.ts` (pick fills fields and keeps altitude, typed coordinates move the marker, invalid ones keep it and mark the field, Remove, disabled, unmount) |
| FR-131-13, S-131-15 | `adaptPhotoTile.test.ts` "mergePhotoDetail GPS flag"; v7 and v8 `PhotoEdit.test.ts` "shows the saved position in the open photo"; `sidebar-map.test.ts` (0° positions); the star itself is template-only (one `v-if` per drawer) |
| NFR-131-01 | `PhotoGpsEditTest::testRequestWithoutFlagLeavesGpsUnchanged`, `testRequestWithoutFlagKeepsLocation`; `PhotoEditTest`, `Photo360EditTest` green |
| NFR-131-02 | `package.json` and `package-lock.json` unchanged on the branch |
| NFR-131-03 | `utils/gpsInput.ts` (pure), `services/location-picker-map.ts` (Leaflet), `composables/photo/useLocationPicker.ts` (behaviour); the v7 and v8 components hold layout only |
| NFR-131-04 | `GpsModification`, `GpsEdit`, `SetPosition`, `buildGpsPayload`; `update()` and both `save()` gained no branch beyond one early return on invalid input |
| NFR-131-05 | `2026_12_13_000002_backfill_initial_gps_of_photos.php`: one `UPDATE` |
| NFR-131-06 | `LangTest`; four new keys in all 24 locales, field labels reuse `gallery.photo.details.*` |

**Quality gate (2026-12-13)**

- `vendor/bin/php-cs-fixer fix`: 0 of 3356 files fixed.
- `php artisan test --filter='PhotoGpsEditTest|GpsCoordinateDisplayInitTest|PhotoDetailsV3Test|GeodecodeLocationJobTest|ManagedCachePhotoListingInvalidatorTest|ManagedCacheSearchListingInvalidatorTest|ManagedCacheMapListingInvalidatorTest|GpsModificationTest|PhotoGpsHydrationTest|InitialGpsBackfillTest|LangTest|PhotoEditTest|Photo360EditTest|PhotoTakenAtTest|EventServiceProviderTest'`: 146 passed (1116 assertions); `--filter=QuerySearchPhotoDetailsTest`: 9 passed.
- `make phpstan`: no errors.
- `npx vp check` (not `--fix`, see the local toolchain note): 0 errors, 11 warnings, all in files this feature did not touch.
- `npx vp run typecheck`: pass.
- `npx vp test resources/js/tests`: 97 files, 732 tests passed.

**Divergences from the plan, all folded back into the spec or this plan**

- `PhotoLocationDecoded` instead of `PhotoSaved` from the job (Q-131-10 A, FR-131-05).
- The open photo takes the saved position after a save (FR-131-13, added in I6a): without it the drawer showed the old position and no star until a reload.
- The picker behaviour sits in a Vue composable shared by both components, next to the framework-agnostic service (NFR-131-03 still holds: no duplicated logic).
- v7 fields are `InputText`, not `InputNumber`, so a comma decimal point parses as in v8.
- `LocationPickerMap` has no `clearMarker`: `setMarker(null)` removes the marker.
- The v7 form now ignores a save that resolves after another photo was opened (as v8 already did).

**Manual pass findings (owner, v7, 2026-12-13), fixed with regression tests in both `LocationPicker.test.ts`:**

- Unticking and ticking "Modify location" left the map blank: the `opacity-60` class binding sat on the Leaflet container, and Vue rewrote its whole `className` on each toggle, wiping Leaflet's classes. The binding now sits on a wrapper (v7 and v8).
- The v7 Remove button was squeezed to an icon-sized box: PrimeVue treats a `Button` with an `icon` and no `label` prop as icon-only. It now takes `label`.

**Not covered by automated tests:** a manual pass in a browser (v7 and v8: pick, drag, type, remove, untick and save, star, guest with public coordinates off). No open questions remain (`open-questions.md`: Q-131-01 … 10 resolved).

## Exit Criteria

- All tasks `[x]`; quality gate green (`php-cs-fixer`, `vp check --fix`, `vp run typecheck`, scoped tests, `make phpstan`).
- `lychee.d.ts` regenerated after resource changes.
- Roadmap and knowledge map updated; drift gate report appended here.

## Follow-ups / Backlog

- Bulk "set location" for a selection (Q-131-07 B).
- Place-name search in the picker (Q-131-03 C).
- MCP `set_photo_location` tool.
- Optional GPS write-back through `EmbedMetadataJob` (Q-131-09 B).

## Intent Log

- 2026-12-13: owner asked how GPS is stored and for a plan to edit it like the taken date. Investigation (grep over `app/`, `resources/js/`, migrations) and Q-131-01 … 09 logged; owner answered "A" for all but Q-131-03 (A, with two-way map/field sync) and Q-131-06 (both frontends, verified against the v7 drawer). Spec, ADR-131-01, plan and tasks drafted.
- 2026-12-13: owner approved the migration ("yes"). Branch `feat/photo-gps-edit` from `master`. I1: tests written and seen red, then migrations, `Photo` casts, factory states, `App\Services\GpsModification`, `HydrateMetadata` rule; backfill split into its own migration so the test can re-run it. `composer install` to sync a stale `vendor/` with the lockfile.
- 2026-12-13: I1 committed by the owner (481ce1a0a). I2: `PhotoGpsEditTest` red then green; `GpsEdit` DTO (named for what the request carries rather than the spec's draft `HasGpsCoordinates`), `SetPosition` action taking a nullable edit so `update()` gains no branch.
- 2026-12-13: I2 committed by the owner (73ce683ec). I3: side-effect tests red then green; `PhotoSaved` from the job turned out to reach album recomputes on every decoded upload, so T-131-12 is held back as Q-131-10 and the draft kept in the session scratchpad. Owner chose Q-131-10 A: `PhotoLocationDecoded` reaching only the photo-listing and search cache invalidators; the scratchpad draft (option B) is obsolete.
- 2026-12-13: I3 committed by the owner (ed52d93df). I4: resource flags, `has_location` rule, init setting, types; `is_gps_modified` gated with the coordinates; `npm ci` to sync a stale `node_modules`.
- 2026-12-13: I4 committed by the owner (3a43c76cc). I5: `gpsInput.ts` test-first; `LocationPickerMap` with a Leaflet-mocked test written after it and mutation-checked.
- 2026-12-13: I5 committed by the owner (7c25fb8d9). I6a with T-131-22 pulled forward: the four strings in all 24 locales (a first run of `php-cs-fixer fix lang` bypassed the project finder and reformatted every lang file, so it was reverted and the strings re-applied; only plain `vendor/bin/php-cs-fixer fix` is used). Tests red first (`PhotoEdit.test.ts`, `LocationPicker.test.ts`, `adaptPhotoTile.test.ts`), then `LocationPicker.vue`, the Location row, `LycheeState` flag, `mergePhotoDetail()` and the details star.
- 2026-12-13: I6a committed by the owner (7e13975a6). I6b: picker behaviour extracted to `useLocationPicker` with the v8 tests green before and after; v7 tests red, then the v7 picker, Location row (with the stale-save guard v8 already had) and details star.
- 2026-12-13: I6b committed by the owner (2cd09251e). I7: `sidebar-map.test.ts` red on a 0°/0° position, then null checks in `useSidebarMap().load()`; full quality gate; drift gate report above.
- 2026-12-13: owner's manual v7 pass: blank map after untick/tick and squeezed Remove button. Regression tests red (v7, v8), then the map class binding moved to a wrapper and the v7 button given a `label`.
- 2026-12-20: owner answered Q-131-14 A and Q-131-15 A; I11 planned. I10 stays staged on its own so the two increments commit separately.
- 2026-12-20: I8 and I9 committed and pushed by the agent on the owner's request (2a0ae8e7c, 036493cef). Owner asked to check the PR comments again: ildyria approved, CodeRabbit re-reviewed with 8 findings, all confirmed; owner asked to fix the five without a decision (I10) and log the others (Q-131-14, Q-131-15).
- 2026-12-20: owner answered Q-131-11 A, Q-131-12 B, Q-131-13 A; spec, ADR-131-01 (context) and the log updated, I9 planned.
- 2026-12-20: master merged into the branch (conflicts in `Photo.php` phpdoc and `lang/id/gallery.php` resolved by taking master and re-adding the branch lines; the new `lang/uk/gallery.php` got the four strings in English). Owner asked to go through the PR #5116 review comments: all nine checked against the code and confirmed. Three need a decision and were logged as Q-131-11 … 13; the owner asked to fix the others, their own backfill comment included: I8.
