# Feature 129 Tasks – Album Photo Culling

_Status: Draft_  
_Last updated: 2026-12-06_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

Every PHP task also runs: `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <changed php files>` (never `lang/`), `make phpstan`, `php8.4 vendor/bin/phpstan`. Test commands one at a time (shared SQLite DB).

## Checklist

### I1 – Pivot columns and enums
- [ ] T-129-01 – `CullStatus` and `ColourLabel` enums (FR-129-02, FR-129-03).  
  _Intent:_ Unit tests for the values and `tryFrom`, then the two backed enums; `App\Constants\PhotoAlbum` gains `IS_HIGHLIGHTED`, `CULL_STATUS`, `COLOUR_LABEL`.  
  _Verification commands:_  
  - `php artisan test --filter=CullStatusTest`  
  - `php artisan test --filter=ColourLabelTest`

- [ ] T-129-02 – Migration: pivot columns and highlight copy (FR-129-01 … 04, S-129-09).  
  _Intent:_ Add `is_highlighted` (default false), `cull_status`, `colour_label` (string(8), nullable) to `photo_album`; copy `photos.is_highlighted` to every row of highlighted photos (chunked); recompute `photos.is_highlighted` as derived (raw SQL, no app classes). `down()` drops the columns.  
  _Verification commands:_  
  - run up and down on the SQLite test DB (no migration test, project rule); check S-129-09 by hand on a seeded copy  
  _Notes:_ NFR-129-03.

### I2 – `PhotoHighlightSync`
- [ ] T-129-03 – Tests for `PhotoHighlightSync::recompute()` (FR-129-09, NFR-129-02).  
  _Intent:_ Photo without rows → false; one highlighted row → true; two rows, one highlighted → true; un-highlighting the last row → false; more ids than one chunk.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoHighlightSyncTest` (red)

- [ ] T-129-04 – Implement `App\Services\PhotoHighlightSync` (FR-129-09).  
  _Intent:_ One `UPDATE photos SET is_highlighted = EXISTS(…)` per chunk of ids.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoHighlightSyncTest`

### I3 – Grant columns and setting conversion
- [ ] T-129-05 – `grants_highlight` and `grants_cull` on `access_permissions` (FR-129-07, DO-129-04).  
  _Intent:_ Migration (default false); `AccessPermission`, `APC`, `RequestAttribute`, `EffectiveAccessPermission`, `AccessPermissionResource`, `AlbumAccessPermissionResource`, `AlbumAccessPermissionListController`, `DiagnosticsController`, `GrantsAlbumRights`, `QueryRightsForAlbum`, `QueryRightsForMatchingAlbums`, `AlbumRootController` carry them where they carry `grants_move` (Feature 072 list). Existing grant tests updated.  
  _Verification commands:_  
  - `php artisan test --filter=AlbumAccessPermissionListTest`  
  - `php artisan test --filter=SharingTest`  
  - `php artisan test --filter=MoveGrantRightsV3Test`

- [ ] T-129-06 – Migration converting `photos_star_visibility` (FR-129-20, S-129-23).  
  _Intent:_ `anonymous` → `grants_highlight` on every permission; `authenticated` → user and group permissions, not public ones; `editor` → none; delete the config row. `down()` restores the config at `editor`.  
  _Verification commands:_  
  - up and down on the SQLite test DB for each of the three values, checked by hand

### I4 – Rights and policies
- [ ] T-129-07 – Policy tests for highlight and cull rights (FR-129-07, S-129-06).  
  _Intent:_ `CullingRightsTest` (BaseApiWithDataTest): owner with and without `may_edit` (without → needs a grant), admin, `grants_edit`, `grants_highlight` only, `grants_cull` only, public `grants_highlight`, no grant; cull rights on Pro and non-Pro (`requirePro()`/`resetPro()`).  
  _Verification commands:_  
  - `php artisan test --filter=CullingRightsTest` (red)

- [ ] T-129-08 – Implement policy methods, rights resources and the SQL twin (FR-129-07, FR-129-08, NFR-129-06).  
  _Intent:_ `AlbumPolicy` highlight/cull abilities on an album; `AlbumRightsResource` (v2, v3) `can_highlight`/`can_cull`; `AlbumQueryPolicy` condition "may see culling values"; parity test like `EditableConditionParityTest`.  
  _Verification commands:_  
  - `php artisan test --filter=CullingRightsTest`  
  - `php artisan test --filter=CullingVisibilityConditionParityTest`

- [ ] T-129-09 – Remove the global highlight rule (FR-129-20, NFR-129-05).  
  _Intent:_ Delete `PhotoHighlightVisibilityType`, global `AlbumPolicy::canHighlight`, `PhotoPolicy::canHighlight` (replaced by the album ability), `RootAlbumRightsResource::$can_highlight`, `InitConfig::$photos_star_visibility`, the `ConfigIntegrity` entry. Query-count test for rights on a 100-photo album. Re-grep `photo_album` writers to confirm the plan's assumption.  
  _Verification commands:_  
  - `php artisan test --filter=CullingRightsTest`  
  - `php artisan test --filter=ShareRightTest`  
  - `php artisan test --filter=AuthTest`

### I5 – Sharing and protection policy
- [ ] T-129-10 – Tests for granting (FR-129-07, S-129-22).  
  _Intent:_ `CullingGrantsSharingTest`: add, edit, propagate with both grants; public grants through the protection policy (owner only); `grants_cull = true` on non-Pro → 422, `false` OK; held-grant rules as for `grants_upload`.  
  _Verification commands:_  
  - `php artisan test --filter=CullingGrantsSharingTest` (red)

- [ ] T-129-11 – Implement the request, action and resource changes (FR-129-07).  
  _Intent:_ `AddSharingRequest`, `EditSharingRequest`, `Share`, `Propagate`, `SetAlbumProtectionPolicyRequest`, protection-policy DTO.  
  _Verification commands:_  
  - `php artisan test --filter=CullingGrantsSharingTest`  
  - `php artisan test --filter=HeldGrantTest`  
  - `php artisan test --filter=GrantsMoveSharingTest`

### I6 – Highlight per album
- [ ] T-129-12 – Tests for per-album highlight (FR-129-01, FR-129-09, FR-129-14, S-129-01, S-129-04, S-129-05, S-129-06, S-129-13).  
  _Intent:_ `PhotoHighlightPerAlbumTest`; rewrite `PhotoStarTest` cases; `McpPhotoWriteToolsTest` with `album_id`; smart/tag/person album → 422; photo not in album → 422; no right → 403; Highlighted smart album follows.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoHighlightPerAlbumTest` (red)  
  - `php artisan test --filter=PhotoStarTest`  
  - `php artisan test --filter=McpPhotoWriteToolsTest`

- [ ] T-129-13 – Implement per-album highlight (FR-129-01, FR-129-06, FR-129-14, NFR-129-04).  
  _Intent:_ `SetPhotosHighlightedRequest` (`album_id`, regular album containing every photo, album ability); `SetHighlighted` writes the row, recomputes that row's bucket key, calls `PhotoHighlightSync`; `PhotoHighlightToggled` carries the album id; listeners evict the album listing, Highlighted smart album and search; `SetPhotoHighlightedTool` schema.  
  _Verification commands:_ as T-129-12, plus `php artisan test --filter=PhotoSortingBucketDispatchTest`

### I7 – Linking write paths
- [ ] T-129-14 – Move, copy and merge carry the values (FR-129-10, NFR-129-02, S-129-12).  
  _Intent:_ `CullingLinkingTest` first (move, copy with and without `from_id`, merge, merge with the photo in two origins → first origin wins, destination row already present → source wins, move to root); then `MoveOrDuplicate::do()` and `Merge::moveLinks()` read the source rows and write them; `CopyPhotosRequest` and MCP `CopyPhotosTool` accept an optional `from_id`; `PhotoHighlightSync` on touched photos.  
  _Verification commands:_  
  - `php artisan test --filter=CullingLinkingTest`  
  - `php artisan test --filter=AlbumMoveTest`

- [ ] T-129-15 – Upload paths (FR-129-09, S-129-18).  
  _Intent:_ Tests first: upload into a regular album → row with defaults; Highlighted smart album → not an upload target (rights `can_upload` false); then remove `InitParentAlbum`'s highlight branch and `InitDTO`/`ImportParam`/`StandaloneDTO`/`DuplicateDTO`/`Shared\SetHighlighted` highlight fields that no longer apply.  
  _Verification commands:_  
  - `php artisan test --filter=CullingLinkingTest`  
  - `php artisan test --filter=UploadAlbumHydrationTest`

- [ ] T-129-16 – Trash and delete keep the derived column (NFR-129-02).  
  _Intent:_ Tests: trashing from album X when the photo is highlighted only in X → `photos.is_highlighted` false; album delete likewise; then `Trash`, `Delete`, `PhotosToBeDeletedDTO` call `PhotoHighlightSync`.  
  _Verification commands:_  
  - `php artisan test --filter=CullingLinkingTest`  
  - `php artisan test --filter=TrashVisibilityTest`

### I8 – Album-scoped highlight readers
- [ ] T-129-17 – Sorting, bucket keys and covers read the album row (FR-129-05, FR-129-06, S-129-07, S-129-08).  
  _Intent:_ Update `PhotoBucketComputerTest`, `BucketSchemeTest`, `RecomputePhotoBucketsJobTest`, cover tests first (`CoverCullingTest` new); then `SortingDecorator` maps `IS_HIGHLIGHTED` to `photo_album.is_highlighted` in a regular album's own listing and cover queries only (the caller says so: `PhotoQueryPolicy` joins `photo_album` everywhere), with a smart-album sort test; `PhotoBucketComputer::ROW_COLUMNS`, `BucketKeyWriter`, `backfill`-style readers take the pivot value.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoBucketComputerTest`  
  - `php artisan test --filter=BucketSchemeTest`  
  - `php artisan test --filter=RecomputePhotoBucketsJobTest`  
  - `php artisan test --filter=CoverCullingTest`  
  - `php artisan test --filter=RecomputeAlbumStatsJobTest`

- [ ] T-129-18 – v3 listing tiers read the album row (FR-129-01, NFR-129-01).  
  _Intent:_ `PhotoRatiosV3Test`, `PhotoDetailsV3Test` expectations first; `QueryPhotoRatios` and siblings select `photo_album.is_highlighted`; query-count assertion unchanged.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoRatiosV3Test`  
  - `php artisan test --filter=PhotoDetailsV3Test`  
  - `php artisan test --filter=PhotoBucketsV3Test`

### I9 – `PhotoResource` with an album
- [ ] T-129-19 – `PhotoResource` values (FR-129-08, API-129-10).  
  _Intent:_ Tests: with a regular album id → the row's highlight, culling fields for allowed users on Pro; with none → derived highlight, no culling fields; no extra query for album-less producers (timeline, tag). Then the resource and its producers.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoResourceCullingTest`  
  - `php artisan test --filter=FrameTest`  
  - `php artisan test --filter=PhotoRotateTest`

### I10 – Culling endpoints
- [ ] T-129-20 – Tests for `Photo::cull` and `Photo::colourLabel` (FR-129-02, FR-129-03, FR-129-15, S-129-02, S-129-03, S-129-04, S-129-05, S-129-16).  
  _Intent:_ `PhotoCullTest`, `PhotoColourLabelTest`: set, replace, clear; invalid value → 422; non-regular album → 422; photo not in album → 422; no `can_cull` → 403; non-Pro → 402.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoCullTest` (red)  
  - `php artisan test --filter=PhotoColourLabelTest` (red)

- [ ] T-129-21 – Implement the endpoints (FR-129-02, FR-129-03, FR-129-05, NFR-129-04).  
  _Intent:_ Requests, `SetCullStatus`/`SetColourLabel` actions, routes with `support:pro`, event with `album_id` and photo ids, listing cache eviction; setting or clearing `rejected` dispatches the album's stats job.  
  _Verification commands:_ as T-129-20

### I11 – Culling in listings and covers
- [ ] T-129-22 – Ratio resource culling fields (FR-129-08, FR-129-15, FR-129-16, S-129-11, S-129-16, S-129-17).  
  _Intent:_ `PhotoRatiosCullingV3Test` first: viewer, `grants_highlight`, `grants_cull`, editor; Pro and non-Pro; values kept after losing Pro. Then `PhotoRatioResource` `cull_statuses`/`colour_labels` (`Optional`).  
  _Verification commands:_  
  - `php artisan test --filter=PhotoRatiosCullingV3Test`  
  - `php artisan test --filter=PhotoRatiosV3Test`

- [ ] T-129-23 – Automatic cover skips rejected rows on Pro (FR-129-05, S-129-20, S-129-25).  
  _Intent:_ `CoverCullingTest` cases first (skip, re-pick after reject, explicit cover kept, non-Pro may pick a reject); then `RecomputeAlbumStatsJob` and `Thumb`.  
  _Verification commands:_  
  - `php artisan test --filter=CoverCullingTest`  
  - `php artisan test --filter=ExplicitCoverTest`

### I12 – Hide-rejected setting, storage and API
- [ ] T-129-24 – Tests for the setting (FR-129-18, DO-129-06).  
  _Intent:_ `RejectedPhotosVisibilitySettingTest`: album value set, cleared to `NULL`, invalid → 422; effective value falls back to the instance config; config is level 2.  
  _Verification commands:_  
  - `php artisan test --filter=RejectedPhotosVisibilitySettingTest` (red)

- [ ] T-129-25 – Implement the setting (FR-129-18).  
  _Intent:_ Enum, config migration (`shown`, level 2), album column migration, album update request, `AlbumConfig` (effective value) and `EditableBaseAlbumResource` (album value) fields, `Album::getEffectiveRejectedPhotosVisibility()`; stats job dispatch on album change and on instance change (albums with `NULL`, deduplicated `low` queue).  
  _Verification commands:_ as T-129-24

### I13 – Hide-rejected in listings and counts
- [ ] T-129-26 – Tests for hiding (FR-129-18, S-129-21, S-129-24, S-129-25).  
  _Intent:_ `RejectedPhotosVisibilityV3Test`: every listing tier (a `photo_ids`-scoped request included, S-129-27) and previous/next for a visitor, a curator, both hidden modes; the photo still in album Y, Recent and search; `num_photos`; non-Pro never hides.  
  _Verification commands:_  
  - `php artisan test --filter=RejectedPhotosVisibilityV3Test` (red)

- [ ] T-129-27 – Implement hiding (FR-129-18, NFR-129-01).  
  _Intent:_ The album-photos scope (ADR-129-03) applied by the listing sources (`ResolvesPhotoSource` and siblings) on the joined row; `RecomputeAlbumStatsJob::computeNumPhotos()` excludes hidden rejects; cull-status changes in hiding albums dispatch the stats job.  
  _Verification commands:_  
  - `php artisan test --filter=RejectedPhotosVisibilityV3Test`  
  - `php artisan test --filter=PhotoRatiosV3Test`  
  - `php artisan test --filter=RecomputeAlbumStatsJobTest`

- [ ] T-129-37 – Tests for hiding in other album views (FR-129-18, S-129-26).  
  _Intent:_ `RejectedPhotosAlbumViewsTest`: album download (`ZipController`, `ZipChunkCount`), album map header (`ResolvesMapPhotoSource` with an album), slideshow with an album (`FrameController::random`), album embed (`EmbedController::getAlbum`), RSS item linking into the album; visitor vs curator; both hidden modes; non-Pro.  
  _Verification commands:_  
  - `php artisan test --filter=RejectedPhotosAlbumViewsTest` (red)

- [ ] T-129-38 – Apply the album-photos scope to the other album views (FR-129-18, S-129-26).  
  _Intent:_ The same scope in the five sources; RSS links the photo through another album where it is visible, or leaves it out. Knowledge-map note that new album-scoped sources must use it.  
  _Verification commands:_  
  - `php artisan test --filter=RejectedPhotosAlbumViewsTest`  
  - `php artisan test --filter=ZipChunkedDownloadTest`  
  - `php artisan test --filter=FrameTest`

### I14 – Search tokens
- [ ] T-129-28 – Tests for `label:` and `cull:` (FR-129-17, S-129-19, S-129-16).  
  _Intent:_ `SearchCullingTokensTest`: editor, visitor, `grants_highlight` holder; combination with another token; invalid value → 400; non-Pro → plain text.  
  _Verification commands:_  
  - `php artisan test --filter=SearchCullingTokensTest` (red)

- [ ] T-129-29 – Implement the strategies (FR-129-17, NFR-129-06).  
  _Intent:_ `SearchModifier` cases, `ColourLabelStrategy`, `CullStatusStrategy` using the I4 SQL condition; registered in `PhotoSearch` only when `is_pro()`.  
  _Verification commands:_  
  - `php artisan test --filter=SearchCullingTokensTest`  
  - `php artisan test --filter=SearchV3ParityTest`

### I15 – v8 rights, types and highlight
- [ ] T-129-30 – v8 reads album rights (FR-129-08, FR-129-10, FR-129-20, UI-129-05).  
  _Intent:_ `php artisan typescript:transform`; `photoFlags.ts`, `contextMenu.ts`, `photoViewContextMenu.ts`, `PhotoPanel.vue`, `PhotoHeader.vue`, `PhotoThumbPanelControl.vue`, `Album.vue`/`Search.vue` `s` key, highlight service call with album id; `photo-service.ts` `copy()` sends `from_id` from an album view; read-only ⚑ outside regular albums. Vitest updates first.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/composables/contextMenus resources/js/tests/v8/components/headers`  
  - `vp check --fix <changed paths>`  
  - `vp run typecheck`

### I16 – v7 highlight toggle
- [ ] T-129-31 – v7 reads album rights and sends the album id (FR-129-10, FR-129-19, FR-129-20).  
  _Intent:_ `contextMenu.ts` (shared), `PhotoThumb.vue`, `PhotoListItem.vue`, `PhotoThumbPanelControl.vue`, Dock, header; v7 copy sends `from_id` from an album view.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/composables/contextMenus/contextMenu.test.ts`  
  - `vp check --fix <changed paths>`  
  - `vp run typecheck`

### I17 – v8 culling actions and keys
- [ ] T-129-32 – Dock, context menu, badges, keys (FR-129-12, FR-129-13, S-129-14, S-129-15).  
  _Intent:_ Vitest first (key handlers, colour toggle rule on a selection, `adaptPhotoTile` badges); then `photo-service.ts` calls, Dock buttons, context-menu entries, thumbnail dot/✓/dimmed ✕, keys in `Album.vue` (photo and grid; digits matched on `Digit6`…`Digit9`/`Numpad6`…`Numpad9`), keybindings help rows; Pro and right gating.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/utils/adaptPhotoTile.test.ts resources/js/tests/v8/composables/contextMenus`  
  - `vp check --fix <changed paths>`  
  - `vp run typecheck`

### I18 – v8 filters and show-rejected
- [ ] T-129-33 – Filter bar (FR-129-11, FR-129-18, S-129-10, S-129-24, UI-129-01, UI-129-02, UI-129-07).  
  _Intent:_ Vitest for `PhotosState` getters first (colour OR, cull choice, AND with rating, show-rejected rule, reset on album load); then `PhotoThumbPanelControl.vue` groups and eye toggle.  
  _Verification commands:_  
  - `vp test resources/js/tests/stores`  
  - `vp check --fix <changed paths>`  
  - `vp run typecheck`

### I19 – v8 sharing, protection policy and album drawer
- [ ] T-129-34 – Grant columns, guest grants, "Rejected photos" select (FR-129-07, FR-129-18, UI-129-06).  
  _Intent:_ `ShareLine.vue`, `BulkSharingModal.vue`, `AlbumCreateShareDialog.vue`, `Sharing.vue`, `sharing-service.ts`, protection-policy form, `AlbumProperties.vue`; edit ticks and disables both grants; cull and the select only on Pro.  
  _Verification commands:_  
  - `vp check --fix <changed paths>`  
  - `vp run typecheck`  
  - manual check in a browser (Pro and non-Pro)

### I20 – Translations
- [ ] T-129-35 – New strings in every locale.  
  _Intent:_ Keys in `lang/en` (gallery, dialogs.keybindings, sharing, album properties, settings for `rejected_photos_visibility`), English copies in every other locale; remove `photos_star_visibility` strings.  
  _Verification commands:_  
  - `php artisan test --filter=LangTest`  
  - `php artisan test --filter=ConfigTranslationKeysTest`  
  _Notes:_ never pass `lang/` files to php-cs-fixer.

### I21 – Documentation and gates
- [ ] T-129-36 – Knowledge map, roadmap, drift gate.  
  _Intent:_ Knowledge map entries (pivot columns, derived highlight, grants next to the Feature 072 entry, hide-rejected, search tokens); roadmap row; drift gate report in plan.md; `_current-session.md`.  
  _Verification commands:_  
  - every test class above, one at a time  
  - `make phpstan`, `php8.4 vendor/bin/phpstan`, `vp run typecheck`

## Notes / TODOs
- The face overlay is on `shift f` since #5075, so `p` is free for I17.
