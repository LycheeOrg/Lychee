# Feature 137 Tasks – Live Video as a Size Variant

_Status: Ready, not started (analysis gate passed; no go for implementation yet)_  
_Last updated: 2026-12-21_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> Feature 136 is implemented first. Run PHP tests one command at a time, with the scratch `LARAVEL_STORAGE_PATH` and `LYCHEE_UPLOADS`.

## Checklist

### I1 – The type

- [ ] T-137-01 – Red tests: `SizeVariantType::LIVE` name and label, `SizeVariants::getLive()`, maintenance request for `live` refused (FR-137-01, FR-137-12, S-137-14).  
  _Verification commands:_ `php artisan test --filter=SizeVariantTypeTest` (new or extended), the maintenance request test (red).
- [ ] T-137-02 – Enum case, collection accessor, every `match` and type list: naming strategy, watermarker, size variant factory, `CreateThumbsRequest`, `GetPhotoVersionFileRequest`, webhook payload (FR-137-12).  
  _Verification commands:_ the classes of T-137-01, `make phpstan`.
- [ ] T-137-03 – `gallery.live` in 25 locales.  
  _Verification commands:_ `php artisan test --filter=LangTest`.

### I2 – Storage

- [ ] T-137-04 – Migration: LIVE rows and hash rows from the two columns, columns and index dropped, `album_size_statistics.size_live`; `down()` (FR-137-02, FR-137-03, DO-137-02, DO-137-03, NFR-137-03). No migration test; run on the development database with the owner's go.
- [ ] T-137-05 – `Photo` (properties, casts, hidden, `isLivePhoto()`), `PhotoFactory` state for a live photo, `AlbumSizeStatistics`.  
  _Verification commands:_ `make phpstan`.

### I3 – Writers

- [ ] T-137-06 – Red tests then code: still then video, video then still, pairing only with a still that has no LIVE row (FR-137-04, FR-137-05, S-137-01, S-137-02).  
  _Verification commands:_ `php artisan test --filter=PhotoAddTest`.
- [ ] T-137-07 – Red tests then code: Motion Photo on upload and by `lychee:extract_motion_photos`, with a hash (FR-137-04, S-137-03).  
  _Verification commands:_ `--filter=PhotoAddTest`, `--filter=ExtractMotionPhotosTest`.
- [ ] T-137-08 – Red test then code: the live video uploaded again is a duplicate; the `live_photo_checksum` comparison leaves `FindDuplicate` (FR-137-06, S-137-04).  
  _Verification commands:_ `--filter=PhotoAddTest`, `--filter=PhotoVersionChecksumsTest`, `--filter=TrashVisibilityTest`.
- [ ] T-137-09 – `Rotate` refuses a photo with a LIVE row (N4, S-137-10).  
  _Verification commands:_ `--filter=PhotoRotateTest`.

### I4 – Files and versions

- [ ] T-137-10 – S3 job: the LIVE row like any variant, the partner branch removed (FR-137-07, S-137-06).  
  _Verification commands:_ `--filter=UploadSizeVariantToS3JobTest`.
- [ ] T-137-11 – Delete and ghostbuster read the row (FR-137-07, S-137-05, S-137-11).  
  _Verification commands:_ `--filter=PhotosToBeDeletedDTOTest`, the ghostbuster test, `--filter=PurgeTrashServiceTest`.
- [ ] T-137-12 – Download: `DownloadVariantType::LIVEPHOTOVIDEO` → `SizeVariantType::LIVE`, the special branch of `BaseArchive` removed (FR-137-07, S-137-07).  
  _Verification commands:_ `--filter=LivePhotoAccessTest`, the archive tests.
- [ ] T-137-13 – Red test then code: the shifter leaves the LIVE row at `0` on a new version, a restore and a version delete; guard test lists stay exact (FR-137-08, NFR-137-02, S-137-08).  
  _Verification commands:_ `--filter=PhotoVersionUploadTest`, `--filter=SizeVariantVersionGuardTest`.

### I5 – Listings and access

- [ ] T-137-14 – Red test (query count unchanged) then code: `QueryPhotoRatios`, `QuerySearchPhotos`, `ResolvesPhotoGrants::liveVideoIds()` from the variant rows of the page (FR-137-09, NFR-137-01, S-137-09).  
  _Verification commands:_ `--filter=PhotoRatiosV3Test`, `--filter=LivePhotoAccessV3Test`, `--filter=SearchV3ParityTest`.
- [ ] T-137-15 – `PreComputedPhotoData::$is_livephoto`, `QueryPhotoDetails` (FR-137-09).  
  _Verification commands:_ `--filter=LivePhotoAccessTest`, `--filter=PhotoDetailsV3Test`.

### I6 – API

- [ ] T-137-16 – Red tests: `size_variants.live` for a full-photo viewer, null otherwise, no `live_photo_url` / `live_photo_checksum` key, v2 and V3 (FR-137-10, S-137-12).  
  _Verification commands:_ `--filter=LivePhotoAccessTest`, `--filter=LivePhotoAccessV3Test`, `--filter=ProtectedPhotoUrlGuardTest` (red).
- [ ] T-137-17 – `SizeVariantsResouce::$live`, `PhotoResource`, `PhotoDetailResource`, MCP presenter; `php artisan typescript:transform`, then `vp check --fix resources/js/lychee.d.ts`.  
  _Verification commands:_ as T-137-16, `make phpstan`.

### I7 – Frontend

- [ ] T-137-18 – v8: Vitest red then code for `adaptPhotoTile`, `useMotionHover`, `motionUrlLoader`, `PhotoBox`, `PhotoPanel`, `Dock`, `PhotoState`, `useLivePhotoToggle` (FR-137-10).  
  _Verification commands:_ Vitest on those files, `vp check` on changed files, `vp run typecheck`.
- [ ] T-137-19 – v7: `PhotoBox`, `PhotoPanel`, `Dock` (FR-137-10).  
  _Verification commands:_ as T-137-18.

### I8 – Storage figures

- [ ] T-137-20 – Red tests then code: `Spaces` and `RecomputeAlbumSizeJob` with a `live` entry and `size_live` (FR-137-11, S-137-13).  
  _Verification commands:_ the statistics and album-size test classes, `--filter=OptimizeDbTest`.
- [ ] T-137-21 – Storage chart v8 and v7 with the "Live" series (UI-137-02).  
  _Verification commands:_ Vitest, `vp run typecheck`.

### I9 – Close

- [ ] T-137-22 – Quality gate: `vendor/bin/php-cs-fixer fix`, `vp check --fix` on changed files, `vp run typecheck`, every class above on 8.6 and `php8.4`, `make phpstan`.
- [ ] T-137-23 – Docs: knowledge map, Feature 121 N2 and FR-121-01 … 03 wording, Feature 134 Q-134-10 / S-134-17 pointer, Feature 136 N1, roadmap; drift gate.

## Notes / TODOs
- Browser pass of a live photo on v8 (view, hover, download) with the owner's saved session.
