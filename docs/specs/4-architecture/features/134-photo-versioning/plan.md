# Feature Plan 134 – Photo Versioning

_Linked specification:_ [spec.md](spec.md)  
_Linked tasks:_ [tasks.md](tasks.md)  
_Status:_ Implemented, merged with #5145 on 2026-12-23 (every increment done; drift gate complete 2026-12-20; MySQL run and browser pass left to the operator)  
_Last updated:_ 2026-12-20

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria

A photographer re-uploads an edited file under the same name into the album and the photo keeps everything around it (ratings, culling, tags, shares, purchases) while showing the new image; the previous image stays available as a version they can download, restore or delete.

Success signals:
- With the setting off or without SE, every existing upload test passes unchanged (NFR-134-04).
- No reader outside the all-version list ever returns a variant with `version ≠ 0` (guard test, NFR-134-05).
- No `MAX(` in the version statements; three versions on SQLite give 0, 1, 2 (NFR-134-01).
- A failed version leaves the photo untouched (S-134-10).

## Scope Alignment

- **In scope:** migration and setting; `CurrentVersionScope` and the raw-join audit; `VersionShifter`; matching and the version branch of `Photo\Create`; derived-data refresh; upload status `versioned`; all-version readers (delete, purge, ghostbuster, storage, orders); four API routes; v8 upload list, Versions section and version comparison in the photo view (I14); translations; knowledge map, README, roadmap.
- **Out of scope:** v7 UI (N4); retention limits (N8); webhooks and notifications for versions (N5); per-version dates (N9); matching outside the target album (N3).

## Dependencies & Interfaces

- `size_variants` schema and its indexes (migrations `2021_12_04_181200`, `2026_11_06_000001`).
- `SizeVariant`, `SizeVariants`, `HasManySizeVariants`, `SizeVariantGroupedWithRandomSuffixNamingStrategy`.
- `Photo\Create` and its pipes (`Init`, `Standalone`, `Shared`), `InitDTO`, `StandaloneDTO`.
- `PhotoFileLock` (Feature 126, ADR-126-04); `NotTrashedScope` pattern (Feature 119, ADR-119-01).
- `SizeVariant\Delete`, `PhotosToBeDeletedDTO` (faces cleanup), `Ghostbuster`, `Spaces`, `RecomputeAlbumSizeJob`, `OrderItem`.
- `UploadStatus`, `UploadStatusEntry`, `ProcessImageJob` (Feature 116).
- `PhotoSaved` and its listeners (covers, album size, managed cache).
- `ServesSizeVariantAssetTrait`, `ResolvesSizeVariantAssetTrait` (binary passthrough, Feature 056/113).
- `ConfigIntegrity::PRO_FIELDS`, `support:pro` middleware.
- v8: `resources/js/v8/utils/uploadList.ts` and the upload modal, `resources/js/v8/components/drawers/PhotoDetails.vue`, `services/asset-url.ts`.
- v8 photo view (I14): `PhotoPanel.vue` (what it shows in place of the photo), `definePanelShortcuts` (`usePanelShortcuts.ts`, shared by every gallery view), `USidebar` (slide-over below `lg`), `utils/photoView.ts` (`imageViewModeOf`, the rule `compare_variant` mirrors). Reference for the slider: PrimeVue 4.5.5 `ImageCompare` (already in `node_modules` for v7; OpenVue is its fork), ported, not imported (NFR-134-08).

## Assumptions & Risks

- **Assumptions:** the SQLite test DB can be migrated up and down locally; `tests/Samples/classic-car.heic` converts on the local Imagick (as `RawUploadImagickTest`); upload trust level defaults to `trusted`.
- **Risks / Mitigations:**
  - A raw `size_variants` join is missed → old image shown. Mitigation: guard test first (I3), audit list in the spec appendix.
  - An all-version reader goes through the scope by mistake → orphaned files or a buyer losing a file. Mitigation: tests for delete, purge, ghostbuster, orders (I2).
  - Pipes reload `$photo->size_variants` from the DB during the pending phase → they would see version 0. Mitigation: the pending set is installed with `setRelation()`; I6 test asserts the new original is the pending one; any pipe that calls `load()`/`refresh()` is moved after the switch.
  - Unique index violations during a shift on MySQL/PostgreSQL. Mitigation: scratch negative values (ADR-134-01); operator runs the version tests on MySQL before merge.
  - `executePipeOnDTO()` deletes the photo on failure. Mitigation: the version branch has its own executor (I6).

## Implementation Drift Gate

Run 2026-12-17 by the agent with T-134-01 … 25 and 27 … 32 done; T-134-26 (v8 upload row label) waited on Q-134-12, so the gate was partial.

Rerun 2026-12-20 by the agent, complete: Q-134-12 answered (A) and I11 done, every task T-134-01 … 74 checked, no open question. Each row below names the code and the tests that cover it as of the I11 change on top of 09776e5a2; FR-134-09 and FR-134-11 updated, NFR-134-04 added.

Correction 2026-12-21: the rerun missed that DO-134-09 names a model while I22 wrote none (`VersionChecksums` used `DB::table()`); the owner found it. Fixed in I26. The other DO-134 rows were then checked one by one against the code (classes, enum case, DTO fields, config, v8 components and store): all present.

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-134-01 setting, SE (I15) | migration `2026_12_15_000002`, `ConfigIntegrity::SE_FIELDS`, `FindVersionTarget::isEnabled()` | `FindVersionTargetTest` (setting off, free edition, SE enough), `PhotoVersionUploadTest` (setting off), `ConfigIntegrityTest`, `ConfigTranslationKeysTest` |
| FR-134-02 … 04 matching | `Init\FindVersionTarget` | `FindVersionTargetTest` (17 cases), `PhotoVersionUploadTest` (video, duplicate) |
| FR-134-05 pending set, switch, failure | `Version\*` pipes, `Create::handleVersion()`, `VersionShifter`, `DiscardPendingVersion` | `VersionShifterTest`, `PhotoVersionUploadTest` (versions, failure, busy lock, leftovers), `PhotoVersionRawTest` |
| FR-134-06 current-version reads | `CurrentVersionScope`, helper in 11 raw readers, opt-outs | `CurrentVersionScopeTest`, `PhotoVersionReadsTest` (mutation-checked both ways), `SizeVariantVersionGuardTest` |
| FR-134-07 delete | raw purge (unchanged), `SizeVariant\Delete::allVersions()` | `PurgeTrashServiceTest` (versions, pending, sold) |
| FR-134-08 operations on version 0 | relation scope, `OversizedOriginalsQuery` | `PhotoVersionUploadTest` (rotate), existing resize tests |
| FR-134-09 `versioned` status | `UploadStatus::VERSIONED`, `UploadStatusEntry`, `ProcessImageJob` | `UploadStatusEntryTest`, `PhotoVersionUploadTest` (status query; last chunk `versioned`, `completed`, none on another queue), `UploadingLine.test.ts` ("New version", kept on remount); `UploadMetaResource::$status`, `PhotoController::outcomeOf()`, `UploadingLine.vue` (I11, Q-134-12 A) |
| FR-134-10 channels | `Create::add()` | `PhotoVersionUploadTest` (web), `SyncTest` (`lychee:sync`) |
| FR-134-11 photo row | `Version\RefreshFileMetadata` (Feature 131 position backups included, I25), `PromoteVersion` | `PhotoVersionUploadTest` (fields refreshed and kept; position and `initial_*` on a new version and a restore) |
| NFR-134-04 setting off or free edition | `FindVersionTarget::isEnabled()` (no lookup) | `FindVersionTargetTest` (setting off, free edition), `PhotoVersionUploadTest::testWithTheSettingOffASecondPhotoIsMade` |
| FR-134-12 derived data, storage | `ForgetImageData`, raw storage readers | `PhotoVersionUploadTest`, `VersionStorageFiguresTest` |
| FR-134-13 `PhotoSaved` | `Version\AnnounceVersion`, `DeleteVersion` | `PhotoVersionUploadTest` (event and previous dates) |
| FR-134-14 orders | `OrderItem::size_variant()` | `OrderItemTest` |
| FR-134-15 list and file | `PhotoVersionsController`, `ListPhotoVersions` (`compareVariantOf()`), requests | `PhotoVersionRoutesTest` (incl. `compare_variant`, 2026-12-18) |
| FR-134-16 restore | `RestoreVersion` | `PhotoVersionRoutesTest`, `PhotoVersionUploadTest` (restore with real files) |
| FR-134-17 delete a version | `DeleteVersion` | `PhotoVersionRoutesTest` |
| FR-134-18 v8 versions drawer (I16, 2026-12-19) | `PhotoVersionsDrawer.vue`, `PhotoVersions.vue` (the list), `PhotoHeader.vue` (`[ \| ]`), `PhotoPanel.vue` (list asked per photo, drawer placed beside or below, one end-side drawer at a time), `PhotoVersionsState`, `definePanelShortcuts` | `PhotoVersionsState.test.ts`, `PhotoVersionsDrawer.test.ts`, `PhotoHeader.test.ts`, `PhotoPanel.test.ts`, `usePanelShortcuts.test.ts`; manual browser pass left to the operator |
| FR-134-19 comparison (2026-12-18) | `ImageCompare.vue`, `PhotoVersionCompare.vue`, `PhotoVersionsState`, `PhotoPanel.vue`, `definePanelShortcuts`, `PhotoVersions.vue` (⇆, drawer closed below `lg`) | `ImageCompare.test.ts`, `PhotoVersionsState.test.ts`, `PhotoVersionCompare.test.ts`, `usePanelShortcuts.test.ts`, `PhotoPanel.test.ts`; touch and narrow screen left to the operator |
| FR-134-20 manual upload (I17, I18, 2026-12-20) | `POST /api/v2/Photo::version`, `UploadPhotoVersionRequest`, `PhotoVersionsController::upload`, `HasChunkSequenceTrait`, `ReceivesUploadChunksTrait`, `VersionUploadRight`, `ProcessImageJob::$version_of`, `Create::add()`, `FindVersionTarget::givenTarget()`, `MediaKind`, `VersionMediaKindException` | `PhotoVersionManualUploadTest` (14: rights, other name, no album, admin, video, duplicates), `PhotoVersionRoutesTest` (`can_upload`, 5), `ChunkedUploadReplayTest`, `UploadStatusJobTest`, `PhotoAddTest` unchanged |
| FR-134-21 v8 manual upload (I19, I20, 2026-12-20) | `PhotoVersionsState` (`can_upload`, `hasVersionsEntry`, `openDrawer`, `uploadVersion`), `photo-versions-service.ts`, `useVersionUpload.ts`, `PhotoVersionsDrawer.vue`, `PhotoHeader.vue`, `photoViewContextMenu.ts`, `PhotoPanel.vue`, `useVersionsDrawer.ts` | `PhotoVersionsState.test.ts`, `useVersionUpload.test.ts`, `PhotoVersionsDrawer.test.ts`, `PhotoHeader.test.ts`, `photoViewContextMenu.test.ts`, `PhotoPanel.test.ts`; browser pass left to the operator |
| N6, DO-134-09 kept hashes and older-version duplicates (I22, I23, 2026-12-20) | migration `2026_12_20_000001`, model `PhotoVersionChecksum` (I26), `SizeVariant::version_checksum`, `VersionChecksums`, `PromoteVersion::switchVersion()`, `RestoreVersion`, `FindDuplicate`, `InitDTO::$duplicate_is_older_version`, `DuplicateDTO` | `PhotoVersionChecksumsTest` (10; restore and resync cases mutation-checked), `PhotoVersionUploadTest::testTheFileOfAnOlderVersionIsADuplicate` (S-134-40 rewritten) |
| NFR-134-01 no `MAX` | `VersionShifter` | `VersionShifterTest::testShiftsNeverComputeAMaximum` |
| NFR-134-02 atomic switch | `PromoteVersion::switchVersion()`, `PhotoFileLock` | failure and busy-lock tests |
| NFR-134-03 indexes | migration `2026_12_15_000001` | MySQL `EXPLAIN` left to the operator |
| NFR-134-05 guard | `SizeVariantVersionGuardTest` | self-test of the scanner |
| NFR-134-06 migration | up and down | run on the SQLite test DB (2026-12-17) |
| NFR-134-07 translations | `lang/*/all_settings.php`, `lang/*/gallery.php` (Ukrainian added after the rebase, all 24 locales translated 2026-12-18) | `LangTest`, `ConfigTranslationKeysTest` |
| NFR-134-08 no dependency | `ImageCompare.vue` | `package.json` unchanged |

Findings fixed during the gate or implementation:
- 2026-12-20 (I22, I23): a test whose first file had equal hashes could not tell a kept pair from a rehash, and the resync pipes only fill empty fields, so a resync test on a full photo saw nothing; both tests now set up a difference and were run against the code without the change (red) and with it (green).
- 2026-12-20 (I18): on a `sync` queue a skipped duplicate answers the last chunk 409, as for `POST /Photo`, so no status can be read: the drawer shows a 409 as a warning with the server's message (FR-134-21, S-134-44).
- A web upload keeps the extension in the title, an import does not: names are compared without a media extension on both sides (spec FR-134-02, Q-134-02 note).
- `Shared\Save` syncs tags to the pipeline's empty list: not used for versions.
- `ServesSizeVariantAssetTrait::fallback()` reads the current version: the version file route serves the exact variant only.
- Model lookups run before authorization in `BaseApiRequest`: the version file route resolves the variant in the controller, so a user without edit right gets 403 for any version.
- `lychee:ghostbuster` deleted the whole photo for a broken file: for older versions it now deletes that variant only.
- Pre-existing, not changed: `--removeZombiePhotos` drops every encoded placeholder (its `short_path` holds base64, not a file).

Lessons: the shared test DB was stale (Feature 129 migration edited after it ran); every run used a scratch SQLite file (`DB_DATABASE=…`). I15 (2026-12-18): upload tests failed at random with `mkdir(): Permission denied` because 16 first-level folders of `public/uploads/*` belong to `www-data` (made by the Docker dev app); runs used `LYCHEE_UPLOADS=<scratch dir>/` instead. The local test DB row of `photo_versioning_enabled` was set to level 1 by hand (migration edited in place), as a fresh migration gives. Pre-existing local failures seen and left: `SearchV3ParityTest` (timezone), `PhotoZipUploadTest` and `SafeZipExtractorTest` (zip extraction).

## Increment Map

1. **I1 – Schema, setting, model**
   - _Goal:_ `size_variants.version` with its indexes; `photo_versioning_enabled`; model aware of versions (DO-134-01, DO-134-02).
   - _Preconditions:_ spec Ready, ADR-134-01.
   - _Steps:_ migration `2026_12_15_000001_add_version_to_size_variants` (column signed int default 0, unique (`photo_id`, `type`, `version`) replacing (`photo_id`, `type`), covering index with `version`; `down()` per NFR-134-06); config migration `2026_12_15_000002_add_photo_versioning_config` (`BaseConfigMigration`, level 2, Image Processing); `ConfigIntegrity::PRO_FIELDS`; `SizeVariant` fillable and cast; `SizeVariants` gets a version (default 0) used by `create()`; `SizeVariantFactory` state `version(int)`.
   - _Commands:_ on a scratch copy of the SQLite test DB (`DB_CONNECTION=sqlite DB_DATABASE=<scratch copy>`), never the shared one (rolling back drops older versions, and `2026_12_20_000001` the kept hashes): `migrate`, seed a current, an older, a sold older and a pending variant, `migrate:status` to count the migrations rolled back before `2026_12_15_000001_add_version_to_size_variants` (those of a later batch, and of its batch with a later name: rollback goes by batch, then name, newest first), `migrate:rollback --step=<that count + 1>` so the rollback reaches it, check the rows, `migrate` again (corrected 2026-12-21: `--step=2` from the latest migration does not reach it once later ones exist; I28 ran it so); `php artisan test --filter=SizeVariantsVersionTest`; `make phpstan`.
   - _Exit:_ up and down run clean on SQLite; existing size variant tests green.

2. **I2 – Current-version scope and all-version readers**
   - _Goal:_ `CurrentVersionScope` on `SizeVariant`; every all-version reader opts out (FR-134-06, 07, 12, 14).
   - _Steps:_ tests first: `CurrentVersionScopeTest` (relation and `SizeVariant::query()` hide version 1 and -1; helper on a raw join), `OrderItemTest` (variant of version 1 still delivered, S-134-23), `GhostbusterTest` (older and pending files kept, S-134-21), `PhotoDeleteTest`/purge (every version removed, sold kept, S-134-19), `Spaces`/album size (S-134-28). Then the scope, `withoutGlobalScope` in `OrderItem::size_variant()`, `Ghostbuster`, `PhotosToBeDeletedDTO`, `SizeVariant\Delete`, `DBIntegrityCheck`, `Spaces`, `RecomputeAlbumSizeJob`.
   - _Commands:_ `php artisan test --filter=CurrentVersionScopeTest`, `--filter=OrderItemTest`, `--filter=GhostbusterTest`, `--filter=PhotoDeleteTest`, `--filter=VersionStorageFiguresTest`, `--filter=RecomputeAlbumSizeJobTest`; `make phpstan`.
   - _Exit:_ listed tests green.

3. **I3 – Raw-join audit and guard**
   - _Goal:_ every raw listing/serving join filters `version = 0` (FR-134-06, NFR-134-05).
   - _Steps:_ `SizeVariantVersionGuardTest` first (scans `app/` for raw `size_variants` reads; allow-list of all-version readers; fails today). Then the helper in `HasHeaderUrl`, `RSS\Generate`, `JoinsRatioSizeVariants`, `ResolveProtectedPhotos`, `OversizedOriginalsQuery`, `DuplicateFinder`, `ResolvesSizeVariantAssetTrait`, `QueryPhotoPlaceholders`, `CountSizeVariantsCheck`, `ComputeInsights` (storage parts all versions, Q-134-09), relations `HasAlbumThumb`/`Thumb` if raw. Feature_v2 `PhotoVersionReadsTest` with factory-made version 1 rows: album photos, ratio, placeholders, urls, details, timeline, search, RSS, covers, `/Asset`, ZIP, map, MCP `get_photo` (S-134-20).
   - _Commands:_ `php artisan test --filter=SizeVariantVersionGuardTest`, `--filter=PhotoVersionReadsTest`, plus the existing classes of each touched reader; `make phpstan`.
   - _Exit:_ guard and reads tests green. Split into I3a (guard, listing tier) and I3b (others) if over 90 minutes.

4. **I4 – VersionShifter**
   - _Goal:_ the shift statements of ADR-134-01 in one class (DO-134-04, NFR-134-01).
   - _Steps:_ `VersionShifterTest` first (Unit with DB): promote pending with and without RAW kept; restore k with and without RAW of its own; close gap after delete; discard pending; query log has no `MAX(`; three successive promotes give 0, 1, 2. Then `App\Actions\Photo\Versions\VersionShifter` (`promotePending()`, `restore()`, `closeGap()`), statements only, no branching beyond the RAW predicate helper.
   - _Commands:_ `php artisan test --filter=VersionShifterTest`; `make phpstan`.
   - _Exit:_ green.

5. **I5 – Matching**
   - _Goal:_ decide the version target (FR-134-01 … 04).
   - _Steps:_ `FindVersionTargetTest` first (Unit with DB, `InitDTO` stub): setting off / non-Pro → none; Unsorted and smart album → none; name exact and case-sensitive; RAW name source; trashed excluded; kind filter; two candidates → none; other owner → none; admin → target; non-`trusted` → none. Then `Init\FindVersionTarget` pipe (small pure helpers: `uploadName()`, `sameKind()`, `mayVersion()`), `InitDTO::$version_target`, span `photo.find_version_target`.
   - _Commands:_ `php artisan test --filter=FindVersionTargetTest`; `make phpstan`.
   - _Exit:_ green; pipe not yet wired.

6. **I6 – Version branch of Create (core)**
   - _Goal:_ pending set, switch, failure handling (FR-134-05, 10, 13, NFR-134-02).
   - _Steps:_ `PhotoVersionUploadTest` (ImageProcessing, `BaseApiWithDataTest`) first: S-134-01, 02, 03, 04, 05, 06, 07, 08, 09, 10, 13 … 16, 22, 29, 30. Then `Create::add()` wires `FindVersionTarget` after `FindLivePartner` and calls `handleVersion()` under `PhotoFileLock`; `VersionDTO` (or `StandaloneDTO` with the existing photo); pipes `Version\DiscardPendingVersion`, `Version\StartPendingVersion` (`setRelation('size_variants', SizeVariants` at -1`)`), then the standalone generation pipes, `Version\PromoteVersion` (transaction, row lock, `VersionShifter::promotePending()`, photo save, `PhotoSaved` with previous dates); own executor that discards the pending set on failure and never deletes the photo; `Create::isVersion()`.
   - _Commands:_ `php artisan test --filter=PhotoVersionUploadTest`, `--filter=PhotoAddTest`, `--filter=PhotoRotateTest`; `make phpstan`.
   - _Exit:_ green; no metadata refresh yet beyond checksums.

7. **I7 – Metadata and derived data**
   - _Goal:_ FR-134-11, FR-134-12 on a new version.
   - _Steps:_ tests first in `PhotoVersionUploadTest` (S-134-17, 18) and `PhotoVersionRawTest` with the HEIC sample (S-134-11, 12). Then `Version\ResetFileMetadata` (clears the FR-134-11 fields before `HydrateMetadata`), skip of `ApplyUserProvidedMetadata`, `ApplyXmpData`, tags and Motion Photo pipes; `Version\ResetDerivedData` after the switch (faces through a helper extracted from `PhotosToBeDeletedDTO::collectFacesOfChunk()` and the delete path, NSFW findings, statuses), `StoreLightroomEdit` replace/delete, `ExtractColourPalette` overwrite, auto-scan pipes, `GeodecodeLocation`, `UploadSizeVariantsToS3`, `DispatchResizeOriginal` after the switch.
   - _Commands:_ `php artisan test --filter=PhotoVersionUploadTest`, `--filter=PhotoVersionRawTest`, `--filter=ImportLightroomEditTest`; `make phpstan`.
   - _Exit:_ green.

8. **I8 – Upload status**
   - _Goal:_ `versioned` outcome (FR-134-09, DO-134-05).
   - _Steps:_ test first (`PhotoVersionUploadTest`: sync response and `GET /api/v2/Photo::uploadStatus` give `versioned` with the existing id). Then `UploadStatus::VERSIONED`, `UploadStatusEntry::ofPhoto()` takes an outcome, `ProcessImageJob`, the sync upload path; `php artisan typescript:transform`.
   - _Commands:_ `php artisan test --filter=PhotoVersionUploadTest`, `--filter=UploadStatusEntryTest`, `--filter=UploadStatusTest`; `make phpstan`.
   - _Exit:_ green.

9. **I9 – Version list and file routes**
   - _Goal:_ API-134-01, API-134-02 (FR-134-15).
   - _Steps:_ `PhotoVersionRoutesTest` first (S-134-24, 25: owner, admin, viewer 403, guest 401, non-Pro 402, missing version/variant 404). Then requests (`CAN_EDIT`), `PhotoVersionsController::index()`/`file()`, `PhotoVersionsResource`/`PhotoVersionResource`, routes with `support:pro` (the file route without the JSON content-type middleware, like `/Faces/{face_id}/photo/{variant}`), `typescript:transform`.
   - _Commands:_ `php artisan test --filter=PhotoVersionRoutesTest`; `make phpstan`.
   - _Exit:_ green.

10. **I10 – Restore and delete routes**
    - _Goal:_ API-134-03, API-134-04 (FR-134-16, 17).
    - _Steps:_ tests first in `PhotoVersionRoutesTest` (S-134-26, 27, 29). Then `Photo\Versions\RestoreVersion` (lock, `VersionShifter::restore()`, metadata read from the restored original through a local copy, I7 resets and derived data, `PhotoSaved`) and `Photo\Versions\DeleteVersion` (lock, `SizeVariant\Delete`, `closeGap()`, `PhotoSaved`); requests and controller actions; 409 on lock timeout as in `PhotoController::rotateLocked()`.
    - _Commands:_ `php artisan test --filter=PhotoVersionRoutesTest`; `make phpstan`.
    - _Exit:_ green.

11. **I11 – v8 upload list (UI-134-01; Q-134-12 A, owner 2026-12-20)**
    - _Goal:_ on a `sync` queue the last chunk's answer carries the outcome, and the row of a `versioned` upload reads "New version".
    - _Steps:_ tests first (T-134-73): `PhotoVersionUploadTest` (last chunk `status` `versioned`, a new photo `completed`, async queue none) and a new `UploadingLine.test.ts` (label on `versioned`, "Finished" otherwise, label kept for a row mounted after its upload); run red. Then `UploadMetaResource::$status`, `PhotoController::process()` reading the recorded entry on `sync`, `typescript:transform`, `UploadingLine.vue` (the label passed as the completed message the panel keeps), `dialogs.upload.new_version` in 25 locales (T-134-26). Drift gate rerun (T-134-74).
    - _Commands:_ `php artisan test --filter=PhotoVersionUploadTest`, `--filter=UploadStatusJobTest`, `--filter=LangTest`; `vp test` on the new file; `vp check --fix <changed paths>`, `vp run typecheck`; `vendor/bin/php-cs-fixer fix`; `make phpstan`.
    - _Exit:_ listed tests green; drift gate complete.

12. **I12 – v8 Versions section**
    - _Goal:_ UI-134-02 … 04 (FR-134-18).
    - _Steps:_ `photo-versions-service.ts` (list, file URL, restore, delete); a `PhotoVersions.vue` section in `PhotoDetails.vue` shown on Pro with `can_edit` and more than one version; thumbnails through `services/asset-url.ts`; confirm dialogs; toasts; translations in every locale.
    - _Commands:_ `vp check --fix <changed paths>`, `vp run typecheck`.
    - _Exit:_ typecheck green; manual browser pass listed for the operator.

13. **I13 – Channels, docs, drift gate**
    - _Goal:_ FR-134-10 coverage and documentation.
    - _Steps:_ `lychee:sync` re-run case in `SyncTest` (CLI-134-02); knowledge map entries; `app/Actions/Photo/README.md`; roadmap row; drift gate report below; `vendor/bin/php-cs-fixer fix` on changed PHP files; `make phpstan` and `php8.4 vendor/bin/phpstan`.
    - _Commands:_ `php artisan test --filter=SyncTest` and every class above, one at a time.
    - _Exit:_ drift gate recorded.

14. **I14 – Version comparison (FR-134-19, Q-134-13 B, Q-134-14 A)**
    - _Goal:_ compare two versions with a before/after slider in place of the photo (UI-134-05, DO-134-07), no new dependency (NFR-134-08).
    - _Steps:_
      - I14a server: `compare_variant` cases in `PhotoVersionRoutesTest` first (S-134-33: medium, original fallback, video null, RAW without medium null); then `ListPhotoVersions::do(Photo)` with a small pure `compareVariantOf()` and the resource field (`LiteralTypeScriptType`); `php artisan typescript:transform`.
      - I14b slider: `ImageCompare.test.ts` first (handle at 50 %, input moves the clip, label, left to right, slots); then `resources/js/v8/components/ImageCompare.vue` (the PrimeVue structure: both images stacked, the second clipped with `clip-path` at the value, a transparent full-height `input[type=range]` whose thumb is the handle; Tailwind classes, a lucide grip on the handle line).
      - I14c state: `PhotoVersionsState.test.ts` first (open on `k` gives `k` left and current right; side options exclude the other side and versions without `compare_variant`; close; loading another photo ends it); then the Pinia store `stores/PhotoVersionsState.ts`; `PhotoVersions.vue` reads its list from the store and gains the ⇆ button; delete and restore end the comparison.
      - I14d view: `PhotoVersionCompare.test.ts` and compare cases in `PhotoPanel.test.ts` first (two selects labelled, both files fetched through the service, ✕ ends; while comparing the panel renders neither `PhotoBox`, previous/next, overlays, dock nor context menu; photo change and unmount end it; panel shortcuts reduced to Escape); then `PhotoVersionCompare.vue`, the `PhotoPanel.vue` wiring, the gate in `definePanelShortcuts`, the wheel guard, the drawer closed below `lg`; translations in every locale.
    - _Commands:_ `php artisan test --filter=PhotoVersionRoutesTest`; `vp test resources/js/tests/v8/components/ImageCompare.test.ts` (and each new or touched test file); `vp check --fix <changed paths>`; `vp run typecheck`; `make phpstan`; `php8.4 vendor/bin/phpstan`; `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <changed PHP files>`; `php artisan test --filter=LangTest`.
    - _Exit:_ listed tests green; manual browser pass (pointer, touch, narrow screen) listed for the operator.

15. **I15 – SE instead of Pro (Q-134-06 B, owner 2026-12-18)**
    - _Goal:_ creating and managing versions need SE (Pro and Signature included) instead of Pro (FR-134-01, FR-134-15 … 18, DO-134-02).
    - _Steps:_ tests first: `FindVersionTargetTest` (SE finds the photo, free finds none), `PhotoVersionRoutesTest` (setUp on SE; the 402 cases pinned to the free edition with `requireSe(Status::FREE_EDITION)`, since `resetSe()` picks up a local licence), `PhotoVersionUploadTest`, `PhotoVersionRawTest` and the `SyncTest` version case on SE. Then the four routes `support:se`, `FindVersionTarget::isEnabled()` on `is_supporter()`, `photo_versioning_enabled` moved from `ConfigIntegrity::PRO_FIELDS` to `SE_FIELDS` (the middleware sets the level of existing rows on every request), the setting migration edited in place (level 1, unreleased), `PhotoDetails.vue` on `is_se_enabled`, comments.
    - _Commands:_ `php artisan test --filter=FindVersionTargetTest`, `--filter=PhotoVersionRoutesTest`, `--filter=PhotoVersionUploadTest`, `--filter=PhotoVersionRawTest`, `--filter=SyncTest`, one at a time; `vendor/bin/php-cs-fixer fix <changed PHP files>`; `make phpstan`; `vp check --fix <changed paths>`; `vp run typecheck`.
    - _Exit:_ listed tests green; no `support:pro` or `is_pro` left in Feature 134 code.

16. **I16 – Versions drawer (FR-134-18, FR-134-19; Q-134-15 A, Q-134-16 A, Q-134-17 A; owner 2026-12-19)**
    - _Goal:_ the versions leave the details drawer for a drawer of their own, opened with the comparison from a `[ | ]` button in the photo header (UI-134-02, UI-134-05, UI-134-06); from the bottom on screens taller than wide below `lg`; the pointer over a side of the comparison tints that version's row.
    - _Steps:_
      - I16a state: `PhotoVersionsState.test.ts` first (list asked per photo, a stale answer ignored, a refusal is no versions, a reload keeps the drawer; `hasVersions`; `openVersions` compares the newest older version with a `compare_variant` or opens the drawer alone; `toggleVersions`, `closeVersions` end both; one version left closes the drawer; `pointed` cleared with the comparison; `reset`); then the store.
      - I16b drawer: `PhotoVersionsDrawer.test.ts` first (title, ✕ ends both, the list inside, the scrolling-drawer class, the pointed row tinted, ⇆ toggles); then `PhotoVersionsDrawer.vue` (a shell placed beside or below) around `PhotoVersions.vue` (now the list only: reads the store, thumbnails when shown, no own loading, no drawer closing); `PhotoDetails.vue` without versions.
      - I16c wiring: `PhotoHeader.test.ts`, `PhotoPanel.test.ts`, `usePanelShortcuts.test.ts`, `PhotoVersionCompare.test.ts` cases first (the button only with versions, pressed while open, toggles; the list asked for an editor on SE only, again on another photo; the drawer beside or below by orientation and width; one end-side drawer at a time; Escape ends both, or closes the drawer when nothing is compared; ✕ Close ends both; the side under the pointer told, for the row); then the header button, the panel wiring, the shortcuts and the highlight.
    - _Commands:_ `vp test <each new or touched test file>`; `vp check --fix <changed paths>`; `vp run typecheck`.
    - _Exit:_ listed tests green; manual browser pass (side and bottom placement, hover, Escape) listed for the operator.

17. **I17 – Manual upload: route, rights, list flag (FR-134-15, FR-134-20; Q-134-20 B)**
    - _Goal:_ `POST /api/v2/Photo::version` receives a file in chunks for a photo, for the rule of FR-134-20 only, and hands it to `ProcessImageJob` with `version_of`; the version list says `can_upload`.
    - _Steps:_ tests first: `PhotoVersionManualUploadTest` rights cases (S-134-42: 402, 401, 403 setting off, 403 shared editor, 403 untrusted owner, 404 unknown and trashed photo) and `PhotoVersionRoutesTest` `can_upload` cases (S-134-45), run red. Then `VersionUploadRight` (one pure rule), `PhotoVersionsResource::$can_upload`, `ListPhotoVersions::do(Photo, ?User)`, the chunk handling shared with `POST /api/v2/Photo` (request trait `HasChunkSequenceTrait`, controller trait `ReceivesUploadChunksTrait`, `PhotoController::upload` moved onto them unchanged), `UploadPhotoVersionRequest`, `PhotoVersionsController::upload` (span `photo.upload_version`), the route with `support:se` and multipart; `ProcessImageJob` takes `version_of` (stored, not yet used); `php artisan typescript:transform`.
    - _Commands:_ `php artisan test --filter=PhotoVersionManualUploadTest`, `--filter=PhotoVersionRoutesTest`, `--filter=UploadPhotoTest` (or the upload classes touching `POST /Photo`), one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.
    - _Exit:_ listed tests green; `POST /api/v2/Photo` tests unchanged and green.

18. **I18 – Manual upload: the job makes the version (FR-134-20; Q-134-21 B)**
    - _Goal:_ a manual upload becomes a version of the given photo whatever its name, follows today's duplicate rule, keeps the media kind, never creates a photo.
    - _Steps:_ tests first: `PhotoVersionManualUploadTest` S-134-41 (another name, versions 0 and 1, status `versioned`, a photo in no album, admin on another's photo), S-134-43 (video for an image photo: `failed`, photo unchanged, no pending row), S-134-44 (the current file: `duplicate`; with `skip_duplicates`: `skipped`; another photo's file: `duplicate`, no album linked, no version), run red. Then `ImportParam::$version_of`, `InitDTO::$version_of`, `Create::add()` without `FindLivePartner` for a manual upload and refusing to fall through to a new photo, `FindVersionTarget` reading the given photo (rights again, `MediaKind`), `MediaKind` shared with the same-name path, `VersionMediaKindException` (422).
    - _Commands:_ `php artisan test --filter=PhotoVersionManualUploadTest`, `--filter=PhotoVersionUploadTest`, `--filter=FindVersionTargetTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`; `SizeVariantVersionGuardTest`.
    - _Exit:_ listed tests green.

19. **I19 – v8 state: entry rule and upload flow (FR-134-18, FR-134-21; Q-134-19 A, Q-134-22 A)**
    - _Goal:_ the store knows `can_upload`, opens the drawer for a single version when uploading is allowed, and runs one manual upload: chunks with progress, then the status asked until an outcome.
    - _Steps:_ tests first in `PhotoVersionsState.test.ts` (S-134-46: `can_upload` kept from the list, `hasVersionsEntry`, `openVersions` with one version opens the drawer alone, a delete leaving one version keeps the drawer with `can_upload`; S-134-47 with fake timers and a mocked service: progress, Processing…, status asked at once then every 2 s while `processing`, `versioned` → reload callback, `duplicate`/`skipped` → warning, `failed`/`unknown`/chunk error → error, `reset` or another photo stops it), run red. Then `PhotoVersionsService.upload` (chunked, `Photo::version`) and `uploadStatus`, the store state and actions.
    - _Commands:_ `vp test resources/js/tests/stores/PhotoVersionsState.test.ts`; `vp run typecheck`.
    - _Exit:_ store tests green.

20. **I20 – v8 UI: drawer button, progress row, header, right-click entry, translations (FR-134-18, FR-134-21, UI-134-06 … 08)**
    - _Goal:_ the drawer header ⤒ and progress row, `[ | ]` for a single version with `can_upload`, the right-click entry opening the drawer and the file picker, four strings in every locale.
    - _Steps:_ tests first: `PhotoVersionsDrawer.test.ts` (⤒ only with `can_upload`, disabled during an upload, the progress row's name, share and Processing…), `PhotoHeader.test.ts` (`[ | ]` with one version and `can_upload`), `photoViewContextMenu.test.ts` (the entry with `can_upload_version` only), `PhotoPanel.test.ts` (the entry opens the drawer and asks for a file), run red. Then `PhotoVersionsDrawer.vue`, `PhotoHeader.vue`, `photoViewContextMenu.ts`, `PhotoPanel.vue`, a `useVersionUpload` composable (file picker, toasts, reload), `gallery.photo.versions.upload`, `processing`, `upload_duplicate`, `upload_failed` in 25 locales.
    - _Commands:_ `vp test` on the four files; `vp check --fix <changed paths>`; `vp run typecheck`; `php artisan test --filter=LangTest`.
    - _Exit:_ listed tests green.

21. **I21 – Quality gate and docs**
    - _Goal:_ the extension leaves the build green and documented.
    - _Steps:_ `vendor/bin/php-cs-fixer fix`, `make phpstan`, every touched test class one at a time, `vp check --fix <changed paths>`, `vp run typecheck`; knowledge map entry, `app/Actions/Photo/README.md`, roadmap progress line; manual browser pass (upload from the drawer and from the menu, a duplicate, a video on a photo, an async queue) listed for the operator.
    - _Exit:_ gate green; drift recorded below.

22. **I22 – Kept hashes of older versions (DO-134-09, FR-134-05, FR-134-16, FR-134-17; Q-134-24 A)**
    - _Goal:_ a version that stops being current keeps the photo row's `checksum` and `original_checksum` in `photo_version_checksums`, keyed by its original; a restore takes them back; a version delete removes them.
    - _Steps:_ tests first: `PhotoVersionChecksumsTest` (S-134-49: kept at a new version, given back and swapped at a restore, removed with a deleted version), run red. Then migration `2026_12_20_000001_create_photo_version_checksums_table`, `Photo\Versions\VersionChecksums` (`keepCurrent`, `kept`, `forget`, `photosWith`), `PromoteVersion::switchVersion()` keeps the replaced pair before saving the photo, `RestoreVersion` takes version `k`'s pair (rehash only when none was kept) and forgets it inside the switch, the guard's allow-list.
    - _Commands:_ `php artisan test --filter=PhotoVersionChecksumsTest`, `--filter=PhotoVersionUploadTest`, `--filter=PhotoVersionRoutesTest`, `--filter=SizeVariantVersionGuardTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.
    - _Exit:_ listed tests green.

23. **I23 – Older versions' files are duplicates (N6, FR-134-02, FR-134-20; Q-134-23 A)**
    - _Goal:_ `FindDuplicate` also matches the kept hashes; such a match follows the duplicate rule without metadata resync.
    - _Steps:_ tests first in `PhotoVersionChecksumsTest`: S-134-48 (scenario 4, and with `skip_duplicates`), S-134-50 (import with resync leaves the metadata), S-134-51 (trashed photo, detached original), S-134-52 (`Photo::version`); `PhotoVersionUploadTest::testTheFileOfAnOlderVersionIsADuplicate` replaces the S-134-40 test; run red. Then `FindDuplicate` (current hashes first, then `VersionChecksums::photosWith()` through `Photo::query()` so trashed photos stay out), `InitDTO::$duplicate_is_older_version`, `DuplicateDTO` without resync for it.
    - _Commands:_ `php artisan test --filter=PhotoVersionChecksumsTest`, `--filter=PhotoVersionUploadTest`, `--filter=PhotoVersionManualUploadTest`, `--filter=SyncTest`, `--filter=PhotoAddTest`, `--filter=SizeVariantVersionGuardTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.
    - _Exit:_ listed tests green.

24. **I24 – Quality gate and docs**
    - _Steps:_ formatter, phpstan, every touched class; migration run on the SQLite test DB through the suite (no migration test); knowledge map, `app/Actions/Photo/README.md`, roadmap; the operator runs the migration on the dev MySQL.

25. **I25 – Feature 131 position backups on versions (FR-134-11, S-134-53; owner 2026-12-20)**
    - _Goal:_ master brought Feature 131 (GPS edit, #5116): a photo keeps its file's position in `initial_latitude`, `initial_longitude`, `initial_altitude`. A new version and a restore refresh the position from the file, so they refresh the backups too, as `initial_taken_at` already is.
    - _Steps:_ test first in `PhotoVersionUploadTest` (edited position, new version, restore), run red; then `RefreshFileMetadata::refresh()` writes the three backups.
    - _Commands:_ `php artisan test --filter=PhotoVersionUploadTest`, `--filter=PhotoGpsHydrationTest`, `--filter=PhotoVersionChecksumsTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

26. **I26 – The kept hashes as a model (DO-134-09; owner 2026-12-21)**
    - _Goal:_ DO-134-09 names a model; I22 wrote the table and `VersionChecksums` without one. The model states the three columns and what each hash is.
    - _Steps:_ test first in `PhotoVersionChecksumsTest` (the kept pair read as a `PhotoVersionChecksum` from its original, none for the current one), run red (`MissingAttributeException` on `version_checksum`). Then `App\Models\PhotoVersionChecksum` (key `size_variant_id`, not incrementing, no timestamps), `SizeVariant::version_checksum()` (has one), `VersionChecksums` on the model (`kept()` returns it), `RestoreVersion` reads its properties. No schema change.
    - _Commands:_ `php artisan test --filter=PhotoVersionChecksumsTest`, `--filter=SizeVariantVersionGuardTest`, `--filter=PhotoVersionRoutesTest`, `--filter=PhotoVersionUploadTest`, `--filter=PhotoVersionManualUploadTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.
    - _Exit:_ listed tests green; spec DO-134-09, knowledge map and README name the model.

27. **I27 – The media kind as an enum (DO-134-08; owner 2026-12-21)**
    - _Goal:_ `MediaKind` was a class holding three string constants; the kinds are a closed set, so an enum.
    - _Steps:_ test first (`tests/Unit/Enum/MediaKindTest`), run red (class not found); then `git mv` to `app/Enum/MediaKind.php` as a string-backed enum with `of(?string, FileExtensionService)`, `FindVersionTarget` on it. No behaviour change.
    - _Commands:_ `php artisan test --filter=MediaKindTest`, `--filter=FindVersionTargetTest`, `--filter=PhotoVersionManualUploadTest`, `--filter=PhotoVersionUploadTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.
    - _Exit:_ listed tests green.

28. **I28 – PR review: guest uploads and rollback of sold versions (FR-134-03, NFR-134-06; owner 2026-12-21)**
    - _Goal:_ two CodeRabbit findings on PR 5145 the owner marked must-fix. A guest upload is owned by the album owner, so with `guest_upload_trust_level` = `trusted` it replaced the owner's photo (contradicting Q-134-03). The migration's `down()` deleted sold older versions, leaving the order item dangling (refused by MySQL's foreign key).
    - _Steps:_ test first (`FindVersionTargetTest::testATrustedGuestUploadGivesNone`), run red; `FindVersionTarget::mayVersion()` refuses `import_mode->is_guest_upload`. `down()` detaches sold rows (`photo_id` NULL, as `SizeVariant\Delete`) before deleting the others; verified by rolling back and migrating again on a scratch copy of the SQLite test DB holding a current, an older, a sold older and a pending variant (no migration test).
    - _Commands:_ `php artisan test --filter=FindVersionTargetTest`; `DB_CONNECTION=sqlite DB_DATABASE=<scratch copy> php artisan migrate:rollback --step=<to 2026_12_15_000001>` then `migrate`; `vendor/bin/php-cs-fixer fix`; `make phpstan`.
    - _Exit:_ test green; the sold row survives detached, its order item still points at it, the other older and pending rows are gone, up runs again.

29. **I29 – Restore and delete name the version by its original (FR-134-16, FR-134-17, DO-134-06, Q-134-26 A; owner 2026-12-21)**
    - _Goal:_ ranks shift when a version is added, restored or deleted, so a rank read from the list could name another version by the time restore or delete runs (stale drawer, another editor, a repeated delete). The original's `size_variants` id stays while the version exists.
    - _Steps:_ tests first: `PhotoVersionRoutesTest` (list carries `size_variant_id`; current, unknown, other photo's, thumb and pending ids → 404; `version` alone → 422; a list read before a new version still deletes the chosen one, a repeat → 404), `PhotoVersionUploadTest` (restore by id after a newer upload shifted the version to 2), `PhotoVersionsDrawer.test.ts` (the drawer sends the id); run red. Then `RequestAttribute::SIZE_VARIANT_ID_ATTRIBUTE`, both requests, `Versions\OlderOriginal` (id, photo, original, version > 0), `RestoreVersion` and `DeleteVersion` read the rank from it under the lock, `PhotoVersionResource::$size_variant_id`, `ListPhotoVersions`, TS types, service and `PhotoVersions.vue`. The file route keeps the rank (owner scoped the change to restore and delete).
    - _Commands:_ `php artisan test --filter=PhotoVersionRoutesTest`, `--filter=SizeVariantVersionGuardTest`, `--filter=PhotoVersionUploadTest`, `--filter=PhotoVersionChecksumsTest`, `--filter=PhotoVersionManualUploadTest`, `--filter=PhotoVersionRawTest`, one at a time; `php artisan typescript:transform` then `vp check --fix` on the changed paths; `npx vitest run` on the version tests; `npx vue-tsc --noEmit -p tsconfig.json --composite false --skipLibCheck`; `vendor/bin/php-cs-fixer fix`; `make phpstan`, `php8.4 vendor/bin/phpstan analyse`.
    - _Exit:_ listed tests green; spec FR-134-16, FR-134-17, DO-134-06, API-134-03/04 name `size_variant_id`.

30. **I30 – PR review: queued jobs and the reload after the switch (FR-134-05, FR-134-20; owner 2026-12-21)**
    - _Goal:_ two CodeRabbit findings on PR 5145 the owner asked to fix. `ProcessImageJob::$version_of` had no default: a job queued before the upgrade is unserialized without it (no constructor call) and failed reading it. `PromoteVersion::switchVersion()` reloaded the current variants after the commit: a failure there made `Create` discard the upload's files, the new current original among them.
    - _Steps:_ tests first, run red: `ProcessImageJobTest::testAJobQueuedBeforeVersionsIsAnOrdinaryUpload` (payload without `version_of` → uninitialized-property error), `PhotoVersionUploadTest::testAFailedReloadAfterTheSwitchLeavesThePhotoAsItWas` (a listener throws when the new original is first read as current → versions `[0, 1]`, the switch committed). Then `$version_of = null` and the reload moved inside the transaction.
    - _Commands:_ `php artisan test --filter=ProcessImageJobTest`, `--filter=PhotoVersionUploadTest`, `--filter=PhotoVersionRoutesTest`, `--filter=PhotoVersionChecksumsTest`, `--filter=PhotoVersionManualUploadTest`, `--filter=PhotoVersionRawTest`, `--filter=UploadStatusJobTest`, `--filter=SkippedDuplicateJobTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`, `php8.4 vendor/bin/phpstan analyse`.
    - _Exit:_ listed tests green; spec FR-134-05, FR-134-20, S-134-56, S-134-57.

31. **I31 – PR review: cleanup and Lightroom edit under the file lock (FR-134-12, FR-134-16; owner 2026-12-21)**
    - _Goal:_ CodeRabbit findings on PR 5145 the owner asked to fix. `ForgetPreviousImageData` (faces, NSFW findings, palette by `photo_id`) and `StoreLightroomEdit` (one row per photo) ran after `PhotoFileLock` was released, on upload and restore: switch A could pause there while switch B promoted, cleaned and scanned, then delete B's findings or overwrite B's edit.
    - _Steps:_ test first, run red: `PhotoVersionUploadTest::testTheCleanupAndTheLightroomEditRunUnderTheFileLock` (bound subclasses of `ForgetImageData` and `SaveLightroomEdit` record whether the lock can be taken; upload then restore → `free`). Then `Versions\AfterSwitch` runs both pipes; `Create::handleVersion()` and `RestoreVersion` call it inside `hold()`, outside the failure cleanup of the switch (the files are current then); `RestoreVersion` drops its S3 temporary copy when it fails. Scans, geodecode, palette, S3 and resize stay after the lock.
    - _Commands:_ `php artisan test --filter=PhotoVersionUploadTest`, `--filter=PhotoVersionRoutesTest`, `--filter=PhotoVersionChecksumsTest`, `--filter=PhotoVersionManualUploadTest`, `--filter=PhotoVersionRawTest`, `--filter=ProcessImageJobTest`, `--filter=SizeVariantVersionGuardTest`, `--filter=ImportLightroomEditTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`, `php8.4 vendor/bin/phpstan analyse`.
    - _Exit:_ listed tests green; spec FR-134-12, S-134-58; README and knowledge map.

32. **I32 – PR review: diagnostics before the migration (FR-134-06, NFR-134-06; owner 2026-12-21)**
    - _Goal:_ CodeRabbit finding on PR 5145 the owner asked to fix. With the code upgraded and the migration not run, `DBIntegrityCheck` (`CurrentVersionScope::only()`), `SmallMediumExistsCheck` and `PlaceholderExistsCheck` (`SizeVariant::query()`, scoped) and `WatermarkerEnabledCheck` (watermark lookup, scoped) query `size_variants.version` and throw, so `lychee:diagnostics` fails before printing the migration warning.
    - _Steps:_ test first, run red: `DiagnosticsBeforeVersionMigrationTest` (Schema mocked: tables present, `size_variants.version` absent; settings that reach each read; no SQL on `size_variants` expected; all four read it). Then each guard adds `Schema::hasColumn('size_variants', 'version')`; the watermarker check still validates Imagick and skips only the photo lookup.
    - _Commands:_ `php artisan test --filter=DiagnosticsBeforeVersionMigrationTest`, `--filter=WatermarkerDiagnosticTest`, `--filter=SizeVariantsToGenerateCheckTest`, `--filter='Tests\\ImageProcessing\\Commands\\DiagnosticsTest'`, `--filter='Tests\\Feature_v2\\Diagnostics\\ErrorsTest'`, `--filter='Tests\\Feature_v2\\Diagnostics\\ConfigTest'`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`, `php8.4 vendor/bin/phpstan analyse`.
    - _Exit:_ listed tests green; spec FR-134-06, S-134-59.

33. **I33 – PR review: MIME type of a restored S3 copy (FR-134-16; owner 2026-12-21)**
    - _Goal:_ CodeRabbit finding on PR 5145 the owner asked to fix. `RestoreVersion::toLocalFile()` wrote the S3 copy with the photo's `mime_type`, the current version's; `NativeLocalFile::write()` caches it and `getMimeType()` returns it without detection, so a PNG version restored on a JPEG photo read as `image/jpeg`, the fallback of metadata extraction.
    - _Steps:_ test first, run red: `RestoreVersionLocalCopyTest` (a `FlysystemFile` on a mocked non-local disk serving the PNG sample, a photo with `image/jpeg`, the private method invoked by reflection → `image/jpeg`). Then the copy is written without a MIME type; the branch is covered, its `@codeCoverageIgnore` removed. The same copy in `SizeVariantDefaultFactory`, `ExtractXmpDataJob` and `ExtractMotionPhotos` stays: it copies the current original, whose type the photo's is.
    - _Commands:_ `php artisan test --filter=RestoreVersionLocalCopyTest`, `--filter=PhotoVersionUploadTest`, `--filter=PhotoVersionChecksumsTest`, `--filter=PhotoVersionRawTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`, `php8.4 vendor/bin/phpstan analyse`.
    - _Exit:_ listed tests green; spec FR-134-16, S-134-60.

34. **I34 – PR review: the v8 drawer's actions and uploads (FR-134-18, FR-134-21; owner 2026-12-21)**
    - _Goal:_ six CodeRabbit findings on PR 5145 the owner asked to fix. The rows' actions checked a local `busy` only (an upload did not set it; it cleared before the list read again after a delete had arrived, `load()` returning nothing); a delete or make current answered after the photo changed read the old photo's list (displacing the new one's) or reloaded the page; a confirmation accepted after the photo changed acted with the new `photoId`; `pick()` checked the one-upload rule and the open photo only before its waits; an administrator viewing another user's photo in a smart album never asked its versions (`canEditCurrentPhoto` requires ownership there).
    - _Steps:_ tests first, run red: `PhotoVersionsState.test.ts` (8: `load()` settles with the list, `areActionsLocked`, `canStartUpload`, `deleteVersion` locked until the list arrives, no list after the photo changed, unlock on refusal, `restoreVersion` tells whether the photo is still open), `PhotoVersionsDrawer.test.ts` (3: rows disabled during an upload; rows and ⤒ during a delete; a late confirmation does nothing), `useVersionUpload.test.ts` (3: photo left during the settings read; two picks start one upload; none during a delete), `PhotoPanel.test.ts` (1: an administrator in a smart album asks the list, a non-owner does not). Then the store holds the change per photo (`changing`), `load()` returns its promise, `deleteVersion` / `restoreVersion` move there from `PhotoVersions.vue`, which locks its rows on `areActionsLocked` and keeps the photo id it asked for; ⤒, the right-click entry and `pick()` use `canStartUpload`, `pick()` after each wait; `PhotoPanel` lets administrators through the list predicate only (the dock's rule is unchanged).
    - _Commands:_ `npx vitest run` on `PhotoVersionsState.test.ts`, `useVersionUpload.test.ts`, `usePanelShortcuts.test.ts`, `PhotoHeader.test.ts`, `photoViewContextMenu.test.ts` and `tests/v8/components/gallery/photoModule/`; `vp check --fix` on the changed paths; `npx vue-tsc --noEmit -p tsconfig.json --composite false --skipLibCheck`.
    - _Exit:_ listed tests green; spec FR-134-18, FR-134-21, S-134-61 … 64.

35. **I35 – PR review: documentation (owner 2026-12-21)**
    - _Goal:_ four CodeRabbit findings on PR 5145's documents. The spec gave `support:pro` for API-134-01 and API-134-02, whose routes use `support:se` (FR-134-15, Q-134-06 B). ADR-134-01 promised that a failed upload leaves the photo untouched, true only up to the switch, and that `lychee:ghostbuster` clears an abandoned pending set, which it keeps as referenced. Plan I1 and T-134-02 rolled back the shared test DB with `--step=2`, which drops older versions and their kept hashes and no longer reaches `2026_12_15_000001` once later migrations exist.
    - _Steps:_ spec API-134-01, API-134-02 and FR-134-05 (failure after the switch); ADR-134-01 consequences, amended; plan I1 and T-134-02 commands. Checked against the code: routes `api_v2.php` and `api_v3.php`; pending sets cleared by `DiscardLeftoverPendingSet` and `RestoreVersion` under the lock, and by `PhotosToBeDeletedDTO` on purge; `Ghostbuster` reads every version's rows. No code change.
    - _Exit:_ documents match the code.

36. **I36 – PR review: a version never becomes current without its sizes (FR-134-05; owner 2026-12-22)**
    - _Goal:_ CodeRabbit finding on PR 5145 the owner asked to fix. `Standalone\CreateSizeVariants` reports and swallows any error of the size variant factory, so a new photo keeps its original; on the version path the pending set was then promoted with the original only, the previous complete set moving to history. S-134-10's test replaced the whole pipe and never reached that catch.
    - _Steps:_ tests first, run red: `PhotoVersionUploadTest` (a bound `SizeVariantDefaultFactory` subclass writes the thumb, then throws → photo unchanged, no pending row; the same factory on a new photo still creates it). Then `Version\CreateVersionSizeVariants`, the same generation without the catch, replaces `Standalone\CreateSizeVariants` in `createVersionUnderLock()`: the error reaches the discard of the failed upload.
    - _Commands:_ `php artisan test --filter=PhotoVersionUploadTest`, `--filter=PhotoVersionChecksumsTest`, `--filter=PhotoVersionManualUploadTest`, `--filter=PhotoVersionRawTest`, `--filter=SizeVariantVersionGuardTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`, `php8.4 vendor/bin/phpstan analyse`.
    - _Exit:_ listed tests green; spec FR-134-05, S-134-65.

37. **I37 – PR review: a version's RAW is served (FR-134-15; owner 2026-12-22)**
    - _Goal:_ CodeRabbit finding on PR 5145 the owner asked to fix. API-134-02 accepts `raw`, but `ServesSizeVariantAssetTrait::tryServe()` asks `Watermarker::get_path()`, which throws for a RAW: a 500. `/Asset` and the face route never pass a RAW.
    - _Steps:_ test first, run red: `PhotoVersionRoutesTest` (the owner downloads version 2's RAW, watermark off and on → its bytes). Then the trait takes the served path from a helper: a RAW's own path, the watermarker's for the rest.
    - _Commands:_ `php artisan test --filter=PhotoVersionRoutesTest`, `--filter=PhotoAssetV3Test`, `--filter=FacePhotoAssetTest`, `--filter=AssetMiddlewareV3Test`, `--filter=AlbumSlugV3Test`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`, `php8.4 vendor/bin/phpstan analyse`.
    - _Exit:_ listed tests green; spec FR-134-15, S-134-66.

38. **I38 – PR review: only the change that locked the actions unlocks them (FR-134-18; owner 2026-12-22)**
    - _Goal:_ CodeRabbit finding on PR 5145 the owner asked to fix. `PhotoVersionsState` released the lock by photo id: a delete started, the view left (reset) and the photo opened again, a second change started, then the first one ending cleared the second one's lock, enabling the rows before its answer.
    - _Steps:_ tests first, run red: `PhotoVersionsState.test.ts` (a delete, then a restore; a restore, then a delete; the first one refused or answered after the second started → still locked; the second ending unlocks). Then each change keeps a number (`changes`), released only when no change started since; `reset()` moves it on too.
    - _Commands:_ `npx vitest run` on `PhotoVersionsState.test.ts` and `tests/v8/components/gallery/photoModule/`; `vp check --fix` on the changed paths; `npx vue-tsc --noEmit -p tsconfig.json --composite false --skipLibCheck`.
    - _Exit:_ listed tests green; spec FR-134-18, S-134-67.

39. **I39 – PR review: files asked again, the live video, an unreadable outcome, listings beyond the albums (FR-134-08, 09, 13, 15; owner 2026-12-22)**
    - _Goal:_ four CodeRabbit findings on PR 5145 the owner asked to fix. (a) A version's local file was answered `private, max-age=3600` like `/Asset`, while the number in its URL names another file after a new version, a restore or a delete; the v8 request cache (`axios-cache-interceptor`, which follows `max-age` and keeps the browser cache out) then gave the thumbnail, comparison file or download of the version that had the number before. (b) `UploadSizeVariantToS3Job` moved the photo's live video with any original: with an older one it left the local disk while its URL is read on the current original's disk, and with a current original whose live video had already moved (a new version of a live photo on S3) the job threw on the missing local file after moving its own. (c) On a `sync` queue `PhotoController::outcomeOf()` let a cache failure fail an upload whose job had run, where `UploadStatusStore::record()` swallows it. (d) `PhotoSaved` flushes the photo's regular albums and Timeline bucket only (Q-131-14 A): smart, tag and person album listings kept the previous image, and the person albums could not be found afterwards, the faces being deleted under the lock.
    - _Steps:_ tests first, run red: `PhotoVersionRoutesTest` (headers, 304, the same URL after a delete), `UploadSizeVariantToS3JobTest` (older original; live video already moved), `PhotoVersionUploadTest` (a store whose read throws; `PhotoVersionChanged` and `PhotoPersonsChanged` on a new version and on a restore), `ManagedCachePhotoListingInvalidatorTest` (the new handler, empty ids, its only listener). Then: `PhotoVersionsController::file()` answers a local file `private, no-cache`; the job handles the live video for the current original only and only while it is on the local disk; `outcomeOf()` logs and answers null; `ForgetImageData::do()` returns the persons of the faces it deleted, `ForgetPreviousImageData` keeps them on `VersionDTO::$previous_person_ids`, `AnnounceVersion` dispatches `PhotoVersionChanged` and, with persons, `PhotoPersonsChanged`; `ManagedCachePhotoListingInvalidator::handlePhotoVersionChanged()` registered in `EventServiceProvider`.
    - _Commands:_ `php artisan test --filter=PhotoVersionRoutesTest`, `--filter=UploadSizeVariantToS3JobTest`, `--filter=PhotoVersionUploadTest`, `--filter=ManagedCachePhotoListingInvalidatorTest`, `--filter=PhotoVersionManualUploadTest`, `--filter=PhotoAssetV3Test`, `--filter=SizeVariantVersionGuardTest`, `--filter=ResizeOriginalJobTest`, `--filter=UploadStatusJobTest`, `--filter=UploadStatusTest`, `--filter=PhotoGpsEditTest`, `--filter=PhotoVersionRawTest`, `--filter=PhotoVersionChecksumsTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`, `php8.4 vendor/bin/phpstan analyse`.
    - _Exit:_ listed tests green; spec FR-134-08, FR-134-09, FR-134-13, FR-134-15, S-134-68 … 71.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-134-01 | I6 / T-134-13 | `PhotoVersionUploadTest` |
| S-134-02 | I6, I8 / T-134-13, T-134-19 | status `versioned` in I8 |
| S-134-03 | I4, I6 / T-134-09, T-134-13 | |
| S-134-04 | I6 / T-134-13 | |
| S-134-05 | I5, I6 / T-134-11, T-134-13 | |
| S-134-06 | I5, I6 / T-134-11, T-134-13 | |
| S-134-07 | I5, I6 / T-134-11, T-134-13 | |
| S-134-08 | I6 / T-134-13 | |
| S-134-09 | I5 / T-134-11 | |
| S-134-10 | I6 / T-134-13 | |
| S-134-11 | I7 / T-134-16 | `PhotoVersionRawTest` (HEIC) |
| S-134-12 | I7 / T-134-16 | |
| S-134-13 | I5, I6 / T-134-11, T-134-13 | |
| S-134-14 | I5, I6 / T-134-11, T-134-13 | |
| S-134-15 | I5 / T-134-11 | |
| S-134-16 | I5 / T-134-11 | |
| S-134-17 | I7 / T-134-15 | |
| S-134-18 | I7 / T-134-15 | |
| S-134-19 | I2 / T-134-04 | |
| S-134-20 | I3 / T-134-07 | `PhotoVersionReadsTest` |
| S-134-21 | I2 / T-134-04 | `GhostbusterTest` |
| S-134-22 | I6 / T-134-13 | |
| S-134-23 | I2 / T-134-04 | `OrderItemTest` |
| S-134-24 | I9 / T-134-21 | `PhotoVersionRoutesTest` |
| S-134-25 | I9 / T-134-21 | |
| S-134-26 | I4, I10 / T-134-09, T-134-23 | |
| S-134-27 | I4, I10 / T-134-09, T-134-23 | |
| S-134-28 | I2 / T-134-04 | |
| S-134-29 | I6, I10 / T-134-13, T-134-23 | |
| S-134-30 | I4, I6 / T-134-09, T-134-13 | |
| S-134-31 | I1 / T-134-02 | manual up/down |
| S-134-32 | I11, I12 / T-134-26 … 29 | manual browser pass |
| S-134-33 | I14 / T-134-34, T-134-35 | `PhotoVersionRoutesTest` |
| S-134-34 | I14 / T-134-36 … 41 | `ImageCompare.test.ts`, `PhotoVersionsState.test.ts`, `PhotoVersionCompare.test.ts` |
| S-134-35 | I14 / T-134-40, T-134-41; I16 / T-134-50, T-134-51 | `PhotoPanel.test.ts`, `usePanelShortcuts.test.ts`, manual narrow-screen pass |
| S-134-36 | I16 / T-134-48 … 51 | `PhotoVersionsState.test.ts`, `PhotoVersionsDrawer.test.ts`, `PhotoHeader.test.ts`, `PhotoPanel.test.ts` |
| S-134-37 | I16 / T-134-48, T-134-50 | `PhotoVersionsState.test.ts`, `PhotoPanel.test.ts` |
| S-134-38 | I16 / T-134-50, T-134-51 | `PhotoPanel.test.ts`, manual pass turning a phone |
| S-134-39 | I16 / T-134-49 … 51 | `PhotoVersionsDrawer.test.ts`, `PhotoVersionCompare.test.ts` |
| S-134-40 | T-134-53 | `PhotoVersionUploadTest::testTheFileOfAnOlderVersionBecomesANewVersion` |
| S-134-41 | I18 / T-134-58, T-134-59 | `PhotoVersionManualUploadTest` |
| S-134-42 | I17 / T-134-54, T-134-56 | `PhotoVersionManualUploadTest` |
| S-134-43 | I18 / T-134-58, T-134-59 | `PhotoVersionManualUploadTest` |
| S-134-44 | I18 / T-134-58, T-134-59 | `PhotoVersionManualUploadTest` |
| S-134-45 | I17 / T-134-55, T-134-56 | `PhotoVersionRoutesTest` |
| S-134-46 | I19, I20 / T-134-60 … 64 | `PhotoVersionsState.test.ts`, `PhotoVersionsDrawer.test.ts`, `PhotoHeader.test.ts`, `photoViewContextMenu.test.ts`, `PhotoPanel.test.ts` |
| S-134-48 | I23 / T-134-68, T-134-69 | `PhotoVersionChecksumsTest` |
| S-134-53 | I25 / T-134-71, T-134-72 | `PhotoVersionUploadTest` |
| S-134-49 | I22 / T-134-66, T-134-67 | `PhotoVersionChecksumsTest` |
| S-134-50 | I23 / T-134-68, T-134-69 | `PhotoVersionChecksumsTest` |
| S-134-51 | I23 / T-134-68, T-134-69 | `PhotoVersionChecksumsTest` |
| S-134-52 | I23 / T-134-68, T-134-69 | `PhotoVersionChecksumsTest` |
| S-134-47 | I19, I20 / T-134-60 … 64 | `PhotoVersionsState.test.ts`, `PhotoVersionsDrawer.test.ts`; manual pass on an async queue |
| S-134-54 | I28 / T-134-79, T-134-80 | `FindVersionTargetTest::testATrustedGuestUploadGivesNone` |
| S-134-55 | I29 / T-134-82, T-134-83 | `PhotoVersionRoutesTest::testAStaleListDeletesTheChosenVersionOnly`, `PhotoVersionUploadTest::testMakingAnOlderVersionCurrentDescribesItAgain`, `PhotoVersionsDrawer.test.ts` |
| S-134-56 | I30 / T-134-84, T-134-85 | `PhotoVersionUploadTest::testAFailedReloadAfterTheSwitchLeavesThePhotoAsItWas` |
| S-134-57 | I30 / T-134-84, T-134-85 | `ProcessImageJobTest::testAJobQueuedBeforeVersionsIsAnOrdinaryUpload` |
| S-134-58 | I31 / T-134-86, T-134-87 | `PhotoVersionUploadTest::testTheCleanupAndTheLightroomEditRunUnderTheFileLock` |
| S-134-59 | I32 / T-134-88, T-134-89 | `DiagnosticsBeforeVersionMigrationTest` |
| S-134-60 | I33 / T-134-90, T-134-91 | `RestoreVersionLocalCopyTest` |
| S-134-61 | I34 / T-134-92, T-134-93 | `PhotoVersionsState.test.ts`, `PhotoVersionsDrawer.test.ts` |
| S-134-62 | I34 / T-134-92, T-134-93 | `PhotoVersionsState.test.ts`, `PhotoVersionsDrawer.test.ts` |
| S-134-63 | I34 / T-134-92, T-134-93 | `useVersionUpload.test.ts` |
| S-134-64 | I34 / T-134-92, T-134-93 | `PhotoPanel.test.ts` |
| S-134-65 | I36 / T-134-95, T-134-96 | `PhotoVersionUploadTest` |
| S-134-66 | I37 / T-134-97, T-134-98 | `PhotoVersionRoutesTest` |
| S-134-67 | I38 / T-134-99, T-134-100 | `PhotoVersionsState.test.ts` |
| S-134-68 | I39 / T-134-101, T-134-102 | `PhotoVersionRoutesTest` |
| S-134-69 | I39 / T-134-101, T-134-103 | `UploadSizeVariantToS3JobTest`; with Feature 137 the scenario is S-137-06 and the two tests of T-134-101 are gone with `handleVideoPartner()` |
| S-134-70 | I39 / T-134-101, T-134-104 | `PhotoVersionUploadTest` |
| S-134-71 | I39 / T-134-101, T-134-105 | `PhotoVersionUploadTest`, `ManagedCachePhotoListingInvalidatorTest` |

## Analysis Gate

Run 2026-12-15 by the agent, after spec, ADR-134-01, plan and tasks were written.

1. **Specification completeness** – pass. Goals, FR-134-01 … 18, NFR-134-01 … 07 filled; Q-134-01 … 11 folded into FR/NFR/N sections; ASCII mock-ups for UI-134-01 … 04.
2. **Open questions review** – pass. No open entry in `open-questions.md`; ADR-134-01 records the storage and read decisions and is linked from the spec. Local adjustments made without a new question, all deriving from answers: restore uses the Q-134-01 RAW rule; delete closes the gap; the setting governs creation only; `trusted` read strictly; order items read every version; Motion Photo extraction skipped (Q-134-10).
3. **Plan alignment** – pass. Plan links spec and tasks; dependencies and success criteria use the spec wording.
4. **Tasks coverage** – pass. FR-134-01 → T-134-01, 03; FR-134-02 … 04 → T-134-10, 11; FR-134-05 → T-134-12 … 14; FR-134-06 → T-134-04 … 08; FR-134-07 → T-134-04, 05; FR-134-08 → T-134-07, 13; FR-134-09 → T-134-19, 20; FR-134-10 → T-134-30; FR-134-11, 12 → T-134-15 … 18 and T-134-04, 05 (storage); FR-134-13 → T-134-14; FR-134-14 → T-134-04, 05; FR-134-15 → T-134-21, 22; FR-134-16, 17 → T-134-23 … 25; FR-134-18 → T-134-27 … 29. Every implementation task follows its test task; increments sized ≤ 90 minutes, I3 with a planned split.
5. **Working-agreement compliance** – pass. No new dependency; matching split into small pure helpers; shifts in one class without branching beyond the RAW predicate; ADR-119-01, ADR-126-04, ADR-132-01 reviewed (trash scope pattern, file lock, XMP mapping that versions skip).
6. **Tooling readiness** – pass. Commands listed per increment; migration verification uses the SQLite test DB with explicit env, never `migrate:fresh`/`reset`.

Result: ready for implementation once the owner says so.

Addendum 2026-12-18 for I14, after Q-134-13 (B) and Q-134-14 (A) were answered: spec FR-134-19, NFR-134-08, UI-134-05 (mock-up), S-134-33 … 35, DO-134-07 written; FR-134-15 gains `compare_variant`. Tasks T-134-34 … 42 cover them, each test task before its code. Local decisions recorded in FR-134-19 without a new question: which file each side shows (the photo view's own rule), both sides fitted in one frame, the slider laid out left to right in every locale, the drawer closed below `lg` (answers the phone con of Q-134-13 B). No new dependency. Pass.

Addendum 2026-12-20 for I17 … I21, after Q-134-19 (A), Q-134-20 (B), Q-134-21 (B) and Q-134-22 (A) were answered: spec FR-134-01, 15, 18 amended, FR-134-20, 21, API-134-05, DO-134-08, UI-134-07, 08 (mock-ups), TE-134-05, S-134-41 … 47 written; N2, N3 narrowed to same-name matching; ADR-134-01 security note amended. Tasks T-134-54 … 65 cover them, each test task before its code. Local decisions recorded in the spec without a new question: the route of its own (API-134-05) because `POST /Photo` authorizes on the album; no album passed to the job, so a duplicate links no album; the media kind checked in the job after RAW conversion (a NEF version of a JPEG photo is an image), so it is reported as `failed` and not refused at the request; after `versioned` the page reloads, as make current does; leaving the photo stops following but not the chunks already sent. No new dependency. Pass.

Addendum 2026-12-20 for I22 … I24, after Q-134-24 (A) and Q-134-23 (A): spec N6 rewritten, FR-134-02, 05, 07, 16, 17, 20 amended, DO-134-09, S-134-40 rewritten, S-134-48 … 52 added; ADR-134-01 decision 7; Q-134-18 B superseded and its backlog line removed. Tasks T-134-66 … 70 cover them, tests first. Local decisions recorded in the spec without a new question: a migration of its own rather than the Feature 134 one edited in place (the shared SQLite DB has run it), no metadata resync on an older version's match (it would write an old version's metadata onto the current one), trashed photos and detached sold originals match nothing. No new dependency. Pass.

## Exit Criteria

- T-134-01 … 43 checked; every listed test class green, run one at a time.
- `vendor/bin/php-cs-fixer fix` on changed PHP files, `make phpstan`, `php8.4 vendor/bin/phpstan`, `vp check --fix <changed paths>`, `vp run typecheck` green.
- `php artisan typescript:transform` rerun after resource changes.
- Migrations run up and down on SQLite; operator runs them and the version tests on MySQL.
- Knowledge map, README, roadmap updated; drift gate recorded here.

## Follow-ups / Backlog

- Move `photos.checksum` and `photos.original_checksum` into `photo_version_checksums`, one row per original of every version, as a feature of its own (Q-134-25 C, owner 2026-12-21): no rename of the table; the switch and restore then copy no hash; listings need the pair through the current original; `live_photo_checksum` stays on `photos`.
- Retention cap if disk use becomes a problem (Q-134-08 option B).
- A webhook for new versions, if a Lightroom publish service needs it (`pro.md` §6).
- Per-version upload date, if users ask (N9).

## Intent Log

- 2026-12-23: owner "fix conflict" (master, 2dfd21fd4, merged into `feat/v8/versions`: three files, master's style-only commits against code of this branch; merge commit 9ed853a2c by the owner), then "the make current button does not work in the ui ?". Reproduced in a browser on a private instance (scratch SQLite copy, no dev data): the confirmation opened behind the full-screen photo view, which then took no click. `ConfirmModalHost` is mounted once at application start and dialogs have no z-index, the last in the page is on top; delete version and the comment delete of the photo view were hidden the same way. Test first (`ConfirmModalHost.test.ts`, the real modal, order of the dialogs in the page), then the modal is made anew for each confirmation (e5fadc2cd). No spec change: FR-134-18 already asks for the confirmation.
- 2026-12-23: owner "check new comments" on PR 5145: one review (CodeRabbit, on 2a38210a0), eleven findings, each checked against the code. Fixed on the owner's go, in Features 136 (Q-136-04 D, the duplicate finder test, status fields) and 137 (album sizes after a still takes its video, the download modal); see their plans. Left, this feature's: a switch superseded by another one can still write its uploader's trust level and the hide-on-scan flag (`AutoScanNsfwOnUpload` runs after the file lock is released), a narrow race that loses nothing; to be logged as a question of this feature if it is taken up.
- 2026-12-21 (later): owner pointed at the three string constants of `MediaKind` ("enum ???"). I27 done test-first; the file moved to `app/Enum` with `git mv` (not approved path by path: a rename of a file of this branch, content kept).
- 2026-12-21 (later): owner asked whether the current pair could move into `photo_version_checksums` under the current original. Logged Q-134-25; owner chose C (later, own feature). No code change; backlog entry added.
- 2026-12-21 (evening): owner triaged CodeRabbit's review of PR 5145. Must fix: a trusted guest upload versioning the album owner's photo, and `down()` deleting sold older versions. Ignored by the owner: trust not re-read in the queued job, `/image` URLs of archived variants, `max-age` on version files, mixed-case extensions on SQLite, the RSS medium lookup; the `PhotoController` status-cache finding judged wrong. I28 done test-first (guest) and by a scratch-DB rollback (migration). Not committed.
- 2026-12-21 (evening, later): owner asked what CodeRabbit's "position, not identity" finding meant; explained with the three cases and logged Q-134-26; owner chose A ("use the size variant id for restore and delete"). I29 done test-first (routes and drawer tests red, then green). `typescript:transform` also added `App.Enum.MediaKind`, missing from I27. `vp run typecheck` runs a build that fails on the local `@paypal/paypal-js` 12.0.0 (lock pins 11.3.1), unrelated; `vue-tsc` reports only that. Not committed.
- 2026-12-21 (evening, last): owner asked to fix the `version_of` default and the `PromoteVersion` reload. I30 done test-first. The first reload test passed without the fix: its listener fired on the album load (the placeholder, absent from `variants()`) and then hit a partial select; it now reads raw attributes and matches the new original only, and was red before the fix. Not committed.
- 2026-12-21 (night): owner asked to fix the cleanup races under the file lock. I31 done test-first (both steps recorded `free`, then `locked`). The two pipes moved into `Versions\AfterSwitch` rather than into `createVersionUnderLock()`'s pipeline: there a failure would reach the discard of the failed upload, which deletes `target_file`, by then the current original (the I30 bug). Not committed.
- 2026-12-21 (night, later): owner asked to fix the diagnostics before the migration. I32 done test-first; a fourth check, `WatermarkerEnabledCheck`, reads size variants through the scope and was added to the three CodeRabbit named. Not committed.
- 2026-12-21 (night, last): owner asked to fix the restored S3 MIME type. I33 done test-first (copy read `image/jpeg`, then `image/png`). No in-memory Flysystem adapter is installed (adding one needs approval), so the test mocks the disk and reaches the private method by reflection. Not committed.
- 2026-12-21 (night, frontend): owner asked to fix the frontend items. I34 done test-first (15 new tests red, then green). The race tests wait a fixed number of ticks rather than awaiting `pick()`: on the old code the second upload never settles. `vp check --fix` over several paths left one file unformatted; a second run on it fixed it. Not committed.
- 2026-12-21 (night, docs): owner asked to fix the doc findings. I35: spec, ADR-134-01, plan I1 and T-134-02 corrected; the rollback count is by batch then name, as the scratch run of I28 showed (earlier-named migrations of later batches rolled back first). Not committed.
- 2026-12-22: owner triaged CodeRabbit's second review of PR 5145: fix the version promotion without sizes, the lock released by an older change and the RAW file route; the RSS finding stays dismissed (narrow window). The delete-gap, NSFW-hold, AI Vision and file-by-rank items were not taken up. I36 to I38 done test-first. I36: the new test binds a failing `SizeVariantDefaultFactory`, so it reaches the generation step's catch, which S-134-10's test (now bound to the new pipe) never did; red on `[0, 1]`. I37: red on the 500. I38: the make current answered while the photo is open keeps its lock by design (page reload), so the failing path was the one to test; red twice, then green. Not committed.
- 2026-12-22 (evening): owner asked to check the comments of PR 5145. Ten threads open: three already fixed by I31 and I32 (diagnostics, the two cleanup races), seven checked against the code. Owner: "Fix what is worth fixing", the mixed-case extensions and the old `/image` links not cared about, the delete and rank compaction left. I39 done test-first, the four classes red before the code. Two of the four had been set aside on 2026-12-21 (`max-age` on version files ignored, the status-cache finding judged wrong) and were taken up again on this request: the v8 request cache follows `max-age` and keeps the browser cache out (`cacheTakeover`), so after a delete or an upload from the drawer the same URL gave the previous occupant's thumbnail, comparison file or download for an hour; the status read throws only when the cache store is down, where `record()` already swallows. Choices made without asking: `no-cache` rather than `no-store` (the `ETag` still answers 304); a new event `PhotoVersionChanged` rather than `PhotoPositionChanged`, which is named for a GPS edit; the persons carried on `VersionDTO` and announced by `AnnounceVersion` once the lock is released, not from `ForgetImageData` under it; the live video also left alone once it is off the local disk, found while writing the test (a new version of a live photo on S3 made the job throw `InvalidStreamProvided` after moving its own file). Not taken up, reported to the owner: an editor without full-photo access reads the current original through `versions/0/original` (needs a decision), no `held` moderation event on a version switch, the AI Vision timing findings. Local runs used a scratch SQLite database (`DB_DATABASE`), the shared one holding two migrations of `feat/v8/version-refactor` (no `photos.checksum`), so every photo factory failed on it. PR #5163 removes `handleVideoPartner()` (Feature 137): merging it conflicts in `UploadSizeVariantToS3Job.php` and its test only, to be resolved with its side. Committed and pushed on the owner's word.
- 2026-12-21: owner asked why `VersionChecksums` is not a model, noted that a model would state the columns, and objected to the spec and the code disagreeing. DO-134-09 and Q-134-24 A name a model; none had been written and the drift gate rerun had not seen it. I26 done test-first (T-134-75 red, T-134-76 green); the model is named `PhotoVersionChecksum` (singular, like the other models), the action keeps the name `VersionChecksums`. Drift gate corrected above. Not committed.
- 2026-12-20 (later): owner answered `A B B A` (Q-134-19 … 22). Spec, ADR-134-01 note, plan I17 … I21 and tasks T-134-54 … 65 written before code; each test task run red first (rights 406 on the missing route, `can_upload` null, outcomes making a second photo, store and UI cases on missing behaviour), then code to green. Choices made while building, not asked: the chunk handling of `POST /Photo` moved into two traits rather than copied; the media kind checked in the job after RAW conversion (a NEF version of a JPEG photo is an image), so a wrong kind reaches the client as `failed` (422 on `sync`); the progress written `40%`; duplicate warnings titled with the drawer's name (no warning summary key exists); the file picker an input added to the page for the click and removed after. `php artisan typescript:transform` reformats `lychee.d.ts` wholesale: `vp check --fix` on it brings the diff back to the one field.
- 2026-12-20: master merged into `feat/v8/versions` (conflicts in `ComputeInsights`, `DuplicateFinder`, `PhotoPanel.vue`, `lang/id/gallery.php`, roadmap and ADR index resolved; the version guard test green over master's new code). Owner then asked to add new versions by uploading a file on purpose. Read the upload route, `ProcessImageJob`, the version branch of `Create`, `FindVersionTarget` and the v8 drawer and menus; logged Q-134-19 … 22 (entry point and progress, who may, which files, how the view learns the outcome) and a pending FR-134-20 with a draft mock-up and API-134-05. Chosen without a question, open to change: a route of its own, `POST /api/v2/Photo::version`, rather than a `photo_id` field on `POST /api/v2/Photo` (whose authorization is about the album). No increment planned until the answers.
- 2026-12-19: owner asked, one message at a time, for: Close written next to the comparison's ✕; the slider's bar not white in dark mode; compare pressed again ends the comparison; the wheel moving the divider; a vertical or horizontal divider. Each was a small, clear UI change, done test-first without a question (T-134-47), recorded in FR-134-19, UI-134-05 and S-134-34, 35. Defaults picked without asking and stated in chat: wheel down or right moves the handle right; stacked versions put the left select's version on top; the divider choice lasts until reload. Owner also asked for the versions in a drawer of their own with a `[ | ]` header button, a bottom sheet in portrait, and hovering a row to highlight its side; Q-134-15 … 17 logged, owner answered `A A A`, folded into FR-134-18, FR-134-19, UI-134-02, 05, 06 and S-134-32, 35 … 39; I16 planned. Choices made without asking: `PhotoVersions.vue` kept as the list (no file deleted) inside a new `PhotoVersionsDrawer.vue`; ⇆ pressed again ends the comparison only, the drawer staying open; the drawer is a panel in the photo view's layout, never an overlay, so the comparison stays usable at every size. Then "hovering a picture should emphasise the version on the right": the slider tells which side is under the pointer (not while dragging), the store keeps it apart from the row hover (`pointed`, so the picture itself does not glow), and the row gets a primary ring; done test-first as part of I16. Owner then: "remove the shadow when hovering on the drawer, it is broken": the row-hover glow on the comparison (`hovered`, an inset shadow on `::after`) and its two tests were removed with it; the pointer-to-row ring stays. Owner asked what an upload identical to an older version does; the code was read (`FindDuplicate` checks the current version's checksums only; older versions keep none), Q-134-18 logged, owner answered B "for now": pinned by a test (T-134-53), option A in the backlog. Running it locally needed `LARAVEL_STORAGE_PATH` and `LYCHEE_UPLOADS` in the scratchpad (today's logs and the uploads folders belong to `www-data` from the Docker app) and two orphan pending orders (ids 1 and 2, no user) deleted from the SQLite test DB, left by an earlier run. A slip: `php-cs-fixer fix lang/` re-indented 938 language files (a path argument bypasses the config's finder); restored with `git checkout -- lang/` (only this session's changes were there) and the new keys re-added.
- 2026-12-18: owner said "add the translations too", then "and commit". The 18 `gallery.photo.versions` strings and the two `photo_versioning_enabled` setting strings, English copies until then, were translated in the 24 other locales (T-134-43) by a script that only replaced values still equal to the English ones, inside the versions block and by value for the setting (so the reversed French sections stay right). Terms reused from each locale's existing strings (download, delete, upload, trusted users); `RAW` kept everywhere. NFR-134-07 now asks for translations, and I11's key will be translated too. Checked with `php -l`, `LangTest`, `ConfigTranslationKeysTest`. Committed with I14 on the owner's request.
- 2026-12-18: owner said "commit"; the I1 … I13 work was committed (`e084eded1`, later rebased by the owner onto master as `ae144cc0a`). Owner then asked to support OpenVue's ImageCompare (https://openvue.dev/imagecompare), "converted in nuxtui". Read the page (a PrimeVue 4.5.5 fork; `left`/`right` slots, native range input) and PrimeVue's source in `node_modules`; logged Q-134-13 and Q-134-14; owner answered `B A`. Spec, plan (I14) and tasks updated before code. I14 then ran test-first: each test file was run red before its code (`compare_variant` red on 3 cases, the video case made to check the key exists so it could not pass on a missing field; the slider, store and view tests red on the missing modules, the PhotoPanel and shortcut cases red on behaviour while their baselines passed). Rebase fallout fixed in the same increment: master added Ukrainian (#5133) after Feature 134's strings, so `LangTest` failed until the Versions block and the setting strings were added there as English copies; master made every test `setUp()`/`tearDown()` protected (#5143, by hand, no rule), so the seven Feature 134 tests were aligned. Two choices made while building, not asked: pointer drags are handled on the slider itself (iOS moves a native range only from its thumb), and the comparison's controls are written out in visual order so Tab follows them.

- 2026-12-17: owner said "Implement". I1 … I10 and I12, I13 done (see tasks.md). In I2, I3 and I5 the code was written in the same step as its tests rather than strictly after a red run; the reads test was mutation-checked instead (scope removed, helper emptied: both made it fail). I11 stopped on Q-134-12 (v8 never queries upload statuses). Nothing committed.

- 2026-12-15: owner asked for opt-in photo versioning by same-name upload, `size_variants.version` with shift on insert. Explored the create pipeline, naming strategy, raw `size_variants` joins, delete and order paths; drafted spec and Q-134-01 … 11. Owner answered `B A A A A A A A A A A`; folded into the spec, ADR-134-01 written, this plan and tasks drafted, analysis gate run.
