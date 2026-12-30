# Feature 136 Tasks – Photo Checksums on the Original

_Status: I1 … I6 done except T-136-02 (`down()` of the migration on the development database). I7 (T-136-20 … 23) done 2026-12-23. I8 … I11 (T-136-24 … 31) done 2026-12-29. I12 (T-136-32 … 35) done 2026-12-30_  
_Last updated: 2026-12-30_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> Owner's go: 2026-12-21. The draft written before it was verified task by task.

## Checklist

### I1 – The pair under the original

- [x] T-136-01 – Red tests: upload row, no column on `photos`, listing in one extra query (FR-136-01, FR-136-03, NFR-136-01, S-136-01, S-136-10).  
  _Verification commands:_ `php artisan test --filter=PhotoVersionChecksumsTest` (red: 7 of 15 before the code).
- [ ] T-136-02 – Migration `up()` / `down()` (FR-136-02). No migration test; run on the development database with the owner's go.  
  `up()` applied to the shared SQLite file by the suite, in CI on the runner's MySQL and on PostgreSQL, and on the development database (MariaDB 11.8: listed in its `migrations` table, read 2026-12-23). `down()` not run on the development database.
- [x] T-136-03 – `Photo` read-only attributes, `HasManySizeVariants` loads the rows, `VersionChecksums::record()`, pipeline writes the row, `SetChecksum` out of the pipelines (FR-136-03, FR-136-08).  
  _Verification commands:_ `php artisan test --filter=PhotoVersionChecksumsTest`, `php artisan test --filter=PhotoAddTest`, `make phpstan`.
- [x] T-136-04 – `PhotoFactory`: the row under the factory's original, `with_checksum()` surviving chained states.

### I2 – Versions

- [x] T-136-05 – Red tests: new version leaves rows in place, make current moves none, delete removes the version's row, restore without a row hashes the file (FR-136-04, S-136-03, S-136-04, S-136-08).
- [x] T-136-06 – `PromoteVersion`, `RestoreVersion`; `keepCurrent`, `kept`, `forget` removed.  
  _Verification commands:_ `php artisan test --filter=PhotoVersionChecksumsTest`, `--filter=PhotoVersionUploadTest`, `--filter=PhotoVersionManualUploadTest`.

### I3 – Writers

- [x] T-136-07 – `Rotate`: red tests then code, the photo and the photos sharing the stored file (FR-136-05, S-136-05).  
  _Verification commands:_ `--filter=PhotoVersionChecksumsTest`, `--filter=PhotoRotateTest`, `--filter=Photo360RotateTest`.
- [x] T-136-08 – `ResizeOriginal`: tests moved to the row (the bypassing-writer case included), then code (FR-136-05, S-136-06).  
  _Verification commands:_ `--filter=ResizeOriginalTest`, `--filter=PhotoAutoResizeTest`.
- [x] T-136-09 – `EmbedMetadataJob` (FR-136-05, S-136-07).  
  _Verification commands:_ `--filter=EmbedMetadataJobTest`.

### I4 – Readers

- [x] T-136-10 – `FindDuplicate` (FR-136-06, S-136-02).  
  _Verification commands:_ `--filter=PhotoAddTest`, `--filter=PhotoUnownedDuplicateTest`, `--filter=TrashVisibilityTest`.
- [x] T-136-11 – `DuplicateFinder` (FR-136-07, S-136-09).  
  _Verification commands:_ `--filter=DuplicateFinderTest` (three local reds from the licence key are known).
- [x] T-136-12 – `PhotoResource`, `QueryPhotoDetails` `''` while the original is being written (Q-136-02 B, FR-136-08).  
  _Verification commands:_ `--filter=PhotoDetailsV3Test`, `--filter=SearchV3ParityTest`.

### I5 – RAW

- [x] T-136-13 – Red tests: RAW row, same RAW a duplicate by its own hash (FR-136-01, FR-136-06, S-136-11).  
  _Verification commands:_ `--filter=PhotoVersionRawTest` (skipped where ImageMagick cannot convert HEIC).
- [x] T-136-14 – `CreateRawSizeVariant`, `FindDuplicate` on `raw_source_file`.
- [x] T-136-19 – Red tests then code: a RAW already known is a duplicate without conversion (`RawToJpeg` bound to a spy: not called), also when its supported-media check runs on the RAW; with `--resync_metadata` it is converted; `DetectAndStoreRaw` looks the RAW's hash up first, `FindDuplicate` keeps a duplicate already set (FR-136-06, S-136-12).  
  _Verification commands:_ `--filter=PhotoVersionRawTest`, `--filter=PhotoAddTest`.

### I6 – Close

- [x] T-136-15 – Tests that query `photos.checksum` (`ExtractXmpDataJobTest`, `ImportXmpMappingTest`, `ImportLightroomEditTest`, `PhotoUnownedDuplicateTest`, `TrashVisibilityTest`).
- [x] T-136-16 – `SetChecksum.php`: delete with the owner's approval of the path.
- [x] T-136-17 – Quality gate: `vendor/bin/php-cs-fixer fix`, the classes above on 8.6 and `php8.4`, `SizeVariantVersionGuardTest`, `make phpstan`.
- [x] T-136-18 – Docs: knowledge map, Feature 134 DO-134-09 / FR-134-05 / FR-134-16 and ADR-134-01 decision 7 point to Feature 136, roadmap.

### I7 – Review of PR #5145 (2026-12-23)

- [x] T-136-20 – Red tests: no photo response carries a hash (FR-136-08, Q-136-04 D, S-136-13). `PhotoDetailsV3Test`: the details have no `checksums` and no `original_checksums`, a v2 photo no `checksum` and no `original_checksum`; `SearchV3ParityTest` and `QuerySearchPhotoDetailsTest` no longer read them; `adaptPhotoTile.test.ts`: the photo built from the tiers has no hash field.  
  _Verification commands:_ `php artisan test --filter=PhotoDetailsV3Test` (red), `vp test run resources/js/tests/v8/utils/adaptPhotoTile.test.ts` (red). Seen red 2026-12-23: `PhotoDetailsV3Test` and `SearchV3ParityTest` one test each (the key is there), the new `adaptPhotoTile` test (the property is there).
- [x] T-136-21 – Code: the two fields out of `PhotoResource`, the two arrays out of `PhotoDetailResource` and `QueryPhotoDetails`; `adaptPhotoTile.ts`; `resources/js/lychee.d.ts` generated again: `php artisan typescript:transform` with the scratch `DB_CONNECTION=sqlite DB_DATABASE=…` and `LARAVEL_STORAGE_PATH` (the command boots the application), then `vp check --fix resources/js/lychee.d.ts` (the generator wraps at another width).  
  _Verification commands:_ `--filter=PhotoDetailsV3Test`, `--filter=SearchV3ParityTest`, `--filter=QuerySearchPhotoDetailsTest`, `vp test run resources/js/tests/v8/utils`, `vp run typecheck`, `make phpstan`.
- [x] T-136-22 – `DuplicateFinderTest::testATitleDuplicateWithoutAHashRowIsListed` checks that both photos are listed before it reads their hashes: a result without the second photo passed (`assertNotSame('', null)`).  
  _Verification commands:_ `--filter=DuplicateFinderTest` (three local reds from the licence key are known).
- [x] T-136-23 – Close: status fields of spec, plan and tasks (they still said "draft code" and "no go"), ADR-137-01 decision 6, knowledge map, roadmap, `3-reference/api-design.md` (the V3 details) and `3-reference/database-schema.md` (it still listed `original_checksum` on `photos`); `vendor/bin/php-cs-fixer fix`, `vp check --fix` on the changed frontend files, `make phpstan`.

### I8 – A rotation changes only its photo (Q-136-05 A)

- [x] T-136-24 – Red tests (FR-136-05, S-136-05, S-136-14). `PhotoVersionChecksumsTest`: `testARotationUpdatesThePhotosSharingTheStoredHash` and `testARotationLeavesTheLiveVideoOfAPhotoSharingTheStoredHash` become one test: a photo with the rotated one's stored hash and files of its own keeps its rows, its hashes, its files and its live video. `PhotoRotateTest`: S-136-14 with `orientation-90.jpg` uploaded by `userMayUpload1` into their album and the same bytes plus one `\0` by `userMayUpload2` into theirs (an `UploadedFile` of a temporary copy through `upload(data: …)`); assert first that the two stored hashes are equal and the paths differ, then the second user rotates, then deletes and the trash is purged; the first photo's rows, hashes and files stay. The same with one owner.  
  _Verification commands:_ `php8.4 artisan test --filter=PhotoVersionChecksumsTest` (red expected), `php8.4 artisan test --filter=PhotoRotateTest` (red expected). Seen red 2026-12-29: `PhotoRotateTest` 2 of 8 (the premise held, same stored hash and two sets of files; the first photo's rows then named the rotated copy's new files), `PhotoVersionChecksumsTest` 1 of 15 (the twin took the new hash).
- [x] T-136-25 – Code: the loop over `photosStoring()` out of `Rotate::do()`, its docblock ("Rotates the photo and its duplicates") and the duplicate comments; `VersionChecksums::photosStoring()` removed.  
  _Verification commands:_ `--filter=PhotoVersionChecksumsTest`, `--filter=PhotoRotateTest`, `--filter=Photo360RotateTest`, `--filter=MarkC2paFileModifiedTest`, `--filter=C2paVersionsTest`, `make phpstan`. Green 2026-12-29 on 8.4: 8, 15, 2, 9, 7; phpstan clean on the two app files.

### I9 – A delete keeps a file another row names (Q-136-05 A)

- [x] T-136-26 – Red tests (FR-136-09 callers 1, 2; NFR-136-02; S-136-15, S-136-16). New `Unit/Actions/SizeVariant/UnnamedPathsTest`: a path named as `short_path`, as `short_path_watermarked`, by an older version, by a sold row detached from its photo, is named; the same path on the other disk is not; empty and repeated paths; 1001 paths give six queries (query log). `Unit/Actions/SizeVariant/DeleteTest`: a variant whose `short_path` or `short_path_watermarked` a row of another photo names: that path is in no dispatched `FileDeleterJob`, the others are. `Unit/Actions/Photo/DeleteTest`: purge one photo of a pair whose rows name the same files: none of them in the jobs; then the other: all of them; both in one purge: all of them. `PhotoRotateTest`: S-136-15, rotate one photo of such a pair: the other keeps its rows and its files on disk once the file jobs have run.  
  _Verification commands:_ `--filter=UnnamedPathsTest` (red: class missing), `--filter=Tests\\Unit\\Actions\\SizeVariant\\DeleteTest`, `--filter=Tests\\Unit\\Actions\\Photo\\DeleteTest`, `--filter=PhotoRotateTest` (red expected). Seen red 2026-12-29: `UnnamedPathsTest` 6 of 6 (class missing); `SizeVariant\DeleteTest` 1 of 7 (the shared original queued); `Photo\DeleteTest` 1 of 8 (purging one photo of the pair queued the shared files; both together passed already); `PhotoRotateTest` 1 of 9 (the twin kept its rows, the rotation deleted their files).
- [x] T-136-27 – Code: `App\Actions\SizeVariant\UnnamedPaths::of(StorageDiskType $disk, array $paths): array` (license header; `DB::table('size_variants')`, no version scope; chunks of `QueryLimits::ID_CHUNK_SIZE`; one `whereIn` per column). `SizeVariant\Delete`: `deleteChunk()` returns its paths by disk; `do()` filters them after the last chunk, inside the transaction, then builds the jobs. `PhotosToBeDeletedDTO::forceDelete()` filters each disk's paths before `jobsFor()`; the docblock of `collectPathsOfChunk()` says so.  
  _Verification commands:_ the classes of T-136-26, `--filter=DeleteBindLimitTest`, `--filter=DeleteAfterResponseTest`, `--filter=PurgeTrashServiceTest`, `--filter=PurgeTrashCommandTest`, `--filter=PurgeTrashMaintenanceTest`, `--filter=TrashDeleteTest`, `--filter=Tests\\Unit\\Actions\\Album\\DeleteTest`, `--filter=AlbumDeleteTrackTest`, `--filter=PhotoVersionChecksumsTest`, `--filter=PhotosToBeDeletedDTOTest` (added after CI, see Notes), `make phpstan`. Green 2026-12-29 on 8.4: UnnamedPathsTest 6, SizeVariant\DeleteTest 7, Photo\DeleteTest 8, PhotoRotateTest 9, DeleteBindLimitTest 5, DeleteAfterResponseTest 4, PurgeTrashServiceTest 12, PurgeTrashCommandTest 2, PurgeTrashMaintenanceTest 3, TrashDeleteTest 5, Album\DeleteTest 5, AlbumDeleteTrackTest 2, PhotoVersionChecksumsTest 15; phpstan clean on the three app files.

### I10 – The other deletes of a variant's file (Q-136-06 A)

- [x] T-136-28 – Red tests (FR-136-09 callers 3 … 5; S-136-17 … 19). `ResizeOriginalTest`: an original whose file a row of another photo names: after the resize the row points at the new file, the old file is still on disk; `ResizeOriginalWatermarkTest`: the same for the old watermarked copy; without another row both go (existing tests). `EncodePlaceholdersTest`: two placeholder rows naming one image: the first encoded, the file stays, the second then encodes from it. `UploadSizeVariantToS3JobTest`: a variant whose local file a local row of another photo names: copied to S3, the row on S3, the local file kept; the other row's job then deletes it.  
  _Verification commands:_ `--filter=ResizeOriginalTest`, `--filter=ResizeOriginalWatermarkTest`, `--filter=EncodePlaceholdersTest`, `--filter=UploadSizeVariantToS3JobTest` (red expected). Seen red 2026-12-29: one new test in each of the four classes, at the assertion that the shared file is still there.
- [x] T-136-29 – Code: `ResizeOriginal` asks `UnnamedPaths` inside `deleteQuietly()`'s try for the old original, and in `rewatermark()` for the old watermarked copy; `PlaceholderEncoder::do()` after `savePlaceholder()`; `UploadSizeVariantToS3Job::upload()` copies both paths, saves the row as S3, then deletes the local copies no row names.  
  _Verification commands:_ the classes of T-136-28, `--filter=ResizeOriginalJobTest`, `--filter=ResizeOriginalVariantsTest`, `--filter=PhotoAutoResizeTest`, `--filter=PlaceholderInitTest`, `--filter=PhotoPlaceholdersV3Test`, `make phpstan`. Green 2026-12-29 on 8.4: ResizeOriginalTest 17, ResizeOriginalWatermarkTest 3, EncodePlaceholdersTest 3, UploadSizeVariantToS3JobTest 10, ResizeOriginalJobTest 10, ResizeOriginalVariantsTest 4, PhotoAutoResizeTest 15, PlaceholderInitTest 2, PhotoPlaceholdersV3Test 30; phpstan clean on the three app files.

### I11 – Close

- [x] T-136-30 – Docs and comments: Non-Goals of Feature 112 (shared files) and Feature 119 (its copy) and Feature 126 (line on same-checksum duplicates, the example in S-126-29) point to FR-136-09; ADR-126-04 context gets a note that the rotation writes only its photo since ADR-136-01; comments in `SizeVariants::deleteAll()`, `Watermarker::shares_short_path()`, `ResizeOriginal::isUnchanged()`; knowledge map (file hashes: no `photosStoring()`; `FileDeleterJob` producers: `UnnamedPaths`); spec, plan and tasks status; roadmap. Done 2026-12-29; also FR-140-12 and S-140-31 of Feature 140, which cited the rotation. Left as history: the open-questions, plans and task notes of Features 112, 126 and 140 that describe the rotation as it was.
- [x] T-136-31 – Quality gate: `vendor/bin/rector process`, `vendor/bin/php-cs-fixer fix` (no path argument), every class of T-136-24 … 29 on `php8.4`, `make phpstan`. Done 2026-12-29: rector and php-cs-fixer changed nothing, `make phpstan` clean; `SizeVariantVersionGuardTest` needed `UnnamedPaths` in its list of files reading every version (added, green); `GhostbusterTest` 4 of 8 red locally, the same on the code without this change (it asserts files under `public_path()`).

### I12 – Review of PR #5237 (Q-136-07 A)

- [x] T-136-32 – Red tests (FR-136-09 callers 1, 2, 5; NFR-136-02; S-136-16, S-136-20 … 22). `FileDeleterJobTest`: a local path a row names on the local disk is kept, the other deleted; an S3 path a row names on S3 is kept. `SizeVariant\DeleteTest`: the queued jobs carry the shared path (the two tests of S-136-16 assert on the jobs' run, not on their list); S-136-20: two deletes, each while the other row exists, then both jobs run by hand: the file is gone. `Photo\DeleteTest`: the pair tests assert on the files after the jobs run. `PhotosToBeDeletedDTOTest`: no path lookup in the purge, every unsold path queued. `UploadSizeVariantToS3JobTest`: a `SizeVariant::saved` listener deletes the S3 copy once: after the job the copy is on S3 and the local file gone (S-136-21); `UnnamedPaths` bound to a stub that throws: outcome `SUCCESS`, row on S3, local files kept, one `jobs` warning naming them (S-136-22).  
  _Verification commands:_ `--filter=FileDeleterJobTest`, `--filter=Tests\\Unit\\Actions\\SizeVariant\\DeleteTest`, `--filter=Tests\\Unit\\Actions\\Photo\\DeleteTest`, `--filter=PhotosToBeDeletedDTOTest`, `--filter=UploadSizeVariantToS3JobTest` (red expected). Seen red 2026-12-30: `FileDeleterJobTest` 2 of 10 (both named paths deleted), `SizeVariant\DeleteTest` 2 of 8 (the shared path not queued), `PhotosToBeDeletedDTOTest` 1 of 3 (6 lookups in the purge), `UploadSizeVariantToS3JobTest` 2 of 12 (the removed copy not copied again; the failed lookup thrown). `Photo\DeleteTest` 8 of 8 green, as expected: the files a purge keeps or deletes do not change.
- [x] T-136-33 – Code: `FileDeleterJob::handle()` filters `file_list` through `UnnamedPaths` for its disk; `SizeVariant\Delete` back to its jobs per chunk without the filter; `PhotosToBeDeletedDTO::jobsFor()` without the filter (docblocks point to the job); `UploadSizeVariantToS3Job::upload()`: after the save, copy again each path missing on S3, then the local cleanup in a `try` that logs a `jobs` warning with the paths.  
  _Verification commands:_ the classes of T-136-32 and of T-136-27 and T-136-29, `--filter=PhotoRotateTest`, `--filter=SizeVariantVersionGuardTest`, `--filter=AlbumDeleteTrackTest`, `--filter=DeleteAfterResponseTest`, `make phpstan`. Green 2026-12-30 on 8.4 (list in the plan's Intent Log); `SizeVariant\Delete` restored from 8994e4836 with one comment.
- [x] T-136-34 – Docs: S-112-25 and NFR-112-05 (no lookup in the purge, the file jobs look up), knowledge map (`FileDeleterJob` checks; the S3 re-check), spec and plan status, roadmap.
- [x] T-136-35 – Quality gate: `vendor/bin/rector process`, `vendor/bin/php-cs-fixer fix` (no path), the classes above on `php8.4`, `make phpstan`; after the push, CI on PR #5237. Done 2026-12-30 locally: rector no change, php-cs-fixer one test file, `make phpstan` clean. CI after the push: not yet.

## Notes / TODOs
- Run PHP tests with the scratch `LARAVEL_STORAGE_PATH` and `LYCHEE_UPLOADS`, one command at a time.
- 2026-12-30: CI on PR #5237 failed `PhotosToBeDeletedDTOTest::testForceDeleteReadsEachChunkOnceAndInOrder` (S-112-25, 8 `SELECT`s on `size_variants` for 2): the class was missing from the verification list of T-136-27. The test now counts the reads by photo (2) and the path lookups of NFR-136-02 apart and checks the lookups run after the row deletes; S-112-25 and NFR-112-05 say the same. The code is unchanged.
- 2026-12-30: CodeRabbit's second review of PR #5237 accepted as low risk without a code change (Q-136-08 B, spec N7): the S3 window of a whole file job, a failed repair copy, a stopped worker after the S3 save, a `false` local delete not logged.
- 2026-12-30: refactors asked by the owner on I12 (injection, no needless statics, loops written out); `make phpstan` found migration `2025_08_16_224208_add_watermarked_column::down()` running `FileDeleterJob` on files its rows still name: fixed by clearing `short_path_watermarked` first, not run.
- I8 … I11: run with `MCP_ENABLED=false LARAVEL_STORAGE_PATH=<scratch>/storage LYCHEE_UPLOADS=<scratch>/uploads/ DB_CONNECTION=sqlite DB_DATABASE=<scratch>/db/test.sqlite php8.4 artisan test --filter=…`, one command at a time. `PhotoVersionChecksumsTest` fakes the SE status itself (`RequireSE`), so the scratch database needs no licence key.
