# Feature Plan 124 – Tile Placeholders

_Linked specification:_ [spec.md](spec.md)  
_Linked tasks:_ [tasks.md](tasks.md)  
_Status:_ Draft  
_Last updated:_ 2026-12-02

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
On the v8 album page and the timeline, a tile scrolled into view shows a blurred placeholder before `Photos/urls` or `Photos/details` answers for it, and keeps it until its image has loaded (G1 … G4, ADR-124-01). Success:
- `GET /api/v3/Albums/{album_id}/Photos/placeholders` answers parallel `ids[]`/`placeholders[]`, whole album or by `bucket_ids[]`, sliced by `offset`/`limit` (at most 1,000), with a fixed query count (FR-124-01 … 04, NFR-124-01).
- The album and timeline stores walk the source in flat `offset`/`limit` slices of at most 1,000 photos, top-to-bottom, one request in flight, without delaying the layout (FR-124-05 … 07, NFR-124-02, NFR-124-03). _Amended 2026-12-03 (ADR-124-01): viewport-aware ordering and bucket windows were dropped; the walk slices by the source's photo count alone._
- Placeholders kept by photo id for the page's lifetime, never cleared; completed windows skipped on revisit and forgotten on `refresh()` and on a viewer change; no client HTTP cache (FR-124-04, FR-124-05).
- No request when `is_low_quality_image_placeholder_enabled` is false (FR-124-08).
- Grid and list tiles render the placeholder layer and drop it on the image's `load` (FR-124-09, UI-124-01 … 03).

## Scope Alignment
- **In scope:** the v3 tier (request, action, resource, route, controller, managed cache); the `Gallery::Init` flag; a pure window builder; a placeholder store with its queue; album page and timeline wiring; the tile placeholder layer; payload and heap measurements; knowledge map.
- **Out of scope:** v7 and v2 (N1); album tiles (N2); the photo view (N3); placeholder generation (N4); search, Flow carousel, map, frame (N5).

## Dependencies & Interfaces
- Backend: `ResolvesPhotoSource` (`resolvePhotoQuery()`, `applyBucketWindow()`, `orderByBucket()`, `resolveEffectiveSorting()`, `resolveScheme()`), `CacheKeyProvider` (`photoRatiosKey()`, `photoListingTag()`, `photoListingBucketTags()`), `ManagedCacheService::rememberIf()`, `ManagedCachePhotoListingInvalidator` (evicts the photo listing tags, so placeholder entries tagged the same way are evicted with the ratios), `InitConfig`.
- Frontend: `PhotoChildrenV3Service` (the new call bypasses axios-cache-interceptor, `cache: false`), `AlbumState.loadPhotosV3()` (buckets and ratios in one `Promise.all`), `TimelineState` (`load()`, `initialLoad(date, photoId)`, `requestBucketWindow()`, `bucketsV3`, `boundariesV3`), `PhotoGridVirtual.vue` (shared by album, timeline and search; `virtualChunks`, `useTileUrlRequests()`), `PhotoThumbVirtual.vue`, `PhotoListItemVirtual.vue`, `Thumb.vue` (`pending`), `TileUrlsState.ts` as the model for a per-id store with generation/viewer guards.
- Types: `php artisan typescript:transform` (`make gen_typescript_types`) regenerates `resources/js/lychee.d.ts` after the new resource and the `InitConfig` field.
- ADRs: ADR-124-01, ADR-102-01 (URL tier this complements), ADR-109-01 (v8 is struct-of-arrays only).

## Assumptions & Risks
- **Assumptions:**
  - The upload pipeline encodes the placeholder synchronously (`EncodePlaceholder` pipe), so the photo listing cache events that follow an upload already cover a new placeholder.
  - `SizeVariantFactory` creates `PLACEHOLDER` rows in test fixtures; their `short_path` is not real base64, which the feature tests do not need.
- **Risks / Mitigations:**
  - `lychee:encode_placeholders` (backfill) dispatches no photo listing event, so a cached answer misses backfilled placeholders until `managed_cache_ttl`. Accepted (tiles fall back to today's behaviour); note in the knowledge map.
  - On the timeline, unloaded buckets have no photo ids until their ratios window answers, so a placeholder shows with the ratios, not before. The spec goal (before `Photos/urls`/`Photos/details`) still holds. Document in I6.
  - Heap on large libraries (NFR-124-04): raw base64 strings, no `data:` prefix stored; measured in I8.
  - `offset`/`limit` must count photos without a placeholder (left join, slice, then drop the rows without one), or slices drift from `counts[]`. Covered by S-124-19.
  - Unbucketable albums have no counts in `Photos/buckets`, so their slices wait on the ratios (FR-124-06): the one exception to Q-124-08 A.
  - Thumb layering: the placeholder must sit under the image without blurring it. Plan: a separate placeholder `<img>` behind `<Thumb>` in the tile, `Thumb` transparent while pending when a placeholder exists, and `Thumb` emitting `loaded` so the tile drops the layer.

## Implementation Drift Gate
After T-124-16: map every FR/NFR/S row to code and tests (table in this plan), rerun the scoped PHP tests, the Vitest files, `make phpstan`, `php8.4 vendor/bin/phpstan`, `vp run typecheck`, and record the report and lessons here.

### Report (2026-12-02, agent)

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-124-01 | `GetPhotoPlaceholdersRequest`, `QueryPhotoPlaceholders`, `PhotoPlaceholderResource`, `routes/api_v3.php`, `PhotoChildrenController::placeholders()` | `PhotoPlaceholdersV3Test` (gates, 401/403/404, password, shape, regular/tag/person/smart/timeline, `bucket_ids[]`, slices, 422) |
| FR-124-02 | setting read in `placeholders()` before the cache | `testSettingOffAnswersEmptyWithoutReadingSizeVariants`, `testSettingOffStillChecksAccess`, `testSettingIsReadBeforeTheCache` |
| FR-124-03 | rows without placeholder dropped after the slice; unencoded rows (storage path) excluded in the join through `PlaceholderEncoder::UNENCODED_PATH_PATTERN`, shared with `lychee:encode_placeholders` | `testPhotoWithoutPlaceholderIsLeftOut`, `testSliceCountsPhotosWithoutPlaceholder`, `testUnencodedPlaceholderIsLeftOut` |
| FR-124-04 | `CacheKeyProvider::photoPlaceholdersKey()`/`photoPlaceholdersScopeDigest()`, ratios tags; client `cache: false` | `testCacheHitReadsNoSizeVariants`, `testDifferentSlicesAreDifferentCacheEntries`, `testCacheEvictedWhenAPhotoIs{Saved,Deleted}` |
| FR-124-05 | `TilePlaceholdersState`, `AlbumState.loadPhotosV3()`/`refresh()`/`startPlaceholderWalk()`, `Album.vue` unmount | `TilePlaceholdersState.test.ts`, `AlbumState.placeholders.test.ts` |
| FR-124-06 | `TilePlaceholdersState.start(source, total)` (slicing by offset, amended 2026-12-03: `placeholderWindows.ts` and `useTilePlaceholderPriority()` removed) | `TilePlaceholdersState.test.ts` (slicing), `AlbumState.placeholders.test.ts` |
| FR-124-07 | `TimelineState.startPlaceholderWalk()`, `Timeline.vue` unmount | `TimelineState.placeholders.test.ts` |
| FR-124-08 | `InitConfig`, `LycheeState`, `TilePlaceholdersState.start()` | `PlaceholderInitTest`, flag-off cases in the three store tests |
| FR-124-09 | `Thumb.vue` (`blank-while-loading`, `loaded`, `failed`), `useTilePlaceholder()`, `PhotoThumbVirtual.vue`, `PhotoListItemVirtual.vue` | `Thumb.test.ts`, `useTilePlaceholder.test.ts`, `PhotoTilePlaceholder.test.ts` |
| NFR-124-01 | one query in `QueryPhotoPlaceholders` | `testOneSizeVariantQueryWhateverThePhotoCount` |
| NFR-124-02 | walk not awaited in `loadPhotosV3()` | `AlbumState.placeholders.test.ts` "renders the photos without waiting" |
| NFR-124-03 | `limit` max 1,000, slices of 1,000 (`PLACEHOLDER_SLICE_SIZE`) | `TilePlaceholdersState.test.ts` (slicing), `testInvalidSliceParametersReturn422`; measurements below |
| NFR-124-04 | raw base64 in the store, `data:` prefix in `placeholderOf()` | `TilePlaceholdersState.test.ts`; heap measurement pending (owner) |

Divergences, all low impact, fixed or recorded here:
- Visibility is a display-index range over the rendered chunks rather than a set of bucket ids; it covers bucket groups, slices of large buckets and unbucketable albums with one rule. Spec FR-124-06 reworded.
- The store keeps the last range each grid reported (`focus`), because the walk can start after the first render (`start()` awaits `Gallery::Init`). Recorded in FR-124-06.
- The timeline falls back to `offset`/`limit` slices if its buckets were ever unbucketable; today its sort is always date-first.
- The placeholder `<img>` is decorative (`alt=""`, `aria-hidden`), where v7 gave it a translated alt.
- `refresh()` forgets only the current album's windows (as specified): after an upload into another source (root upload into Unsorted), that source's windows stay completed until reload, so new photos there show the icon. Follow-up candidate.

Checks run: `PhotoPlaceholdersV3Test` (29), `PlaceholderInitTest` (2), `PhotoRatiosV3Test` (30), `PhotoUrlsV3Test` (23), `PhotoDetailsV3Test` (22), `DateFormatsInitTest` (3), `WhiteLabelInitTest` (2), `TimelineScopedQueryTest` (5) green; `PhotoBucketsV3Test` 36/37, the failure being the known local-timezone one (`testCacheInvalidatedOnAlbumPhotoSortingChange`, green with `TIMEZONE=UTC`). Full Vitest 57 files / 400 tests, `vp run typecheck`, `vp check` on changed paths, php-cs-fixer, `make phpstan` and `php8.4 vendor/bin/phpstan` green.

Lessons: test dates built at local midnight cross year buckets in this checkout's timezone; build them at noon UTC (`noonUtc()` in `PhotoPlaceholdersV3Test`). `Spatie\LaravelData\Data::empty()` exists, so a resource cannot declare its own `empty()`.

## Increment Map

1. **I1 – v3 placeholder tier (FR-124-01 … 04, NFR-124-01)**
   - _Preconditions:_ spec ready, ADR-124-01.
   - _Steps:_ T-124-01 failing `PhotoPlaceholdersV3Test` (S-124-01 … 07, S-124-13, S-124-19, `timeline`, query count); T-124-02 `GetPhotoPlaceholdersRequest` (album, optional `bucket_ids[]` as `GetPhotoRatiosRequest`, `offset` ≥ 0, `limit` 1 … 1,000), `QueryPhotoPlaceholders` (setting off: empty, no query; left join `size_variants` type `PLACEHOLDER`; `applyBucketWindow()` when scoped; `orderByBucket()`; `offset`/`limit` on the visible photos, then rows without placeholder dropped), `PhotoPlaceholderResource` (`#[TypeScript()]`), route, `PhotoChildrenController::placeholders`; T-124-03 managed cache (`photoPlaceholdersKey()` with a scope digest over `bucket_ids[]`, `offset`, `limit`; ratios tags) with cache-hit and upload/delete eviction tests.
   - _Commands:_ `php artisan test --filter=PhotoPlaceholdersV3Test`, `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <paths>`, `make phpstan`, `php8.4 vendor/bin/phpstan`.
   - _Exit:_ tests green, PHPStan clean.
2. **I2 – `Gallery::Init` flag and client service (FR-124-08)**
   - _Steps:_ T-124-04 failing `PlaceholderInitTest` (flag follows the setting); T-124-05 `InitConfig::$is_low_quality_image_placeholder_enabled`, `LycheeState` field, `typescript:transform`, `PhotoChildrenV3Service.getPlaceholders(album_id, { bucketIds?, offset?, limit? })` without client cache.
   - _Commands:_ `php artisan test --filter=PlaceholderInitTest`, `make phpstan`, `vp run typecheck`.
3. **I3 – Window builder (FR-124-06, NFR-124-03)**
   - _Steps:_ T-124-06 failing `placeholderWindows.test.ts`; T-124-07 pure helpers in `resources/js/v8/utils/placeholderWindows.ts`: `buildPlaceholderWindows(bucket_ids, counts)` (consecutive buckets up to 1,000 photos and 300 ids; a bucket over 1,000 cut into `offset`/`limit` slices), `sliceWholeAlbum(total)` for unbucketable albums, and `orderWindows(windows, visibleBucketIds)` (visible first, then outward from the viewport, below first).
   - _Commands:_ `vp test run resources/js/v8/utils/placeholderWindows.test.ts`, `vp check --fix <paths>`, `vp run typecheck`.
4. **I4 – Placeholder store (FR-124-05, NFR-124-04)**
   - _Steps:_ T-124-08 failing `TilePlaceholdersState.test.ts`; T-124-09 `resources/js/stores/TilePlaceholdersState.ts`: `start(source, windows)`, `prioritize(bucketIds)`, one request in flight never cancelled, placeholders by photo id for the page's lifetime, completed windows remembered per source and skipped, `forget(source)` for `refresh()`, late answers of a left source stored but its walk stopped, viewer change forgets the completed windows and keeps the placeholders, failed window skipped, `placeholderOf(photoId)` builds the `data:` URL.
   - _Commands:_ `vp test run resources/js/tests/stores/TilePlaceholdersState.test.ts`, `vp check --fix <paths>`, `vp run typecheck`.
5. **I5 – Album page wiring (FR-124-05, FR-124-06, NFR-124-02)**
   - _Steps:_ T-124-10 failing Vitest (start on the `Photos/buckets` answer, not on ratios; unbucketable: slices once the ratios answer; flag off: no request; layout renders with placeholders pending; revisit skips completed windows; `refresh()` asks again); T-124-11 `AlbumState.loadPhotosV3()` starts the walk when buckets answer (ratios for unbucketable albums), `Album.vue` `refresh()` calls `forget()`; `useTilePlaceholderPriority()` in `PhotoGridVirtual.vue` reports the bucket ids of the rendered chunks (album and timeline sources only).
   - _Commands:_ `vp test run <test files>`, `vp check --fix <paths>`, `vp run typecheck`.
6. **I6 – Timeline wiring (FR-124-07)**
   - _Steps:_ T-124-12 failing Vitest; T-124-13 `TimelineState` starts the walk on its buckets answer, from the bucket of the requested date, the background walk covering the whole library.
   - _Commands:_ as I5.
7. **I7 – Tile placeholder layer (FR-124-09, UI-124-01 … 03)**
   - _Steps:_ T-124-14 failing Vitest for `PhotoThumbVirtual`/`PhotoListItemVirtual`/`Thumb` (placeholder while pending and downloading, gone on `load`, kept on error fallback, icon without placeholder, `/Asset` viewers); T-124-15 placeholder layer (blur, cover), `Thumb` `loaded` event and transparent pending state when a placeholder exists.
   - _Commands:_ as I5.
8. **I8 – Measurements, docs, drift gate (NFR-124-03, NFR-124-04)**
   - _Steps:_ T-124-16 payload of a 7,000-photo album (raw, gzip) and heap on a large timeline, recorded below (owner-assisted: needs a populated dev instance); knowledge map entry; roadmap; drift gate report.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-124-01 … 07 | I1 / T-124-01, T-124-02 | `PhotoPlaceholdersV3Test` |
| S-124-08, 09, 11 | I7 / T-124-14, T-124-15 | tile Vitest |
| S-124-10, 12 | I4, I5 / T-124-08 … 11 | store and album Vitest |
| S-124-13, 19 | I1 / T-124-01, T-124-02 | `bucket_ids[]` and `offset`/`limit` scope, 422 |
| S-124-14 … 16, 20 | I3, I5 / T-124-06 … 11 | window builder and album wiring |
| S-124-21, 22 | I4, I5 / T-124-08 … 11 | store lifetime, `refresh()` |
| S-124-17 | I2, I5 / T-124-04, T-124-05, T-124-10 | Init flag test and album Vitest |
| S-124-18 | I6 / T-124-12, T-124-13 | timeline Vitest |

## Analysis Gate
Run 2026-12-02 (agent), before implementation.

1. Specification completeness: objectives, FR-124-01 … 09, NFR-124-01 … 04 populated (pass); Q-124-01 … 08 folded into normative sections (pass); ASCII mock-up present (pass).
2. Open questions: none open (pass); ADR-124-01 covers the architectural decision and is linked from spec and open questions (pass).
3. Plan alignment: plan links spec and tasks; success criteria use the spec's IDs (pass).
4. Tasks coverage: every FR maps to a task (FR-124-01 … 04: T-124-01 … 03; FR-124-05: T-124-08 … 11; FR-124-06: T-124-06, 07, 10, 11; FR-124-07: T-124-12, 13; FR-124-08: T-124-04, 05, 10; FR-124-09: T-124-14, 15) (pass); tests precede code in every increment (pass); success, validation (422 on `bucket_ids[]`) and failure branches (401/403/404, failed window, image error) have tests queued (pass).
5. Working agreements: no new dependency; window logic and prioritization are pure helpers (pass); ADR-124-01 and ADR-102-01 reviewed (pass).
6. Tooling: commands listed per increment (pass).

Findings: none blocking. Note: measurements in I8 need an owner-provided dataset.

**Re-opened 2026-12-02** after an ambiguity review of the spec: Q-124-09 … 13 open (album-page lifetime, background order, timeline before ratios, windows over 1,000 photos, client HTTP cache). Small fixes applied directly to the spec: v8 gate and 401/403 split, unknown bucket ids, setting read before the managed cache, "visible" defined as the rendered chunks, in-flight request not cancelled, v7 blur-up look and final error state, S-124-05/07 wording, Feature 065 NG11 link. Rerun the gate and update I1 … I5 once the questions are answered.

**Rerun 2026-12-02** after Q-124-09 … 13 (all A): spec has no pending markers, I1 … I5 and tasks updated (slicing, store lifetime, `refresh()`, no client cache). Every FR maps to a task (FR-124-01 … 04: T-124-01 … 03; FR-124-05: T-124-08 … 11; FR-124-06: T-124-06, 07, 10, 11; FR-124-07: T-124-12, 13; FR-124-08: T-124-04, 05, 10; FR-124-09: T-124-14, 15). Gate passed. Local decision recorded in FR-124-06: unbucketable albums wait on the ratios before slicing (no counts in `Photos/buckets`).

## Measurements (NFR-124-03, NFR-124-04)
- 2026-12-02, synthetic: 7,000 distinct placeholders encoded like `PlaceholderEncoder` (16×16 square crop, webp q30, base64) from random crops of the 21 JPEG samples in `tests/Samples` (script kept in the session scratchpad, not committed). Base64 length: min 60, median 120, max 224. One window of 1,000 photos: 148.9 KB raw, 77.6 KB gzip. 7,000 photos: 1,041.6 KB raw, 539.0 KB gzip (79 B per photo), against 229 KB gzip for the ratios tier of a 7,000-photo album (ADR-102-01). A 100,000-photo timeline: about 7.7 MB gzip over ~100 windows.
- Pending (owner): payload on a real 7,000-photo album and heap on a large timeline (NFR-124-04).

## Exit Criteria
- All tasks `[x]`; `PhotoPlaceholdersV3Test`, `PlaceholderInitTest` and related classes (`PhotoRatiosV3Test`, `PhotoUrlsV3Test`, managed cache invalidation tests) green.
- Vitest files of I3 … I7 green; `vp check --fix` on changed paths; `vp run typecheck`.
- `make phpstan` and `php8.4 vendor/bin/phpstan` clean; php-cs-fixer applied.
- `php artisan typescript:transform` rerun after resource changes.
- Knowledge map, roadmap and drift gate report updated.

## Follow-ups / Backlog
- Search, Flow carousel, map and frame placeholders (N5).
- `lychee:encode_placeholders` could dispatch photo listing events so backfilled placeholders show before `managed_cache_ttl`.

## Intent Log
- 2026-12-02: owner asked which calls a v8 album open makes; traced `Album.vue` → stores → services. Owner proposed a dedicated whole-album placeholder endpoint; Q-124-01 … 08 logged and answered (A, B, A, B, B, B, B, A); ADR-124-01; spec; this plan. Owner asked for an ambiguity review: Q-124-09 … 13 logged and answered (all A), small fixes applied to the spec, gate rerun.
