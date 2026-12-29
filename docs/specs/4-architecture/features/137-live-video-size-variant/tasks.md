# Feature 137 Tasks – Live Video as a Size Variant

_Status: Done except T-137-04 (migration run on MySQL) and the browser pass. I11 (T-137-29 … 33) done 2026-12-23. I12 (T-137-36 … 39) done 2026-12-23_  
_Last updated: 2026-12-23_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> Feature 136 is implemented first. Run PHP tests one command at a time, with the scratch `LARAVEL_STORAGE_PATH` and `LYCHEE_UPLOADS`.

## Checklist

### I1 – The type

- [x] T-137-01 – Red tests: `SizeVariantType::LIVE` name and label, `SizeVariants::getLive()`, maintenance request for `live` refused (FR-137-01, FR-137-12, S-137-14).  
  _Verification commands:_ `php artisan test --filter=SizeVariantTypeTest` (new or extended), the maintenance request test (red).
- [x] T-137-02 – Enum case, collection accessor, every `match` and type list: naming strategy, watermarker, size variant factory, `CreateThumbsRequest`, `GetPhotoVersionFileRequest`, webhook payload (FR-137-12).  
  _Verification commands:_ the classes of T-137-01, `make phpstan`.
- [x] T-137-03 – Label: the existing `gallery.live_video` is used, so no locale file changes.  
  _Verification commands:_ `php artisan test --filter=SizeVariantTypeTest`, `--filter=LangTest`.

### I2 – Storage

- [ ] T-137-04 – Migration: LIVE rows and hash rows from the two columns, columns and index dropped, `album_size_statistics.size_live`; `down()` (FR-137-02, FR-137-03, DO-137-02, DO-137-03, NFR-137-03). No migration test. `up()` applied to the shared SQLite file by the suite; not run on MySQL or PostgreSQL, `down()` not run.
- [x] T-137-05 – `Photo` (properties, casts, hidden, `isLivePhoto()`), `PhotoFactory` state for a live photo, `AlbumSizeStatistics`.  
  _Verification commands:_ `make phpstan`.

### I3 – Writers

- [x] T-137-06 – Red tests then code: still then video, video then still, pairing only with a still that has no LIVE row (FR-137-04, FR-137-05, S-137-01, S-137-02).  
  _Verification commands:_ `php artisan test --filter=PhotoAddTest`.
- [x] T-137-07 – Red tests then code: Motion Photo on upload and by `lychee:extract_motion_photos`, with a hash (FR-137-04, S-137-03).  
  _Verification commands:_ `--filter=PhotoAddTest`, `--filter=ExtractMotionPhotosTest`.
- [x] T-137-08 – Red test then code: the live video uploaded again is a duplicate; the `live_photo_checksum` comparison leaves `FindDuplicate` (FR-137-06, S-137-04).  
  _Verification commands:_ `--filter=PhotoAddTest`, `--filter=PhotoVersionChecksumsTest`, `--filter=TrashVisibilityTest`.
- [x] T-137-09 – `Rotate` refuses a photo with a LIVE row (N4, S-137-10).  
  _Verification commands:_ `--filter=PhotoRotateTest`.

### I4 – Files and versions

- [x] T-137-10 – S3 job: the LIVE row like any variant, the partner branch removed (FR-137-07, S-137-06).  
  _Verification commands:_ `--filter=UploadSizeVariantToS3JobTest`.
- [x] T-137-11 – Delete and ghostbuster read the row (FR-137-07, S-137-05, S-137-11).  
  _Verification commands:_ `--filter=PhotosToBeDeletedDTOTest`, the ghostbuster test, `--filter=PurgeTrashServiceTest`.
- [x] T-137-12 – Download: `DownloadVariantType::LIVEPHOTOVIDEO` → `SizeVariantType::LIVE`, the special branch of `BaseArchive` removed (FR-137-07, S-137-07).  
  _Verification commands:_ `--filter=LivePhotoAccessTest`, the archive tests.
- [x] T-137-13 – Red test then code: the shifter leaves the LIVE row at `0` on a new version, a restore and a version delete; guard test lists stay exact (FR-137-08, NFR-137-02, S-137-08).  
  _Verification commands:_ `--filter=PhotoVersionUploadTest`, `--filter=SizeVariantVersionGuardTest`.

### I5 – Listings and access

- [x] T-137-14 – Red test (query count unchanged) then code: `QueryPhotoRatios`, `QuerySearchPhotos`, `ResolvesPhotoGrants::liveVideoIds()` from the variant rows of the page (FR-137-09, NFR-137-01, S-137-09).  
  _Verification commands:_ `--filter=PhotoRatiosV3Test`, `--filter=LivePhotoAccessV3Test`, `--filter=SearchV3ParityTest`.
- [x] T-137-15 – `PreComputedPhotoData::$is_livephoto`, `QueryPhotoDetails` (FR-137-09).  
  _Verification commands:_ `--filter=LivePhotoAccessTest`, `--filter=PhotoDetailsV3Test`.

### I6 – API

- [x] T-137-16 – Red tests: `size_variants.live` for a full-photo viewer, null otherwise, no `live_photo_url` / `live_photo_checksum` key, v2 and V3 (FR-137-10, S-137-12).  
  _Verification commands:_ `--filter=LivePhotoAccessTest`, `--filter=LivePhotoAccessV3Test`, `--filter=ProtectedPhotoUrlGuardTest` (red).
- [x] T-137-17 – `SizeVariantsResouce::$live`, `PhotoResource`, `PhotoDetailResource`, MCP presenter; `php artisan typescript:transform`, then `vp check --fix resources/js/lychee.d.ts`.  
  _Verification commands:_ as T-137-16, `make phpstan`.

### I7 – Frontend

- [x] T-137-18 – v8: Vitest red then code for `adaptPhotoTile`, `useMotionHover`, `motionUrlLoader`, `PhotoBox`, `PhotoPanel`, `Dock`, `PhotoState`, `useLivePhotoToggle` (FR-137-10).  
  _Verification commands:_ Vitest on those files, `vp check` on changed files, `vp run typecheck`.
- [x] T-137-19 – v7: `PhotoBox`, `PhotoPanel`, `Dock` (FR-137-10).  
  _Verification commands:_ as T-137-18.

### I8 – Storage figures

- [x] T-137-20 – Red tests then code: `Spaces` and `RecomputeAlbumSizeJob` with a `live` entry and `size_live` (FR-137-11, S-137-13).  
  _Verification commands:_ the statistics and album-size test classes, `--filter=OptimizeDbTest`.
- [x] T-137-21 – Storage chart v8 and v7 with the "Live" series (UI-137-02).  
  _Verification commands:_ Vitest, `vp run typecheck`.

### I9 – Close

- [x] T-137-22 – Quality gate: `vendor/bin/php-cs-fixer fix`, `vp check --fix` on changed files, `vp run typecheck`, every class above on 8.6 and `php8.4`, `make phpstan`.
- [x] T-137-23 – Docs: knowledge map, Feature 121 N2 and FR-121-01 … 03 wording, Feature 134 Q-134-10 / S-134-17 pointer, Feature 136 N1, roadmap; drift gate.

### I10 – PR #5163 review

- [x] T-137-24 – Red tests then code: title duplicate without a hash row, live video of a photo sharing a rotated file, a second writer attaching with a stale photo (FR-136-08, N4, FR-137-01).  
  _Verification commands:_ `--filter=DuplicateFinderTest`, `--filter=PhotoVersionChecksumsTest`, `--filter=LiveVideoAttachTest`.
- [x] T-137-25 – `lychee:extract_motion_photos --reencode` on the clip's own disk; S3 file-size guidance in spec and ADR (FR-137-03, FR-137-04, FR-137-11).  
  _Verification commands:_ `--filter=ExtractMotionPhotosTest`, `make phpstan`.

- [x] T-137-26 – Second review (merge commit): `LiveVideo::attach()` reads the original under the lock and records the hash before releasing it (FR-137-01). Red test for the stale dimensions, then code.  
  _Verification commands:_ `--filter=LiveVideoAttachTest`, `--filter=PhotoAddTest`, `--filter=ExtractMotionPhotosTest`.

- [x] T-137-27 – Third review (`b909d7149`): `LiveVideo::attach()` returns the row it wrote when the reload finds none (photo deleted in between), as it did before T-137-26. No test: the gap between the commit and the reload cannot be reached from a test.  
  _Verification commands:_ `--filter=LiveVideoAttachTest`, `--filter=PhotoAddTest`, `make phpstan`.

- [x] T-137-28 – Fourth review (`ad8bf3abd`): `LiveVideo::attach()` returns the row it wrote, never the reloaded one (another writer's, or none). No caller reads the return value. No test: needs a second writer between the commit and the reload.  
  _Verification commands:_ `--filter=LiveVideoAttachTest`, `--filter=PhotoAddTest`, `make phpstan`.

### I11 – Still after video (FR-137-13, Q-137-04 A)

- [x] T-137-29 – Red tests, hand-over: `PhotoAddTest::testAppleLivePhoto2` rewritten (the LIVE row has the id, path, disk, file size and hash row of the video photo's original and the still's dimensions; the video photo is gone; no shared-stem assertion); in `LiveVideoAttachTest`: a row on `s3` stays on `s3`, a still with its own LIVE row is not paired and the video photo stays, a failed hand-over leaves the video photo's original row (S-137-02, S-137-16 … 18).  
  _Verification commands:_ `php artisan test --filter=PhotoAddTest`, `--filter=LiveVideoAttachTest` (red).
- [x] T-137-30 – Red test: a still uploaded after its video is scanned for faces and NSFW, hidden on scan for a monitored uploader, and announced (S-137-15).  
  _Verification commands:_ `--filter=PhotoAddTest` (red): the test is `PhotoAddTest::testAStillUploadedAfterItsVideoIsScannedHeldAndAnnounced`, an upload being needed.
- [x] T-137-31 – Code: `LiveVideo::adopt(Photo $still, Photo $video): ?SizeVariant` (one transaction, both photo rows locked, rows read again, null when the still has a LIVE row); `Create`: one stand-alone pipe list used by `handleStandalone` and `handlePhotoLivePartner`, then `adopt()`, then the delete of the video photo, reported and not rethrown once the row is handed over.  
  _Verification commands:_ the classes of T-137-29 and T-137-30 (green), `--filter=ExtractMotionPhotosTest`, `--filter=PhotoVersionUploadTest`, `make phpstan`.
- [x] T-137-32 – Removal, the four paths approved by the owner on 2026-12-23 ("go, delete the four files"): `app/Actions/Photo/Pipes/PhotoPartner/SetOldChecksum.php`, `app/Actions/Photo/Pipes/PhotoPartner/DeleteOldVideoPartner.php`, `app/DTO/PhotoCreate/PhotoPartnerDTO.php`, `app/Contracts/PhotoCreate/PhotoPartnerPipe.php`. Not files: the `FlysystemFile` branch of `VideoPartner\PlaceVideo`, `VideoPartnerDTO::$video_file` narrowed to `NativeLocalFile`, the union types of `Create::executePipeOnDTO()`.  
  _Verification commands:_ `--filter=PhotoAddTest`, `--filter=SyncTest`, `make phpstan`.
- [x] T-137-33 – Close: `app/Actions/Photo/README.md` (partner DTOs and contracts), knowledge map, drift gate, roadmap; `vendor/bin/php-cs-fixer fix`, the classes above on 8.6 and `php8.4`, `make phpstan`.

- [x] T-137-34 – CI red on `ac7604c42` (four classes, one test): `BaseImageHandler::testAppleLivePhotoUpload2` is a second copy of the shared-stem assertion, missed in T-137-29. It now asserts that the still's live URL is the URL the video photo's original had (S-137-02).  
  _Verification commands:_ `--filter='(PhotosAddHandlerGDTest|PhotosAddHandlerImagickTest|RawUploadImagickTest|WatermarkerTest)::testAppleLivePhotoUpload'`.

- [x] T-137-35 – Review of `ac7604c42` (PR #5163): `LiveVideo::adopt()` reloaded the two photos after its transaction had committed, so a failed reload made `Create` delete a still that already owned the video. Red test (`LiveVideoAttachTest::testAFailedReloadRollsTheHandOverBack`: the row had changed hands although `adopt()` threw), then the reloads moved inside the transaction (FR-137-13 failure path, S-137-17).  
  _Verification commands:_ `--filter=LiveVideoAttachTest`, `--filter=PhotoAddTest`, `make phpstan`.

### I12 – Review of PR #5145 (2026-12-23)

- [x] T-137-36 – Red test: a video then its still uploaded into an album; the album's `size_live` is the LIVE row's file size and its `size_original` the still's original alone (FR-137-13, S-137-19). The queue is `sync` in the suite, so the sizes computed when the still was linked to the album, before the hand-over, are what is read without the fix.  
  _Verification commands:_ `php artisan test --filter=PhotoAddTest` (red).
- [x] T-137-37 – Code: `Create::handlePhotoLivePartner()` dispatches `PhotoSaved` for the still once the video photo is deleted (also when that delete fails and is only reported: the row has changed hands either way).  
  _Verification commands:_ `--filter=PhotoAddTest`, `--filter=LiveVideoAttachTest`, `make phpstan`.
- [x] T-137-38 – Red test: the download modal of a live photo whose `size_variants` holds a `live` entry shows one live video entry (UI-137-01, S-137-20).  
  _Verification commands:_ `vp test run resources/js/tests/v8/components/modals/DownloadPhoto.test.ts` (red: two entries).
- [x] T-137-39 – Code: `isDownloadable()` of `DownloadPhoto.vue` (v8, then v7) answers no for the live type, which has its own entry below the sizes.  
  _Verification commands:_ the test of T-137-38, `vp check --fix` on the two files, `vp run typecheck`.

### I13 – Pairing with the uploader's own halves (FR-137-05, Q-137-05 A)

- [x] T-137-40 – Red tests: `FindLivePartnerTest` (the owner pairs both ways; another user's still or video, a guest upload, another user's unsorted video find nothing; the uploader's own half wins over another user's; an admin pairs any half; trust levels do not change the owner's pairing) and `PhotoAddTest::testAStillOfAnotherUserDoesNotTakeTheVideo` (S-137-21). Six red before the fix.  
- [x] T-137-41 – Code: `FindLivePartner` adds `photos.owner_id = intended_owner_id` to the query unless the uploader is an admin, and looks for no partner on a guest upload.  
  _Verification commands:_ `php8.4 artisan test --filter='FindLivePartnerTest|PhotoAddTest|FindVersionTargetTest|LiveVideoAttachTest|PhotoUnownedDuplicateTest|PhotoVersionUploadTest|ExtractMotionPhotosTest'`, `vendor/bin/rector process`, `vendor/bin/php-cs-fixer fix`, `make phpstan`.
- [x] T-137-42 – Red tests in `PhotoAddTest` (S-137-25): a `check` user's still, approved, then their video: the still has the LIVE row, `is_validated` is `false`, one `held` / `upload` event in `photo_moderation_events`; their still still waiting, then the video: LIVE row, no second event; a `monitor` user's approved still, then the video: still approved, no event. Red before the code: the approved still was not held; the other two passed already.  
- [x] T-137-43 – Code: `VideoPartnerDTO::$upload_trust_level` from `InitDTO`; pipe `VideoPartner\HoldForApproval`, first of the transaction of T-137-48 in `Create::handleVideoLivePartner()` (sets `is_validated = false`, persisted by `Shared\Save`, records through `ModerationHistory::record()`, only for `check` and an approved still).  
- [x] T-137-44 – Quality gate and drift gate rerun for I13 (spec against code, S-137-21 … 25 each with a test).  
  _Verification commands:_ the filter of T-137-41, `vendor/bin/rector process`, `vendor/bin/php-cs-fixer fix`, `make phpstan`.

### I14 – A failed video after its still (FR-137-04, S-137-26)

- [x] T-137-45 – Red test: `PhotoAddTest::testAFailedVideoAfterItsStillKeepsTheStill`, a still then its video with `PlaceVideo` throwing `MediaFileOperationException`: the upload fails, the still, its size variants and their files stay, no LIVE row, no video photo. Red before the fix: the still was deleted.  
- [x] T-137-46 – Code: `Create::handleVideoLivePartner()` runs its pipes itself, without the delete; `executePipeOnDTO()` takes only a `StandaloneDTO`.  
  _Verification commands:_ the filter of T-137-41 with `PhotosAddHandlerGDTest|PhotosAddHandlerImagickTest`, `vendor/bin/rector process`, `vendor/bin/php-cs-fixer fix`, `make phpstan`.

### I15 – Review of PR #5224 (FR-137-04, S-137-27)

- [x] T-137-47 – Red test: `PhotoAddTest::testAFailureAfterTheAttachLeavesTheStillAsItWas`, a `check` user's approved still, then their video with `Shared\Save` throwing `ModelDBException`: the upload fails, no LIVE row, no hash of the video, the still approved, no `held` event. Red before the code: the LIVE row was kept.  
- [x] T-137-48 – Code: `Create::handleVideoLivePartner()` runs `GetVideoPath` and `PlaceVideo`, then `HoldForApproval`, `UpdateLivePartner`, `Shared\Save` and `Shared\SaveStatistics` in one `DB::transaction`.  
  _Verification commands:_ the filter of T-137-46 with `Moderation`, `vendor/bin/rector process`, `vendor/bin/php-cs-fixer fix`, `make phpstan`.

## Notes / TODOs
- Review of PR #5145 (2026-12-23), left as they are. An upgrade interrupted on MySQL cannot be finished by running the migration again (`size_live` already added, LIVE rows already inserted): true of most migrations here, which are not written to be run twice (23 of 628 files guard with `Schema::hasColumn`). `down()` restores the path and the hash of a live video but not its disk, the old schema having no column for it: a video stored on another disk than its still (a clip encoded again, FR-137-04) is not found by the older code after a rollback.
- Seen while testing T-137-36, older than this feature and not changed: `SetParent` dispatches `PhotoSaved` before the size variants of a new photo exist, so with the `sync` queue the album sizes computed at an upload do not count the photo just uploaded (in the red run above, `size_original` held the fixture's photos and the video, not the still). A queue worker computes them after the upload and sees the variants.
- I11: the five new tests and the rewritten `testAppleLivePhoto2` were seen red before the code (LIVE on another row and path; `DispatchNsfwScanJob` not pushed; `adopt()` missing). S-137-17 is tested at the upload (`adopt()` made to throw), not inside the transaction. S-137-16 is tested on the row (`storage_disk` set to `s3` by hand): no S3 in the suite.
- Not done, from the second review of PR #5163, both on `lychee:extract_motion_photos` and both older than this feature: the staging file `<clip>.part` has one name per clip, so two overlapping runs on the same photo can step on each other (`ExtractMotionPhotosTest` forces a failure through that very name); and a re-encoded clip replaces the old file before its row is updated, so a failure in between leaves the row describing the old clip until the next `--reencode`.
- `GhostbusterTest`, `GenerateThumbsTest::testThumbRecreation` and the five `testSizeVariantFormat*` tests of the image handler classes read files under `public/uploads` and cannot pass with the scratch `LYCHEE_UPLOADS`: the ghostbuster change (T-137-11) is covered by CI only.
- Test order: only T-137-01 was seen red before its code. The other test changes were made after the code of their increment, then run.
- Browser pass of a live photo on v8 (view, hover, download) with the owner's saved session.
