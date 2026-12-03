# Feature 122 Tasks – Album EXIF Statistics

_Status: Complete (awaiting commit)_  
_Last updated: 2026-11-30_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist
- [x] T-122-01 – Extract the shutter, aperture and ISO label helpers of `PreformattedPhotoData` (FR-122-04).  
  _Intent:_ static `formatShutter()`, `formatAperture()`, `formatIso()` used by the constructor and by the new action; no behaviour change.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoDetailsV3Test`  
  - `make phpstan`

- [x] T-122-02 – Feature tests for the endpoint, failing (S-122-01 … S-122-14).  
  _Intent:_ `tests/Feature_v3/Photo/PhotoStatisticsV3Test.php` on its own albums and photos.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoStatisticsV3Test` (expected red: route missing)

- [x] T-122-03 – Endpoint (FR-122-01 … FR-122-06, NFR-122-01, S-122-01 … S-122-14).  
  _Intent:_ `GetPhotoStatisticsRequest`, `QueryPhotoExifCounts`, `ExifCountsResource`, `AlbumExifStatisticsResource`, `PhotoChildrenController::statistics()`, route `Albums/{album_id}/Photos/statistics` with `support:se`.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoStatisticsV3Test`  
  - `vendor/bin/php-cs-fixer fix`  
  - `make phpstan`

- [x] T-122-04 – Regenerate TypeScript types (DO-122-01, DO-122-02).  
  _Verification commands:_  
  - `php artisan typescript:transform`  
  - `vp check --fix resources/js/lychee.d.ts` (the generator's formatting differs from the committed file)

- [x] T-122-05 – Drawer test, failing (S-122-15).  
  _Intent:_ rewrite `resources/js/tests/v8/components/drawers/AlbumStatistics.test.ts` against a mocked `PhotoChildrenV3Service.getStatistics()`.  
  _Verification commands:_  
  - `vp test run resources/js/tests/v8/components/drawers/AlbumStatistics.test.ts` (expected red)

- [x] T-122-06 – v8 drawer and service call (FR-122-07, FR-122-08, N-122-02, S-122-15).  
  _Intent:_ `PhotoChildrenV3Service.getStatistics()`; drawer fetches on open, shows five tables; remove the earlier `loadPhotoDetails()` attempt.  
  _Verification commands:_  
  - `vp test run resources/js/tests/v8/components/drawers/AlbumStatistics.test.ts`  
  - `vp check --fix <changed files>`  
  - `vp run typecheck`

- [x] T-122-07 – Docs: knowledge map, roadmap, drift gate in the plan.

- [x] T-122-08 – Drawer tests for stale and out-of-order results, failing (S-122-16, S-122-17).  
  _Intent:_ PR #5032 review: reopening hides the previous results; responses of an earlier opening are ignored.  
  _Verification commands:_  
  - `vp test run resources/js/tests/v8/components/drawers/AlbumStatistics.test.ts` (expected red)

- [x] T-122-09 – Drawer clears results on each load and drops responses of earlier loads (FR-122-07, S-122-16, S-122-17).  
  _Verification commands:_  
  - `vp test run resources/js/tests/v8/components/drawers/AlbumStatistics.test.ts`  
  - `vp check --fix resources/js/v8/components/drawers/AlbumStatistics.vue resources/js/tests/v8/components/drawers/AlbumStatistics.test.ts`  
  - `vp run typecheck`

- [x] T-122-10 – Load the album without its default eager loads (NFR-122-01).  
  _Intent:_ `GetPhotoStatisticsRequest` keeps only `base_class` with its access permissions, like `AlbumFactory::findAbstractAlbumForAccessCheckOrFail()`; covers, thumb, owner and statistics are not loaded. Test: `testAlbumIsLoadedWithoutItsCovers` (no `size_variants` query).  
  _Verification commands:_  
  - `php artisan test --filter=PhotoStatisticsV3Test`  
  - `vendor/bin/php-cs-fixer fix`  
  - `make phpstan`

## Notes / TODOs
- `vp check --fix` must be scoped to the changed files: the repo-wide run rewrites `EmbedCodeDialog.vue`.
