# Feature 144 Tasks – Fix Owner Locked Cover

_Status: Complete_  
_Last updated: 2026-12-26_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist
- [x] T-144-01 – Failing tests for owner, admin and share, guards for other users (FR-144-01, FR-144-02, S-144-01 … S-144-09, S-144-11).  
  _Intent:_ `AlbumsTest`: `testLockedAlbumShowsThumbToOwner`, `…ToAdmin`, `…ToSharedUser`, `testLockedAlbumHidesThumbFromOtherUser`; `AlbumRootV3Test`: `testLockedAlbumShowsCoverToOwner`, `…ToAdmin`, `…ToSharedUser`, `testLockedAlbumHidesCoverFromOtherUser`; `AlbumChildrenDataV3Test::testLockedChildAlbumShowsCoverToOwner`; `AlbumListV3Test::testLockedAlbumShowsCoverToOwner`; `AlbumCategoryV3Test::testTagsShowLockedCoverToOwner`.  
  _Verification commands:_  
  - `php artisan test --filter=AlbumsTest` (3 failed, 10 passed before T-144-02; the other-user guard already passes)  
  - `php artisan test --filter=AlbumRootV3Test` (2 failed, 33 passed; the share case and the other-user guard already pass)  
  - `php artisan test --filter=AlbumChildrenDataV3Test` (1 failed, 24 passed)  
  - `php artisan test --filter=AlbumListV3Test` (1 failed, 35 passed)  
  - `php artisan test --filter=AlbumCategoryV3Test` (1 failed, 20 passed)

- [x] T-144-02 – Locked only for viewers who need the password (FR-144-01, FR-144-02, NFR-144-01, S-144-01 … S-144-10).  
  _Intent:_ `ThumbAlbumResource` asks `AlbumPolicy::CAN_ACCESS`; `applyLockedCoverGate()` takes the viewer and passes owner and admins (`isOwnerOrAdmin()`, shared with `rawCoverId()`); `BuildsAlbumCategoryResource::toCategoryResource()` takes the viewer as a required parameter, and both callers pass it.  
  _Verification commands:_  
  - the five classes of T-144-01  
  - `php artisan test --filter='LockedPublicGrantsTest|LockedAlbumRightsV3Test|GetTagsTest|QuerySearchAlbumsTest|AlbumChildrenRightsV3Test|PasswordDownloadBypassTest|SearchV3CacheTest|AlbumChildrenEndpointTest|AlbumSearchTest|SharedAlbumsVisibilityTest|AlbumTest|AlbumSetCoverTest|TagAlbumSetCoverTest|AlbumListTest|GalleryPasswordTest'`  
  - `vendor/bin/php-cs-fixer fix`  
  - `make phpstan`

- [x] T-144-03 – Docs, drift gate and browser check (S-144-04, S-144-10).  
  _Intent:_ roadmap row, drift gate in the plan; throwaway instance at 390 and 1280 px as owner and as guest, before and after the fix.  
  _Verification commands:_ —

## Notes / TODOs
- None.
