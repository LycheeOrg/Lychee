# Feature 129 Tasks – Album Photo Culling

_Status: Complete, I22 and I23 included (manual checks pending, see plan drift gate)_  
_Last updated: 2026-12-06_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

Every PHP task also runs: `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <changed php files>` (never `lang/`), `make phpstan`, `php8.4 vendor/bin/phpstan`. Test commands one at a time (shared SQLite DB).

## Checklist

### I1 – Pivot columns and enums
- [x] T-129-01 – `CullStatus` and `ColourLabel` enums (FR-129-02, FR-129-03).  
  _Intent:_ Unit tests for the values and `tryFrom`, then the two backed enums; `App\Constants\PhotoAlbum` gains `IS_HIGHLIGHTED`, `CULL_STATUS`, `COLOUR_LABEL`.  
  _Verification commands:_  
  - `php artisan test --filter=CullStatusTest`  
  - `php artisan test --filter=ColourLabelTest`

- [x] T-129-02 – Migration: pivot columns and highlight copy (FR-129-01 … 04, S-129-09).  
  _Intent:_ Add `is_highlighted` (default false), `cull_status`, `colour_label` (string(8), nullable) to `photo_album`; copy `photos.is_highlighted` to every row of highlighted photos (chunked); recompute `photos.is_highlighted` as derived (raw SQL, no app classes). `down()` drops the columns.  
  _Verification commands:_  
  - run up and down on the SQLite test DB (no migration test, project rule); check S-129-09 by hand on a seeded copy  
  _Notes:_ NFR-129-03.

### I2 – `PhotoHighlightSync`
- [x] T-129-03 – Tests for `PhotoHighlightSync::recompute()` (FR-129-09, NFR-129-02).  
  _Intent:_ Photo without rows → false; one highlighted row → true; two rows, one highlighted → true; un-highlighting the last row → false; more ids than one chunk.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoHighlightSyncTest` (red)

- [x] T-129-04 – Implement `App\Services\PhotoHighlightSync` (FR-129-09).  
  _Intent:_ One `UPDATE photos SET is_highlighted = EXISTS(…)` per chunk of ids.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoHighlightSyncTest`

### I3 – Grant columns and setting conversion
- [x] T-129-05 – `grants_highlight` and `grants_cull` on `access_permissions` (FR-129-07, DO-129-04).  
  _Intent:_ Migration (default false); `AccessPermission`, `APC`, `RequestAttribute`, `EffectiveAccessPermission`, `AccessPermissionResource`, `AlbumAccessPermissionResource`, `AlbumAccessPermissionListController`, `DiagnosticsController`, `GrantsAlbumRights`, `QueryRightsForAlbum`, `QueryRightsForMatchingAlbums`, `AlbumRootController` carry them where they carry `grants_move` (Feature 072 list). Existing grant tests updated.  
  _Verification commands:_  
  - `php artisan test --filter=AlbumAccessPermissionListTest`  
  - `php artisan test --filter=SharingTest`  
  - `php artisan test --filter=MoveGrantRightsV3Test`

- [x] T-129-06 – Migration converting `photos_star_visibility` (FR-129-20, S-129-23).  
  _Intent:_ `anonymous` → `grants_highlight` on every permission; `authenticated` → user and group permissions, not public ones; `editor` → none; delete the config row. `down()` restores the config at `editor`.  
  _Verification commands:_  
  - up and down on the SQLite test DB for each of the three values, checked by hand

### I4 – Rights and policies
- [x] T-129-07 – Policy tests for highlight and cull rights (FR-129-07, S-129-06).  
  _Intent:_ `CullingRightsTest` (BaseApiWithDataTest): owner with and without `may_edit` (without → needs a grant; reads culling either way), `grants_highlight` holder (highlights, does not read culling values), admin, `grants_edit`, `grants_highlight` only, `grants_cull` only, public `grants_highlight`, no grant; cull rights on Pro and non-Pro (`requirePro()`/`resetPro()`).  
  _Verification commands:_  
  - `php artisan test --filter=CullingRightsTest` (red)

- [x] T-129-08 – Implement policy methods, rights resources and the SQL twin (FR-129-07, FR-129-08, NFR-129-06).  
  _Intent:_ `AlbumPolicy` highlight/cull abilities on an album (`CAN_ACCESS` required, owner needs `may_edit` to write, owner always reads); `Rights\AlbumRightsResource` `can_highlight`/`can_cull`; `AlbumQueryPolicy` condition "may access X and see its culling values"; parity test like `EditableConditionParityTest`.  
  _Verification commands:_  
  - `php artisan test --filter=CullingRightsTest`  
  - `php artisan test --filter=CullingCuratorConditionParityTest`

- [x] T-129-09 – Remove the global highlight rule (FR-129-20, NFR-129-05).  
  _Intent:_ Delete `PhotoHighlightVisibilityType`, global `AlbumPolicy::canHighlight`, `PhotoPolicy::canHighlight` (replaced by the album ability), `RootAlbumRightsResource::$can_highlight`, `InitConfig::$photos_star_visibility`, the `ConfigIntegrity` entry. Query-count test for rights on a 100-photo album. Re-grep `photo_album` writers to confirm the plan's assumption.  
  _Verification commands:_  
  - `php artisan test --filter=CullingRightsTest`  
  - `php artisan test --filter=ShareRightTest`  
  - `php artisan test --filter=AuthTest`

### I5 – Sharing and protection policy
- [x] T-129-10 – Tests for granting (FR-129-07, S-129-22).  
  _Intent:_ `CullingGrantsSharingTest`: add, edit, propagate with both grants; public grants through the protection policy (owner only); fields omitted → stored values kept (v7, non-Pro); turning `grants_cull` on non-Pro → 422, unchanged stored true accepted; giving either needs `may_edit` (`holdsEditGrants`).  
  _Verification commands:_  
  - `php artisan test --filter=CullingGrantsSharingTest` (red)

- [x] T-129-11 – Implement the request, action and resource changes (FR-129-07).  
  _Intent:_ `AddSharingRequest`, `EditSharingRequest`, `Share`, `Propagate`, `SetAlbumProtectionPolicyRequest`, protection-policy DTO.  
  _Verification commands:_  
  - `php artisan test --filter=CullingGrantsSharingTest`  
  - `php artisan test --filter=HeldGrantTest`  
  - `php artisan test --filter=GrantsMoveSharingTest`

### I6 – Highlight per album
- [x] T-129-12 – Tests for per-album highlight (FR-129-01, FR-129-09, FR-129-14, S-129-01, S-129-04, S-129-05, S-129-06, S-129-13).  
  _Intent:_ `PhotoHighlightPerAlbumTest`; rewrite `PhotoStarTest` cases; `McpPhotoWriteToolsTest` with `album_id`; smart/tag/person album → 422; photo not in album → 422; no right → 403; Highlighted smart album follows.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoHighlightPerAlbumTest` (red)  
  - `php artisan test --filter=PhotoStarTest`  
  - `php artisan test --filter=McpPhotoWriteToolsTest`

- [x] T-129-13 – Implement per-album highlight (FR-129-01, FR-129-06, FR-129-14, NFR-129-04).  
  _Intent:_ `SetPhotosHighlightedRequest` (`album_id`, regular album containing every photo, album ability incl. `CAN_ACCESS`); `SetHighlighted` writes the row, recomputes that row's bucket key, calls `PhotoHighlightSync` (returns changed ids and dispatches `PhotoHighlightToggled` for them, NFR-129-04); covers refresh through the existing listeners; `PhotoHighlightToggled` carries the album id; listeners evict the album listing, Highlighted smart album and search; `SetPhotoHighlightedTool` schema.  
  _Verification commands:_ as T-129-12, plus `php artisan test --filter=PhotoSortingBucketDispatchTest`

### I7 – Linking write paths
- [x] T-129-14 – Move, copy and merge carry the values (FR-129-10, NFR-129-02, S-129-12, S-129-28, S-129-31).  
  _Intent:_ `CullingLinkingTest` first (move, copy with and without `from_id`, merge, merge with the photo in two origins → first origin wins, destination row already present → source wins, move to root); re-upload and copy without source keep existing rows (S-129-28); copy with an inaccessible `from_id` → 403, non-curator copy or move carries the highlight only (S-129-31); merge keeps the request order; carried rows get the bucket key of the carried highlight; then `MoveOrDuplicate::do()` and `Merge::moveLinks()` read the source rows before deleting and write them; `CopyPhotosRequest` and MCP `CopyPhotosTool` accept an optional `from_id`; `PhotoHighlightSync` on touched photos.  
  _Verification commands:_  
  - `php artisan test --filter=CullingLinkingTest`  
  - `php artisan test --filter=AlbumMoveTest`

- [x] T-129-15 – Upload paths (FR-129-09, S-129-18).  
  _Intent:_ Tests first: upload into a regular album → row with defaults; duplicate re-upload or import into the same album → existing row kept (`SetParent` inserts only when missing); upload targeting the Highlighted smart album → 422, upload button hidden; then remove `InitParentAlbum`'s highlight branch and `InitDTO`/`ImportParam`/`StandaloneDTO`/`DuplicateDTO`/`Shared\SetHighlighted` highlight fields that no longer apply.  
  _Verification commands:_  
  - `php artisan test --filter=CullingLinkingTest`  
  - `php artisan test --filter=UploadAlbumHydrationTest`

- [x] T-129-16 – Trash and delete keep the derived column (NFR-129-02).  
  _Intent:_ Tests: trashing from album X when the photo is highlighted only in X → `photos.is_highlighted` false; album delete likewise; then `Trash`, `Delete`, `PhotosToBeDeletedDTO` call `PhotoHighlightSync`.  
  _Verification commands:_  
  - `php artisan test --filter=CullingLinkingTest`  
  - `php artisan test --filter=TrashVisibilityTest`

### I8 – Album-scoped highlight readers
- [x] T-129-17 – Sorting, bucket keys and covers read the album row (FR-129-05, FR-129-06, S-129-07, S-129-08).  
  _Intent:_ Update `PhotoBucketComputerTest`, `BucketSchemeTest`, `RecomputePhotoBucketsJobTest`, cover tests first (`CoverCullingTest` new); then `SortingDecorator` maps `IS_HIGHLIGHTED` to `photo_album.is_highlighted` in a regular album's own listing and cover queries only (the caller says so: `PhotoQueryPolicy` joins `photo_album` everywhere), with a smart-album sort test; `PhotoBucketComputer::ROW_COLUMNS`, `BucketKeyWriter`, `backfill`-style readers take the pivot value.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoBucketComputerTest`  
  - `php artisan test --filter=BucketSchemeTest`  
  - `php artisan test --filter=RecomputePhotoBucketsJobTest`  
  - `php artisan test --filter=CoverCullingTest`  
  - `php artisan test --filter=RecomputeAlbumStatsJobTest`  
  _Notes:_ check the cover query plan on MySQL for a large album; add `(album_id, is_highlighted)` on `photo_album` only if it scans (ADR-129-01). Not run during I8: no migrated MySQL test database here (the dev database is off limits); carried to T-129-36's MySQL check.

- [x] T-129-18 – v3 listing tiers read the album row (FR-129-01, NFR-129-01).  
  _Intent:_ `PhotoRatiosV3Test`, `PhotoDetailsV3Test` expectations first; `QueryPhotoRatios` and siblings select `photo_album.is_highlighted`; query-count assertion unchanged.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoRatiosV3Test`  
  - `php artisan test --filter=PhotoDetailsV3Test`  
  - `php artisan test --filter=PhotoBucketsV3Test`

### I9 – `PhotoResource` with an album
- [x] T-129-19 – `PhotoResource` values (FR-129-08, API-129-10).  
  _Intent:_ Tests: with a regular album id → the row's highlight, culling fields for allowed users on Pro; with none → derived highlight, no culling fields; no extra query for album-less producers (timeline, tag); v2 `Album::photos` (`PaginatedPhotosResource`) carries the row values and sorts by the album row. Then the resource and its producers.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoResourceCullingTest`  
  - `php artisan test --filter=FrameTest`  
  - `php artisan test --filter=PhotoRotateTest`

### I10 – Culling endpoints
- [x] T-129-20 – Tests for `Photo::cull` and `Photo::colourLabel` (FR-129-02, FR-129-03, FR-129-15, S-129-02, S-129-03, S-129-04, S-129-05, S-129-16).  
  _Intent:_ `PhotoCullTest`, `PhotoColourLabelTest`: set, replace, clear; invalid value → 422; non-regular album → 422; photo not in album → 422; no `can_cull` → 403; non-Pro → 402.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoCullTest` (red)  
  - `php artisan test --filter=PhotoColourLabelTest` (red)

- [x] T-129-21 – Implement the endpoints (FR-129-02, FR-129-03, FR-129-05, NFR-129-04).  
  _Intent:_ Requests (`CAN_ACCESS` and the cull ability), `SetCullStatus`/`SetColourLabel` actions, routes with `support:pro`, event with `album_id` and photo ids, album listing and search cache eviction; setting or clearing `rejected` dispatches the album's stats job.  
  _Verification commands:_ as T-129-20

### I11 – Culling in listings and covers
- [x] T-129-22 – Ratio resource culling fields (FR-129-08, FR-129-15, FR-129-16, S-129-11, S-129-16, S-129-17).  
  _Intent:_ `PhotoRatiosCullingV3Test` first: viewer, `grants_highlight`, `grants_cull`, editor; Pro and non-Pro; values kept after losing Pro. Then `PhotoRatioResource` `cull_statuses`/`colour_labels` (`Optional`).  
  _Verification commands:_  
  - `php artisan test --filter=PhotoRatiosCullingV3Test`  
  - `php artisan test --filter=PhotoRatiosV3Test`

- [x] T-129-23 – Automatic cover skips rejected rows on Pro (FR-129-05, S-129-20, S-129-25).  
  _Intent:_ `CoverCullingTest` cases first (skip, re-pick after reject, explicit cover kept, non-Pro may pick a reject); then `RecomputeAlbumStatsJob` and `Thumb`.  
  _Verification commands:_  
  - `php artisan test --filter=CoverCullingTest`  
  - `php artisan test --filter=ExplicitCoverTest`

### I12 – Hide-rejected setting, storage and API
- [x] T-129-24 – Tests for the setting (FR-129-18, DO-129-06).  
  _Intent:_ `RejectedPhotosVisibilitySettingTest`: album value set, cleared to `NULL`, omitted → kept, invalid → 422, non-null on non-Pro → 422; effective value falls back to the instance config; config is level 2; cache eviction (album and instance changes).  
  _Verification commands:_  
  - `php artisan test --filter=RejectedPhotosVisibilitySettingTest` (red)

- [x] T-129-25 – Implement the setting (FR-129-18).  
  _Intent:_ Enum, config migration (`shown`, level 2), album column migration, album update request, `AlbumConfig` (effective value) and `EditableBaseAlbumResource` (album value) fields, `Album::getEffectiveRejectedPhotosVisibility()`; stats job dispatch on album change and on instance change (albums with `NULL`, deduplicated `low` queue).  
  _Verification commands:_ as T-129-24

### I13 – Hide-rejected in listings and counts
- [x] T-129-26 – Tests for hiding (FR-129-18, S-129-21, S-129-24, S-129-25).  
  _Intent:_ `RejectedPhotosVisibilityV3Test`: every listing tier (a `photo_ids`-scoped request included, S-129-27), the v2 `Album::photos`, and previous/next for a visitor, a curator, both hidden modes; the photo still in album Y, Recent and search; `num_photos`; non-Pro never hides.  
  _Verification commands:_  
  - `php artisan test --filter=RejectedPhotosVisibilityV3Test` (red)

- [x] T-129-27 – Implement hiding (FR-129-18, NFR-129-01).  
  _Intent:_ The album-photos scope (ADR-129-03) applied by the listing sources (`ResolvesPhotoSource` and siblings) on the joined row; `RecomputeAlbumStatsJob::computeNumPhotos()` excludes hidden rejects; cull-status changes in hiding albums dispatch the stats job.  
  _Verification commands:_  
  - `php artisan test --filter=RejectedPhotosVisibilityV3Test`  
  - `php artisan test --filter=PhotoRatiosV3Test`  
  - `php artisan test --filter=RecomputeAlbumStatsJobTest`

- [x] T-129-37 – Tests for hiding in other album views (FR-129-18, S-129-26).  
  _Intent:_ `RejectedPhotosAlbumViewsTest`: Flow (v2, v3), album download (`ZipController`, `ZipChunkCount`, sub-folders), album map (`ResolvesMapPhotoSource`, v2 `PositionData`, `include_sub_albums`), Frame (`get`, `random`, sub-albums), album embed (`EmbedController::getAlbum`), shop basket add-album (`BasketService`), RSS item linking into the album; descendants judged by their own album; visitor vs curator; both hidden modes; non-Pro.  
  _Verification commands:_  
  - `php artisan test --filter=RejectedPhotosAlbumViewsTest` (red)

- [x] T-129-38 – Apply the album-photos scope to the other album views (FR-129-18, S-129-26).  
  _Intent:_ The same scope in every source of T-129-37; RSS links the photo through another album where it is visible, or leaves it out. Knowledge-map note that new album-scoped sources must use it.  
  _Verification commands:_  
  - `php artisan test --filter=RejectedPhotosAlbumViewsTest`  
  - `php artisan test --filter=ZipChunkedDownloadTest`  
  - `php artisan test --filter=FrameTest`

### I14 – Search tokens
- [x] T-129-28 – Tests for `label:` and `cull:` (FR-129-17, S-129-19, S-129-16).  
  _Intent:_ `SearchCullingTokensTest`: editor, visitor, `grants_highlight` holder (no match), curator of a locked album not unlocked; combination with another token; v2 `/Search` and album-scoped search; invalid value → 422; non-Pro → the whole token as plain text, any value.  
  _Verification commands:_  
  - `php artisan test --filter=SearchCullingTokensTest` (red)

- [x] T-129-29 – Implement the strategies (FR-129-17, NFR-129-06).  
  _Intent:_ `SearchModifier` cases, `ColourLabelStrategy`, `CullStatusStrategy` using the I4 SQL condition; `SearchTokenParser` takes the edition and returns `label:`/`cull:` tokens as plain text when not Pro.  
  _Verification commands:_  
  - `php artisan test --filter=SearchCullingTokensTest`  
  - `php artisan test --filter=SearchV3ParityTest`

### I15 – v8 rights, types and highlight
- [x] T-129-30 – v8 reads album rights (FR-129-08, FR-129-10, FR-129-20, UI-129-05).  
  _Intent:_ `php artisan typescript:transform`; `photoFlags.ts`, `contextMenu.ts`, `photoViewContextMenu.ts`, `PhotoPanel.vue`, `PhotoHeader.vue`, `PhotoThumbPanelControl.vue`, `Album.vue`/`Search.vue` `s` key, highlight service call with album id; `photo-service.ts` `copy()` sends `from_id` from an album view; read-only ⚑ outside regular albums. Vitest updates first.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/composables/contextMenus resources/js/tests/v8/components/headers`  
  - `vp check --fix <changed paths>`  
  - `vp run typecheck`

### I16 – v7 highlight toggle
- [x] T-129-31 – v7 reads album rights and sends the album id (FR-129-10, FR-129-19, FR-129-20).  
  _Intent:_ `contextMenu.ts` (shared), `PhotoThumb.vue`, `PhotoListItem.vue`, `PhotoThumbPanelControl.vue`, Dock, header; v7 copy sends `from_id` from an album view.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/composables/contextMenus/contextMenu.test.ts`  
  - `vp check --fix <changed paths>`  
  - `vp run typecheck`

### I17 – v8 culling actions and keys
- [x] T-129-32 – Dock, context menu, badges, keys (FR-129-12, FR-129-13, S-129-14, S-129-15).  
  _Intent:_ Vitest first (key handlers: `p`/`x` set, colour toggle rule on a selection; `adaptPhotoTile` badges; `canInteractPhoto` and Dock visibility for `can_highlight`/`can_cull`-only users, S-129-29); context-menu entries Pick, Reject, Clear pick/reject, Label ▸ colours and None; then `photo-service.ts` calls, Dock buttons, context-menu entries, thumbnail dot/✓/dimmed ✕, keys in `Album.vue` (photo and grid; digits matched on `Digit6`…`Digit9`/`Numpad6`…`Numpad9`), keybindings help rows; Pro and right gating.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/utils/adaptPhotoTile.test.ts resources/js/tests/v8/composables/contextMenus`  
  - `vp check --fix <changed paths>`  
  - `vp run typecheck`  
  _Notes:_ the culling rule, keys, context-menu entries and `canInteractPhoto` cases live in `resources/js/tests/v8/composables/photo/culling.test.ts` (8 cases), the tile fields in `adaptPhotoTile.test.ts`; full `vp test` 580/580. The `lang/*/{gallery,dialogs,sharing}.php` strings for I17–I19 land with this commit (T-129-35 stays open until I19 uses them all).

### I18 – v8 filters and show-rejected
- [x] T-129-33 – Filter bar (FR-129-11, FR-129-18, S-129-10, S-129-24, UI-129-01, UI-129-02, UI-129-07).  
  _Intent:_ Vitest for `PhotosState` getters first (colour OR, cull choice, AND with rating, show-rejected rule, reset on album load, unmatched filter → empty list, neighbours linked over the filtered list, ⚑ and bucket counts, S-129-30); then `PhotoThumbPanelControl.vue` groups and eye toggle.  
  _Verification commands:_  
  - `vp test resources/js/tests/stores`  
  - `vp check --fix <changed paths>`  
  - `vp run typecheck`  
  _Notes:_ `PhotosState` holds `colourFilter`, `cullFilter`, `hidesRejected` (set only by the album loader through `setPhotos`, so search, tags and the timeline never hide) and `showRejected`, all cleared by `reset()` on every album load. `isFilterActive` replaces `photoRatingFilter !== null` in `PhotoGridVirtual.vue` and `dragAndSelect.ts`, so bucket counts and empty buckets follow every filter. `relinkNeighbours()` links each photo to the nearest shown photo on each side (a hidden photo opened anyway leads back into the shown ones); filter setters, `setPhotos`/`appendPhotos`/`prependPhotos` and `useCulling` call it. The ⚑ count follows the culling rules, not the rating filter it belongs to. The store is shared with v7: a v7 curator in a `hidden_from_everyone` album does not see rejects either and has no toggle (v7 has no culling UI). Tests: `PhotosState.culling.test.ts` (17), `PhotoThumbPanelControl.test.ts` (+3); full `vp test` 600/600.

### I19 – v8 sharing, protection policy and album drawer
- [x] T-129-34 – Grant columns, guest grants, "Rejected photos" select (FR-129-07, FR-129-18, UI-129-06).  
  _Intent:_ `ShareLine.vue`, `BulkSharingModal.vue`, `AlbumCreateShareDialog.vue`, `Sharing.vue`, `sharing-service.ts`, protection-policy form, `AlbumProperties.vue`; edit ticks and disables both grants; cull and the select only on Pro.  
  _Verification commands:_  
  - `vp check --fix <changed paths>`  
  - `vp run typecheck`  
  - manual check in a browser (Pro and non-Pro)  
  _Notes:_ `resources/js/v8/composables/sharing/highlightCullGrants.ts` holds the row rule (Edit shows both ticked and locked without changing the stored values, giving either needs the sharer's edit right, `grants_cull` offered and sent on Pro only) for `ShareLine.vue`, `AlbumCreateShareDialog.vue` and `BulkSharingModal.vue`; the headers of `AlbumShare.vue` and `Sharing.vue` gain the columns (`AlbumShare.vue` also gains the Move header it lacked, so its columns line up with `ShareLine`). Guest grants in `AlbumVisibility.vue` (cull on Pro only). The drawer's "Default (value)" label needs the instance value while the album overrides it: added `EditableBaseAlbumResource.rejected_photos_visibility_default` (spec FR-129-18 and DO-129-06 updated, test in `RejectedPhotosVisibilitySettingTest`). Saving the setting updates `PhotosState.hidesRejected` without a reload. Tests: `highlightCullGrants.test.ts` (4), `AlbumProperties.test.ts` v8 (+3); full `vp test` 607/607; `make phpstan` and `php8.4 vendor/bin/phpstan` clean. Manual browser check not run in this session (no Pro instance at hand).

### I20 – Translations
- [x] T-129-35 – New strings in every locale.  
  _Intent:_ Keys in `lang/en` (gallery, dialogs.keybindings, sharing, album properties, settings for `rejected_photos_visibility`), English copies in every other locale; remove `photos_star_visibility` strings.  
  _Verification commands:_  
  - `php artisan test --filter=LangTest`  
  - `php artisan test --filter=ConfigTranslationKeysTest`  
  _Notes:_ never pass `lang/` files to php-cs-fixer. Strings landed with I17 (gallery, dialogs, sharing) and earlier increments (`all_settings`); every locale holds them (24/24), `photos_star_visibility` is gone from the tracked files (the git-ignored `lang/php_*.json` are rebuilt by the i18n plugin). All 205 lang-key literals of the frontend files changed by this feature resolve in English. `LangTest` 2/2, `ConfigTranslationKeysTest` 8/8.

### I21 – Documentation and gates
- [x] T-129-36 – Knowledge map, roadmap, drift gate.  
  _Intent:_ Manual migration run on a large MySQL copy (NFR-129-03); knowledge map entries (pivot columns, derived highlight, grants next to the Feature 072 entry, hide-rejected and the album-photos scope, search tokens); roadmap row; drift gate report in plan.md; `_current-session.md`.  
  _Verification commands:_  
  - every test class above, one at a time  
  - `make phpstan`, `php8.4 vendor/bin/phpstan`, `vp run typecheck`  
  _Notes:_ drift gate report in plan.md. Knowledge map: pivot columns and derived highlight, highlight and cull grants, Album Photo Culling pattern section; stale `highlight()` bucket dispatch removed. Gaps closed with tests: `PhotoRatiosCullingV3Test::testListingReadsThePhotoAlbumRowItAlreadyJoins` (NFR-129-01), `CullingQueryCostTest` (NFR-129-05), `photoFlags.test.ts` (FR-129-13), `toggleHighlight` in `photoActions.test.ts` (FR-129-19). Not done here: the large MySQL migration run and cover query plan (no migrated MySQL test database, the dev database is off limits) and the manual browser pass; both left to the operator.

### I22 – Instance-only hide-rejected setting (Q-129-22)
- [x] T-129-39 – Spec, ADR and open questions (FR-129-16, FR-129-18, S-129-21, S-129-24 … 26, S-129-30).  
  _Intent:_ Fold Q-129-22 A into the spec (one instance setting, no album value, `num_photos` counts rejects, no recompute for hiding), amend ADR-129-03, resolve Q-129-22.  
  _Verification commands:_  
  - `grep -n -i "override\|albums.rejected" spec.md` returns nothing about the album value

- [x] T-129-40 – Tests for the instance-only setting and the full count (FR-129-18, S-129-21, S-129-24 … 26).  
  _Intent:_ `RejectedPhotosVisibilitySettingTest`: album update ignores `rejected_photos_visibility`, `AlbumConfig` sends the config value on Pro (`shown` without), `editable` carries no hide fields, a config change dispatches no `RecomputeAlbumStatsJob`. `RejectedPhotosVisibilityV3Test`, `RejectedPhotosAlbumViewsTest`, `PhotoRatiosCullingV3Test` set the config instead of the album; `num_photos` counts the reject in every mode.  
  _Verification commands:_  
  - `php artisan test --filter=RejectedPhotosVisibilitySettingTest` (red before T-129-41)  
  - `php artisan test --filter=RejectedPhotosVisibilityV3Test`

- [x] T-129-41 – Backend: drop the album override, count rejects (FR-129-16, FR-129-18).  
  _Intent:_ Remove migration `100005`, `Album` property/cast/default/`getEffectiveRejectedPhotosVisibility()`, `RequestAttribute::REJECTED_PHOTOS_VISIBILITY_ATTRIBUTE`, `UpdateAlbumRequest` fields, `AlbumController` override and recompute, `EditableBaseAlbumResource` fields; `AlbumConfig` reads the config; `RejectedPhotosScope` without the per-album subquery; `RecomputeAlbumStatsJob::computeNumPhotos` without the reject filter; `SettingsController` flushes listings only; `SetCullStatus` comment (recompute kept for covers).  
  _Verification commands:_  
  - the four test classes of T-129-40, plus `CoverCullingTest`, `PhotoCullTest`, `CullingCuratorConditionParityTest`, one at a time  
  - `make phpstan`, `php8.4 vendor/bin/phpstan`

- [x] T-129-42 – Frontend and translations (FR-129-18).  
  _Intent:_ `php artisan typescript:transform`; drawer select, `album-service.ts` field and `PhotosState.setHidesRejected` removed; `AlbumProperties.test.ts` (v7, v8) updated; the five `gallery.album.properties.rejected_*` keys removed from every locale.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/components/forms/album resources/js/tests/v7/components/forms/album resources/js/tests/stores`  
  - `vp check --fix <changed paths>`, `vp run typecheck`  
  - `php artisan test --filter=LangTest`

- [x] T-129-43 – Knowledge map, roadmap, drift gate row (FR-129-18).  
  _Intent:_ Knowledge-map culling entry without the album override, plan drift-gate row, statuses.  
  _Notes:_ I22 verification: the four T-129-40 classes green; related classes (`PhotoCullTest`, `CoverCullingTest`, `CullingCuratorConditionParityTest`, `CullingQueryCostTest`, `CullingRightsTest`, `AlbumUpdateTest`, `UpdateSettingsTest`, `RecomputeAlbumStatsJobTest`, `AlbumSortingBucketDispatchTest`, `PhotoSortingBucketDispatchTest`, `UpdateAlbumDateScrubberTest`, `BucketSettingsV3Test`, `EventListenersTest`, `AlbumsTest`, `PhotoResourceCullingTest`) 232/233, the one failure `BucketSettingsV3Test::testAlbumGranularityChangeShowsInChildListingWithoutJob` pre-existing (passes with `TIMEZONE=UTC`); `LangTest`, `ConfigTranslationKeysTest` 10/10; Vitest drawer and store suites 60/60; `vp run typecheck` clean; `make phpstan` and `php8.4 vendor/bin/phpstan` report only the owner's uncommitted `QueryPhotoBuckets::$photo_bucket_computer` (never read). The SQLite test DB keeps the dropped `albums.rejected_photos_visibility` column from the deleted migration `100005`; unused.

### I23 – Integer cull status (Q-129-23)
- [x] T-129-44 – Spec, ADR-129-01, open questions (FR-129-02, FR-129-17, DO-129-01, DO-129-02, API-129-02, S-129-02).  
  _Intent:_ Fold Q-129-23 A into the spec, amend ADR-129-01, resolve Q-129-23.

- [x] T-129-45 – PHP tests on integer values (FR-129-02, FR-129-17, S-129-02).  
  _Intent:_ `CullStatusTest` (three int cases), `PhotoCullTest` (`-1`/`0`/`1`, null and `'picked'` refused, `0` clears), stored values in every culling test as integers, ratio and `PhotoResource` fields as integers, `cull:picked`/`cull:rejected` tokens, `cull:unflagged` refused.  
  _Verification commands:_  
  - `php artisan test --filter=CullStatusTest` and `--filter=PhotoCullTest` (red before T-129-46)

- [x] T-129-46 – Backend (FR-129-02, FR-129-17, DO-129-01, API-129-02).  
  _Intent:_ Migration `100001` (`tinyInteger` default 0); `CullStatus` int-backed; `AlbumRowValues::DEFAULTS`, `AlbumRowValues`/`AlbumPhotoRows` read integers; `QueryPhotoRatios`, `PhotoRatioResource`, `PhotoResource` non-null; `SetPhotosCullStatusRequest` required; `SetCullStatus` non-null; `CullingValueStrategy` takes a word parser; `RejectedPhotosScope` and `AlbumRowSql::excludeRejected` compare `<> -1` without `NULL` handling.  
  _Verification commands:_  
  - every culling test class, one at a time; `make phpstan`, `php8.4 vendor/bin/phpstan`

- [x] T-129-47 – Frontend (FR-129-02, FR-129-11, FR-129-12, FR-129-13).  
  _Intent:_ `php artisan typescript:transform`; named constants for the three values; `photo-service.ts`, `culling.ts`, Dock, context menu, `Album.vue` keys, `AlbumPanel.vue`, `photoFlags.ts`, `PhotosState`, `PhotoThumbPanelControl.vue`, `adaptPhotoTile.ts`; Vitest suites updated.  
  _Verification commands:_  
  - `vp test <culling suites>`, `vp check --fix <changed paths>`, `vp run typecheck`

- [x] T-129-48 – Knowledge map, drift-gate row, statuses.  
  _Notes:_ I23 verification: 16 culling test classes green (CullStatusTest 3, PhotoCullTest 6, CullingLinkingTest 13, PhotoResourceCullingTest 5, CullingQueryCostTest 2, SearchCullingTokensTest 9, PhotoRatiosCullingV3Test 5, RejectedPhotosVisibilityV3Test 8, RejectedPhotosAlbumViewsTest 7, CoverCullingTest 9, RejectedPhotosVisibilitySettingTest 5, CullingRightsTest 14, CullingCuratorConditionParityTest 9, PhotoColourLabelTest 4, PhotoHighlightPerAlbumTest 9, CullingGrantsSharingTest 10); move, merge, search, upload and MCP classes 105/105; `make phpstan` and `php8.4 vendor/bin/phpstan` clean; `vp check --fix` on the 17 changed files, `vp run typecheck` clean, full `vp test` 609/609.

### I24 – Absent grants mean false (Q-129-24)
- [x] T-129-49 – Spec, ADR-129-02, open questions (FR-129-07, S-129-22).  
  _Intent:_ Fold Q-129-24 A into the spec, amend ADR-129-02, resolve Q-129-24.

- [x] T-129-50 – PHP and Vitest tests (FR-129-07, S-129-22).  
  _Intent:_ `CullingGrantsSharingTest`: edit without the fields clears both, protection policy without the fields clears both, the non-Pro protection policy accepts a stored `grants_cull` sent back; `highlightCullGrants.test.ts`: non-Pro payload carries `grants_cull`.  
  _Verification commands:_  
  - `php artisan test --filter=CullingGrantsSharingTest` (red before T-129-51)

- [x] T-129-51 – Backend (FR-129-07).  
  _Intent:_ `AlbumProtectionPolicy` grants non-null (default false); `SetAlbumProtectionPolicyRequest` and `EditSharingRequest` read a missing field as false; `SetProtectionPolicy` assigns without fallback; `php artisan typescript:transform`.  
  _Verification commands:_  
  - `php artisan test --filter=CullingGrantsSharingTest`, `make phpstan`, `php8.4 vendor/bin/phpstan`

- [x] T-129-52 – Frontend (FR-129-07, UI-129-06).  
  _Intent:_ `highlightCullGrants.ts` payload and v8 `AlbumVisibility.vue` send `grants_cull` on every edition; service comments.  
  _Verification commands:_  
  - `vp test highlightCullGrants`, `vp check --fix <changed paths>`, `vp run typecheck`  
  _Notes:_ I24 verification: `CullingGrantsSharingTest` 11/11 (two red before T-129-51); `AlbumRecursiveNsfwTest`, `AlbumUpdateTest`, `FlowNsfwFlagTest`, `GrantsMoveSharingTest`, `HeldGrantTest`, `OverridePermissionsTest`, `ProtectionPolicyOwnershipTest`, `ShareRightTest`, `SharingTest`, `TimelineNsfwFlagTest` green; `make phpstan` and `php8.4 vendor/bin/phpstan` clean; `vp test highlightCullGrants` 4/4, `vp check --fix` on the 6 changed files, `vp run typecheck` clean. The v7 forms and the service types are unchanged: v7 still omits both grants, which now clears them.

- [x] T-129-53 – Spec, ADR-129-02, Q-129-24: both grants required (FR-129-07, S-129-22).  
  _Intent:_ Q-129-24 resolved as A (required) after B; spec, ADR and scenario updated.

- [x] T-129-54 – PHP tests (FR-129-07, S-129-22, N8).  
  _Intent:_ `CullingGrantsSharingTest`: add, edit and protection policy without either field → 422; bulk album edit keeps the stored public grants (`PatchTest`); every test payload for these endpoints carries both; `SetAlbumProtectionPolicyRequestTest` expects `required`.  
  _Verification commands:_  
  - `php artisan test --filter=CullingGrantsSharingTest` and `--filter=PatchTest` (red before T-129-55)

- [x] T-129-55 – Backend (FR-129-07, N8).  
  _Intent:_ `required` on both grants in `AddSharingRequest`, `EditSharingRequest`, `SetAlbumProtectionPolicyRequest`; `AlbumProtectionPolicy` grants as required constructor arguments; `BulkEditAlbumsAction` passes the stored public grants.  
  _Verification commands:_  
  - every test class touching these endpoints, one at a time; `make phpstan`, `php8.4 vendor/bin/phpstan`

- [x] T-129-56 – Frontend (FR-129-07).  
  _Intent:_ `CreateSharingData`, `EditSharingData`, `UpdateProtectionPolicyData` grants required; the v7 sharing and visibility forms send both false.  
  _Verification commands:_  
  - `vp check --fix <changed paths>`, `vp run typecheck`, `vp test highlightCullGrants`  
  _Notes:_ I24 (required) verification: `CullingGrantsSharingTest` 13/13 (three red before T-129-55, bulk edit among them: the DTO default had cleared the stored guest grants); `AlbumUpdateTest`, `HeldGrantTest`, `ShareRightTest`, `SharingTest`, `GrantsMoveSharingTest`, `ProtectionPolicyOwnershipTest`, `OverridePermissionsTest`, `AlbumChildrenRightsV3Test`, `AlbumRecursiveNsfwTest`, `FlowNsfwFlagTest`, `TimelineNsfwFlagTest`, `PhotoRotateTest`, `EventPropagationIntegrationTest`, `SetProtectionPolicyTest`, `SetAlbumProtectionPolicyRequestTest`, `PatchTest` green with both grants in every payload; `make phpstan` and `php8.4 vendor/bin/phpstan` clean; `vp check --fix` on the 11 changed files, `vp run typecheck` clean, `vp test highlightCullGrants` 4/4.

### I25 – Lapsed Pro clears the cull grant (Q-129-25)
- [x] T-129-57 – Spec, ADR-129-02, Q-129-25 (FR-129-07, FR-129-16, S-129-22).  
  _Intent:_ Fold Q-129-25 A into the spec, amend ADR-129-02, resolve Q-129-25.

- [x] T-129-58 – PHP and Vitest tests (FR-129-07, S-129-22).  
  _Intent:_ `CullingGrantsSharingTest`: a share or public permission with a stored `grants_cull` refuses it resent on non-Pro and clears it with false; `highlightCullGrants.test.ts`: non-Pro payload sends `grants_cull: false`.  
  _Verification commands:_  
  - `php artisan test --filter=CullingGrantsSharingTest` (red before T-129-59), `vp test highlightCullGrants`

- [x] T-129-59 – Backend and frontend (FR-129-07).  
  _Intent:_ `EditSharingRequest` always adds the Pro rule on `grants_cull`; `SetAlbumProtectionPolicyRequest` (owner's single public-permission lookup) PHPStan clean; `highlightCullGrants.payload()` and v8 `AlbumVisibility.vue` send `grants_cull: false` without Pro.  
  _Verification commands:_  
  - related test classes one at a time, `make phpstan`, `php8.4 vendor/bin/phpstan`, `vp check --fix <changed paths>`, `vp run typecheck`  
  _Notes:_ I25 verification: `CullingGrantsSharingTest` 13/13 (share edit red before), `highlightCullGrants.test.ts` 4/4 (red before); `HeldGrantTest`, `SharingTest`, `ShareRightTest`, `GrantsMoveSharingTest`, `ProtectionPolicyOwnershipTest`, `AlbumUpdateTest`, `SetAlbumProtectionPolicyRequestTest` green; `make phpstan` and `php8.4 vendor/bin/phpstan` clean; `vp check --fix` on the 3 changed files, `vp run typecheck` clean. The protection policy reads the album's public permission once, without the owner restriction: guest grants are visible to anyone who opens the album as a guest (owner, 2026-12-06).

- [x] T-129-60 – `AlbumPolicy`: edit folded into the grant check (FR-129-07, refactor).  
  _Intent:_ `editsOrHolds()` checks `canEdit` and the highlight or cull grant on the user's (groups merged) and the public permission; `canHighlight`, `canCull` (through `mayWritePerAlbumState`) and `isCurator` use it, the grant closure and `holdsCullGrant()` go. No behaviour change.  
  _Notes:_ `CullingRightsTest`, `CullingCuratorConditionParityTest`, `PhotoHighlightPerAlbumTest`, `PhotoCullTest`, `PhotoColourLabelTest`, `PhotoResourceCullingTest`, `CullingLinkingTest`, `PhotoRatiosCullingV3Test`, `RejectedPhotosVisibilityV3Test`, `RejectedPhotosAlbumViewsTest`, `CullingGrantsSharingTest`, `PhotoStarTest` green unchanged; `make phpstan` and `php8.4 vendor/bin/phpstan` clean.

- [x] T-129-61 – v8 photo view menu: highlight on the album right only (FR-129-07, FR-129-12).  
  _Intent:_ `photoViewMenu` offers Highlight on `can_highlight` alone (edit included server side) and `PhotoPanel.vue` passes the Dock's `canHighlightCurrentPhoto`, so editors outside a regular album no longer get an entry the server refuses. `photoViewContextMenu.test.ts`: editors of a regular album carry `can_highlight`, a new case for editors outside one (red before).  
  _Notes:_ `vp test photoViewContextMenu` 22/22, `vp test PhotoPanel` 24/24, `vp check --fix` on the 3 changed files, `vp run typecheck` clean. `can_edit ||` stays where it covers tag and smart albums: the highlighted flag and filter (`photoFlags.ts`, `PhotoThumbPanelControl.vue`, v7 thumbs) and photo selection (`canInteractPhoto`).

### I26 – Rejects off the cover on every edition (Q-129-26)
- [x] T-129-62 – Spec, ADR-129-03, Q-129-26 (G7, FR-129-05, FR-129-15, FR-129-16, S-129-25).  
  _Intent:_ Fold Q-129-26 A into the spec, amend ADR-129-03, resolve Q-129-26.

- [x] T-129-63 – Test (FR-129-05, S-129-25).  
  _Intent:_ `CoverCullingTest`: without Pro a stored reject is still not the cover.  
  _Verification commands:_  
  - `php artisan test --filter=CoverCullingTest` (red before T-129-64)

- [x] T-129-64 – Backend (FR-129-05).  
  _Intent:_ `Thumb::createFromQueryable` and `RecomputeAlbumStatsJob` apply `AlbumRowSql::excludeRejected` without the `is_pro()` check.  
  _Verification commands:_  
  - cover and culling test classes one at a time, `make phpstan`, `php8.4 vendor/bin/phpstan`  
  _Notes:_ I26 verification: `CoverCullingTest` 9/9 (the non-Pro case red before); `RecomputeAlbumStatsJobTest`, `CoverSelectionNsfwTest`, `DeepNestingPropagationTest`, `EventPropagationIntegrationTest`, `FulfillPreComputeTest`, `AlbumCoverSecurityTest`, `CoverDisplayPermissionTest`, `ExplicitCoverTest`, `AlbumMutationScenariosTest`, `AlbumListV3Test`, `UploadAlbumHydrationTest`, `CullingQueryCostTest`, `CullingLinkingTest`, `RejectedPhotosAlbumViewsTest`, `ThumbTest` green; `make phpstan` and `php8.4 vendor/bin/phpstan` clean. `AlbumRowSql::deciding()` keeps its `COALESCE`: the subquery is NULL when the photo has no row in the album itself (only in a descendant), not because of a nullable column.

### I27 – Cover rows decide on their own (Q-129-27)
- [x] T-129-65 – Spec, ADR-129-01, Q-129-27 (FR-129-05).  
  _Intent:_ Fold Q-129-27 A into the spec, amend ADR-129-01, resolve Q-129-27.

- [x] T-129-66 – Tests (FR-129-05).  
  _Intent:_ `CoverCullingTest`: a photo highlighted in a descendant only ranks as highlighted for X's cover; a photo rejected in X but not in a descendant may be X's cover.  
  _Verification commands:_  
  - `php artisan test --filter=CoverCullingTest` (red before T-129-67)

- [x] T-129-67 – Backend (FR-129-05).  
  _Intent:_ `AlbumRowSql::excludeRejected()` filters the joined `photo_album.cull_status`, `deciding()` goes; the covers sort with `orderAlbumPhotosBy(IS_HIGHLIGHTED, DESC)`; `SortingDecorator::orderByAlbumRowHighlight()` and its `raw`/`bindings` entry go.  
  _Verification commands:_  
  - cover and culling test classes one at a time, `make phpstan`, `php8.4 vendor/bin/phpstan`
  _Notes:_ I27 verification: `CoverCullingTest` 10/10 (two red before); `RecomputeAlbumStatsJobTest`, `CoverSelectionNsfwTest`, `DeepNestingPropagationTest`, `EventPropagationIntegrationTest`, `FulfillPreComputeTest`, `AlbumCoverSecurityTest`, `CoverDisplayPermissionTest`, `ExplicitCoverTest`, `AlbumMutationScenariosTest`, `AlbumListV3Test`, `ThumbTest`, `CullingQueryCostTest`, `CullingLinkingTest`, `PhotoHighlightPerAlbumTest` green; `make phpstan` and `php8.4 vendor/bin/phpstan` clean; knowledge map and plan FR-129-05 row updated.

- [x] T-129-68 – Cover reject filter inlined (FR-129-05, refactor).  
  _Intent:_ `Thumb::createFromQueryable()` and `RecomputeAlbumStatsJob` filter `photo_album.cull_status <> -1` directly; `app/Services/AlbumRowSql.php` deleted (owner approved 2026-12-07). No behaviour change.  
  _Notes:_ `CoverCullingTest`, `RecomputeAlbumStatsJobTest`, `CoverSelectionNsfwTest`, `ExplicitCoverTest`, `AlbumListV3Test`, `ThumbTest`, `CullingQueryCostTest`, `RejectedPhotosAlbumViewsTest` green; `make phpstan` and `php8.4 vendor/bin/phpstan` clean.

### I28 – Pro gates writing only (Q-129-28)
- [x] T-129-69 – Spec, ADR-129-03, Q-129-28 (G7, FR-129-08, 11, 13, 15 … 18, S-129-16, 17, 25, DO-129-06, API-129-04, API-129-10).  
  _Intent:_ Fold Q-129-28 A into the spec, amend ADR-129-03, resolve Q-129-28, mark Q-129-14 superseded.

- [x] T-129-70 – Tests (FR-129-08, 15 … 18, S-129-16, 17, 25).  
  _Intent:_ Without Pro: curators get `cull_status`/`colour_label` and `cull_statuses`/`colour_labels`; `canSeeCulling` holds and the SQL condition matches it; `label:`/`cull:` search; rejects are hidden as the setting says; `AlbumConfig` sends the setting; the config is level 0. `can_cull` stays false and the write endpoints stay 402.  
  _Verification commands:_  
  - `php artisan test --filter=<Class>` for `PhotoResourceCullingTest`, `PhotoRatiosCullingV3Test`, `CullingRightsTest`, `CullingCuratorConditionParityTest`, `SearchCullingTokensTest`, `RejectedPhotosVisibilityV3Test`, `RejectedPhotosVisibilitySettingTest` (red before T-129-71)

- [x] T-129-71 – Backend (FR-129-15, 17, 18).  
  _Intent:_ `AlbumPolicy::canSeeCulling` without `isPro()`, `isCurator` folded into it; `RejectedPhotosScope` without `VerifyInterface`; `AlbumConfig` without the edition check; `SearchTokenParser::parse` without `$culling_tokens`; migration `100004` at level 0, `ConfigIntegrity::PRO_FIELDS` without the key.  
  _Verification commands:_  
  - the T-129-70 classes, `CullingLinkingTest`, `ConfigIntegrityTest`, `QuerySearch*Test`, `make phpstan`, `php8.4 vendor/bin/phpstan`

- [x] T-129-72 – Frontend (FR-129-11, 13).  
  _Intent:_ `photoFlags.ts` and `PhotoThumbPanelControl.vue` read the values without `is_pro_enabled`; `culling.ts`, `contextMenu.ts`, `KeybindingsHelp.vue` and the grant dialogs keep it. Tests first: `photoFlags.test.ts` shows badges without Pro.  
  _Verification commands:_  
  - `vp test photoFlags`, `vp test culling`, `vp check --fix <paths>`, `vp run typecheck`

- [x] T-129-73 – Docs: knowledge map, plan FR-129-15/16 rows and I28.  
  _Notes:_ I28 verification: `PhotoResourceCullingTest`, `PhotoRatiosCullingV3Test`, `CullingRightsTest`, `CullingCuratorConditionParityTest`, `SearchCullingTokensTest`, `RejectedPhotosVisibilityV3Test`, `RejectedPhotosVisibilitySettingTest` green (one red case each before T-129-71); `CullingLinkingTest`, `ConfigIntegrityTest`, `RejectedPhotosAlbumViewsTest`, `PhotoCullTest`, `PhotoColourLabelTest`, `CoverCullingTest`, `CullingQueryCostTest`, `CullingGrantsSharingTest`, `SearchTokenParserTest`, `CullStatusTest`, `QuerySearchAlbumsTest`, `QuerySearchPhotoDetailsTest`, `QuerySearchPhotosTest`, `SearchPhotoSourceTest`, `SearchSortingTest`, `SearchV3CacheTest`, `AlbumSearchTest` green; `make phpstan` and `php8.4 vendor/bin/phpstan` clean; `vp test photoFlags` 3/3 and `vp test PhotoThumbPanelControl` 8/8 (red before), `vp test culling` 25/25, `vp check --fix` on the 4 changed files, `vp run typecheck` clean. Migration `100004` edited in place (level 0, not on master); on the SQLite test DB only its `down()` and `up()` were rerun (batch 29 sits under the merged batch 30, so no `--step` rollback). A database that already ran it keeps level 2 until `UPDATE configs SET level = 0 WHERE key = 'rejected_photos_visibility'`.

### I29 – Producers decide culling visibility (Q-129-29)
- [x] T-129-74 – Spec API-129-10, Q-129-29, knowledge map, plan.  
  _Intent:_ Fold Q-129-29 B into the spec and resolve it.

- [x] T-129-75 – Tests (FR-129-08, API-129-10).  
  _Intent:_ `PhotoResourceCullingTest`: a curator gets the album row's culling values from album-scoped search, the album map, Flow and `Photo::random`; `PhotoRotateTest` checks `cull_status` in the rotate response. Behaviour is unchanged, so they pass before T-129-76 and pin the refactor.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoResourceCullingTest`, `php artisan test --filter=PhotoRotateTest`

- [x] T-129-76 – Backend (API-129-10).  
  _Intent:_ `PhotoResource` takes `shows_culling` (default false); `AlbumPhotoRows::isCurator`/`checkCurator` go; `HasPrepPhotoCollection::toPhotoResources`, `PaginatedPhotosResource`, `PositionDataResource` and `ResultsResource::fromData` pass it through; `AlbumPhotosController`, `Album\PositionData`, `FlowItemResource`, `SearchController`, `PhotoController::update`/`rotate` and `FrameController::random` compute it from `CAN_SEE_CULLING`.  
  _Verification commands:_  
  - the T-129-75 classes, `CullingQueryCostTest`, `RejectedPhotosAlbumViewsTest`, `FlowTest`, `FrameTest`, `PhotoSearchTest`, `make phpstan`, `php8.4 vendor/bin/phpstan`

- [x] T-129-77 – Docs: tasks notes.  
  _Notes:_ I29 verification: `PhotoResourceCullingTest` 9/9 and `PhotoRotateTest` 5/5 (green before and after the refactor, as characterization tests should be); `CullingQueryCostTest`, `RejectedPhotosAlbumViewsTest`, `FlowTest`, `FrameTest`, `PhotoSearchTest`, `CullingLinkingTest`, `PhotoRatiosCullingV3Test`, `AlbumSearchTest`, `SearchSortingTest`, `MapTest`, `Photo360EditTest`, `PhotoEditTest`, `PhotoKeysWriteTest`, `PhotoTitleSyncTest`, `TitleSplitIntegrityTest` green (`TIMEZONE=UTC` for the edit classes); `make phpstan` and `php8.4 vendor/bin/phpstan` clean. `ResultsResource::fromData()` did not prime `AlbumPhotoRows`, so album-scoped search read one row per photo (fixed by I30).

### I30 – Producers pass the album row (Q-129-30)
- [x] T-129-78 – Spec API-129-10, Q-129-30, knowledge map, plan.  
  _Intent:_ Fold Q-129-30 A into the spec and resolve it.

- [x] T-129-79 – Test (NFR-129-05).  
  _Intent:_ `CullingQueryCostTest`: one album-scoped search reads the album rows of its 13 photos in one query.  
  _Verification commands:_  
  - `php artisan test --filter=CullingQueryCostTest` (red before T-129-80)

- [x] T-129-80 – Backend (API-129-10).  
  _Intent:_ `PhotoResource` takes `album_row`; `AlbumRowValues::of()` takes a nullable album id and returns no rows for null or a smart album; `toPhotoResources()` and `ResultsResource::fromData()` read the batch, `PhotoController::update`/`rotate` and `FrameController::random` one row; `app/Services/AlbumPhotoRows.php` and its `scoped` registration deleted (owner approved 2026-12-07).  
  _Verification commands:_  
  - `CullingQueryCostTest`, `PhotoResourceCullingTest`, `PhotoRotateTest`, `CullingLinkingTest`, the I29 classes, `make phpstan`, `php8.4 vendor/bin/phpstan`

- [x] T-129-81 – Docs: tasks notes.  
  _Notes:_ I30 verification: `CullingQueryCostTest` 3/3 (the search case red before: 13 row reads for 13 photos, cold; a warm request hid them, since the test app kept the request-scoped `AlbumPhotoRows`); `PhotoResourceCullingTest`, `PhotoRotateTest`, `CullingLinkingTest`, `PhotoHighlightPerAlbumTest`, `PhotoRatiosCullingV3Test`, `RejectedPhotosAlbumViewsTest`, `FlowTest`, `FrameTest`, `PhotoSearchTest`, `AlbumSearchTest`, `MapTest`, `SearchCullingTokensTest`, `AggregateAuthorizationTest`, `AlbumMatchingAlbumsTest`, `AlbumMergeGrantTest`, `AlbumMergeTest`, `AlbumRecursiveNsfwTest`, `DownloadTest`, `EditRightTest`, `PhotoEditTest`, `TimelineAlbumTest` green (`TIMEZONE=UTC`); `make phpstan` and `php8.4 vendor/bin/phpstan` clean. Seen, not Feature 129: album-scoped v2 search loads one album per result photo with its permissions, owner, groups and statistics (`SortingDecorator::paginate` → `HasAlbumThumb`), about five queries per photo.

### I31 – Culling visibility by setting (Q-129-31 … 34)
- [x] T-129-82 – Spec, ADR-129-01 … 03, Q-129-31 … 34, knowledge map, plan.  
  _Intent:_ Fold the four answers into FR-129-08, 10, 15 … 18, NFR-129-06, S-129-17, 19, 25, 31 … 34, DO-129-06, DO-129-08, API-129-04, API-129-10, UI-129-07 and the settings mock-up.

- [x] T-129-83 – Tests (FR-129-08, 17, 18, NFR-129-06, S-129-19, 32 … 34).  
  _Intent:_ `CullingReachTest` (unit); `CullingRightsTest` and `CullingVisibilityParityTest` (renamed from `CullingCuratorConditionParityTest`) over the three levels; `PhotoRatiosCullingV3Test`, `SearchCullingTokensTest` (levels, same row, album scope), `RejectedPhotosVisibilityV3Test` and `RejectedPhotosAlbumViewsTest` (guests as visitors, `hidden_from_everyone` for non-receivers), `RejectedPhotosVisibilitySettingTest` (both configs level 2, Pro to change), `CullingLinkingTest`.  
  _Verification commands:_  
  - each class with `php artisan test --filter=<Class>` (red before T-129-84 … 86)

- [x] T-129-84 – Enums and configs (DO-129-06, DO-129-08).  
  _Intent:_ `CullingVisibility`, `CullingReach`; migration `2026_12_07_000001_add_culling_visibility_config`; migration `100004` back to level 2 (rerun on the SQLite test DB only); `ConfigIntegrity::PRO_FIELDS`; `SettingsController::PHOTO_LISTING_COARSE_FLUSH_CONFIGS`.

- [x] T-129-85 – Policy, scope and search (FR-129-08, 17, 18).  
  _Intent:_ `AlbumPolicy::canSeeCulling` from the setting; `RejectedPhotosScope` with guests and `CullingReach`; `CullingValueStrategy` on the joined row; `appendCullingCuratorCondition` and `curatorGrantQuery` removed.  
  _Verification commands:_  
  - the T-129-83 classes, `EditableConditionParityTest`, `PhotoResourceCullingTest`, `CullingQueryCostTest`, `ConfigIntegrityTest`, `make phpstan`, `php8.4 vendor/bin/phpstan`

- [x] T-129-86 – Translations.  
  _Intent:_ `culling_visibility` description and details, and the new `rejected_photos_visibility` details (visitors are guests), in every locale's `all_settings.php`; the migration texts match the English.

- [x] T-129-87 – Docs: tasks notes.  
  _Notes:_ I31 verification: red before T-129-85 in `CullingRightsTest` (5), `CullingVisibilityParityTest` (7), `PhotoRatiosCullingV3Test` (2), `SearchCullingTokensTest` (3, the same-row and album-scope cases among them), `RejectedPhotosVisibilityV3Test` (2); then green with `CullingReachTest`, `EditableConditionParityTest`, `RejectedPhotosAlbumViewsTest`, `RejectedPhotosVisibilitySettingTest`, `CullingLinkingTest`, `CullingQueryCostTest`, `PhotoResourceCullingTest`, `ConfigIntegrityTest`, `GetAllSettingsTest`, `ConfigTranslationKeysTest`, `LangTest`, `PhotoSearchTest`, `AlbumSearchTest`, `QuerySearchPhotosTest`, `SearchPhotoSourceTest`, `SearchSortingTest`, `SearchV3CacheTest`, `PhotoCullTest`, `PhotoColourLabelTest`, `CoverCullingTest`, `PhotoHighlightPerAlbumTest`, `FlowTest`, `FrameTest`, `MapTest`, `PhotoBucketsV3Test` (`TIMEZONE=UTC`); `make phpstan` and `php8.4 vendor/bin/phpstan` clean; `php -l` on the 24 `all_settings.php`. Migration `100004` back to level 2 and new details text (rerun down/up on the SQLite test DB only); `2026_12_07_000001` adds `culling_visibility`. Translations written for the 23 other locales, reusing each locale's terms; the values `anonymous`, `authenticated`, `editor` stay raw since `SelectField` shows them raw. `CullingCuratorConditionParityTest` renamed `CullingVisibilityParityTest` (`git mv`).

- [x] T-129-88 – CI: `MetaTest` mock (FR-129-18).  
  _Intent:_ Building an album's `photos` relation applies `RejectedPhotosScope`, which reads `rejected_photos_visibility` and `culling_visibility` on every edition since Q-129-28 (before, it returned without Pro before reading); the strict `ConfigManager` mock of `MetaTest` gets both keys by default.  
  _Notes:_ `MetaTest` 40/40 (one red before); the 17 other classes mocking `ConfigManager` green.

- [x] T-129-89 – Edit-rights condition on `photo_album.album_id` (NFR-129-06, refactor).  
  _Intent:_ `AlbumQueryPolicy::appendEditableCondition()` takes the album id column (default `albums.id`, its renamer and album-list callers unchanged); `RejectedPhotosScope` and `CullingValueStrategy` pass `photo_album.album_id`, so the `editor` case no longer selects through `albums`. `RejectedPhotosScope::apply()` takes an Eloquent or query builder and adds its conditions to the base query.  
  _Notes:_ `EditableConditionParityTest`, `CullingVisibilityParityTest`, `RejectedPhotosVisibilityV3Test`, `RejectedPhotosAlbumViewsTest`, `SearchCullingTokensTest`, `CullingRightsTest`, `PhotoRatiosCullingV3Test`, `PhotoBucketsV3Test`, `RenamerPreviewTest`, `TargetListAlbumsTest`, `AlbumListTest`, `McpAlbumToolsTest`, `ProtectedCoverThumbsTest`, `MetaTest` green; `make phpstan` and `php8.4 vendor/bin/phpstan` clean.

### I32 – Linking carries everything, never overwrites (Q-129-35)
- [x] T-129-90 – Spec FR-129-10, S-129-12, S-129-31, ADR-129-01, ADR-129-02, Q-129-35, knowledge map, plan.

- [x] T-129-91 – Tests (FR-129-10, S-129-12, S-129-31).  
  _Intent:_ `CullingLinkingTest`: a move onto a photo the destination holds keeps the destination's row; a merge onto such a photo too; a copy by a user who does not receive the source's culling values carries all three.  
  _Verification commands:_  
  - `php artisan test --filter=CullingLinkingTest` (red before T-129-92)

- [x] T-129-92 – Backend (FR-129-10).  
  _Intent:_ `AlbumRowValues::rowFor()` keeps an existing row, else the carried one, else the defaults; `carriedFrom()` and the `AlbumPolicy` dependency go; `MoveOrDuplicate` and `Merge` read the source rows with `of()`.  
  _Verification commands:_  
  - `CullingLinkingTest`, `PhotoMoveTest`-style classes, `AlbumMergeTest`, `McpPhotoWriteToolsTest`, `make phpstan`, `php8.4 vendor/bin/phpstan`

- [x] T-129-93 – `App\DTO\PhotoAlbumRow` (FR-129-10, API-129-10, refactor).  
  _Intent:_ The row is a readonly DTO with typed enums (`fromDb()`, `toColumns()`, defaults of a new row) instead of an array shape; `AlbumRowValues` keeps only `of()`, `rowFor()` and `DEFAULTS` go (move and merge write `$existing ?? $carried ?? new PhotoAlbumRow()`); `PhotoResource` reads the DTO without enum conversions.  
  _Notes:_ I32 verification: `CullingLinkingTest` 14/14 (three red before T-129-92), `PhotoResourceCullingTest`, `PhotoMoveTest`, `PhotoCopyTest`, `PhotoMoveGrantTest`, `AlbumMergeTest`, `AlbumMergeGrantTest`, `McpPhotoWriteToolsTest`, `CullingQueryCostTest`, `PhotoRotateTest`, `PhotoHighlightPerAlbumTest`, `FlowTest`, `FrameTest`, `MapTest`, `PhotoSearchTest` green (`TIMEZONE=UTC`); `make phpstan` and `php8.4 vendor/bin/phpstan` clean.

- [x] T-129-94 – No album row for the map, Frame and Flow (API-129-10, refactor).  
  _Intent:_ Their views read neither culling values nor `is_highlighted` (v8 map on v3 points, v7 map coordinates and URLs, slideshow, flow lightbox), so `PositionData`, `FrameController::random` and `FlowItemResource` pass no `album_row` and no `shows_culling`: no row query and no visibility check per request, nor per album in Flow. `toPhotoResources()` takes the rows from its caller (`AlbumPhotosController` reads the page's rows) instead of reading them; `PaginatedPhotosResource` takes `album_rows`; `Merge::moveLinks()` takes origin ids. Decided by the owner on 2026-12-08.  
  _Notes:_ `PhotoResourceCullingTest` 9/9 (the map, Flow and Frame cases red before), `CullingQueryCostTest`, `FlowTest`, `FrameTest`, `MapTest`, `RejectedPhotosAlbumViewsTest`, `RejectedPhotosVisibilityV3Test`, `AlbumPhotosEndpointTest`, `AlbumPhotosFilterTest`, `AlbumTest`, `AlbumUpdateTest`, `AssetMiddlewareV3Test`, `BestPicturesAlbumTest`, `CoverCullingTest`, `AlbumMergeTest`, `AlbumMergeGrantTest` green; `make phpstan` and `php8.4 vendor/bin/phpstan` clean.

### I33 – Highlight visibility, display only (Q-129-36, Q-129-37)
- [x] T-129-95 – Spec FR-129-08, FR-129-20, DO-129-08, UI-129-08, S-129-34, S-129-35, ADR-129-02, Q-129-36, Q-129-37, knowledge map, plan.

- [x] T-129-96 – Tests (FR-129-08, S-129-35).  
  _Intent:_ `HighlightVisibilityTest`: `rights.can_see_highlight` in `Album::head` per level and viewer (owner, editor, viewer, `grants_highlight` holder, guest, admin, smart album under `editor`); the config row (level 2, default `editor`); a change flushes the album listings; Vitest: `photoFlags` and `PhotoThumbPanelControl` follow `can_see_highlight`.  
  _Verification commands:_  
  - `php artisan test --filter=HighlightVisibilityTest`, `vp test photoFlags`, `vp test PhotoThumbPanelControl` (red before T-129-97 … 99)

- [x] T-129-97 – Enum rename, config (DO-129-08).  
  _Intent:_ `git mv` `CullingVisibility` → `VisibilityLevel`, `CullingReach` → `VisibilityReach` (and `CullingReachTest`); migration `2026_12_08_000001_add_highlight_visibility_config`; `ConfigIntegrity::PRO_FIELDS`; `SettingsController::ALBUM_LISTING_COARSE_FLUSH_CONFIGS`.

- [x] T-129-98 – Policy and rights (FR-129-08).  
  _Intent:_ `AlbumPolicy::CAN_SEE_HIGHLIGHT`; `AlbumRightsResource::$can_see_highlight`; `typescript:transform`.

- [x] T-129-99 – Front-end (UI-129-08).  
  _Intent:_ v8 `photoFlags.ts`, `PhotoThumbPanelControl.vue`; v7 `PhotoThumb.vue`, `PhotoListItem.vue`, `PhotoThumbPanelControl.vue` on `can_see_highlight`; the tile adapters fill it.

- [x] T-129-100 – Translations and docs notes.  
  _Notes:_ I33 verification: `HighlightVisibilityTest` 7/7 and the Vitest cases in `photoFlags.test.ts` (5/5) and `PhotoThumbPanelControl.test.ts` (9/9) red before T-129-97 … 99; `VisibilityReachTest`, `CullingRightsTest`, `CullingVisibilityParityTest`, `ConfigIntegrityTest`, `ConfigTranslationKeysTest`, `LangTest`, `GetAllSettingsTest`, `RejectedPhotosVisibilitySettingTest`, `RejectedPhotosVisibilityV3Test`, `RejectedPhotosAlbumViewsTest`, `SearchCullingTokensTest`, `PhotoStarTest`, `MetaTest`, `CullingQueryCostTest`, `AlbumTest`, `AlbumListTest`, `PhotoHighlightPerAlbumTest`, `CullingLinkingTest`, `PhotoResourceCullingTest` green (`TIMEZONE=UTC`); `vp test` culling, photoViewContextMenu, photoActions, highlightCullGrants green; `vp check --fix` on the changed front-end files, `vp run typecheck` clean; `make phpstan` and `php8.4 vendor/bin/phpstan` clean; `php -l` on the 24 `all_settings.php`. Q-129-38 A: migrations merged into `100001`, `100002` (grant columns, star conversion, rename to `highlight_visibility` keeping the value) and `100004` (`rejected_photos_visibility`, `culling_visibility`); `100003` and `2026_12_07_000001` deleted (owner approved). On the SQLite test DB only: their `migrations` rows removed, the merged `100002` `up()` and `100004` `down()`/`up()` rerun; `100002` down/up round trip keeps the value.

### I34 – No `VisibilityReach` (Q-129-39)
- [x] T-129-101 – Spec FR-129-08, NFR-129-06, DO-129-08, knowledge map, Q-129-39, plan.

- [x] T-129-102 – `CullingVisibilityParityTest` on the real SQL (NFR-129-06).  
  _Intent:_ Every `photo_album` row rejected; per viewer and level, the albums whose rows survive the `cull:rejected` token (`CullingValueStrategy`) and `RejectedPhotosScope` under `hidden_from_everyone`, among the accessible ones, equal the albums `canSeeCulling()` allows. No longer copies the `VisibilityReach` match.

- [x] T-129-103 – Refactor (FR-129-08, DO-129-08).  
  _Intent:_ `AlbumPolicy::canSeeCulling()`/`canSeeHighlight()` read their config inline and match on `VisibilityLevel`, `visibilityOf()` goes; `CullingValueStrategy` matches on the level; `RejectedPhotosScope` maps its setting to a level in the constructor and matches on it, admins return first. `git rm` `app/Enum/VisibilityReach.php`, `tests/Unit/Enum/VisibilityReachTest.php`.  
  _Verification commands:_  
  - `php artisan test --filter=CullingVisibilityParityTest`, `CullingRightsTest`, `HighlightVisibilityTest`, `SearchCullingTokensTest`, `RejectedPhotosVisibilityV3Test`, `RejectedPhotosAlbumViewsTest`, `RejectedPhotosVisibilitySettingTest`, `PhotoRatiosCullingV3Test`, `MetaTest`
  - `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <files>`, `make phpstan`, `php8.4 vendor/bin/phpstan`
  _Notes:_ I34 verification: the nine classes above and `EditableConditionParityTest` green. `CullingVisibilityParityTest` (green before the refactor, as a refactor should be) fails when either caller lets guests through under `authenticated`, and when the scope's admin return goes. phpstan clean on 8.6 and 8.4.

### I35 – Colour label as the thumbnail's shadow (owner 2026-12-09)
- [x] T-129-104 – Spec FR-129-13, UI-129-04, thumbnail mock-up, knowledge map, plan.

- [x] T-129-105 – Test (FR-129-13).  
  _Intent:_ `photoFlags.test.ts`: `shadowClass` is the centred `shadow-[0_0_12px_4px]` plus the label's shadow colour, the black `shadow-md` without a label (visitors included).  
  _Verification commands:_  
  - `vp test photoFlags` (red before T-129-106)

- [x] T-129-106 – Thumbnails (UI-129-04).  
  _Intent:_ `culling.ts` `COLOUR_LABEL_SHADOW`; `usePhotoFlags()` returns `shadowClass`; `PhotoThumb.vue`, `PhotoThumbVirtual.vue` bind it instead of `shadow-md shadow-black/25`, the dot goes, an `sr-only` span keeps the label name.  
  _Verification commands:_  
  - `vp test photoFlags`, `vp check --fix <changed files>`, `vp run typecheck`
  _Notes:_ I35 verification: `photoFlags.test.ts` 7/7 (the two shadow cases red before), `culling` 25/25, `PhotoThumb` 9/9, `adaptPhotoTile` 9/9; `vp check --fix` on the five files, `vp run typecheck` clean. Not looked at in a browser.

### I36 – Colour buttons by the stars, label border in the photo view (Q-129-40, owner 2026-12-09)
- [x] T-129-107 – Q-129-40, spec FR-129-12, UI-129-09, UI-129-10, photo view mock-ups, knowledge map, plan.

- [x] T-129-108 – Tests (FR-129-12, UI-129-09, UI-129-10).  
  _Intent:_ `PhotoRatingOverlay.test.ts`: colours right of the stars, alone and centred without stars (no rating, `never`), none on videos or without `can_cull`, a click emits the colour or `null` on the active one. `PhotoPanel.test.ts`: the modal's `ui.content` carries `box-border border-4` and the label's border colour, nothing without a label.  
  _Verification commands:_  
  - `vp test PhotoRatingOverlay`, `vp test PhotoPanel` (red before T-129-109, T-129-110)

- [x] T-129-109 – Colour buttons (UI-129-10).  
  _Intent:_ `PhotoRatingOverlay` takes `canCull` and emits `setColourLabel`; the Dock loses its colour buttons and that emit; `PhotoPanel` wires the overlay.

- [x] T-129-110 – Label border (UI-129-09).  
  _Intent:_ `culling.ts` `COLOUR_LABEL_FRAME` (`after:shadow-<colour>/50`, replacing the first `COLOUR_LABEL_BORDER` border and the hard `inset 0 0 0 4px` frame, owner 2026-12-09); `PhotoPanel` passes `:ui="{ content }"` to `UModal` with `after:pointer-events-none after:absolute after:inset-0 after:z-50 after:shadow-[inset_0_0_24px_6px]`.  
  _Verification commands:_  
  - `vp test PhotoRatingOverlay`, `vp test PhotoPanel`, `vp test culling`, `vp check --fix <changed files>`, `vp run typecheck`
  _Notes:_ I36 verification: `PhotoRatingOverlay.test.ts` 6/6 (four red before), `PhotoPanel.test.ts` 26/26 (the border case red before), `culling` 25/25; `vp check --fix` on the six files, `vp run typecheck` clean. Not looked at in a browser.

### I37 – Culling submenus in the right-click menu (owner 2026-12-09)
- [x] T-129-111 – Spec FR-129-12, UI-129-11, menu mock-up, knowledge map, plan.

- [x] T-129-112 – Tests (FR-129-12, UI-129-11).  
  _Intent:_ `culling.test.ts`: the menu holds two parents, Pick / Reject (Pick, Reject, Clear) and Colour label (four colours, each with its colour's filled dot, Clear), whose children call the callbacks; none without the right, Pro or callbacks. `contextMenu.test.ts`: `toMenuSections()` splits on dividers, translates labels, maps `children` to submenus and `iconClass` to `ui.itemLeadingIcon`.  
  _Verification commands:_  
  - `vp test culling`, `vp test contextMenu` (red before T-129-113)

- [x] T-129-113 – Menu (FR-129-12).  
  _Intent:_ `MenuItem.children`, `MenuItem.iconClass`; `cullingItems()` returns the two parents; `COLOUR_LABEL_TEXT`; `toMenuSections()` exported from `contextMenu.ts`, used by `AlbumPanel`, `ResultPanel`, `TagPanel`, `Albums`, `Timeline`.

- [x] T-129-114 – Translations.  
  _Intent:_ `gallery.menus.cull`, `gallery.menus.colour_label` in the 24 locales.  
  _Verification commands:_  
  - `vp test culling`, `vp test contextMenu`, `vp check --fix <changed files>`, `vp run typecheck`
  _Notes:_ I37 verification: `culling.test.ts` 27/27 (three submenu cases red before), `contextMenu` 35/35 (`toMenuSections` red before), `Timeline` 5/5, `Albums` 32/32 (no test files for `AlbumPanel`, `ResultPanel`, `TagPanel`), `LangTest` 2/2; `vp check --fix` on the nine files, `vp run typecheck` clean. `trans` imports dropped from `TagPanel` and `Timeline`. Not looked at in a browser.

### I38 – Culling on/off switch, culling settings under Pro (Q-129-41 … 43, owner 2026-12-09)
- [x] T-129-115 – Q-129-41 … 43, spec (Overview, G8, FR-129-07, 08, 15, 17, 18, 21, NFR-129-04, DO-129-06, 08, 09, settings mock-up, S-129-36, S-129-37), ADR-129-03, plan.

- [x] T-129-116 – PHP tests (FR-129-21, S-129-36, S-129-37).  
  _Intent:_ new `CullingSwitchV3Test`: config row (`0`, `0|1`, `Mod Pro`, level 2) and the two settings under `Mod Pro` requiring it, `highlight_visibility` in Gallery; without Pro the switch cannot change; a change flushes photo and album listings, no stats job. Pro with the switch off: `Photo::cull`/`Photo::colourLabel` 403 for owner and admin, `can_cull` false, `cull_status`/`colour_label` null and no `cull_statuses` for the admin, `label:` finds nothing, a guest gets a reject under `hidden_from_visitors`, `AlbumConfig` sends `shown`, `grants_cull: true` 422 on sharing and the protection policy, `InitConfig.is_culling_enabled` false; stored values unchanged and back once on. The existing culling classes turn the switch on in `setUp` and off in `tearDown`; `MetaTest` answers `culling_enabled`.  
  _Verification commands:_  
  - `php artisan test --filter=CullingSwitchV3Test` (red before T-129-117)
  _Notes:_ moved to `tests/Feature_v3/Photo/CullingSwitchV3Test.php` for `getJsonV3()`. Red before T-129-117: 7 of 11 (the row, category, level-2 and switched-on cases pass). A first run without the row hung on SQLite locks: `Configs::set()` on a missing key throws in `tearDown()` before `parent::tearDown()`, so the transaction never rolled back; the row is written first (T-129-118).

- [x] T-129-117 – Backend (FR-129-21).  
  _Intent:_ migration `100004` adds `culling_enabled` and files the two settings under `Mod Pro` with `required_keys`; `ConfigIntegrity::PRO_FIELDS`; `AlbumPolicy::canCull()`/`canSeeCulling()`; `CullingValueStrategy`; `RejectedPhotosScope`; `AlbumConfig`; `BooleanRequireConfigRule` on `grants_cull` in the three requests; `InitConfig::$is_culling_enabled`; `SettingsController` flush lists.  
  _Verification commands:_  
  - `php artisan test --filter=CullingSwitchV3Test`, then every culling class listed in T-129-116, `MetaTest`, `PhotoRotateTest`, `CoverCullingTest`, `ConfigIntegrityTest`, `ConfigTranslationKeysTest`, `RequestContractsTest`
  - `vendor/bin/php-cs-fixer fix <files>`, `make phpstan`, `php8.4 vendor/bin/phpstan`
  _Notes:_ `CullingSwitchV3Test` 11/11; the culling classes, `MetaTest`, `PhotoRotateTest`, `CoverCullingTest`, `ConfigIntegrityTest`, `RequestContractsTest`, sharing, protection-policy, init and settings neighbours: 351 passed (1 skip: `SharedFixturesLifecycleTest`, pulled in by the `SharingTest` filter, depends on a test outside it). php-cs-fixer (imports in five tests), `make phpstan` and `php8.4 vendor/bin/phpstan` clean. `storage/logs/daily-2026-12-09.log` was owned by `www-data` (validation logging answered 507), set aside as `daily-2026-12-09.log.www-data-owned` like the earlier ones.

- [x] T-129-118 – Databases that already ran `100004`.  
  _Intent:_ the dev database and the SQLite test database get the `culling_enabled` row and the two settings' category and `required_keys` by a scratch script, as a fresh migrate writes them (no migration tests).
  _Notes:_ scratch script (scratchpad `sync_culling_configs.php`) reads `getConfigs()` of the edited migration, inserts `culling_enabled` (`0`) and rewrites the other rows except their value, on MySQL (dev) and `database/database.sqlite`. Both now hold `culling_enabled` 0, `culling_visibility` and `rejected_photos_visibility` under `Mod Pro` (orders 14, 15) requiring it, `highlight_visibility` in Gallery.

- [x] T-129-119 – Vitest (FR-129-21).  
  _Intent:_ `highlightCullGrants.test.ts`: Cull not offered and sent false with Pro but culling off; `KeybindingsHelp` (or its row helper): no culling rows with culling off.  
  _Verification commands:_  
  - `vp test highlightCullGrants`, `vp test KeybindingsHelp` (red before T-129-120)
  _Notes:_ new `KeybindingsHelp.test.ts` (Nuxt UI stubbed as in `ShareDialog.test.ts`); one red case in each file before T-129-120.

- [x] T-129-120 – v8 (FR-129-21).  
  _Intent:_ `php artisan typescript:transform`; `LycheeState.is_culling_enabled`; `highlightCullGrants.ts`, `AlbumShare.vue`, `Sharing.vue`, `AlbumVisibility.vue`, `KeybindingsHelp.vue` need Pro and the switch.  
  _Verification commands:_  
  - `vp test highlightCullGrants`, `vp test KeybindingsHelp`, `vp check --fix <changed files>`, `vp run typecheck`
  _Notes:_ `typescript:transform` reformats `lychee.d.ts` wholesale; `vp check --fix` on that file leaves the one new field. `highlightCullGrants`, `KeybindingsHelp`, `ShareLine`, `culling` 35/35; `vp check --fix` on nine files, `vp run typecheck` clean. The Dock, colour buttons and menu entries follow `can_cull` and need no change. Not looked at in a browser.

- [x] T-129-121 – Translations, knowledge map, roadmap.  
  _Intent:_ `all_settings` description and details of `culling_enabled` in the 24 locales; knowledge map and roadmap row 129.  
  _Verification commands:_  
  - `php artisan test --filter=LangTest`, `ConfigTranslationKeysTest`
  _Notes:_ inserted by section name (the French file lists `details` first); `ConfigTranslationKeysTest`, `LangTest` green. The migration's details text matches English, rows resynced.

### I39 – Caps Lock advance and the cull badge in the photo view (Q-129-44, Q-129-45, owner 2026-12-09)
- [x] T-129-122 – Q-129-44, Q-129-45, spec FR-129-12, UI-129-12, photo view mock-up, S-129-38, S-129-39, plan.

- [x] T-129-123 – Vitest (FR-129-12, UI-129-12).  
  _Intent:_ `culling.test.ts`: `setCullStatus`/`setColourLabel` resolve true once written, false without the right or on error; `useCapsLockAdvance()` opens the next photo after a successful write with Caps Lock on, not without it, not on false, not at the last photo, not in the grid, not when another photo is open by then. `useRating.test.ts`: `handleRatingClick` resolves true once saved, false when skipped or refused. `PhotoCullBadge.test.ts`: ✓ picked, ✕ rejected, nothing unflagged or `null`, nothing in a slideshow. `KeybindingsHelp.test.ts`: the Caps Lock row in the photo section.  
  _Verification commands:_  
  - `vp test culling useRating PhotoCullBadge KeybindingsHelp` (red before T-129-124 … 125)
  _Notes:_ 12 red before (`useRating` and the writers returned nothing, no `useCapsLockAdvance`, no badge component, no Caps Lock row).

- [x] T-129-124 – Caps Lock advance (FR-129-12).  
  _Intent:_ `useCulling()` writers and `useRating().handleRatingClick` return `Promise<boolean>`; `useCapsLockAdvance(next)` in `culling.ts`; `useColourLabelKeys(targets, after?)`; `Album.vue` passes the key event of `p`, `x`, `u`, `0`–`5` and the colour keys to it; keybindings help row.

- [x] T-129-125 – Cull badge (UI-129-12).  
  _Intent:_ `PhotoCullBadge.vue` in `photoModule`, mounted by `PhotoPanel.vue`.  
  _Follow-up (owner 2026-12-09):_ a circle (`size-10 rounded-full`) at `opacity-50`, `top-4 ltr:left-4`, instead of the hanging tab; `PhotoCullBadge.test.ts` pins it (red first).  
  _Verification commands:_  
  - `vp test culling useRating PhotoCullBadge KeybindingsHelp PhotoPanel PhotoRatingOverlay`, `vp check --fix <changed files>`, `vp run typecheck`
  _Notes:_ I39 verification: the six files 76/76; `vp check --fix` on ten files, `vp run typecheck` clean (v7 callers of `useRating` ignore the new return value). `0` (clear rating) advances too, as `u` does for the cull status. Writers resolve false on a refusal after the global handler has shown it. Not looked at in a browser.

- [x] T-129-126 – Translations, knowledge map.  
  _Intent:_ `dialogs.keybindings.caps_lock_advance` in the 24 locales; knowledge map.  
  _Verification commands:_  
  - `php artisan test --filter=LangTest`
  _Notes:_ `dialogs.keybindings.caps_lock_advance` inserted after `colour_labels` in each locale; `LangTest` green.

## Notes / TODOs
- The face overlay is on `shift f` since #5075, so `p` is free for I17.
