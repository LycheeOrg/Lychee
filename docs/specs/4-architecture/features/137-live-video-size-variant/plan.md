# Feature Plan 137 – Live Video as a Size Variant

_Linked specification:_ [spec.md](spec.md)  
_Status:_ I1 … I10 implemented 2026-12-21 after the owner's go (left: migration on MySQL, browser pass of a live photo on v8). I11 (FR-137-13, Q-137-04 A) implemented 2026-12-23 after the owner's go. I12 (review of PR #5145) implemented 2026-12-23 after the owner's go. I13 (FR-137-05): the owner rule implemented 2026-12-28 (T-137-40, 41); the hold of Q-137-05 A planned, waiting for the owner's go (T-137-42 … 44). I14 (FR-137-04, a failed video after its still keeps the still) implemented 2026-12-28 on the owner's "fix the older bug" (T-137-45, 46).  
_Last updated:_ 2026-12-28

## Vision & Success Criteria
The live video is a `size_variants` row of type `LIVE` with its own disk, size and hash row; `photos` holds no file path or file hash; no file-handling code has a branch for it; the API returns it as `size_variants.live`; the storage figures count it. Pairing, playback, download and access rules are unchanged.

## Scope Alignment
In: FR-137-01 … 13, NFR-137-01 … 03, DO-137-01 … 03. Out: N1 … N5 (`live_photo_content_id` stays, no file moved, not sold or watermarked, rotation refused, access rule unchanged).

## Dependencies & Interfaces
- Feature 136 implemented first (hash rows for file-bearing variants; `VersionChecksums::record()`, `photosWith()`).
- Feature 134: `VersionShifter`, `CurrentVersionScope`, the guard test, `ListPhotoVersions`.
- Feature 121: `ResolvesPhotoGrants::downgradeMap()` / `liveVideoIds()`, `ProtectedPhotoUrlGuardTest`.
- Feature 100 (hover playback, `motionUrlLoader`), the storage statistics (`Spaces`, `RecomputeAlbumSizeJob`, `AlbumSizeStatistics`).
- [ADR-137-01](../../../6-decisions/ADR-137-01-photo-files-are-size-variants.md), [ADR-134-01](../../../6-decisions/ADR-134-01-size-variant-versions.md), ADR-121-01.

## Assumptions & Risks
- A contract change in v2 and V3 (Q-137-02 B): third-party clients reading `live_photo_url` break. Greenfield stance, no fallback field.
- `SizeVariantResource` builds its URL through the size-variant URL rules (signed or protected links where enabled); the live video was a plain `Storage::url()`. To be checked against Feature 121's guard test in I4: the video must stay reachable for full-photo viewers and for nobody else.
- Migrated rows have file size `0` until the maintenance runs: the "Live" figure starts at zero after an upgrade.
- Every `match` on `SizeVariantType` without a default arm fails loudly on the new case: wanted, it lists the places to decide (FR-137-12).
- Listings: "is live" moves from a `photos` column to a variant row; NFR-137-01 forbids a new query.
- I11: the video of a still uploaded after it is no longer under the still's stem. Nothing reads that convention (`ExtractMotionPhotos` uses the row's path first, the archive and the download read the row); `PhotoAddTest::testAppleLivePhoto2` and `BaseImageHandler::testAppleLivePhotoUpload2` (run by four classes) asserted it and are rewritten.
- I11: a pending `UploadSizeVariantToS3Job` finds the handed-over row by its id and moves it, but holds the file lock of the video photo it was dispatched for, not the still's. Accepted: it writes `storage_disk` only, and no other writer changes a LIVE file (rotation refused, never resized).
- I11, the agent's reading, not part of Q-137-04: a still with its own LIVE row is not paired (today the paired video replaces the row and the Motion Photo clip stays on disk without a row); a failed delete of the video photo after the hand-over keeps the still (today the still is deleted and its LIVE file with it).

## Increment Map

| Increment | Content | Tasks |
|-----------|---------|-------|
| I1 | Type `LIVE`, `SizeVariants::getLive()`, every `match` and type list (FR-137-01, 12); label in 25 locales | T-137-01 … 03 |
| I2 | Migration (rows, hash rows, drop columns, `size_live`); model, factory | T-137-04, 05 |
| I3 | Writers: both pairings, Motion Photo pipe and command; `FindLivePartner`; duplicate through the hash row; `Rotate` check | T-137-06 … 09 |
| I4 | Files: S3 job, delete, ghostbuster, download; versions (shifter leaves it) | T-137-10 … 13 |
| I5 | Listings and access: ratio and search queries, grants, no extra query | T-137-14, 15 |
| I6 | API: `size_variants.live`, removed fields, V3 details, MCP presenter, generated types | T-137-16, 17 |
| I7 | Frontend v8 then v7: photo view, hover and lazy load, detail merge | T-137-18, 19 |
| I8 | Storage figures: `Spaces`, `RecomputeAlbumSizeJob`, resource, charts | T-137-20, 21 |
| I9 | Quality gate, knowledge map, Feature 121 / 134 / 136 cross-references, drift gate | T-137-22, 23 |
| I10 | PR #5163 review fixes | T-137-24 … 28 |
| I11 | Still after video (FR-137-13): `LiveVideo::adopt()`, one stand-alone pipe list in `Create`, the photo-partner pipes, DTO and contract removed, rename branch of `PlaceVideo` removed | T-137-29 … 33 |
| I12 | Review of PR #5145 (2026-12-23): the still announced again after the hand-over (FR-137-13, S-137-19); one live video entry in the download modal of v7 and v8 (UI-137-01, S-137-20) | T-137-36 … 39 |
| I13 | Pairing with the uploader's own halves only (FR-137-05, S-137-21 … 24): `FindLivePartner` filters on `photos.owner_id` unless an admin uploads, no partner for a guest upload. Then the hold of Q-137-05 A (S-137-25): `VideoPartnerDTO` carries the upload's trust level; a new pipe `VideoPartner\HoldForApproval` between `PlaceVideo` and `UpdateLivePartner` saves `is_validated = false` and records the `held` / `upload` event when the trust level is `check` and the still is approved | T-137-40 … 44 |
| I14 | A failed video after its still (FR-137-04, S-137-26): `Create::handleVideoLivePartner()` runs its pipes without the delete of `executePipeOnDTO()`, which now takes only the DTO of a new photo | T-137-45, 46 |

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-137-01, 02, 03 | I3 / T-137-06, 07 | `PhotoAddTest`, `ExtractMotionPhotosTest` |
| S-137-04 | I3 / T-137-08 | duplicate test |
| S-137-05, 06, 07, 11 | I4 / T-137-10 … 12 | `PhotosToBeDeletedDTOTest`, `UploadSizeVariantToS3JobTest`, `LivePhotoAccessTest`, ghostbuster test |
| S-137-08 | I4 / T-137-13 | `PhotoVersionUploadTest` |
| S-137-09 | I5 / T-137-14 | `PhotoRatiosV3Test` |
| S-137-10 | I3 / T-137-09 | `PhotoRotateTest` |
| S-137-12 | I6 / T-137-16 | `LivePhotoAccessTest`, `LivePhotoAccessV3Test`, `PhotoDetailsV3Test` |
| S-137-13 | I8 / T-137-20 | statistics tests |
| S-137-14 | I1 / T-137-01 | maintenance request test |
| S-137-02 (rewritten), S-137-16, 17, 18 | I11 / T-137-29, 31 | `PhotoAddTest`, `LiveVideoAttachTest` |
| S-137-15 | I11 / T-137-30, 31 | `PhotoAddTest` |
| S-137-19 | I12 / T-137-36, 37 | `PhotoAddTest` |
| S-137-20 | I12 / T-137-38, 39 | `DownloadPhoto.test.ts` (v8; v7 has no component test) |
| S-137-21 … 24 | I13 / T-137-40, 41 | `FindLivePartnerTest`, `PhotoAddTest` (S-137-21) |
| S-137-25 | I13 / T-137-42, 43 | `PhotoAddTest` |
| S-137-26 | I14 / T-137-45, 46 | `PhotoAddTest` |

## Analysis Gate
Run 2026-12-21.
1. Specification completeness: pass (goals, FR-137-01 … 12, NFR-137-01 … 03, DO-137-01 … 03; the three answers in FR-137-08, 10, 11; mock-up UI-137-02 for the one visible change).
2. Open questions: pass (none open; ADR-137-01 written and indexed).
3. Plan alignment: pass.
4. Tasks coverage: pass (FR-137-01, 12 → T-137-01 … 03; 02, 03 → T-137-04, 05; 04 → T-137-06, 07; 05 → T-137-06; 06 → T-137-08; 07 → T-137-10 … 12; 08 → T-137-13; 09 → T-137-14, 15; 10 → T-137-16 … 19; 11 → T-137-20, 21). Tests precede code in every increment.
5. Working agreement: pass (no code written; no new dependency; ADR-134-01, ADR-121-01, ADR-137-01 reviewed).
6. Tooling readiness: pass (commands in tasks.md).

Rerun 2026-12-23 for I11: specification pass (FR-137-13, N2, S-137-02, S-137-15 … 18); open questions pass (Q-137-04 resolved A, no ADR: no boundary or contract changes); plan and tasks pass (FR-137-13 → T-137-29 … 33, tests before code); working agreement pass (no code written; four files to delete need the owner's approval, listed in T-137-32).

Rerun 2026-12-23 for I12: specification pass (FR-137-13 last step, UI-137-01, S-137-19, S-137-20; the download modal keeps its look, no mock-up); open questions pass (none: both are defects against the spec as written); plan and tasks pass (FR-137-13 → T-137-36, 37; UI-137-01 → T-137-38, 39; tests before code); working agreement pass (owner's go 2026-12-23, before any code); tooling pass.

Rerun 2026-12-28 for I13: specification pass (FR-137-05, S-137-21 … 25); open questions pass (Q-137-05 resolved A, no ADR: no boundary or contract change, the moderation history of Feature 089 is used as it is); plan and tasks pass (FR-137-05 → T-137-40 … 43, tests before code); working agreement: the owner rule (T-137-40, 41) was written on the owner's request to add the check, the hold (T-137-42, 43) waits for the owner's go; tooling pass.

Rerun 2026-12-28 for I14: specification pass (FR-137-04 failure column, S-137-26); open questions pass (none: a defect against FR-137-04's intent, a failure undoes only what the upload created); plan and tasks pass (FR-137-04 → T-137-45, 46, test before code); working agreement pass (owner's go "fix the older bug", before any code); tooling pass.

## Exit Criteria
Every task done; listed test classes green on PHP 8.6 and 8.4; `make phpstan`, php-cs-fixer, `vp check` on changed files, `vp run typecheck`, Vitest green; migrations run on the development database with the owner's go; browser pass of a live photo (view, hover, download) on v8.

## Follow-ups / Backlog
- A hash for live videos extracted from Motion Photos before this feature (they have none; they get one only when extracted again).
- Showing the size of the live video in the download modal.

## Implementation Drift Gate
Run 2026-12-21. Spec against code: FR-137-01 … 12 implemented. Differences folded back into the spec: the label is the existing `gallery.live_video` (no locale change); "is live" in listings is a sub-select of the listing query (`LiveVideo::addColumn()`); the album archive still leaves the live video out; the row records the disk the video was written to; a dead symlink of a live video removes only its row. Not verified: ghostbuster (its test class cannot run locally), MySQL and PostgreSQL, a browser.

Rerun 2026-12-23 for I11. Spec against code: FR-137-13 implemented (`LiveVideo::adopt()`, `Create::importStandalone()` used by `handleStandalone` and `handlePhotoLivePartner`). No difference to fold back. S-137-02, 15, 16, 17, 18 each have a test. Not verified: S3 itself (S-137-16 is checked on the row), MySQL and PostgreSQL row locks (`lockForUpdate` does nothing on SQLite), a browser.

Rerun 2026-12-23 for I12. Spec against code: the last step of FR-137-13 (`Create::announceAgain()` after the video photo is deleted) and UI-137-01 for the download modal (`isDownloadable()` of both `DownloadPhoto.vue`) implemented; S-137-19 and S-137-20 each have a test. No difference to fold back. Not verified: v7's modal (no component test), a browser.

Run 2026-12-28 for I14. Spec against code: the failure column of FR-137-04 implemented (`Create::handleVideoLivePartner()` deletes nothing; `executePipeOnDTO()` typed on `StandaloneDTO`); S-137-26 has a test. No difference to fold back. I13 waits for T-137-42 … 44 before its run.

## Intent Log
- 2026-12-28, owner "fix the older bug" (the follow-up logged with I13: a failed video-partner pipe made `executePipeOnDTO()` delete the existing still). T-137-45 red (`PhotoAddTest::testAFailedVideoAfterItsStillKeepsTheStill`, `PlaceVideo` mocked to throw `MediaFileOperationException`: no photo left), T-137-46 green. Green on PHP 8.4, scratch DB, storage and uploads: FindLivePartnerTest, PhotoAddTest, LiveVideoAttachTest, PhotoVersionUploadTest, ExtractMotionPhotosTest, FindVersionTargetTest, PhotoUnownedDuplicateTest and the two `PhotosAddHandler*Test` classes (158 passed, 10 skipped); the 10 `testSizeVariantFormat*` of the handler classes fail with the scratch uploads path (they read `public_path()`), also on HEAD's `Create.php`. rector, php-cs-fixer 0 fixes, `make phpstan` clean. Staged, not committed.
- 2026-12-28, owner (branch `fix/missing-check-pairing`): "needs a check that the owner_id is matching on the livevariant path". Code read: for an authenticated upload `intended_owner_id` is the uploader (the photo goes to the album owner in `SetOwnership`), for a guest the album owner, so the check compares `photos.owner_id` with it and a guest is never paired; admins pair any half, as `FindVersionTarget::mayVersion()`. No trust-level rule: it would end S-137-15. T-137-40 red (6 of 10), T-137-41 green. Green on PHP 8.4, scratch DB, storage and uploads: FindLivePartnerTest, PhotoAddTest, FindVersionTargetTest, LiveVideoAttachTest, PhotoUnownedDuplicateTest, PhotoVersionUploadTest, ExtractMotionPhotosTest (93); rector, php-cs-fixer 0 fixes, `make phpstan` clean. Staged, not committed. Q-137-05 logged (a `check` user's video for their own approved still is shown at once); owner "A". Spec FR-137-05, S-137-25; plan I13; tasks T-137-42 … 44. No code for the hold.
- 2026-12-23, owner "check new comments" on PR #5145 (CodeRabbit's review of `2a38210a0`, eleven findings, each checked against the code), then "go for it yes+ fixes". Two are this feature's, I12 test-first. (1) A still uploaded after its video: its albums were computed when the still was linked to them, before the hand-over, so `size_live` stayed 0 and the video's bytes under `size_original` (red: `PhotoAddTest::testAVideoHandedToItsStillCountsAsLiveVideoInTheAlbum`, stored `[0, 19559300]` for `[1509892, 21527938]`); `Create::announceAgain()` dispatches `PhotoSaved` for the still once the video photo is deleted, a failure reported and not thrown, as the delete before it. (2) The download modal listed the new `live` entry of `size_variants` as a size and kept its own live video entry: two entries (red: `DownloadPhoto.test.ts`, 2 for 1); `isDownloadable()` answers no for type 9 in v8 and v7, so the modal looks as before (UI-137-01; the size of the video in the modal stays in the backlog). Green, PHP 8.4: PhotoAddTest 14, LiveVideoAttachTest 6, LivePhotoAccessTest, LivePhotoAccessV3Test, AlbumSizeEventListenerTest, RecomputeAlbumSizeJobTest; Vitest 1136; `vp run typecheck`, `make phpstan`, `vendor/bin/php-cs-fixer fix` clean. Left as they are, with the reasons in tasks.md (Notes): the migrations cannot be run again after an interrupted run on MySQL, and `down()` cannot keep the disk of a live video stored apart from its still. Judged wrong: the `NOT EXISTS` on the target table in Feature 136's migration (it runs in CI on the runner's MySQL and ran on the development MariaDB).
- 2026-12-23, owner pasted a review finding on `ac7604c42`: `adopt()` could throw after its commit (the reloads ran outside the transaction) and `Create::handlePhotoLivePartner()` then deleted the still as if the hand-over had rolled back, leaving the video photo without its original. Checked against the code: holds. T-137-35 test-first: the reloads are inside the transaction, so an exception from `adopt()` always means nothing was handed over, and the cleanup in `Create` stays as it is. Green on 8.6 and 8.4: LiveVideoAttachTest 6, PhotoAddTest 13. phpstan, php-cs-fixer.
- 2026-12-23, owner pasted the CI failures of `ac7604c42`: `testAppleLivePhotoUpload2` red in `PhotosAddHandlerGDTest`, `PhotosAddHandlerImagickTest`, `RawUploadImagickTest` and `WatermarkerTest`. One shared test in `BaseImageHandler` still asserted that the live video sits under the still's stem, which FR-137-13 and N2 gave up. The agent had rewritten the copy in `PhotoAddTest` only and had not run these classes (some of their tests read `public/uploads` and cannot pass with the scratch uploads path). T-137-34: the test asserts the live URL is the one the video had. Green on 8.6 and 8.4: both Apple tests in the four classes. Still red locally only, as before: `testSizeVariantFormat*` and three `VideoDataTest` cases (files read under `public/uploads`).
- 2026-12-23, owner "go, delete the four files": I11 test-first. Red: `PhotoAddTest::testAppleLivePhoto2` (LIVE on a new row, renamed path), `testAStillUploadedAfterItsVideoIsScannedHeldAndAnnounced` (NSFW scan job not pushed: the missing pipes, now reproduced), `testAFailedHandOverKeepsTheVideoPhotoAndLeavesNoStill`, three `LiveVideoAttachTest` cases. Code: `LiveVideo::adopt()`; `Create::importStandalone()` (the one pipe list), `handlePhotoLivePartner()` (import, adopt, delete of the video photo; a failed adopt deletes the still, a failed delete is reported); `VideoPartner\PlaceVideo` without its rename branch; `VideoPartnerDTO::$video_file` a `NativeLocalFile`. Removed with approval: `PhotoPartner\SetOldChecksum`, `PhotoPartner\DeleteOldVideoPartner`, `PhotoPartnerDTO`, `PhotoPartnerPipe`. `app/Actions/Photo/README.md`, knowledge map. Green on PHP 8.6 and 8.4 (scratch DB, storage and uploads), 181 tests: PhotoAddTest 13, LiveVideoAttachTest 5, ExtractMotionPhotosTest, PhotoVersionUploadTest, PhotoVersionChecksumsTest, SyncTest, AutoScanNsfwOnUploadTest, ModerationHistoryUploadTest, LivePhotoAccessTest, LivePhotoAccessV3Test, PhotosToBeDeletedDTOTest, UploadSizeVariantToS3JobTest, both guard tests. `make phpstan` clean, php-cs-fixer 0 fixes.
- 2026-12-23, owner: "now that the live variants are different, do we still need the double flow with delete?" (`Create::handlePhotoLivePartner`). Code read, nothing changed. Q-137-04 logged with four options; owner "A": the video photo's ORIGINAL row becomes the still's LIVE row, the file stays, the rest of the video photo is deleted. Spec FR-137-13, FR-137-04, N2, S-137-02, S-137-15 … 18; plan I11; tasks T-137-29 … 33. Read in the code and not reproduced, the reasons beside the simplification: the copied pipe list lacks `NotifyAlbums`, `AutoScanFacesOnUpload`, `AutoScanNsfwOnUpload`; with S3 and a queue that is not `sync` the LIVE row says `s3` while the file is renamed on `local`; a failure after the rename strands the video photo. No code until the owner's go.
- 2026-12-23, owner "Fix conflicts": `feat/v8/versions` (9a129b713, third review pass of PR 5145) merged in. Three conflicts: `UploadSizeVariantToS3Job` and its test kept as they are here (the merged commit only changed `handleVideoPartner()`, which this feature removed, and its two tests of S-134-69, which S-137-06 covers: `testUploadsTheLiveVideoAsItsOwnVariant`, `testUploadsTheOriginalWithoutTouchingTheLiveVideo`); the roadmap keeps rows 137 and 136 and takes the Feature 134 row of the merged branch. Feature 134 spec: FR-134-08 (live video sentence) and S-134-69 marked superseded by FR-137-07, FR-137-08 and S-137-06. Green on the merged tree (PHP 8.6): UploadSizeVariantToS3JobTest 9, ManagedCachePhotoListingInvalidatorTest 28, PhotoVersionRoutesTest 26, PhotoVersionUploadTest 27, PhotoVersionManualUploadTest 14, PhotoVersionChecksumsTest 16, PhotoVersionRawTest 6, SizeVariantVersionGuardTest 4, UploadStatusTest 14, UploadStatusJobTest 13; phpstan clean.
- 2026-12-22, owner "check for more comments": CI green on the merge commit 604bb67ca; four new minor CodeRabbit findings. Two fixed (T-137-26: `attach()` read the original from the caller's stale relation, and wrote the hash after releasing the lock). Two left, on the staging of `lychee:extract_motion_photos`, which this feature did not introduce (tasks, Notes). Green: LiveVideoAttachTest 2 and the live classes on 8.6, five of them on 8.4; phpstan, php-cs-fixer.
- 2026-12-21, owner "see comments" on PR #5163 (CI green, 57 checks; six CodeRabbit findings, each checked against the code). Fixed test-first where a test was possible: `DuplicateFinder` selects `COALESCE(hashes.checksum, '')` (a title duplicate mid-rotation gave null to a `string`; red: null, then green); `SizeVariants::deleteAll()` leaves the live video (rotating a photo deleted the live video of a live photo sharing its stored file; red: row gone, then green); `LiveVideo::attach()` locks the photo row and reads the LIVE row again (a second writer with a stale photo hit the unique index, and the failure path deletes the still; red: `ModelDBException`, then green, `LiveVideoAttachTest`); `lychee:extract_motion_photos --reencode` writes on the clip's own disk (no test: it needs S3 and ffmpeg together). Docs: file sizes of migrated S3 live rows need `lychee:variant_filesize` (the maintenance page is local only). Logged, not decided: Q-136-04 (hashes on the two map endpoints, which load only the small variants). PR threads not answered.
- 2026-12-21, owner "start 137", then "continue with 137": I1 … I9 in one pass. New: `SizeVariantType::LIVE`, `App\Actions\Photo\LiveVideo` (`attach()`, `addColumn()`, `photoIds()`), `Standalone\CreateLiveSizeVariant`, migration `2026_12_21_000002_live_videos_to_size_variants`. Changed: `SizeVariants`, `Photo` (`isLivePhoto()`, live attributes removed), `UpdateLivePartner`, `SetOldChecksum`, `PlaceGoogleMotionVideo`, `FindLivePartner`, `VersionChecksums::duplicateOf()`, `Rotate`, `VersionShifter`, `UploadSizeVariantToS3Job`, `PhotosToBeDeletedDTO`, `BaseArchive`, `DownloadVariantType`, `Ghostbuster`, `ExtractMotionPhotos`, `QueryPhotoRatios`, `QuerySearchPhotos`, `ResolvesPhotoGrants`, `QueryPhotoDetails`, `PhotoResource`, `PhotoDetailResource`, `SizeVariantsResouce`, `Spaces`, `RecomputeAlbumSizeJob`, `AlbumSizeStatistics`, `Watermarker`, naming strategy, variant factory; v7 and v8 `PhotoBox`, v8 `adaptPhotoTile`, `useMotionHover`, the two chart colour helpers, `MaintenanceGenSizevariants`, `lychee.d.ts` (the transform also added the `MediaKind` type of an earlier commit). Feature 121's `ProtectedPhotoUrlGuardTest` now guards `getLive()->toDataResource()` and lists `SizeVariantsResouce`. Green on 8.6: 35 classes (list in the session notes), on 8.4: 11 of them. `make phpstan`, php-cs-fixer, `vp run typecheck`, `vp check` on the changed files, Vitest 1112 green. Local reds that are not this change: licence-key cases (`PhotoAutoResizeTest` 1, `AlbumSpaceTest` 2) and the classes that read `public/uploads` (tasks, Notes).
- 2026-12-21: owner: "similarly we would like the LiveVariant to be proper size_variants", then "write the specifications for the live variant move too". Code read (pairing pipes, Motion Photo pipe and command, S3 job, delete DTO, archive, ghostbuster, listing queries, resources, Feature 121 and 134 specs). Spec drafted; Q-137-01 … 03 logged and presented with Q-136-02. Owner: "A B A B" (Q-137-01 A, Q-137-02 B, Q-137-03 A, Q-136-02 B). Spec, ADR-137-01, plan and tasks written; analysis gate recorded. No code.
