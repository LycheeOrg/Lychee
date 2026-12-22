# Feature 134 Tasks – Photo Versioning

_Status: Draft_  
_Last updated: 2026-12-22_  

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

Run test classes one at a time (shared SQLite test DB). PHP style: `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <files>` (pass file lists through `xargs` in zsh, never `lang/` files). Static analysis: `make phpstan` and `php8.4 vendor/bin/phpstan`. Frontend: `vp check --fix <changed paths>` (never the whole tree), `vp run typecheck`.

## Checklist

### I1 – Schema, setting, model

- [x] T-134-01 – Setting `photo_versioning_enabled` (F-134-01, DO-134-02).  
  _Intent:_ config migration (`BaseConfigMigration`, bool, default `0`, level 2, Image Processing, after the Feature 132 settings); key in `ConfigIntegrity::PRO_FIELDS`.  
  _Verification commands:_  
  - `php artisan test --filter=ConfigIntegrityTest`  
  - `make phpstan`

- [x] T-134-02 – `size_variants.version` migration (DO-134-01, NFR-134-06, S-134-31).  
  _Intent:_ signed int default 0; unique (`photo_id`, `type`, `version`) replaces (`photo_id`, `type`); `version` in the ratio covering index; `down()` deletes rows with `version ≠ 0` (sold ones detached instead since I28), restores both indexes, drops the column.  
  _Verification commands:_  
  - On a scratch copy of the SQLite test DB, not the shared one: `DB_CONNECTION=sqlite DB_DATABASE=<scratch copy> php artisan migrate`, then `… migrate:rollback --step=<n + 1>`, `n` the migrations rolled back before `2026_12_15_000001` (a later batch, or its batch with a later name; see `migrate:status`), then `migrate` again (corrected 2026-12-21, see plan I1)  
  _Notes:_ no migration test. Never `migrate:fresh`/`reset`.

- [x] T-134-03 – Version-aware `SizeVariant`/`SizeVariants` (DO-134-01, F-134-01).  
  _Intent:_ `version` fillable and cast; `SizeVariants` carries a version (default 0) used by `create()`; `SizeVariantFactory::version()` state; new unit test `SizeVariantsVersionTest` (a set at -1 creates rows at -1).  
  _Verification commands:_  
  - `php artisan test --filter=SizeVariantsVersionTest`  
  - `make phpstan`

### I2 – Current-version scope and all-version readers

- [x] T-134-04 – Failing tests for the scope and all-version readers (F-134-06, F-134-07, F-134-12, F-134-14, S-134-19, S-134-21, S-134-23, S-134-28).  
  _Intent:_ `CurrentVersionScopeTest` (relation and query hide 1 and -1; raw helper); `OrderItemTest` (version-1 variant delivered); `GhostbusterTest` (older and pending files kept); `PhotoDeleteTest` (all versions purged, sold detached); storage figures count every version (new `VersionStorageFiguresTest` for `Spaces` and quota; `RecomputeAlbumSizeJobTest` extended for album size statistics).  
  _Verification commands:_  
  - `php artisan test --filter=CurrentVersionScopeTest` (red)  
  - `php artisan test --filter=OrderItemTest`, `--filter=GhostbusterTest`, `--filter=PhotoDeleteTest`, `--filter=VersionStorageFiguresTest`, `--filter=RecomputeAlbumSizeJobTest`

- [x] T-134-05 – `CurrentVersionScope` and opt-outs (F-134-06, F-134-07, F-134-12, F-134-14).  
  _Intent:_ scope plus static helper; registered in `SizeVariant::booted()`; `withoutGlobalScope` in `OrderItem`, `Ghostbuster`, `PhotosToBeDeletedDTO`, `SizeVariant\Delete`, `DBIntegrityCheck`, `Spaces`, `RecomputeAlbumSizeJob`.  
  _Verification commands:_ the T-134-04 classes (green); `make phpstan`.

### I3 – Raw-join audit and guard

- [x] T-134-06 – Failing `SizeVariantVersionGuardTest` (NFR-134-05).  
  _Intent:_ scan `app/` for raw `size_variants` reads and scope opt-outs; allow-list of all-version readers.  
  _Verification commands:_ `php artisan test --filter=SizeVariantVersionGuardTest` (red).

- [x] T-134-07 – Failing `PhotoVersionReadsTest` (F-134-06, F-134-08, S-134-20).  
  _Intent:_ Feature_v2 with factory-made version-1 rows: album photos, ratios, placeholders, urls, details, timeline, search, RSS, covers, `/Asset`, ZIP, map, MCP `get_photo` return version 0 only.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionReadsTest` (red).

- [x] T-134-08 – Helper in every raw listing/serving join (F-134-06).  
  _Intent:_ `HasHeaderUrl`, `RSS\Generate`, `JoinsRatioSizeVariants`, `ResolveProtectedPhotos`, `OversizedOriginalsQuery`, `DuplicateFinder`, `ResolvesSizeVariantAssetTrait`, `QueryPhotoPlaceholders`, `CountSizeVariantsCheck`, `ComputeInsights` (storage parts all versions).  
  _Verification commands:_ `--filter=SizeVariantVersionGuardTest`, `--filter=PhotoVersionReadsTest`, plus the existing class of each touched reader; `make phpstan`.  
  _Notes:_ split along I3a/I3b if over 90 minutes.

### I4 – VersionShifter

- [x] T-134-09 – `VersionShifter`, tests first (DO-134-04, NFR-134-01, S-134-03, S-134-26, S-134-27, S-134-30).  
  _Intent:_ `VersionShifterTest` red: promote with and without RAW kept, restore k with and without its own RAW, close gap, discard pending, three promotes give 0/1/2, no `MAX(` in the query log. Then `promotePending()`, `restore()`, `closeGap()` per ADR-134-01.  
  _Verification commands:_ `php artisan test --filter=VersionShifterTest`; `make phpstan`.

### I5 – Matching

- [x] T-134-10 – Failing `FindVersionTargetTest` (F-134-01 … 04, S-134-05 … 07, S-134-09, S-134-13 … 16).  
  _Intent:_ setting off / non-Pro; Unsorted, smart album; exact case-sensitive name, RAW name source, 100-character cut; trashed excluded; kind filter; two candidates; other owner; admin; non-`trusted`.  
  _Verification commands:_ `php artisan test --filter=FindVersionTargetTest` (red).

- [x] T-134-11 – `Init\FindVersionTarget` pipe (F-134-01 … 04, TE-134-01).  
  _Intent:_ `InitDTO::$version_target`; helpers `uploadName()`, `sameKind()`, `mayVersion()`; span `photo.find_version_target`; not wired yet.  
  _Verification commands:_ `php artisan test --filter=FindVersionTargetTest`; `make phpstan`.

### I6 – Version branch of Create (core)

- [x] T-134-12 – Failing `PhotoVersionUploadTest` core (F-134-05, S-134-01 … 10, S-134-13 … 16, S-134-22, S-134-29, S-134-30).  
  _Intent:_ ImageProcessing, `BaseApiWithDataTest`, two samples under one temporary name (FX-134-01).  
  _Verification commands:_ `php artisan test --filter=PhotoVersionUploadTest` (red).

- [x] T-134-13 – `Create::handleVersion()` (F-134-05, F-134-08, F-134-10, NFR-134-02, TE-134-02).  
  _Intent:_ wire the pipe after `FindLivePartner`; `PhotoFileLock`; `DiscardPendingVersion`, `StartPendingVersion` (`setRelation` with a set at -1), generation pipes, `PromoteVersion` (transaction, row lock, `promotePending()`, photo save); own executor (discard pending on failure, never delete the photo); span `photo.create_version`.  
  _Verification commands:_ `--filter=PhotoVersionUploadTest`, `--filter=PhotoAddTest`, `--filter=PhotoRotateTest`; `make phpstan`.

- [x] T-134-14 – Refresh after a version (F-134-13).  
  _Intent:_ `PhotoSaved` with previous `created_at`/`taken_key`; `Create::isVersion()`; test that the album cover and listing cache follow.  
  _Verification commands:_ `--filter=PhotoVersionUploadTest`; `make phpstan`.

### I7 – Metadata and derived data

- [x] T-134-15 – Failing metadata and derived-data tests (F-134-11, F-134-12, S-134-17, S-134-18).  
  _Intent:_ EXIF fields and checksums from the new file, kept fields untouched, faces and NSFW findings deleted, Lightroom edit replaced, palette made again, live video kept.  
  _Verification commands:_ `--filter=PhotoVersionUploadTest` (red).

- [x] T-134-16 – Failing `PhotoVersionRawTest` (F-134-05, S-134-11, S-134-12, FX-134-02).  
  _Intent:_ HEIC sample: JPEG over HEIC keeps the RAW at 0; HEIC over HEIC shifts the RAW.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionRawTest` (red).

- [x] T-134-17 – `Version\ResetFileMetadata` and skipped pipes (F-134-11).  
  _Intent:_ clear the FR-134-11 fields before `HydrateMetadata`; skip `ApplyUserProvidedMetadata`, `ApplyXmpData`, tags, Motion Photo extraction.  
  _Verification commands:_ `--filter=PhotoVersionUploadTest`, `--filter=PhotoVersionRawTest`; `make phpstan`.

- [x] T-134-18 – `Version\ResetDerivedData` and post-switch pipes (F-134-12).  
  _Intent:_ faces through a helper shared with photo delete (embeddings, person statistics), NSFW findings, statuses; `StoreLightroomEdit` replace or delete; `ExtractColourPalette`, auto-scan, `GeodecodeLocation`, `UploadSizeVariantsToS3`, `DispatchResizeOriginal` after the switch.  
  _Verification commands:_ `--filter=PhotoVersionUploadTest`, `--filter=ImportLightroomEditTest`, `--filter=PhotoDeleteTest`; `make phpstan`.

### I8 – Upload status

- [x] T-134-19 – Failing upload status test (F-134-09, S-134-02).  
  _Intent:_ sync response and `GET /api/v2/Photo::uploadStatus` give `versioned` with the existing photo id.  
  _Verification commands:_ `--filter=PhotoVersionUploadTest` (red).

- [x] T-134-20 – `UploadStatus::VERSIONED` (F-134-09, DO-134-05).  
  _Intent:_ enum case, `UploadStatusEntry::ofPhoto()` outcome, `ProcessImageJob`, sync path; `php artisan typescript:transform`.  
  _Verification commands:_ `--filter=PhotoVersionUploadTest`, `--filter=UploadStatusEntryTest`, `--filter=UploadStatusTest`, `--filter=UploadStatusJobTest`; `make phpstan`.

### I9 – Version list and file routes

- [x] T-134-21 – Failing `PhotoVersionRoutesTest` list and file (F-134-15, S-134-24, S-134-25).  
  _Verification commands:_ `php artisan test --filter=PhotoVersionRoutesTest` (red).

- [x] T-134-22 – API-134-01, API-134-02 (F-134-15, DO-134-06).  
  _Intent:_ requests (`CAN_EDIT`), controller, `PhotoVersionsResource`/`PhotoVersionResource`, routes with `support:pro`; file route served like `/Faces/{face_id}/photo/{variant}`; `typescript:transform`.  
  _Verification commands:_ `--filter=PhotoVersionRoutesTest`; `make phpstan`.

### I10 – Restore and delete routes

- [x] T-134-23 – Failing restore and delete tests (F-134-16, F-134-17, S-134-26, S-134-27, S-134-29).  
  _Verification commands:_ `--filter=PhotoVersionRoutesTest` (red).

- [x] T-134-24 – `RestoreVersion` and API-134-03 (F-134-16, TE-134-03).  
  _Intent:_ lock, `restore()`, metadata from the restored original (local copy for S3), I7 resets and derived data, `PhotoSaved`; returns `PhotoResource`; 409 on lock timeout.  
  _Verification commands:_ `--filter=PhotoVersionRoutesTest`; `make phpstan`.

- [x] T-134-25 – `DeleteVersion` and API-134-04 (F-134-17, TE-134-04).  
  _Intent:_ lock, `SizeVariant\Delete` for version k, `closeGap()`, `PhotoSaved`; 204; 422 for version 0.  
  _Verification commands:_ `--filter=PhotoVersionRoutesTest`; `make phpstan`.

### I11 – v8 upload list

- [x] T-134-73 – Failing upload-row tests (F-134-09, UI-134-01, S-134-32; Q-134-12 A).  
  _Intent:_ `PhotoVersionUploadTest`: last chunk answered `status` `versioned` on `sync`, `completed` for a new photo, none on another queue; `UploadingLine.test.ts`: "New version" on `versioned`, "Finished" otherwise, the label kept for a row mounted after its upload.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionUploadTest`; `vp test resources/js/tests/v8/components/forms/upload/UploadingLine.test.ts` (red).

- [x] T-134-26 – "New version" upload row (F-134-09, UI-134-01, S-134-32).  
  _Intent:_ `UploadMetaResource::$status`, `PhotoController::process()` on `sync`, `typescript:transform`; `UploadingLine.vue` passes the label as the completed message; `dialogs.upload.new_version` in 25 locales.  
  _Verification commands:_ the tests of T-134-73, `UploadStatusJobTest`, `LangTest`; `vp check --fix <changed paths>`, `vp run typecheck`; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

- [x] T-134-74 – Drift gate rerun (all FRs).  
  _Intent:_ FR-134-09 row completed in plan.md; the gate no longer partial.

### I12 – v8 Versions section

- [x] T-134-27 – `photo-versions-service.ts` (F-134-18).  
  _Intent:_ list, file URL, restore, delete; types from `typescript:transform`.  
  _Verification commands:_ `vp run typecheck`.

- [x] T-134-28 – Versions section in `PhotoDetails.vue` (F-134-18, UI-134-02 … 04, S-134-32).  
  _Intent:_ `PhotoVersions.vue`: shown on Pro, `can_edit`, more than one version; thumbnails through `services/asset-url.ts`; download; confirm dialogs; toasts; photo view updated after restore.  
  _Verification commands:_ `vp check --fix <changed paths>`, `vp run typecheck`.

- [x] T-134-29 – Translations of the Versions section (NFR-134-07).  
  _Intent:_ keys in every locale, English copies outside `en` (translated later by T-134-43).  
  _Verification commands:_ lang key check; `vp run typecheck`.

### I13 – Channels, docs, drift gate

- [x] T-134-30 – `lychee:sync` makes a version (F-134-10, CLI-134-02).  
  _Intent:_ case added to `tests/ImageProcessing/Commands/SyncTest.php`: sync a folder, change a file, sync again → a version.  
  _Verification commands:_ `php artisan test --filter=SyncTest`.

- [x] T-134-31 – Knowledge map and `app/Actions/Photo/README.md`.  
  _Intent:_ `version` column, `CurrentVersionScope`, the version branch, the routes.

- [x] T-134-32 – Quality gate and roadmap.  
  _Verification commands:_ `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <changed files>`, `make phpstan`, `php8.4 vendor/bin/phpstan`, every test class above one at a time.

- [x] T-134-33 – Implementation drift gate recorded in plan.md. Rerun once I11 and I14 are done.

### I14 – Version comparison (Q-134-13 B, Q-134-14 A)

- [x] T-134-34 – Failing `compare_variant` cases in `PhotoVersionRoutesTest` (F-134-15, S-134-33).  
  _Intent:_ medium when the version has one; original for an image version without; null for every version of a video; null for a RAW version without a medium.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionRoutesTest` (red).

- [x] T-134-35 – `compare_variant` in the version list (F-134-15, DO-134-06).  
  _Intent:_ `ListPhotoVersions::do(Photo)`, pure `compareVariantOf()`, resource field typed `'medium' | 'original' | null`; `php artisan typescript:transform`.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionRoutesTest`, `make phpstan`.

- [x] T-134-36 – Failing `ImageCompare.test.ts` (F-134-19, NFR-134-08, S-134-34).  
  _Intent:_ both slots rendered, the second clipped at 50 %; an input event moves the clip; the range has the given label and min 0, max 100; the root is laid out left to right.  
  _Verification commands:_ `vp test resources/js/tests/v8/components/ImageCompare.test.ts` (red).

- [x] T-134-37 – `ImageCompare.vue` (F-134-19, NFR-134-08).  
  _Intent:_ port of PrimeVue's structure with Tailwind; handle line with a grip; `focus()` exposed.  
  _Verification commands:_ `vp test resources/js/tests/v8/components/ImageCompare.test.ts`.

- [x] T-134-38 – Failing `PhotoVersionsState.test.ts` (F-134-19, S-134-34).  
  _Intent:_ open on `k` → `k` left, current right; side options exclude the other side and versions without `compare_variant`; close; another photo's list ends the comparison.  
  _Verification commands:_ `vp test resources/js/tests/stores/PhotoVersionsState.test.ts` (red).

- [x] T-134-39 – `PhotoVersionsState` store and the ⇆ button (F-134-18, F-134-19, DO-134-07).  
  _Intent:_ `PhotoVersions.vue` keeps its list in the store; ⇆ on older versions when both have a `compare_variant`; delete and restore end the comparison.  
  _Verification commands:_ `vp test resources/js/tests/stores/PhotoVersionsState.test.ts`, `vp run typecheck`.

- [x] T-134-40 – Failing view tests (F-134-19, S-134-34, S-134-35).  
  _Intent:_ `PhotoVersionCompare.test.ts` (two selects labelled, both files fetched through the service, ✕ ends) and compare cases in `PhotoPanel.test.ts` (no `PhotoBox`, previous/next, overlays, dock or context menu while comparing; photo change and unmount end it; only Escape left in the panel shortcuts).  
  _Verification commands:_ `vp test resources/js/tests/v8/components/gallery/photoModule/PhotoVersionCompare.test.ts`, `vp test resources/js/tests/v8/components/gallery/photoModule/PhotoPanel.test.ts` (red).

- [x] T-134-41 – `PhotoVersionCompare.vue` and the photo view wiring (F-134-19, UI-134-05, NFR-134-07).  
  _Intent:_ comparison in place of the photo in `PhotoPanel.vue`; gate in `definePanelShortcuts`; wheel guard; drawer closed below `lg`; keys in every locale (translated by T-134-43).  
  _Verification commands:_ the two test files above, `vp run typecheck`, `php artisan test --filter=LangTest`.

- [x] T-134-42 – I14 quality gate and docs.  
  _Intent:_ knowledge map entry; roadmap; `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <changed PHP files>`, `make phpstan`, `php8.4 vendor/bin/phpstan`, `vp check --fix <changed paths>`, `vp run typecheck`, every touched test file.

- [x] T-134-43 – Translate the Feature 134 strings (NFR-134-07).  
  _Intent:_ the 18 `gallery.photo.versions` strings and the two `photo_versioning_enabled` setting strings in the 24 locales other than `en`, with each locale's existing terms; French setting strings placed by section name.  
  _Verification commands:_ `php -l lang/*/gallery.php lang/*/all_settings.php`, `php artisan test --filter=LangTest`, `php artisan test --filter=ConfigTranslationKeysTest`.

- [x] T-134-44 – Failing edition tests (F-134-01, F-134-15 … 17, S-134-01, S-134-24).  
  _Intent:_ `FindVersionTargetTest`: SE finds the photo, the free edition finds none; `PhotoVersionRoutesTest` set up on SE, its 402 cases on the free edition (`requireSe(Status::FREE_EDITION)`); `PhotoVersionUploadTest`, `PhotoVersionRawTest`, `SyncTest` version case on SE.  
  _Verification commands:_ `php artisan test --filter=FindVersionTargetTest`, `php artisan test --filter=PhotoVersionRoutesTest` (red).

- [x] T-134-45 – SE gate (F-134-01, F-134-15 … 18, DO-134-02).  
  _Intent:_ four routes `support:se`; `FindVersionTarget::isEnabled()` on `is_supporter()`; `photo_versioning_enabled` in `ConfigIntegrity::SE_FIELDS`; setting migration level 1 (edited in place); `PhotoDetails.vue` on `is_se_enabled`; comments that said Pro.  
  _Verification commands:_ the five test classes of T-134-44, one at a time.

- [x] T-134-46 – I15 quality gate.  
  _Intent:_ `vendor/bin/php-cs-fixer fix <changed PHP files>`, `make phpstan`, `vp check --fix <changed paths>`, `vp run typecheck`; spec, Q-134-06, ADR-134-01, knowledge map and roadmap say SE.

- [x] T-134-47 – Comparison tweaks (owner 2026-12-19; F-134-19, S-134-34, S-134-35).  
  _Intent:_ Close written beside ✕; dark bar and knob in dark mode; ⇆ again on the version compared ends the comparison (`toggleCompare`); the wheel moves the handle; a vertical or horizontal divider (`separator`), four keys in every locale.  
  _Verification commands:_ `vp test` on `ImageCompare.test.ts`, `PhotoVersionCompare.test.ts`, `PhotoVersionsState.test.ts`, `PhotoPanel.test.ts`, `usePanelShortcuts.test.ts`; `vp check --fix <changed paths>`; `vp run typecheck`; `php artisan test --filter=LangTest`.

- [x] T-134-48 – Failing state tests for the versions drawer (F-134-18, S-134-36, S-134-37).  
  _Intent:_ `PhotoVersionsState.test.ts`: `load` asks once per photo, ignores a stale answer, takes a refusal as no versions, keeps the drawer on a reload; `hasVersions`; `openVersions` compares the newest older version with a `compare_variant`, or opens the drawer alone; `toggleVersions` and `closeVersions` end both; one version left closes the drawer; `reset`.  
  _Verification commands:_ `vp test resources/js/tests/stores/PhotoVersionsState.test.ts` (red).

- [x] T-134-49 – Versions drawer state (F-134-18, DO-134-07).  
  _Intent:_ `PhotoVersionsState`: `is_open`, `pointed`, `load`, `reset`, `hasVersions`, `openVersions`, `closeVersions`, `toggleVersions`.  
  _Verification commands:_ `vp test resources/js/tests/stores/PhotoVersionsState.test.ts`, `vp run typecheck`.

- [x] T-134-50 – Failing drawer and wiring tests (F-134-18, F-134-19, S-134-32, S-134-35 … 39).  
  _Intent:_ `PhotoVersionsDrawer.test.ts` (title, ✕ ends both, list inside, scrolling-drawer class, the row under the comparison's pointer tinted); `PhotoHeader.test.ts` (`[ | ]` only with versions, pressed while open, toggles); `PhotoPanel.test.ts` (list asked for an editor on SE only and per photo; drawer beside or below; one end-side drawer at a time; reset on close); `usePanelShortcuts.test.ts` (Escape ends both, or closes the drawer); `PhotoVersionCompare.test.ts` (✕ Close ends both; the side under the pointer told).  
  _Verification commands:_ `vp test` on those five files (red).

- [x] T-134-51 – Versions drawer, header button and wiring (F-134-18, F-134-19, UI-134-02, UI-134-05, UI-134-06).  
  _Intent:_ `PhotoVersionsDrawer.vue`; `PhotoVersions.vue` as the list; `PhotoDetails.vue` without versions; `PhotoHeader.vue` button; `PhotoPanel.vue` (load per photo, placement, one end-side drawer at a time, reset); `definePanelShortcuts`; highlight in `PhotoVersionCompare.vue`.  
  _Verification commands:_ the five test files of T-134-50, `vp run typecheck`.

- [x] T-134-52 – I16 quality gate and docs.  
  _Intent:_ `vp check --fix <changed paths>`, `vp run typecheck`, every touched test file; knowledge map entry; roadmap progress line; manual pass (side and bottom placement, turning a phone, hover, Escape) listed for the operator.

- [x] T-134-53 – Pin an upload identical to an older version (N6, S-134-40, Q-134-18 B).  
  _Intent:_ `PhotoVersionUploadTest::testTheFileOfAnOlderVersionBecomesANewVersion`: Mongolia, then the train, then Mongolia again under the same name → versions 0, 1, 2, version 0 the same image as version 2 with its own files. Pins today's behaviour, so it passed at once.  
  _Verification commands:_ `LARAVEL_STORAGE_PATH=<scratch> LYCHEE_UPLOADS=<scratch> php artisan test --filter=PhotoVersionUploadTest` (local permissions only), `vendor/bin/php-cs-fixer fix`, `make phpstan`.

### I17 – Manual upload: route, rights, list flag

- [x] T-134-54 – Failing rights tests for `Photo::version` (F-134-20, S-134-42).  
  _Intent:_ `tests/ImageProcessing/Photo/PhotoVersionManualUploadTest`: free edition 402, guest 401, setting off 403, shared editor (`grants_edit`, not owner) 403, untrusted owner 403, unknown and trashed photo 404.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionManualUploadTest` (red).

- [x] T-134-55 – Failing `can_upload` tests (F-134-15, F-134-20, S-134-45).  
  _Intent:_ `PhotoVersionRoutesTest`: true for the trusted owner and an admin with the setting on; false with the setting off, for a shared editor, for an untrusted owner.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionRoutesTest` (red).

- [x] T-134-56 – Route, request, controller, list flag (F-134-15, F-134-20, API-134-05, DO-134-06, DO-134-08).  
  _Intent:_ `VersionUploadRight`; `PhotoVersionsResource::$can_upload`; `ListPhotoVersions::do(Photo, ?User)`; request trait `HasChunkSequenceTrait` and controller trait `ReceivesUploadChunksTrait` shared with `POST /Photo`; `UploadPhotoVersionRequest`; `PhotoVersionsController::upload` (span `photo.upload_version`); route `support:se`, multipart; `ProcessImageJob` `version_of`; `php artisan typescript:transform`.  
  _Verification commands:_ T-134-54 and T-134-55 classes, the `POST /Photo` upload classes, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

### I18 – Manual upload: the job makes the version

- [x] T-134-57 – Shared media kind (F-134-02, F-134-20, DO-134-08).  
  _Intent:_ `MediaKind` from `FindVersionTarget::kindOf()`, used by the same-name path; no behaviour change.  
  _Verification commands:_ `php artisan test --filter=FindVersionTargetTest`, `--filter=PhotoVersionUploadTest`.

- [x] T-134-58 – Failing outcome tests (F-134-20, S-134-41, S-134-43, S-134-44).  
  _Intent:_ `PhotoVersionManualUploadTest`: another name gives versions 0 and 1 and `versioned`; a photo in no album; admin on another's photo; a video for an image photo fails, photo unchanged, no pending row; the current file is `duplicate` (`skipped` with `skip_duplicates`); another photo's file is `duplicate`, no album linked, no version.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionManualUploadTest` (red).

- [x] T-134-59 – Forced version target (F-134-20, DO-134-08).  
  _Intent:_ `ImportParam::$version_of`, `InitDTO::$version_of`; `Create::add()` skips `FindLivePartner` for it and never falls through to a new photo; `FindVersionTarget` reads the given photo, checks the rights again and the media kind (`VersionMediaKindException`, 422).  
  _Verification commands:_ `PhotoVersionManualUploadTest`, `PhotoVersionUploadTest`, `FindVersionTargetTest`, `SizeVariantVersionGuardTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

### I19 – v8 state: entry rule and upload flow

- [x] T-134-60 – Failing store tests (F-134-18, F-134-21, S-134-46, S-134-47).  
  _Intent:_ `PhotoVersionsState.test.ts`: `can_upload`, `hasVersionsEntry`, the drawer for one version, kept open after a delete with `can_upload`; the upload flow with fake timers and a mocked service (progress, Processing…, status at once then every 2 s, each outcome, `reset` and another photo stop it).  
  _Verification commands:_ `vp test resources/js/tests/stores/PhotoVersionsState.test.ts` (red).

- [x] T-134-61 – Service and store (F-134-21, API-134-05).  
  _Intent:_ `PhotoVersionsService.upload` (chunks to `Photo::version`, progress) and `uploadStatus`; store `can_upload`, `upload`, `hasVersionsEntry`, `startUpload`.  
  _Verification commands:_ `vp test resources/js/tests/stores/PhotoVersionsState.test.ts`; `vp run typecheck`.

### I20 – v8 UI

- [x] T-134-62 – Failing UI tests (F-134-18, F-134-21, UI-134-06 … 08, S-134-46, S-134-47).  
  _Intent:_ `PhotoVersionsDrawer.test.ts` (⤒ with `can_upload` only, disabled during an upload, progress row), `PhotoHeader.test.ts` (`[ | ]` for one version with `can_upload`), `photoViewContextMenu.test.ts` (entry with `can_upload_version` only), `PhotoPanel.test.ts` (the drawer for one version, the entry opens the drawer and asks for a file, no entry while uploading), `useVersionUpload.test.ts` (file picker, chunk size, outcome toasts, reload).  
  _Verification commands:_ `vp test` on the five files (red).

- [x] T-134-63 – Drawer, header, menu, panel (F-134-18, F-134-21, UI-134-06 … 08).  
  _Intent:_ `useVersionUpload` (file picker, toasts, cache clear and reload); `PhotoVersionsDrawer.vue` ⤒ and progress row; `PhotoHeader.vue` on `hasVersionsEntry`; `photoViewContextMenu.ts` `upload_version`; `PhotoPanel.vue` wiring.  
  _Verification commands:_ the five test files of T-134-62; `vp run typecheck`.

- [x] T-134-64 – Translations (NFR-134-07).  
  _Intent:_ `gallery.photo.versions.upload`, `processing`, `upload_duplicate`, `upload_failed` in 25 locales.  
  _Verification commands:_ `php -l` on each file; `php artisan test --filter=LangTest`.

### I21 – Quality gate and docs

- [x] T-134-65 – Gate and docs.  
  _Intent:_ `vendor/bin/php-cs-fixer fix`, `make phpstan`, every touched test class, `vp check --fix <changed paths>`, `vp run typecheck`; knowledge map, `app/Actions/Photo/README.md`, roadmap; manual pass for the operator (drawer and menu upload, duplicate, video on a photo, async queue).

### I22 – Kept hashes of older versions

- [x] T-134-66 – Failing kept-hash tests (DO-134-09, F-134-05, F-134-16, F-134-17, S-134-49).  
  _Intent:_ `tests/ImageProcessing/Photo/PhotoVersionChecksumsTest`: a new version keeps the replaced pair under its original; a restore puts version 1's pair back and keeps the replaced one; deleting a version removes its pair.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionChecksumsTest` (red).

- [x] T-134-67 – Table and writers (DO-134-09, F-134-05, F-134-16, F-134-17).  
  _Intent:_ migration `2026_12_20_000001`; `Photo\Versions\VersionChecksums`; `PromoteVersion::switchVersion()` keeps the pair; `RestoreVersion` takes it back; guard allow-list.  
  _Verification commands:_ `PhotoVersionChecksumsTest`, `PhotoVersionUploadTest`, `PhotoVersionRoutesTest`, `SizeVariantVersionGuardTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

### I23 – Older versions' files are duplicates

- [x] T-134-68 – Failing duplicate tests (N6, F-134-02, F-134-20, S-134-40, S-134-48 … 52).  
  _Intent:_ `PhotoVersionChecksumsTest`: scenario 4 (and skipped), resync left out, trashed photo and detached original match nothing, `Photo::version` with an older file; `PhotoVersionUploadTest::testTheFileOfAnOlderVersionIsADuplicate` replaces the S-134-40 test.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionChecksumsTest`, `--filter=PhotoVersionUploadTest` (red).

- [x] T-134-69 – Duplicate detection reads the kept hashes (N6, F-134-02).  
  _Intent:_ `FindDuplicate` (current first, then older versions through `Photo::query()`), `InitDTO::$duplicate_is_older_version`, `DuplicateDTO` without resync for it.  
  _Verification commands:_ the classes of I23 in the plan, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

### I24 – Quality gate and docs

- [x] T-134-70 – Gate and docs.  
  _Intent:_ formatter, phpstan, every touched class; knowledge map, `app/Actions/Photo/README.md`, roadmap; operator runs the migration on the dev MySQL.

### I25 – Feature 131 position backups on versions

- [x] T-134-71 – Failing position test (F-134-11, S-134-53).  
  _Intent:_ `PhotoVersionUploadTest::testTheFilePositionAndItsBackupComeFromTheNewVersion`: train first, position edited, Mongolia as the new version → position and `initial_*` Mongolia's, not edited; restore of the train → its file's position in both.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionUploadTest` (red).

- [x] T-134-72 – Backups refreshed (F-134-11).  
  _Intent:_ `RefreshFileMetadata::refresh()` sets `initial_latitude`, `initial_longitude`, `initial_altitude` with the position.  
  _Verification commands:_ `PhotoVersionUploadTest`, `PhotoGpsHydrationTest`, `PhotoVersionChecksumsTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

### I26 – The kept hashes as a model

- [x] T-134-75 – Failing model test (DO-134-09).  
  _Intent:_ `PhotoVersionChecksumsTest::testTheKeptHashesAreAModelOfTheirOriginal`: the older original's `version_checksum` is a `PhotoVersionChecksum` holding the replaced pair; the current original has none.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionChecksumsTest` (red).

- [x] T-134-76 – Model and readers (DO-134-09).  
  _Intent:_ `App\Models\PhotoVersionChecksum`; `SizeVariant::version_checksum()`; `VersionChecksums` and `RestoreVersion` on the model; spec DO-134-09, drift gate note, knowledge map, `app/Actions/Photo/README.md`.  
  _Verification commands:_ `PhotoVersionChecksumsTest`, `SizeVariantVersionGuardTest`, `PhotoVersionRoutesTest`, `PhotoVersionUploadTest`, `PhotoVersionManualUploadTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

### I27 – The media kind as an enum

- [x] T-134-77 – Failing enum test (DO-134-08).  
  _Intent:_ `tests/Unit/Enum/MediaKindTest`: the three values; image, video, PDF and no MIME type.  
  _Verification commands:_ `php artisan test --filter=MediaKindTest` (red).

- [x] T-134-78 – Enum (DO-134-08).  
  _Intent:_ `App\Actions\Photo\Versions\MediaKind` (a class with three string constants) moved to the enum `App\Enum\MediaKind`; `FindVersionTarget` compares cases; spec DO-134-08.  
  _Verification commands:_ `MediaKindTest`, `FindVersionTargetTest`, `PhotoVersionManualUploadTest`, `PhotoVersionUploadTest`, one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

### I28 – PR review: guest uploads and rollback of sold versions

- [x] T-134-79 – Failing guest test (FR-134-03, S-134-54).  
  _Intent:_ `FindVersionTargetTest::testATrustedGuestUploadGivesNone`: a trusted guest upload matching the album owner's photo finds no target.  
  _Verification commands:_ `php artisan test --filter=FindVersionTargetTest` (red).

- [x] T-134-80 – Guests never version (FR-134-03).  
  _Intent:_ `FindVersionTarget::mayVersion()` refuses `import_mode->is_guest_upload`.  
  _Verification commands:_ `php artisan test --filter=FindVersionTargetTest`; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

- [x] T-134-81 – Rollback keeps sold older versions (NFR-134-06).  
  _Intent:_ `down()` of `2026_12_15_000001` detaches older and pending rows referenced by an order item (`photo_id` NULL) and deletes the others.  
  _Verification commands:_ rollback to `2026_12_15_000001` and migrate again on a scratch copy of the SQLite test DB seeded with a current, an older, a sold older and a pending variant (`DB_CONNECTION=sqlite DB_DATABASE=<copy>`).

### I29 – Restore and delete name the version by its original

- [x] T-134-82 – Failing tests (FR-134-16, FR-134-17, DO-134-06, S-134-27, S-134-55).  
  _Intent:_ `PhotoVersionRoutesTest`: the list's `size_variant_id`; ids naming no older original → 404; `version` alone → 422; a stale list deletes the chosen version, a repeat → 404. `PhotoVersionUploadTest`: restore by id after a newer upload. `PhotoVersionsDrawer.test.ts`: restore and delete send the id.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionRoutesTest` (red); `npx vitest run resources/js/tests/v8/components/gallery/photoModule/PhotoVersionsDrawer.test.ts` (red against the old drawer).

- [x] T-134-83 – Restore and delete by id (FR-134-16, FR-134-17, Q-134-26).  
  _Intent:_ `SIZE_VARIANT_ID_ATTRIBUTE`, both requests, `Versions\OlderOriginal`, `RestoreVersion`, `DeleteVersion`, `PhotoVersionResource`, `ListPhotoVersions`, `SizeVariantVersionGuardTest` opt-outs, TS types, service, `PhotoVersions.vue`, test fixtures; knowledge map and README.  
  _Verification commands:_ the six version test classes one at a time; version vitest files; `vue-tsc`; `vp check --fix` on the changed paths; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

### I30 – PR review: queued jobs and the reload after the switch

- [x] T-134-84 – Failing tests (FR-134-05, FR-134-20, S-134-56, S-134-57).  
  _Intent:_ `ProcessImageJobTest::testAJobQueuedBeforeVersionsIsAnOrdinaryUpload`; `PhotoVersionUploadTest::testAFailedReloadAfterTheSwitchLeavesThePhotoAsItWas`.  
  _Verification commands:_ `php artisan test --filter=ProcessImageJobTest`, `--filter=PhotoVersionUploadTest` (red).

- [x] T-134-85 – Default and reload (FR-134-05, FR-134-20).  
  _Intent:_ `ProcessImageJob::$version_of = null`; `PromoteVersion::switchVersion()` reloads the current variants inside its transaction.  
  _Verification commands:_ the eight test classes of I30 one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

### I31 – PR review: cleanup and Lightroom edit under the file lock

- [x] T-134-86 – Failing test (FR-134-12, S-134-58).  
  _Intent:_ `PhotoVersionUploadTest::testTheCleanupAndTheLightroomEditRunUnderTheFileLock`: on upload and on restore, `ForgetImageData` and `SaveLightroomEdit` run while the photo's file lock is held.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionUploadTest` (red).

- [x] T-134-87 – Both steps under the lock (FR-134-12, FR-134-16).  
  _Intent:_ `Versions\AfterSwitch`; `Create::handleVersion()` and `RestoreVersion` run it inside `hold()`, outside the switch's failure cleanup; README, knowledge map.  
  _Verification commands:_ the eight test classes of I31 one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

### I32 – PR review: diagnostics before the migration

- [x] T-134-88 – Failing test (FR-134-06, S-134-59).  
  _Intent:_ `DiagnosticsBeforeVersionMigrationTest`: without `size_variants.version`, the DB integrity, small/medium, placeholder and watermarker checks run no query on `size_variants`.  
  _Verification commands:_ `php artisan test --filter=DiagnosticsBeforeVersionMigrationTest` (red, four reads).

- [x] T-134-89 – Guards (FR-134-06).  
  _Intent:_ `Schema::hasColumn('size_variants', 'version')` in the four checks; the watermarker check skips the photo lookup only.  
  _Verification commands:_ the six test classes of I32 one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

### I33 – PR review: MIME type of a restored S3 copy

- [x] T-134-90 – Failing test (FR-134-16, S-134-60).  
  _Intent:_ `RestoreVersionLocalCopyTest`: a PNG original on a non-local disk, copied for a photo whose MIME type is `image/jpeg`, reads as `image/png`.  
  _Verification commands:_ `php artisan test --filter=RestoreVersionLocalCopyTest` (red).

- [x] T-134-91 – The copy detects its type (FR-134-16).  
  _Intent:_ `RestoreVersion::toLocalFile()` writes the copy without a MIME type; coverage markers removed.  
  _Verification commands:_ the four test classes of I33 one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

### I34 – PR review: the v8 drawer's actions and uploads

- [x] T-134-92 – Failing tests (FR-134-18, FR-134-21, S-134-61 … 64).  
  _Intent:_ store, drawer, upload composable and photo panel tests listed in plan I34.  
  _Verification commands:_ `npx vitest run` on the four files (red).

- [x] T-134-93 – Locks, late answers, upload checks, administrators (FR-134-18, FR-134-21).  
  _Intent:_ `PhotoVersionsState` (`changing`, `areActionsLocked`, `canStartUpload`, `deleteVersion`, `restoreVersion`, `load()` promise); `PhotoVersions.vue`, `PhotoVersionsDrawer.vue`, `PhotoPanel.vue`, `useVersionUpload.ts`.  
  _Verification commands:_ the version vitest files; `vp check --fix` on the changed paths; `vue-tsc`.

### I35 – PR review: documentation

- [x] T-134-94 – Spec, ADR and commands (API-134-01, API-134-02, FR-134-05, ADR-134-01).  
  _Intent:_ `support:se` on both read routes; failure guarantee limited to the switch; pending sets cleared by the next version or restore, or the purge, kept by Ghostbuster; rollback checks on a scratch DB reaching `2026_12_15_000001`.  
  _Verification commands:_ none (documents only); routes and cleanup paths read in the code.

### I36 – PR review: a version never becomes current without its sizes

- [x] T-134-95 – Failing tests (FR-134-05, S-134-65).  
  _Intent:_ `PhotoVersionUploadTest`: the size variant factory writes the thumb, then throws → the photo stays on its version, no pending row; a new photo with the same factory is still created.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionUploadTest` (red).

- [x] T-134-96 – The version path lets the error through (FR-134-05).  
  _Intent:_ `Version\CreateVersionSizeVariants` in `createVersionUnderLock()`.  
  _Verification commands:_ the five test classes of I36 one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

### I37 – PR review: a version's RAW is served

- [x] T-134-97 – Failing test (FR-134-15, S-134-66).  
  _Intent:_ `PhotoVersionRoutesTest`: the owner downloads version 2's RAW, watermark off and on.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionRoutesTest` (red, 500).

- [x] T-134-98 – Served path (FR-134-15).  
  _Intent:_ `ServesSizeVariantAssetTrait` serves a RAW from its own path.  
  _Verification commands:_ the test classes of I37 one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`.

### I38 – PR review: only the change that locked the actions unlocks them

- [x] T-134-99 – Failing tests (FR-134-18, S-134-67).  
  _Intent:_ `PhotoVersionsState.test.ts`: an older delete or make current ending after the view was left and a second change started leaves the second one's lock.  
  _Verification commands:_ `npx vitest run resources/js/tests/stores/PhotoVersionsState.test.ts` (red).

- [x] T-134-100 – Lock per change (FR-134-18).  
  _Intent:_ `PhotoVersionsState`: each change keeps a number; only the last one started releases.  
  _Verification commands:_ the vitest files of I38; `vp check --fix` on the changed paths; `vue-tsc`.

### I39 – PR review: files asked again, the live video, an unreadable outcome, listings beyond the albums

- [x] T-134-101 – Failing tests (FR-134-08, 09, 13, 15; S-134-68 … 71).  
  _Intent:_ `PhotoVersionRoutesTest` (a version's file is `private, no-cache`, 304 on its `ETag`, the same URL after a delete); `UploadSizeVariantToS3JobTest` (an older original leaves the live video; a live video already moved); `PhotoVersionUploadTest` (an outcome that cannot be read; `PhotoVersionChanged` and `PhotoPersonsChanged` on a new version and a restore); `ManagedCachePhotoListingInvalidatorTest` (`handlePhotoVersionChanged`).  
  _Verification commands:_ the four test classes, one at a time (red: `max-age=3600, private`; the live video gone from the local disk, then `InvalidStreamProvided`; 500 `RuntimeException`; `PhotoVersionChanged` not dispatched, handler undefined).

- [x] T-134-102 – A version's file is asked again on every read (FR-134-15).  
  _Intent:_ `PhotoVersionsController::file()`.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionRoutesTest`, `--filter=PhotoAssetV3Test`.

- [x] T-134-103 – The live video moves with the current original only (FR-134-08).  
  _Intent:_ `UploadSizeVariantToS3Job::handleVideoPartner()`.  
  _Verification commands:_ `php artisan test --filter=UploadSizeVariantToS3JobTest`.

- [x] T-134-104 – An outcome that cannot be read answers none (FR-134-09).  
  _Intent:_ `PhotoController::outcomeOf()`.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionUploadTest`.

- [x] T-134-105 – Listings beyond the albums (FR-134-13).  
  _Intent:_ `Events\PhotoVersionChanged`; `ForgetImageData`, `ForgetPreviousImageData`, `VersionDTO::$previous_person_ids`, `AnnounceVersion`; `ManagedCachePhotoListingInvalidator::handlePhotoVersionChanged()`, `EventServiceProvider`; knowledge map.  
  _Verification commands:_ the test classes of I39 one at a time; `vendor/bin/php-cs-fixer fix`; `make phpstan`, `php8.4 vendor/bin/phpstan analyse`.

## Notes / TODOs

- Operator, before merge: run the migrations and `--filter=VersionShifterTest`, `--filter=PhotoVersionUploadTest` on MySQL (and PostgreSQL if available) to confirm the shifts never hit the unique index; manual v8 pass on SE and free (upload a version; `[ | ]` opens the drawer and the comparison; list, download, make current, delete; compare with mouse, touch, keyboard and wheel, side by side and stacked; the drawer beside the photo, and from the bottom on a phone held upright; hover a row to highlight its side; Escape and ✕ close both).
- Known local noise: date/bucket and Zip extraction tests fail on a clean tree (see memory), not related to this feature.
