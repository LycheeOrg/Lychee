# Feature 136 Tasks – Photo Checksums on the Original

_Status: Done except T-136-02 (migration run on MySQL) and T-136-16 (deleting `SetChecksum.php`, waiting for the owner's approval)_  
_Last updated: 2026-12-21_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> Owner's go: 2026-12-21. The draft written before it was verified task by task.

## Checklist

### I1 – The pair under the original

- [x] T-136-01 – Red tests: upload row, no column on `photos`, listing in one extra query (FR-136-01, FR-136-03, NFR-136-01, S-136-01, S-136-10).  
  _Verification commands:_ `php artisan test --filter=PhotoVersionChecksumsTest` (red: 7 of 15 before the code).
- [ ] T-136-02 – Migration `up()` / `down()` (FR-136-02). No migration test; run on the development database with the owner's go.  
  `up()` applied to the shared SQLite file by the suite. Not run on MySQL or PostgreSQL; `down()` not run.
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
- [ ] T-136-16 – `SetChecksum.php`: delete with the owner's approval of the path.
- [x] T-136-17 – Quality gate: `vendor/bin/php-cs-fixer fix`, the classes above on 8.6 and `php8.4`, `SizeVariantVersionGuardTest`, `make phpstan`.
- [x] T-136-18 – Docs: knowledge map, Feature 134 DO-134-09 / FR-134-05 / FR-134-16 and ADR-134-01 decision 7 point to Feature 136, roadmap.

## Notes / TODOs
- Run PHP tests with the scratch `LARAVEL_STORAGE_PATH` and `LYCHEE_UPLOADS`, one command at a time.
