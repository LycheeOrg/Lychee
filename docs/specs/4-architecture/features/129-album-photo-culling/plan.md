# Feature Plan 129 – Album Photo Culling

_Linked specification:_ [spec.md](spec.md)  
_Linked tasks:_ [tasks.md](tasks.md)  
_Status:_ Implemented, drift gate passed 2026-12-06, I22 (Q-129-22) and I23 (Q-129-23) done (manual MySQL and browser checks pending)  
_Last updated:_ 2026-12-06

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
Highlighting a photo in one album never changes another album, and Pro instances get a Lightroom-style culling workflow (pick/reject, four colour labels, filters, search tokens, keys, hide rejected) with per-album rights. Only setting the values needs Pro: every edition reads, filters, searches and hides what is stored (Q-129-28).

Success signals:
- S-129-01 … 31 covered by green tests (backend) or Vitest/manual checks (frontend).
- Album listings keep their query count (NFR-129-01, NFR-129-05); no N+1 in `PhotoResource` producers.
- `photos.is_highlighted` matches "any `photo_album` row highlighted" after every write path (NFR-129-02).
- Non-Pro instances behave as today for highlight and cannot set culling values; stored values keep their read effects (S-129-16, S-129-17, S-129-25).

## Scope Alignment
- **In scope:** FR-129-01 … 20, NFR-129-01 … 06; v8 UI; v7 highlight toggle and rights source (FR-129-19, FR-129-20).
- **Out of scope:** N1 … N7 (more colours, XMP, MCP culling tools, per-user state, "delete all rejected", v7 culling UI and v7 grant columns, hiding outside the album).

## Dependencies & Interfaces
- Face overlay key moved from `p` to `shift f` by #5075 (merged), so `p` is free for FR-129-12.
- Feature 072 `grants_move` (ADR-0011): template for every grant-carrying class (about 30 files, listed in T-129-05).
- Feature 092 buckets (`PhotoBucketComputer`, `BucketKeyWriter`, `RecomputePhotoBucketsJob`): bucket key per pivot row.
- Feature 027 search grammar (`SearchTokenParser`, `PhotoSearch` strategy map, `SearchModifier`).
- Feature 064 cache listeners.
- `LycheeVerify` (`support:pro` middleware → 402, `BooleanRequireSupportRule`, `verify()->is_pro()`); test traits `requirePro()`/`resetPro()`.
- `php artisan typescript:transform` after every resource/enum change (`resources/js/lychee.d.ts`).

## Assumptions & Risks
- **Assumptions:** every `photo_album` writer is one of `SetParent`, `MoveOrDuplicate`, `Merge`, `Trash`, `Delete`/`PhotosToBeDeletedDTO`, `BucketKeyWriter` (bucket keys only), found by grep on 2026-12-06; T-129-09 re-greps before closing I4.
- **Risk – derived column drift:** a missed writer leaves `photos.is_highlighted` stale. Mitigation: one `PhotoHighlightSync` helper called by every writer, one test per writer (NFR-129-02).
- **Risk – sorting by highlight:** `SortingDecorator` prefixes every column with `photos.`, and `PhotoQueryPolicy` left-joins `photo_album` into every photo query, so the join's presence cannot pick the column. Mitigation: the caller states that the query is a regular album's own listing or cover; only then `IS_HIGHLIGHTED` maps to `photo_album.is_highlighted`. Tested on album and smart-album sorts (no duplicate rows, derived value in smart albums).
- **Risk – stale listings after a setting change:** changing the instance hide setting changes what every album serves. Mitigation: `SettingsController` flushes the photo listings; no stats recompute, since `num_photos` counts rejects (Q-129-22).
- **Risk – rights in listings:** `can_highlight`/`can_cull` per album must not add per-photo queries. Mitigation: computed with the album rights (NFR-129-05), query-count test.
- **Risk – local PHP 8.6 vs CI 8.4:** also run `php8.4 vendor/bin/phpstan` (memory note).

## Implementation Drift Gate
Run after the last task: map FR-129-01 … 20 and NFR-129-01 … 06 to classes and tests in a table appended here, rerun every test class listed in tasks.md, `make phpstan`, `php8.4 vendor/bin/phpstan`, `vp check --fix <changed paths>`, `vp run typecheck`. Record divergences as open questions (high/medium) or fix them (low).

**Report 2026-12-06 (T-129-36): pass, two manual checks left to the operator.**

| ID | Implementation | Tests |
|----|----------------|-------|
| FR-129-01 | migration `2026_12_06_100001`, `Actions\Photo\SetHighlighted`, `SetPhotosHighlightedRequest` | `PhotoHighlightPerAlbumTest`, `PhotoRatiosCullingV3Test`, `photoActions.test.ts` |
| FR-129-02 | `CullStatus` (int, I23), `SetCullStatus`, `SetPhotosCullStatusRequest`, `Photo::cull`, `resources/js/utils/cullStatus.ts` | `CullStatusTest`, `PhotoCullTest`, `PhotosState.culling.test.ts`, `culling.test.ts` |
| FR-129-03 | `ColourLabel`, `SetColourLabel`, `SetPhotosColourLabelRequest`, `Photo::colourLabel` | `ColourLabelTest`, `PhotoColourLabelTest` |
| FR-129-04 | migration `2026_12_06_100001` (copy to every row) | up/down on the SQLite test DB (no migration tests); MySQL run pending |
| FR-129-05 | `SortingDecorator::orderAlbumPhotosBy()`, `Thumb::createFromQueryable()`, `RecomputeAlbumStatsJob` | `CoverCullingTest`, cover tests, `PhotoCullTest` |
| FR-129-06 | `BucketKeyWriter` from the row highlight (`SetHighlighted`, `MoveOrDuplicate`, `Merge`, `SetParent`) | `PhotoSortingBucketDispatchTest`, `RecomputePhotoBucketsJobTest`, `RecomputeAllPhotoBucketsJobTest`, `PhotoHighlightPerAlbumTest` |
| FR-129-07 | migration `100002`, `AlbumPolicy` abilities, sharing and protection-policy requests, `AlbumRightsResource`, v8 `highlightCullGrants.ts` and dialogs | `CullingRightsTest`, `CullingGrantsSharingTest`, `SetAlbumProtectionPolicyRequestTest`, `highlightCullGrants.test.ts` |
| FR-129-08 | `AlbumPolicy::CAN_SEE_CULLING`, `AlbumRowValues::of()`, `PhotoResource` and its producers (`shows_culling` I29, rows passed in I30), `QueryPhotoRatios` | `PhotoResourceCullingTest`, `PhotoRatiosCullingV3Test`, `CullingRightsTest` |
| FR-129-09 | `PhotoHighlightSync` in every `photo_album` writer | `PhotoHighlightSyncTest`, `CullingLinkingTest`, `UploadAlbumHydrationTest` |
| FR-129-10 | `AlbumRowValues`, `MoveOrDuplicate`, `Merge`, `CopyPhotosRequest` `from_id` | `CullingLinkingTest` |
| FR-129-11 | `PhotosState` filters, `PhotoThumbPanelControl.vue` | `PhotosState.culling.test.ts`, `PhotoThumbPanelControl.test.ts` |
| FR-129-12 | `useCulling()`, `useColourLabelKeys()`, Dock, context menu, `Album.vue` keys, `canInteractPhoto` | `culling.test.ts`, `adaptPhotoTile.test.ts`, `PhotoPanel.test.ts` |
| FR-129-13 | `photoFlags.ts`, `PhotoThumb.vue`, `PhotoThumbVirtual.vue` | `photoFlags.test.ts` |
| FR-129-14 | MCP `SetPhotoHighlightedTool` (`album_id`), `CopyPhotosTool` (`from_id`) | `McpPhotoWriteToolsTest` |
| FR-129-15 | `support:pro` routes, `canCull`, v8 write gates (I28: reading ungated in `canSeeCulling`, `RejectedPhotosScope`, `AlbumConfig`, `SearchTokenParser`, `photoFlags.ts`, `PhotoThumbPanelControl.vue`) | `PhotoCullTest`, `PhotoColourLabelTest`, `CullingRightsTest`, `PhotoRatiosCullingV3Test`, `PhotoResourceCullingTest`, `SearchCullingTokensTest`, `RejectedPhotosVisibilityV3Test`, `CoverCullingTest`, Vitest gates |
| FR-129-16 | values kept and read on every edition (I28) | `PhotoRatiosCullingV3Test::testValuesSurviveLosingPro`, `photoFlags.test.ts` |
| FR-129-17 | `SearchModifier::LABEL`/`CULL`, `CullingValueStrategy` | `SearchCullingTokensTest` |
| FR-129-18 | migration `100004`, `RejectedPhotosScope`, `AlbumConfig`, `SettingsController`, `PhotosState` (I22 removed migration `100005`, the album override and the drawer select) | `RejectedPhotosVisibilitySettingTest`, `RejectedPhotosVisibilityV3Test`, `RejectedPhotosAlbumViewsTest`, `PhotosState.culling.test.ts`, `AlbumProperties.test.ts` |
| FR-129-19 | shared `photoActions.toggleHighlight`, v7 Dock/thumb/list rights | `photoActions.test.ts` |
| FR-129-20 | migration `100003` (conversion), removed setting, enum, `PhotoPolicy::canHighlight`, `RootAlbumRightsResource::$can_highlight` | `CullingRightsTest`, `PhotoStarTest`; conversion run on the SQLite test DB (no migration tests) |
| NFR-129-01 | culling columns and hiding read the joined `photo_album` row | `PhotoRatiosCullingV3Test::testListingReadsThePhotoAlbumRowItAlreadyJoins` |
| NFR-129-02 | `PhotoHighlightSync`, `AlbumRowValues` | `PhotoHighlightSyncTest`, `CullingLinkingTest` |
| NFR-129-03 | chunked, reversible migrations | SQLite up/down done; large MySQL copy pending |
| NFR-129-04 | `PhotoCullingChanged`, `PhotoHighlightToggled`, `ManagedCachePhotoListingInvalidator` | `PhotoHighlightPerAlbumTest`, `PhotoCullTest`, `PhotoHighlightSyncTest` |
| NFR-129-05 | `AlbumRowValues::of()` once per batch (I30), rights with the album rights | `CullingQueryCostTest` |
| NFR-129-06 | `AlbumQueryPolicy::appendCullingCuratorCondition()` | `CullingCuratorConditionParityTest`, `SearchCullingTokensTest` |

Divergences found and fixed during the gate (all low impact): no test pinned NFR-129-01, NFR-129-05, FR-129-13 or FR-129-19, so `testListingReadsThePhotoAlbumRowItAlreadyJoins`, `CullingQueryCostTest`, `photoFlags.test.ts` and the `toggleHighlight` cases were added; the knowledge map still said `PhotoController::highlight()` dispatched `RecomputePhotoBucketsJob`; tasks.md named `CullingVisibilityConditionParityTest` for the class `CullingCuratorConditionParityTest`. Added during I19: `EditableBaseAlbumResource.rejected_photos_visibility_default` (spec FR-129-18, DO-129-06). Reruns: feature classes 131 passed, touched classes 124 passed, related classes 251 passed (1 skipped: `SharedFixturesLifecycleTest` dependency outside the filter), new classes green; `make phpstan` and `php8.4 vendor/bin/phpstan` clean; `vp check --fix` on changed paths, `vp run typecheck` and the full `vp test` green.

**Left to the operator:** (1) run the migrations up and down on a large MySQL copy (NFR-129-03, S-129-09, S-129-23) and look at the cover query plan for a large album, adding `(album_id, is_highlighted)` on `photo_album` only if it scans (ADR-129-01, T-129-17); the dev database is off limits here and no migrated MySQL test database exists. (2) manual browser pass in v8, Pro and non-Pro (I17 … I19): dock, keys on a selection, filters, show-rejected, sharing columns, guest grants, drawer select.

## Increment Map
Commands for every PHP increment: `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <changed php files>` (never `lang/`), `php artisan test --filter=<Class>` per touched class, one at a time, `make phpstan`, `php8.4 vendor/bin/phpstan`. Frontend increments: `vp check --fix <changed paths>` (never the whole tree), `vp run typecheck`, `vp test <spec files>`.

1. **I1 – Pivot columns and enums** (T-129-01, T-129-02)
   - _Goal:_ `photo_album.is_highlighted`, `cull_status`, `colour_label`; `CullStatus`, `ColourLabel`; constants in `App\Constants\PhotoAlbum`; data copy of FR-129-04.
   - _Steps:_ enum unit tests; migration (chunked copy, then derived recompute); up/down on SQLite.
   - _Exit:_ migration reversible; enums tested.
2. **I2 – `PhotoHighlightSync`** (T-129-03, T-129-04)
   - _Goal:_ one helper `recompute(array $photo_ids)` setting `photos.is_highlighted` from the pivot (single `UPDATE … EXISTS`, chunked).
   - _Steps:_ tests (no row, one row highlighted, two rows one highlighted, chunking); implementation.
3. **I3 – Grant columns and setting conversion** (T-129-05, T-129-06)
   - _Goal:_ `access_permissions.grants_highlight`, `grants_cull`; `photos_star_visibility` converted and removed (FR-129-20 data part); model, `APC`, `EffectiveAccessPermission`, resources carry the grants.
   - _Steps:_ migration (conversion per S-129-23, checked by hand on SQLite); model/DTO/resource fields; existing grant tests updated.
4. **I4 – Rights and policies** (T-129-07 … T-129-09)
   - _Goal:_ `AlbumPolicy::canHighlightIn`/`canCullIn` (hierarchy, Pro for cull), `AlbumRightsResource` v2/v3 `can_highlight`/`can_cull`; remove `PhotoHighlightVisibilityType`, global `canHighlight`, `RootAlbumRightsResource::$can_highlight`, `InitConfig::$photos_star_visibility`, `ConfigIntegrity` entry; `AlbumQueryPolicy` SQL twin for "may see culling values" + parity test (NFR-129-06).
   - _Steps:_ policy tests over S-129-06 on Pro and non-Pro first; implementation; re-grep `photo_album` writers (assumption check).
5. **I5 – Sharing and protection policy accept the grants** (T-129-10, T-129-11)
   - _Goal:_ `AddSharingRequest`, `EditSharingRequest`, `Share`, `Propagate`, `SetAlbumProtectionPolicyRequest` (FR-129-07, S-129-22).
   - _Steps:_ tests (grant saved, propagated, public grant, 422 for `grants_cull` on non-Pro, held-grant rules); implementation.
6. **I6 – Highlight per album** (T-129-12, T-129-13)
   - _Goal:_ `Photo::highlight` with `album_id` (FR-129-01, S-129-01, 04, 05, 06, 13), `SetHighlighted` writes the row, recomputes that row's bucket key only (FR-129-06), calls `PhotoHighlightSync`; `PhotoHighlightToggled` carries the album; cache listeners (NFR-129-04); MCP `set_photo_highlighted` with `album_id` (FR-129-14).
   - _Steps:_ rewrite `PhotoStarTest` cases and MCP tests first; implementation.
7. **I7 – Linking write paths** (T-129-14 … T-129-16)
   - _Goal:_ `MoveOrDuplicate` and `Merge` carry the three values (source wins, first origin on merges); copy takes an optional `from_id` (request and MCP `copy_photos`); `SetParent`, `Trash`, `Delete` call `PhotoHighlightSync`; `InitParentAlbum` loses the highlight branch; Highlighted smart album not an upload target (FR-129-09, 10, NFR-129-02, S-129-12, S-129-18).
   - _Steps:_ one failing test per writer; implementation.
8. **I8 – Album-scoped highlight readers** (T-129-17, T-129-18)
   - _Goal:_ `SortingDecorator` maps `IS_HIGHLIGHTED` to the pivot in a regular album's own listings (v3 and v2 `Album::photos`) and cover queries only; covers judge photos directly in X by X's row; MySQL plan check for `(album_id, is_highlighted)`; `PhotoBucketComputer::ROW_COLUMNS` and `BucketKeyWriter` read the pivot's highlight; `QueryPhotoRatios`/details read it; cover jobs order by the album row (FR-129-05, 06, S-129-07, S-129-08).
   - _Steps:_ update `PhotoBucketComputerTest`, `BucketSchemeTest`, cover tests, `PhotoRatiosV3Test` first.
9. **I9 – `PhotoResource` with an album** (T-129-19)
   - _Goal:_ `is_highlighted` from the album row when the album id is regular, derived otherwise; `cull_status`, `colour_label` nullable (`null` for non-curators, FR-129-08); one query per resource batch, none for album-less producers (API-129-10).
10. **I10 – Culling endpoints** (T-129-20, T-129-21)
    - _Goal:_ `Photo::cull`, `Photo::colourLabel` (`support:pro`), actions, event, cache invalidation; rejecting reruns the album's stats job (FR-129-02, 03, 05, 15, S-129-02, 03, 16).
11. **I11 – Culling in listings and covers** (T-129-22, T-129-23)
    - _Goal:_ ratio resource `cull_statuses`/`colour_labels` gated by Pro and FR-129-08; automatic cover skips rejected rows on Pro (S-129-11, S-129-17, S-129-20).
12. **I12 – Hide-rejected setting, storage and API** (T-129-24, T-129-25)
    - _Goal:_ `RejectedPhotosVisibility`; config `rejected_photos_visibility` (level 2); `albums.rejected_photos_visibility`; album update request and album config resource; recompute dispatch on changes (FR-129-18 storage part).
13. **I13 – Hide-rejected in listings, counts and other album views** (T-129-26, T-129-27, T-129-37, T-129-38)
    - _Goal:_ one album-photos scope (ADR-129-03): visitors lose hidden rejects in every listing tier (`photo_ids` scope included, so direct links do not open them), the v2 album listing, previous/next, `num_photos`, Flow, Frame (`get` and `random`), album download, album map (v2 and v3), embed, shop basket and RSS links, and in views with descendants; curators receive them; non-Pro never hides (S-129-21, S-129-24 backend, S-129-25, S-129-26, S-129-27).
14. **I14 – Search tokens** (T-129-28, T-129-29)
    - _Goal:_ `label:` and `cull:` strategies registered only on Pro, using the I4 SQL twin (FR-129-17, S-129-19).
15. **I15 – v8 rights, types and highlight** (T-129-30)
    - _Goal:_ `typescript:transform`; every `root_album.can_highlight` reader (v8) switches to album `can_highlight`; read-only ⚑ outside regular albums; copy sends `from_id` from an album view (FR-129-08, FR-129-10, FR-129-20, UI-129-05).
16. **I16 – v7 highlight toggle** (T-129-31)
    - _Goal:_ v7 readers of `root_album.can_highlight` switch to album rights, highlight calls send the album id, copy sends `from_id` (FR-129-10, FR-129-19).
17. **I17 – v8 culling actions and keys** (T-129-32)
    - _Goal:_ service calls, dock buttons, context-menu entries, thumbnail badges, keys, keybindings help (FR-129-12, 13, S-129-14, S-129-15).
18. **I18 – v8 filters and show-rejected** (T-129-33)
    - _Goal:_ `PhotosState` getters, `PhotoThumbPanelControl` groups and toggle (FR-129-11, FR-129-18 browser part, S-129-10, S-129-24).
19. **I19 – v8 sharing, protection policy and album drawer** (T-129-34)
    - _Goal:_ grant columns (edit implies both, cull Pro only), guest grants, "Rejected photos" select (UI-129-06, FR-129-07, FR-129-18).
20. **I20 – Translations** (T-129-35)
    - _Goal:_ new keys in `lang/en`, English copies in every other locale (memory: untranslated detection by value).
21. **I21 – Documentation and gates** (T-129-36)
    - _Goal:_ knowledge map, roadmap, drift gate report, `_current-session.md`.
22. **I22 – Instance-only hide-rejected setting** (T-129-39 … T-129-43)
    - _Goal:_ Q-129-22 A: the album override goes (migration `100005`, `Album` cast and `getEffectiveRejectedPhotosVisibility()`, album update field, `EditableBaseAlbumResource` fields, drawer select, `PhotosState.setHidesRejected`, five `gallery.album.properties.rejected_*` strings); `RejectedPhotosScope` reads the config only; `num_photos` counts rejects; `SettingsController` flushes listings without recomputing stats (FR-129-16, FR-129-18, S-129-21, S-129-24 … 26).
    - _Steps:_ spec, ADR-129-03 and open questions first; then tests (red), then backend, frontend, translations, docs.
23. **I23 – Integer cull status** (T-129-44 … T-129-48)
    - _Goal:_ Q-129-23 A: `photo_album.cull_status` tinyint not null default 0 (migration `100001` edited in place); `CullStatus` int-backed (`REJECTED = -1`, `UNFLAGGED = 0`, `PICKED = 1`); no `NULL` handling left (`RejectedPhotosScope`, `AlbumRowSql::excludeRejected`); `Photo::cull` requires `-1`/`0`/`1`; resources send integers; `cull:` tokens map words to values; v8 compares named constants (FR-129-02, FR-129-17, DO-129-01, DO-129-02, API-129-02).
    - _Steps:_ spec, ADR-129-01, open questions first; PHP tests (red); backend; `typescript:transform`, frontend and its tests; docs.
24. **I24 … I27** – see tasks.md (Q-129-24 … 27).
25. **I28 – Pro gates writing only** (T-129-69 … T-129-73)
    - _Goal:_ Q-129-28 A: `AlbumPolicy::canSeeCulling` drops the edition check (and absorbs `isCurator`); `RejectedPhotosScope` hides on every edition; `AlbumConfig` sends the setting for every regular album; migration `100004` creates the config at level 0 and `ConfigIntegrity::PRO_FIELDS` loses it; `SearchTokenParser` always knows `label:`/`cull:`; v8 badges and filters show without Pro. Writing (`support:pro`, `canCull`, `grants_cull`, keys, Dock, context menu, keybindings help) unchanged (FR-129-08, 11, 13, 15 … 18).
    - _Steps:_ spec, ADR-129-03, open questions first; PHP and Vitest edition tests (red); backend; frontend; docs.
26. **I29 – Producers decide culling visibility** (T-129-74 … T-129-77)
    - _Goal:_ Q-129-29 B: `PhotoResource` takes `shows_culling` (default false); `AlbumPhotoRows` loses `isCurator`; the v2 album listing, album map, Flow, album-scoped search, `PATCH Photo`, `Photo::rotate` and `Photo::random` set it from `CAN_SEE_CULLING` on the album they hold (API-129-10). No behaviour change.
    - _Steps:_ open questions and spec first; a curator test per producer (they pass before and pin the refactor); refactor; docs.
27. **I30 – Producers pass the album row** (T-129-78 … T-129-81)
    - _Goal:_ Q-129-30 A: `PhotoResource` takes the album row instead of resolving it; `AlbumRowValues::of()` (null or smart album id → no rows) is the one reader; `app/Services/AlbumPhotoRows.php` and its `scoped` registration go (owner approved); `HasPrepPhotoCollection::toPhotoResources()` and `ResultsResource::fromData()` read the batch once, `PATCH Photo`, `Photo::rotate` and `Photo::random` one row (API-129-10, NFR-129-05).
    - _Steps:_ open questions and spec first; query-cost test for album-scoped search (red); refactor; docs.
28. **I31 – Culling visibility by setting** (T-129-82 … T-129-88)
    - _Goal:_ Q-129-31 … 34: config `culling_visibility` (`anonymous`/`authenticated`/`editor`, default `editor`, level 2) decides who receives culling values, through `CullingReach` and the existing `appendEditableCondition`; curators, `appendCullingCuratorCondition` and `curatorGrantQuery` go; visitors for hiding are guests, `hidden_from_everyone` also hides from whoever does not receive the values; search filters the joined `photo_album` row; `rejected_photos_visibility` back to level 2; both settings in `PRO_FIELDS` and in the listing flush list (FR-129-08, 10, 15 … 18, NFR-129-06, DO-129-06, DO-129-08).
    - _Steps:_ spec, ADRs, open questions first; enum unit test and feature tests (red); enums, migration, policy, scope, search; translations; docs.
29. **I32 – Linking carries everything, never overwrites** (T-129-90 … T-129-92)
    - _Goal:_ Q-129-35: move, copy and merge carry all three values whoever links; an existing destination row keeps its values (`rowFor()` puts the destination first); `AlbumRowValues::carriedFrom()` goes (FR-129-10, S-129-12, S-129-31).
    - _Steps:_ open questions, spec, ADRs first; `CullingLinkingTest` (red); backend; docs.
30. **I33 – Highlight visibility, display only** (T-129-95 … T-129-100)
    - _Goal:_ Q-129-36 A, Q-129-37 A: config `highlight_visibility` (level 2, default `editor`); `CullingVisibility`/`CullingReach` renamed `VisibilityLevel`/`VisibilityReach`; `AlbumPolicy::CAN_SEE_HIGHLIGHT` and `AlbumRightsResource.can_see_highlight`; v7 and v8 show the ⚑ thumbnail flag and the highlighted filter on it; `ConfigIntegrity::PRO_FIELDS`, album-listing flush, translations (FR-129-08, FR-129-20, DO-129-08, UI-129-08, S-129-34, S-129-35).
    - _Steps:_ open questions, spec, ADR first; PHP and Vitest tests (red); enum rename, migration, policy, resource; `typescript:transform`; front-end; translations; docs.
31. **I34 – No `VisibilityReach`** (T-129-101 … T-129-103)
    - _Goal:_ Q-129-39: the enum goes; `canSeeCulling()`, `canSeeHighlight()` (config read inline, no `visibilityOf()`), `CullingValueStrategy` and `RejectedPhotosScope` match on `VisibilityLevel`; the scope reads `rejected_photos_visibility` as a level (`shown` = `anonymous`, `hidden_from_visitors` = `authenticated`, `hidden_from_everyone` = `culling_visibility`), admins first. No behaviour change (FR-129-08, NFR-129-06, DO-129-08).
    - _Steps:_ open questions, spec, knowledge map first; `CullingVisibilityParityTest` runs the real SQL of both callers; refactor; delete the enum and its unit test.
32. **I35 – Colour label as the thumbnail's shadow** (T-129-104 … T-129-106)
    - _Goal:_ owner 2026-12-09: in the album view the colour label is no longer a dot but a shadow in that colour around the thumbnail, no offset, visible on every side (`shadow-[0_0_12px_4px]`, colour at 70 %), both v8 thumbnails (`PhotoThumb`, `PhotoThumbVirtual`); the label name stays for screen readers (FR-129-13, UI-129-04).
    - _Steps:_ spec, knowledge map first; `photoFlags.test.ts` (red); `COLOUR_LABEL_SHADOW`, `usePhotoFlags().shadowClass`, both thumbnails.
33. **I36 – Colour buttons by the stars, label border in the photo view** (T-129-107 … T-129-110)
    - _Goal:_ Q-129-40 B (owner 2026-12-09, no colour buttons on videos): the colour buttons leave the Dock for `PhotoRatingOverlay`, right of the stars (which stay centred), alone and centred when the stars do not show, never on videos. UI-129-09: the photo view's `data-slot="content"` gets a soft inner shadow in the label's colour at 50 % (`inset 0 0 24px 6px`) on its `::after` (FR-129-12, UI-129-09, UI-129-10).
    - _Steps:_ open question, spec, knowledge map first; `PhotoRatingOverlay.test.ts` and `PhotoPanel.test.ts` (red); `COLOUR_LABEL_BORDER`, overlay, Dock, panel.
34. **I37 – Culling submenus in the right-click menu** (T-129-111 … T-129-114)
    - _Goal:_ owner 2026-12-09: the right-click menu groups Pick, Reject, Clear under Pick / Reject ▸ and the four colours plus Clear under Colour label ▸, each colour with a filled dot of its colour instead of an empty circle. `MenuItem` gets `children` and `iconClass`; the five identical menu-to-sections loops (album, search, tag, albums, timeline panels) become one `toMenuSections()` so every panel renders submenus (FR-129-12, UI-129-11).
    - _Steps:_ spec, knowledge map first; `culling.test.ts` and `contextMenu.test.ts` (red); `cullingItems`, `toMenuSections`, the five panels; two new strings in 24 locales.
35. **I38 – Culling on/off switch, culling settings under Pro** (T-129-115 … T-129-121)
    - _Goal:_ Q-129-41 A, Q-129-42 A, Q-129-43 A: config `culling_enabled` (`0|1`, default off, `Mod Pro`, level 2, `ConfigIntegrity::PRO_FIELDS`). Off: `canCull()`/`canSeeCulling()` false for everyone, search tokens match nothing, `RejectedPhotosScope` and `AlbumConfig` read the hide setting as `shown`, `grants_cull: true` → 422 (`BooleanRequireConfigRule`); stored values kept, cover unchanged. `culling_visibility` and `rejected_photos_visibility` move to `Mod Pro` with `required_keys = culling_enabled` (migration `100004` edited in place). `InitConfig.is_culling_enabled`; v8 grant checkboxes and keybindings-help rows need it. The switch flushes photo and album listings (FR-129-21, S-129-36, S-129-37).
    - _Steps:_ open questions, spec, ADR first; `CullingSwitchV3Test` and existing culling tests turned on (red); backend; dev and test database rows; Vitest (red); v8; translations; docs.
36. **I39 – Caps Lock advance and the cull badge in the photo view** (T-129-122 … T-129-126)
    - _Goal:_ Q-129-45 B (owner 2026-12-09, plus the rating keys): with Caps Lock on, `p`, `x`, `u`, `6`–`9` and `0`–`5` in the photo view open the next photo once the server accepts; `setCullStatus`, `setColourLabel` and `handleRatingClick` return `Promise<boolean>`; `useCapsLockAdvance()` in `culling.ts`. Q-129-44 B: `PhotoCullBadge.vue`, ✓/✕ top-left of the photo area (FR-129-12, UI-129-12, S-129-38, S-129-39).
    - _Steps:_ open questions, spec first; Vitest (red); composables, badge, `Album.vue`, `PhotoPanel.vue`, keybindings help; one string in 24 locales.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-129-01 | I6 / T-129-12 | `PhotoHighlightPerAlbumTest` |
| S-129-02 | I10 / T-129-20 | `PhotoCullTest` |
| S-129-03 | I10 / T-129-20 | `PhotoColourLabelTest` |
| S-129-04 | I6 / T-129-12, I10 / T-129-20 | |
| S-129-05 | I6 / T-129-12, I10 / T-129-20 | |
| S-129-06 | I4 / T-129-07, I6 / T-129-12 | `CullingRightsTest` |
| S-129-07 | I8 / T-129-17 | sorting tests |
| S-129-08 | I8 / T-129-17 | `CoverCullingTest` |
| S-129-09 | I1 / T-129-02 | manual migration check (no migration tests) |
| S-129-10 | I18 / T-129-33 | Vitest `PhotosState` |
| S-129-11 | I11 / T-129-22 | `PhotoRatiosCullingV3Test` |
| S-129-12 | I7 / T-129-14 | `CullingLinkingTest` |
| S-129-13 | I6 / T-129-12 | |
| S-129-14 | I17 / T-129-32 | Vitest + manual |
| S-129-15 | I17 / T-129-32 | Vitest + manual |
| S-129-16 | I10 / T-129-20, I11 / T-129-22, I14 / T-129-28 | non-Pro runs |
| S-129-17 | I11 / T-129-22 | |
| S-129-18 | I7 / T-129-15 | |
| S-129-19 | I14 / T-129-28 | `SearchCullingTokensTest` |
| S-129-20 | I11 / T-129-23 | `CoverCullingTest` |
| S-129-21 | I13 / T-129-26 | `RejectedPhotosVisibilityV3Test` |
| S-129-22 | I5 / T-129-10 | `CullingGrantsSharingTest` |
| S-129-23 | I3 / T-129-06 | manual migration check |
| S-129-24 | I13 / T-129-26, I18 / T-129-33 | backend + Vitest |
| S-129-25 | I13 / T-129-26, I11 / T-129-23 | non-Pro runs |
| S-129-26 | I13 / T-129-37, T-129-38 | `RejectedPhotosAlbumViewsTest` |
| S-129-27 | I13 / T-129-26, T-129-27 | `photo_ids`-scoped ratio request leaves the reject out |
| S-129-28 | I7 / T-129-14, T-129-15 | `CullingLinkingTest` |
| S-129-29 | I17 / T-129-32 | Vitest + manual (grant-only guest) |
| S-129-30 | I18 / T-129-33 | Vitest `PhotosState` |
| S-129-31 | I7 / T-129-14 | `CullingLinkingTest` |
| S-129-36 | I38 / T-129-116 | `CullingSwitchV3Test` |
| S-129-37 | I38 / T-129-116 | `CullingSwitchV3Test`, `RejectedPhotosVisibilitySettingTest` |
| S-129-38 | I39 / T-129-123 | Vitest `culling`, `useRating` + manual |
| S-129-39 | I39 / T-129-123 | Vitest `PhotoCullBadge` |

## Analysis Gate
Run 2026-12-06 by the agent, before implementation. **Reopened 2026-12-06:** a spec review found Q-129-15 … 19 (album views beyond the listing, direct links to hidden rejects, copy without a source album, owners without `may_edit`, the `authenticated` conversion) and fixed six low-impact gaps directly (sort column rule, group merge and stored grants, merge with several origins, physical digit keys, read side of the hide setting, MCP read tools). Item 2 fails until those questions are resolved; rerun the gate then.

**Rerun 2026-12-06** after the owner answered Q-129-15 … 19 (all A): pass. Spec back to Ready (no Pending left), ADR-129-02 amended (Q-129-18, 19), ADR-129-03 written (Q-129-12 … 16). New tasks T-129-37/38 cover FR-129-18's other album views; T-129-14, 30, 31 cover copy `from_id`. FR-129-18 now maps to T-129-24 … 27, 33, 34, 37, 38; FR-129-10 to T-129-14, 30, 31. ADRs reviewed: ADR-129-01 … 03.

**Reopened 2026-12-06 (independent review, 25 findings):** two need the owner (Q-129-20 curators vs the upgrade conversion, Q-129-21 carrying culling values to callers who may not see them); 23 fixed in the spec and ADRs: v2 `Album::photos` and other album sources under the scope, rows kept on re-linking, optional request fields (absent keeps), controls for grant-only users, cover row rule and refresh on highlight, search token gating (edition flag, 422, access), cache gaps, held-grant rule, `CAN_ACCESS` on writes, owner reads whatever `may_edit`, non-Pro 422s, bucket keys of carried rows, merge order, `Verify` in jobs, key semantics, accepted leaks listed, migration details, doc consistency. Item 2 fails until Q-129-20/21 are resolved.

**Rerun 2026-12-06** after the owner answered Q-129-20 (A: `grants_highlight` is highlight only) and Q-129-21 (B: inaccessible `from_id` → 403, culling values only for curators of the source): pass. No Pending left in the spec; all 21 questions resolved; ADR-129-01 … 03 updated; S-129-28 … 31 mapped (scenario table); tasks carry the review's fixes. FR-129-10 maps to T-129-14, 15, 30, 31; FR-129-12 to T-129-32; FR-129-17 to T-129-28, 29; FR-129-18 to T-129-24 … 27, 33, 34, 37, 38. ADRs reviewed: ADR-129-01 … 03, ADR-0004, ADR-0011.

The numbered items below record the first run; the dated notes above and below supersede them.

1. **Specification completeness** – pass. Goals G1 … G7, FR-129-01 … 20, NFR-129-01 … 06 populated; Q-129-01 … 14 folded into normative sections (no "Pending" left); ASCII mock-ups for the filter bar, thumbnails, dock, sharing grants, guest grants and album drawer.
2. **Open questions review** – pass. All 14 entries resolved and struck through; ADR-129-01 (Q-129-01, 02) and ADR-129-02 (Q-129-03, 04, 11) written and linked from the spec and the log.
3. **Plan alignment** – pass. Plan links spec and tasks; success criteria use FR/NFR/S IDs.
4. **Tasks coverage** – pass. FR-129-01 T-129-12; 02/03 T-129-20, 21; 04 T-129-02; 05 T-129-17, 23; 06 T-129-17; 07 T-129-07 … 11, 34; 08 T-129-19, 22, 30; 09 T-129-03, 12, 15; 10 T-129-14; 11 T-129-33; 12 T-129-32; 13 T-129-32; 14 T-129-12; 15 T-129-20, 22, 26, 28; 16 T-129-22, 26; 17 T-129-28; 18 T-129-24 … 27, 33, 34; 19 T-129-31; 20 T-129-06, 09, 30, 31. NFR-01 T-129-18; 02 T-129-14 … 16; 03 T-129-02, 06; 04 T-129-13, 21; 05 T-129-09; 06 T-129-08. Tests precede code in every backend increment; success, validation (422/400) and failure (403/402) branches listed.
5. **Working-agreement compliance** – pass. Spec first; no new dependency; derived-column upkeep, rights and hiding conditions in small helpers (`PhotoHighlightSync`, policy methods, one query scope) instead of inline branching. ADRs reviewed: ADR-129-01, ADR-129-02, ADR-0011, ADR-092-01, ADR-0009, ADR-069-01.
6. **Tooling readiness** – pass. Commands per increment above; `php8.4 vendor/bin/phpstan`; `vp check --fix` on changed paths only; `php artisan typescript:transform` after resource changes.

## Exit Criteria
- All tasks `[x]`; every test class in tasks.md green; `make phpstan` and `php8.4 vendor/bin/phpstan` clean; `vp check --fix <paths>` and `vp run typecheck` clean.
- `resources/js/lychee.d.ts` regenerated.
- Knowledge map, roadmap and drift gate report updated.

## Follow-ups / Backlog
- Per-user culling state for client proofing with separate choices (N4).
- MCP tools for cull status and colour labels (N3).
- XMP label import/export (N2).

## Intent Log
- 2026-12-06: owner considered moving `is_highlighted` to `photo_album` to also hold culling (pick, reject, red/yellow/green/blue) and asked to filter by colour; feature opened. Q-129-01 … 14 answered in chat the same day (`p` freed by the face-overlay PR, keys also on grid selections except `u`, Pro gating, highlight/cull grants replacing `photos_star_visibility`, hide-rejected as a three-value setting). Discovery commands: greps over `app/`, `resources/js`, `routes/`, `database/migrations` for `is_highlighted`, `photo_album`, `grants_move`, `photos_star_visibility`, `can_highlight`.
- 2026-12-06 (I22): reading `RejectedPhotosScope`, the owner asked why `whereRaw`/`COALESCE` (NULL-safe comparison under `whereNot`) and what `hiding_albums` was, then stated the hide-rejected setting is global, never per album. Logged Q-129-22 (the override had been recorded under Q-129-06 and built in 8ea69349b); owner chose A and added that stats include rejected photos, so no filtering or recompute for hiding. Spec, ADR-129-03 and open questions updated before code; the owner's uncommitted constructor-injection edits in `Merge.php`, `SetParent.php` and `QueryPhotoBuckets.php` left untouched.
- 2026-12-06 (after I22): owner asked why `appendCullingCuratorCondition` (per-row curator check, SQL twin of `canSeeCulling()`) and wanted the `COALESCE` gone; `RejectedPhotosScope` now keeps a row when `cull_status IS NULL OR <> rejected OR album_id IN (curated)`, no `whereNot`/`whereRaw`. No behaviour change, culling scope tests green.
- 2026-12-06 (I23): owner proposed `cull_status` picked 1, default 0, rejected -1; logged Q-129-23, owner chose A (integer in the column, enum and API). Migration `100001` edited in place; the SQLite test DB's `photo_album.cull_status` rebuilt by hand (`DROP COLUMN` + `ADD COLUMN integer NOT NULL DEFAULT 0`, table empty) and the leftover `albums.rejected_photos_visibility` column and `100005` migrations row dropped, so it matches a fresh migrate. `CullFilter` became the enum type; the filter words stay in the UI labels only.
- 2026-12-06 (translations): owner asked for the translations. The 32 strings Feature 129 added were English copies in every locale; translated by key path into the 23 locales, reusing each locale's existing terms (highlight, grants, visibility). The French `all_settings` pair, inserted swapped (fr lists `details` before `documentation`), is fixed by the same key-path replacement. English `rejected_photos_visibility` label and description rewritten for the instance-only setting (no "Default" album entry since I22). `LangTest`, `ConfigTranslationKeysTest` 10/10.
- 2026-12-07 (I28): fixing CI (`RequestContractsTest`, `ConfigIntegrityTest`), the owner stated that the visibility of rejects is not Pro dependent, only applying cull status and colour labels. Logged Q-129-28 as resolved A (supersedes Q-129-14). The owner had already removed the edition check from `AlbumQueryPolicy::appendCullingCuratorCondition` in the working tree, which turned `CullingCuratorConditionParityTest::testNonProSelectsNothing` red; the parity holds again once `canSeeCulling` drops it too.
- 2026-12-07 (I29): the owner asked what `AlbumPhotoRows::isCurator` was for (the per-request cached `CAN_SEE_CULLING` check `PhotoResource` ran per album id) and found it too complex inside `PhotoResource`. Logged Q-129-29 (rows blanked by `AlbumPhotoRows` A, flag from each producer B, no culling fields C); the owner chose B.
- 2026-12-07 (I30): the owner asked why `PhotoResource` fetched its album row (`resolve(AlbumPhotoRows::class)->row()`). Logged Q-129-30 (producers pass the row A, query selects B, keep C); the owner chose A and approved deleting `app/Services/AlbumPhotoRows.php`, a duplicate of `AlbumRowValues::of()` once its cache is gone.
- 2026-12-07 (I31): the owner asked why the search tokens restrict rows to curated albums, then stated that culling value visibility is decided by a setting only, "just like highlight but a different setting". Logged Q-129-32 (setting levels; owner B: the former `photos_star_visibility` levels), Q-129-33 (owner: visitors are guests, culling rights do not matter), and on "anything culling related is Pro" Q-129-34 (owner A: the settings are Pro to change, their values apply on every edition). Q-129-31 answered A (joined row). `appendEditableCondition` already existed with its parity test, so no new SQL.
- 2026-12-07 (after I31): CI failed `MetaTest` (strict `ConfigManager` mock, the photos relation now reads both culling settings on every edition): mock extended. The owner confirmed the queries got simpler and accepted dropping the pass over `albums` in the remaining edit-rights case (`appendEditableCondition` takes the album id column).
- 2026-12-08 (I32): the owner asked what `carriedFrom` was for and why it filters, then stated that moving or copying should carry everything. Logged Q-129-35 (values lost by a move or merge from a user outside `culling_visibility`); the owner chose to carry everything, irrespective of who links, without overwriting an existing destination row.
- 2026-12-08 (after I32): the owner asked why the album map carried culling values; neither the map, the Frame nor Flow reads them (or the album row's highlight). Proposed removing `album_row` and `shows_culling` there; the owner agreed. `toPhotoResources()` no longer reads rows itself.
- 2026-12-08 (I33): after asking why `PhotoHighlightVisibilityType` went, the owner proposed giving highlight visibility back. Logged Q-129-36 (owner A: `highlight_visibility` like `culling_visibility`) and, since server-side stripping would need a flag through every `PhotoResource` producer, Q-129-37 (owner A: display only, as `photos_star_visibility` was).
- 2026-12-08 (I34): the owner asked whether `VisibilityReach` should be a policy. Logged Q-129-39 (A: the rule in `AlbumPolicy`/`AlbumQueryPolicy`, enum deleted; B: `of()` into `AlbumQueryPolicy`; C: keep). The owner asked why the name "NamedBy" (renamed `meetsLevel`), proposed `canSeeRejected`, then refused `meetsLevel` and `visibilityOf()` as helpers for two functions, asked what the point of the enum was (none left: `appendEditableCondition()` already handles admins and guests, only the scope needs to know when nothing restricts) and chose to delete it, the scope matching on the enums. Approved deleting `app/Enum/VisibilityReach.php` and `tests/Unit/Enum/VisibilityReachTest.php`.
- 2026-12-09 (I35): the owner asked for a drop shadow in the label's colour under the thumbnail instead of the dot. First drawn as an offset `shadow-lg`, the owner then asked for it below the image with no offset, visible from all sides: `shadow-[0_0_12px_4px]` (Tailwind reads it as `0 0 12px 4px var(--tw-shadow-color, currentcolor)`, so the 70 % label colour applies), checked by compiling the classes with the project's Tailwind. The selection outline and the rejected dimming are untouched.
- 2026-12-09 (I36): the owner asked to move the colour selection to the right of the rating in the photo view. The stars do not always show (ratings off, `never`, no rating, videos), so Q-129-40 was logged; the owner chose B without the Dock for videos. Same message: a border in the label's colour on the photo view's `data-slot="content"` with `box-sizing: border-box`. Border width (4 px) chosen locally; the border shows on any labelled media, videos included (the "no colouring on the video view" read as the buttons).
- 2026-12-09 (I37): mid-I36 the owner asked for the right-click label entries as a submenu (four colours and clear), pick/reject/clear as another, and the colour in front of each label instead of an empty circle. New strings `gallery.menus.cull` (each locale's Pick and Reject joined by a slash) and `gallery.menus.colour_label` (each locale's colour-label term from its `clear_label`); the colour entries reuse `gallery.filter.colour_*`. The filled dot is `lucide:circle` with `[&>circle]:fill-current` (lucide draws a `<circle>`, so `FILL_OVERRIDE_CLASS`, which targets `<path>`, does not apply).
- 2026-12-09 (after I36): the owner reported the `box-sizing: border-box` missing. Checked: the real Nuxt UI modal renders `box-border border-4 border-green-500` on `data-slot="content"` and the v8 stylesheet compiles `.box-border`; but the children are sized from the viewport (`min-h-dvh`, Nuxt UI's `100vh` minus the header) and overflow the 8 px the border takes, so the photo area hides the bottom border, and `public/build` (27 November, no `public/hot`) predates the change. The owner then asked for `box-shadow: inset 0 0 0 4px` instead of the border. On the content itself the shadow would sit under the children's backgrounds (`UDashboardGroup` is `dark:bg-black`), so it is drawn on the content's `::after` (`absolute inset-0 z-50 pointer-events-none`), above them, the layout untouched. The owner then asked for it softer, an inner shadow at 50 % opacity: `after:shadow-[inset_0_0_24px_6px]` with `after:shadow-<colour>/50` (blur and spread chosen locally; Tailwind compiles it to `inset 0 0 24px 6px var(--tw-shadow-color)`, the colour mixed to 50 %).
- 2026-12-09 (I38): the owner asked for a setting that enables or disables the culling and colour functions, with the culling settings in the Pro category. Logged Q-129-41 (what off turns off), Q-129-42 (default) and Q-129-43 (which settings move); the owner answered "A A A": off turns everything culling off, reading and hiding included, stored values kept and the cover unchanged; off by default; the switch, `culling_visibility` and `rejected_photos_visibility` under `Mod Pro`, `highlight_visibility` in Gallery. Discovery: greps for `culling_visibility`, `rejected_photos_visibility`, `CAN_SEE_CULLING`, `CAN_CULL`, `grants_cull`, `is_pro_enabled` over `app/`, `resources/js/v8`, `tests/`; `required_keys` (migration `2026_10_03_000004`, `ConfigGroup.vue`) greys out dependent settings.
- 2026-12-09 (I39): the owner asked for Lightroom's Caps Lock auto-advance on `x`, `u`, `p` and a visual effect telling a photo was rejected or picked. Logged Q-129-44 (short confirmation A, lasting badge B, both C) and Q-129-45 (`p`/`x`/`u` A, plus colours B, plus Dock C); the owner answered "B B + rating numbers". Checked first: Nuxt UI matches letters lowercased, so the keys already work with Caps Lock on, and its handlers receive the event; `relinkNeighbours()` keeps a hidden reject's `next_photo_id` on the next shown photo.
