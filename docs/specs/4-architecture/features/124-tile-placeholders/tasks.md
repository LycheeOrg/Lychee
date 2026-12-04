# Feature 124 Tasks – Tile Placeholders

_Status: Draft_  
_Last updated: 2026-12-02_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist

### I1 – v3 placeholder tier
- [x] T-124-01 – Failing `PhotoPlaceholdersV3Test` (FR-124-01, FR-124-02, FR-124-03, NFR-124-01, S-124-01 … 07, S-124-13, S-124-19).  
  _Intent:_ `tests/Feature_v3/Photo/PhotoPlaceholdersV3Test.php` (`BaseApiWithDataTest`): owner gets parallel `ids[]`/`placeholders[]` in display order; photo without placeholder left out; setting off empty with no photo query; 401/403/404; password album before/after unlock; tag, person, smart and `timeline` albums; hidden photos excluded; `bucket_ids[]` scope, unknown bucket id empty; `offset`/`limit` slice counting photos without placeholder; 422 on more than 300 ids, non-string ids, `limit` outside 1 … 1,000 or negative `offset`; v8 off 403; guest 401 vs user 403; setting read before the managed cache; query count independent of photo count.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoPlaceholdersV3Test` (expected red)

- [x] T-124-02 – Request, action, resource, route, controller (FR-124-01 … 03, NFR-124-01, S-124-01 … 07, S-124-13).  
  _Intent:_ `GetPhotoPlaceholdersRequest`, `QueryPhotoPlaceholders` (uses `ResolvesPhotoSource`), `PhotoPlaceholderResource` (`#[TypeScript()]`), `GET /Albums/{album_id}/Photos/placeholders` in `routes/api_v3.php`, `PhotoChildrenController::placeholders`.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoPlaceholdersV3Test`  
  - `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <changed php files>`  
  - `make phpstan` and `php8.4 vendor/bin/phpstan`

- [x] T-124-03 – Managed cache (FR-124-04).  
  _Intent:_ tests first (second call served from cache; upload and delete evict it; bucket-scoped entries carry fine bucket tags; different `offset`/`limit` are different entries), then `CacheKeyProvider::photoPlaceholdersKey()` and `rememberIf()` with the ratios tags.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoPlaceholdersV3Test`  
  - `php artisan test --filter=PhotoRatiosV3Test`  
  - `make phpstan`

### I2 – `Gallery::Init` flag and client service
- [x] T-124-04 – Failing `PlaceholderInitTest` (FR-124-08, S-124-17).  
  _Intent:_ `tests/Feature_v3/Gallery/PlaceholderInitTest.php`: `is_low_quality_image_placeholder_enabled` follows `low_quality_image_placeholder`.  
  _Verification commands:_  
  - `php artisan test --filter=PlaceholderInitTest` (expected red)

- [x] T-124-05 – Init field, store field, types, service (FR-124-08).  
  _Intent:_ `InitConfig` field, `LycheeState` mapping, `php artisan typescript:transform`, `PhotoChildrenV3Service.getPlaceholders(album_id, { bucketIds?, offset?, limit? })`, no client cache (`cache: false`, Q-124-13 A).  
  _Verification commands:_  
  - `php artisan test --filter=PlaceholderInitTest`  
  - `make phpstan`  
  - `vp check --fix <changed paths>` and `vp run typecheck`

### I3 – Window builder
- [x] T-124-06 – Failing `placeholderWindows.test.ts` (FR-124-06, NFR-124-03, S-124-14 … 16, S-124-20).  
  _Intent:_ consecutive buckets up to 1,000 photos and 300 ids; a bucket over 1,000 cut into `offset`/`limit` slices; unbucketable album sliced from its total; ordering: visible windows first, then outward from the viewport, below first, alternating.  
  _Verification commands:_  
  - `vp test run resources/js/v8/utils/placeholderWindows.test.ts` (expected red)

- [x] T-124-07 – `resources/js/v8/utils/placeholderWindows.ts` (FR-124-06).  
  _Verification commands:_  
  - `vp test run resources/js/v8/utils/placeholderWindows.test.ts`  
  - `vp check --fix <changed paths>` and `vp run typecheck`

### I4 – Placeholder store
- [x] T-124-08 – Failing `TilePlaceholdersState.test.ts` (FR-124-05, NFR-124-04, S-124-10, S-124-12, S-124-21).  
  _Intent:_ one request in flight, not cancelled by a reorder; late answer of a left source stored, its walk stopped; completed windows skipped on revisit; `forget(source)` re-enables them; failed window skipped, next window sent; viewer change forgets the completed windows but keeps the placeholders; `placeholderOf()` returns the `data:` URL or `undefined`.  
  _Verification commands:_  
  - `vp test run resources/js/tests/stores/TilePlaceholdersState.test.ts` (expected red)

- [x] T-124-09 – `resources/js/stores/TilePlaceholdersState.ts` (FR-124-05).  
  _Verification commands:_  
  - `vp test run resources/js/tests/stores/TilePlaceholdersState.test.ts`  
  - `vp check --fix <changed paths>` and `vp run typecheck`

### I5 – Album page wiring
- [x] T-124-10 – Failing album Vitest (FR-124-05, FR-124-06, FR-124-08, NFR-124-02, S-124-10, S-124-14 … 17, S-124-22).  
  _Intent:_ walk starts on the `Photos/buckets` answer while ratios are pending; not bucketable: slices once the ratios answer; flag off: no request; layout renders with placeholders pending; bucket brought into view jumps the queue; `refresh()` after an upload asks the album's windows again.  
  _Verification commands:_  
  - `vp test run <album test files>` (expected red)

- [x] T-124-11 – `AlbumState.loadPhotosV3()`, `Album.vue` `refresh()` → `forget()`, and `useTilePlaceholderPriority()` in `PhotoGridVirtual.vue` (FR-124-05, FR-124-06).  
  _Verification commands:_  
  - `vp test run <album test files>`  
  - `vp check --fix <changed paths>` and `vp run typecheck`

### I6 – Timeline wiring
- [x] T-124-12 – Failing timeline Vitest (FR-124-07, S-124-18).  
  _Intent:_ walk starts on the timeline's buckets answer, from the requested date's bucket; viewport windows first, then outward; background walk reaches every bucket; a tile shows its placeholder once its bucket's ratios answer.  
  _Verification commands:_  
  - `vp test run <timeline test files>` (expected red)

- [x] T-124-13 – `TimelineState` wiring (FR-124-07).  
  _Verification commands:_  
  - `vp test run <timeline test files>`  
  - `vp check --fix <changed paths>` and `vp run typecheck`

### I7 – Tile placeholder layer
- [x] T-124-14 – Failing tile Vitest (FR-124-09, S-124-08, S-124-09, S-124-11).  
  _Intent:_ grid and list tiles: blurred placeholder while pending and downloading; removed on `load`; kept during `/Asset` fallback; icon when no placeholder.  
  _Verification commands:_  
  - `vp test run <tile test files>` (expected red)

- [x] T-124-15 – Placeholder layer in `PhotoThumbVirtual.vue` and `PhotoListItemVirtual.vue`, `Thumb.vue` `loaded` event and transparent pending state (FR-124-09).  
  _Verification commands:_  
  - `vp test run <tile test files>`  
  - `vp check --fix <changed paths>` and `vp run typecheck`

### I8 – Measurements, docs, drift gate
- [x] T-124-16 – Measurements and documentation (NFR-124-03, NFR-124-04).  
  _Intent:_ payload of a 7,000-photo album (raw, gzip) and heap on a large timeline recorded in plan.md (owner-assisted); knowledge-map entry for the tier and the store; roadmap; Implementation Drift Gate report.  
  _Verification commands:_  
  - full scoped PHP tests of I1, I2 and related classes  
  - all Vitest files of I3 … I7  
  - `make phpstan`, `php8.4 vendor/bin/phpstan`, `vp run typecheck`

## Notes / TODOs
- T-124-16 partly done (2026-12-02): synthetic payload measured, knowledge map, roadmap, drift gate report written. Still open, owner-assisted: payload on a real 7,000-photo album and heap on a large timeline; manual browser check (album page, timeline, list view, secure-link viewer).
- T-124-16 closed by the owner on 2026-12-04, with [#5060](https://github.com/LycheeOrg/Lychee/pull/5060) merged on 2026-12-03; the real-album payload and timeline heap figures are not recorded in plan.md.
- Run PHP test classes one at a time (shared SQLite database).
- Pass changed paths to `vp check --fix` (whole-tree runs break both `EmbedCodeDialog.vue`).
