# Feature 136 Tasks – Photo Checksums on the Original

_Status: I1 … I6 done except T-136-02 (`down()` of the migration on the development database). I7 (T-136-20 … 23) done 2026-12-23_  
_Last updated: 2026-12-23_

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

## Notes / TODOs
- Run PHP tests with the scratch `LARAVEL_STORAGE_PATH` and `LYCHEE_UPLOADS`, one command at a time.
