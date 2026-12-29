# Feature 137 – Live Video as a Size Variant

| Field | Value |
|-------|-------|
| Status | Implemented 2026-12-21 (migration not run on MySQL, no browser pass). FR-137-13 (Q-137-04 A) implemented 2026-12-23; its last step (the albums announced again) and UI-137-01 for the download modal follow the review of PR #5145, 2026-12-23. FR-137-05 implemented 2026-12-28 (the owner rule) and 2026-12-29 (the hold of Q-137-05 A); FR-137-04 for a video after its still (a failure leaves the still as it was, its writes in one transaction) implemented 2026-12-28 and 2026-12-29, the latter after the review of PR #5224 |
| Last updated | 2026-12-23 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #137 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
The video of a live photo (Apple Live Photo partner, Google Motion Photo extract) is not a size variant: its path and hash are two columns of `photos` (`live_photo_short_path`, `live_photo_checksum`), it has no storage disk, file size or row of its own, and every place that handles files treats it apart (the disk of the photo's original is borrowed for its URL, its S3 upload, its download and its deletion). This feature makes it a row of `size_variants` of a new type, with its hash in `photo_version_checksums` like the original's and the RAW's ([Feature 136](../136-move-photo-checksums/spec.md)), and drops the two columns.

Clarifications Q-137-01 (A), Q-137-02 (B) and Q-137-03 (A) are resolved (owner 2026-12-21); their history is in [open-questions.md](open-questions.md), the decision in [ADR-137-01](../../../6-decisions/ADR-137-01-photo-files-are-size-variants.md). Q-137-04 (A) is resolved (owner 2026-12-23): FR-137-13. Q-137-05 (A) is resolved (owner 2026-12-28): FR-137-05.

Layers: one migration; `SizeVariantType`, `SizeVariants`, `Photo`; the pairing and Motion Photo pipes; `FindLivePartner`, `FindDuplicate`; `Rotate`; `UploadSizeVariantToS3Job`; delete (`PhotosToBeDeletedDTO`); `BaseArchive` and `DownloadVariantType`; `Ghostbuster`, `ExtractMotionPhotos`; the listing queries (`QueryPhotoRatios`, `QuerySearchPhotos`, `ResolvesPhotoGrants`, `QueryPhotoDetails`); `PhotoResource`, the V3 resources; the storage statistics; the version shifter. v7 and v8: the photo view, the hover playback, the detail merge and the storage chart read the new entry (Q-137-02 B, Q-137-03 A).

## Owner requirements (2026-12-21)

- R1: similarly to the checksums, the live variant is a proper size variant.
- R2: across versions the live video stays with the photo, at version `0` (Q-137-01 A).
- R3: in the API the live video is an entry of `size_variants`; `live_photo_url` and `live_photo_checksum` go (Q-137-02 B).
- R4: the live video counts in the storage figures, as its own type (Q-137-03 A).

## Goals
- G1: the live video is a `size_variants` row with its own path, storage disk and file size.
- G2: its hash is in `photo_version_checksums` under that row; `photos` holds no file path and no file hash any more.
- G3: the code that moves, uploads, serves, counts and deletes files handles the live video as it handles any variant, without a branch for it.
- G4: what a user sees and may do with a live photo does not change (pairing, playback, download, who receives the video); the storage figures gain a "Live" entry.

## Non-Goals
- N1: `photos.live_photo_content_id` stays on `photos`: it comes from the still's metadata, exists before the video does (a still waiting for its partner), and pairs the two.
- N2: no file is moved or renamed: existing live videos keep their path (next to the original, under its stem). New ones are placed next to the original as today, except the video of a still uploaded after it, which keeps the path it had as a photo (FR-137-13).
- N3: the live video is not for sale (no purchasable type), is never watermarked, and no smaller variant is made from it.
- N4: rotating a live photo stays refused. Rotating another photo that shares its stored file rebuilds the live photo's image variants, as before, and leaves its live video in place (`SizeVariants::deleteAll()` does not delete the live video).
- N5: no change to who receives the live video (Feature 121, FR-121-01 … 03).

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-137-01 | Type. `SizeVariantType::LIVE = 9` (name `live`). A photo has at most one current row of it: attaching locks the photo row, reads the LIVE row and the original again and writes the hash under that lock, so two uploads pairing with the same still end with one row holding the second writer's file and hash, and no error that would delete the still. Its `width`, `height` and `ratio` are the original's, as for a RAW; `filesize` is the video's; `storage_disk` is its own. `SizeVariants` exposes it (`getLive()`); `Photo::isLivePhoto()` means "has a current LIVE row". | — | — | — | — | R1 |
| FR-137-02 | Hash. The LIVE row has a `photo_version_checksums` row, both columns the hash of the video file (Feature 136, FR-136-01 extended to this type). `photos.live_photo_short_path`, `photos.live_photo_checksum` and the index on the latter are gone. | — | — | — | — | R1, G2 |
| FR-137-03 | Migration. `up()`: for every photo with a non-empty `live_photo_short_path`, one LIVE row (version `0`, that path, the storage disk and dimensions of the photo's current original, `local` and `0 × 0` without one, `filesize` `0`), and, where `live_photo_checksum` is set, its hash row; then the two columns and the index are dropped. File sizes are filled afterwards, not by the migration (no file is read during an upgrade): by the maintenance for missing file sizes for rows on the local disk, and by `php artisan lychee:variant_filesize 0` for every disk, S3 included (the maintenance page reads local files only). `down()`: columns and index back, filled from the LIVE rows, which are then deleted with their hash rows. Run on the development database with the owner's go, no migration test. | — | — | — | — | G1, G2 |
| FR-137-04 | Creation. The three ways a live video arrives write the LIVE row and its hash row where they wrote the two columns: a video uploaded after its still (`handleVideoLivePartner`), a still uploaded after its video (`handlePhotoLivePartner`, FR-137-13), a Google Motion Photo (`PlaceGoogleMotionVideo`, and the `lychee:extract_motion_photos` command for stored photos; these get a hash too, which they lack today; a clip encoded again with `--reencode` stays on the disk its row names, which need not be the original's). | S-137-26, S-137-27. | — | A failure deletes a new photo as today; the LIVE row goes with it. A video uploaded after its still adds to a photo that exists already: a failure fails the upload and leaves the still as it was, never deleted (S-137-26). The file is placed first; the database writes (the hold of FR-137-05, the LIVE row and its hash, the save of the still, its statistics row) then run in one transaction, so a failure at any of them undoes them all (S-137-27). A video file placed before the failure has no row and is removed by `lychee:ghostbuster`. | Spans unchanged. | G4 |
| FR-137-05 | Pairing. `FindLivePartner` pairs a video with a still that has the same `live_photo_content_id` and no current LIVE row, and a still with a video photo, as today. The other half is one of the uploader's own photos (its `owner_id` is the uploader's), or any photo when an admin uploads; the uploader's own half is found even when another user's half with the same content id is in the album. A guest upload is never paired: it belongs to the album owner, but the guest owns nothing. The trust level does not change what is paired: a still uploaded after its video is held for approval like any upload (S-137-15). A video uploaded by a user whose uploads need approval (`check`) for an approved still of theirs is attached, and the still waits for approval again (Q-137-05 A): in the transaction of the attach and before it (FR-137-04), its `is_validated` becomes `false` and a `held` / `upload` moderation event is recorded (Feature 089), so the clip is never shown before an admin approves it and a failure undoes the hold with the attach. A still that is already waiting stays so, with no second event; `monitor` and `trust_but_verify` uploads hold nothing, as for any upload (`SetUploadValidated`). An upload into another user's album belongs to the album owner, so a contributor's two halves uploaded there are not paired. | S-137-01, S-137-02, S-137-25. | Another user's half, in the album or unsorted, or a guest upload: no partner, the upload is a photo of its own and the other half is left as it was (S-137-21 … 24). | — | Span `photo.find_live_partner`. | G4 |
| FR-137-06 | Duplicate detection. A live video uploaded again is a duplicate of its photo through its hash row (Feature 136, FR-136-06); the separate comparison with `photos.live_photo_checksum` is removed. | — | — | — | — | G3 |
| FR-137-07 | Files. The S3 upload job, photo delete, the orphan clean-up (`lychee:ghostbuster`) and the download of the live video read the LIVE row (its path and its disk) and no longer the photo row and the original's disk. `DownloadVariantType::LIVEPHOTOVIDEO` maps to `SizeVariantType::LIVE`; the album archive still holds no live video, as before. The row records the disk the video was written to (the S3 disk when the pairing writes there directly). A dead symlink of a live video found by `lychee:ghostbuster` removes that row only, never the photo. A sold-original rule does not apply to it. | — | — | — | — | G3 |
| FR-137-08 | Versions (Q-137-01 A). The LIVE row stays at version `0` across new versions, restores and version deletes (no version brings a live video: FR-134-11), as the RAW does when the upload has none; it is deleted with the photo. | — | — | — | — | Q-134-10 A |
| FR-137-09 | Access and listings. The live video and the live flags go to viewers with full-photo access only, as today (Feature 121). The listing queries (`QueryPhotoRatios`, `QuerySearchPhotos`) learn "is live" in the same query (NFR-137-01), not from a `photos` column. | — | — | — | — | N5 |
| FR-137-10 | API (Q-137-02 B). `SizeVariantsResouce` gains `live` (`SizeVariantResource`: type, URL, file size, the still's dimensions), null when the photo has no live video or the viewer has no full-photo access (FR-137-09), like `raw` and the downgraded `original`. It is returned wherever `size_variants` is: v2 `PhotoResource`, the V3 photo details. Removed: `PhotoResource::$live_photo_url`, `$live_photo_checksum`; the V3 details arrays `live_photo_urls`, `live_photo_checksums`. Kept: `live_photo_content_id` (v2 and V3), `precomputed.is_livephoto`, the V3 `is_live_photos`. The hash of the live video is no longer returned (no client reads it). v7 and v8 read `size_variants.live?.url` where they read `live_photo_url` (photo view, hover playback and its lazy detail load, detail merge); the MCP presenter follows. | — | — | — | — | Q-137-02 |
| FR-137-11 | Storage figures (Q-137-03 A). The live video counts as its own type: `Spaces` returns a `live` entry per user, per album and in total; `album_size_statistics` gains `size_live` (DO-137-03), filled by `RecomputeAlbumSizeJob`; the storage chart of v7 and v8 shows it, labelled `gallery.live_video` (existing string). Rows migrated with file size `0` count for nothing until their size is filled (FR-137-03: the maintenance page for the local disk, `lychee:variant_filesize` for S3), after which the album sizes are recomputed by the existing maintenance. | — | — | — | — | Q-137-03 |
| FR-137-12 | Every `match` over `SizeVariantType` and every list of types handles `LIVE` explicitly (naming strategy, watermarker: never; size variant factory: never generated; maintenance "create missing variants": refused for this type; version file download; webhook payload; storage statistics). | — | Maintenance request for type `live` → 422. | — | — | G3 |
| FR-137-13 | Still after video (Q-137-04 A). The still is imported by the stand-alone pipe list, the same list as any upload (`handleStandalone`): it is announced to its albums, scanned for faces and for NSFW, and hidden on scan, like any photo. Then the video photo's current ORIGINAL row is handed over: in one transaction, both photo rows locked and the rows read again, it takes the still's `photo_id`, type `LIVE` and the dimensions of the still's original. The row keeps its id, so its path, storage disk, file size, hash row and a pending S3 upload stay with it. No file is moved, renamed or read. What is left of the video photo (its other variants and their files, album links, statistics) is then deleted as any photo. The still is then announced once more (`PhotoSaved`): its albums were computed while the video was still a photo of its own, before the hand-over, so their sizes held the video under the originals, and their photo count and covers the video photo. The video-partner pipes run only for a video uploaded after its still. | S-137-02, S-137-15, S-137-16, S-137-19. | A still that already has a current LIVE row (a Motion Photo) is not paired: nothing is handed over and the video photo stays (S-137-18). | A failed hand-over is rolled back: the video photo keeps its original and its file, the new still is deleted as today (S-137-17). Once the row is handed over the still owns the video: a failure to delete the video photo is reported and the still is kept. | Spans unchanged. | Q-137-04 |

## Domain Objects

| ID | Object | Notes |
|----|--------|-------|
| DO-137-01 | `SizeVariantType::LIVE = 9` | name `live`, label `gallery.live_video` (the existing string, already in 25 locales); never generated, watermarked, sold or rotated. |
| DO-137-02 | `photos` | loses `live_photo_short_path`, `live_photo_checksum` and `photos_live_photo_checksum_index`; keeps `live_photo_content_id` and its index. |
| DO-137-03 | `album_size_statistics.size_live` | unsigned big integer, default `0`, beside `size_raw`. |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-137-01 | No extra query on listings: "has a live video" is a sub-select of the listing query itself (`LiveVideo::addColumn()`, on the unique `photo_id`, `type`, `version` index); grants are resolved only for the rows that have one (NFR-121-02 kept). | Hot path. | Query count in `PhotoRatiosV3Test`. | `QueryPhotoRatios`, `QuerySearchPhotos`, `ResolvesPhotoGrants`. | Feature 121 |
| NFR-137-02 | Every read of LIVE rows goes through `CurrentVersionScope` or is listed in the guard test (Feature 134). | Drift. | `SizeVariantVersionGuardTest`. | — | ADR-134-01 |
| NFR-137-03 | The migration reads no file and runs in set-based statements. | Upgrade time on large and S3-backed instances. | Review; run on the development database. | — | — |

## UI / Interaction Mock-ups

UI-137-01: no visible change in the photo view, the tiles, the dock or the download modal; they read the URL from `size_variants.live`. The download modal (v7 and v8) keeps its one entry for the live video: the `live` entry of `size_variants` is not listed among the sizes.

UI-137-02: storage statistics, one more series (v7 and v8), in the order of the types:

```
 Storage per type
 ┌──────────────────────────────────────────────────────────────┐
 │ ██████████ Original  ████ Raw  ███ Live  ██ Medium (HiDPI) … │
 └──────────────────────────────────────────────────────────────┘
   Original 41.2 GB   Raw 12.0 GB   Live 9.6 GB   Medium (HiDPI) 3.1 GB   …
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-137-01 | Still then video with the same content id: one photo, a LIVE row with the video's path, disk, size and hash; `photos` has no live path or hash column. |
| S-137-02 | Video then still: the video photo is gone; the still's LIVE row is the row that was the video photo's original (same id, path, disk, file size, hash row), with the still's dimensions; the file has not moved. |
| S-137-03 | Google Motion Photo upload: a LIVE row and its hash. |
| S-137-04 | The live video uploaded again: a duplicate of its photo. |
| S-137-05 | Photo delete: the LIVE file and rows are gone. |
| S-137-06 | S3: the LIVE row moves to `s3` with its own job outcome; its URL comes from its own disk. |
| S-137-07 | Download of the live video; a viewer without full-photo access gets neither the URL nor the flag nor the download. |
| S-137-08 | New version of a live photo, then restore, then delete of the older version: the LIVE row is the same row at version `0` throughout. |
| S-137-12 | v2 photo and V3 details: `size_variants.live` for the owner, null for a viewer without full-photo access; no `live_photo_url` key. |
| S-137-13 | Storage figures: a `live` entry with the video's size, for the user, the album and the total; `size_live` recomputed. |
| S-137-14 | Maintenance "create missing variants" asked for type `live`: 422. |
| S-137-09 | A listing page with live photos: same number of queries as today. |
| S-137-10 | Rotate on a live photo: refused. |
| S-137-11 | `lychee:ghostbuster`: a live file with a row is not an orphan; a dead symlink removes the row. |
| S-137-15 | Video then still, face and NSFW scans on: the still is scanned, hidden on scan when the uploader's trust level asks for it, and announced to its album, as a still uploaded alone. |
| S-137-16 | Video then still, the video photo's original on `s3`: the LIVE row says `s3`; on `local`, `local`. |
| S-137-17 | Video then still, the hand-over fails: the video photo still has its original row and its file; no still is left. |
| S-137-18 | Video then a still that brings its own live video (Motion Photo) with the same content id: two photos, the still keeps its own LIVE row. |
| S-137-19 | Video then still, in an album: the album's `size_live` is the video's size and its `size_original` the still's original alone. |
| S-137-20 | Download modal of a live photo: one live video entry. |
| S-137-21 | Video by the album owner, then the still uploaded into that album by a user who may only upload there: two photos; the video photo keeps its original row and its file. |
| S-137-22 | Still by the album owner, then the video uploaded by another user: the still gets no LIVE row. |
| S-137-23 | Video by the album owner, then the still uploaded by a guest: no partner, whatever `guest_upload_trust_level` says. |
| S-137-24 | Another user's unsorted video, then a still uploaded unsorted: no partner. An admin's upload pairs with any user's half. |
| S-137-25 | A `check` user's approved still, then their video: the still has the LIVE row, `is_validated` is `false` and one `held` / `upload` event is recorded; a still of theirs still waiting gets the video and no second event; a `monitor` user's approved still stays approved. |
| S-137-26 | Still, then its video whose placement fails: the upload fails; the still, its size variants and their files are as before; no LIVE row, no video photo. |
| S-137-27 | A `check` user's approved still, then their video whose save of the still fails after the attach: the upload fails; no LIVE row, no hash of the video, the still stays approved, no `held` event. |

## Test Strategy
- **Models / Actions:** `PhotoAddTest` (pairing both ways, Motion Photo; the hand-over of FR-137-13, its failure, S-137-15; S-137-21), `FindLivePartnerTest` (FR-137-05 owner rule, S-137-21 … 24), `PhotoAddTest` for the hold (S-137-25) and a failed video after its still (S-137-26, S-137-27), `LiveVideoAttachTest` (hand-over: disk kept, not paired),  `ExtractMotionPhotosTest`, `PhotosToBeDeletedDTOTest`, `UploadSizeVariantToS3JobTest`, `PhotoVersionUploadTest` (S-134-17), a duplicate test for S-137-04.
- **REST API (v2/v3):** `LivePhotoAccessTest`, `LivePhotoAccessV3Test`, `PhotoRatiosV3Test` (query count), `ProtectedPhotoUrlGuardTest`.
- **Artisan commands:** ghostbuster, extract motion photos.
- **Frontend (v7/v8):** Vitest for `adaptPhotoTile` (detail merge), `useMotionHover` / `motionUrlLoader`, `PhotoBox` (v7 and v8) on `size_variants.live`; the storage chart with a `live` entry.
- **Docs/Contracts:** `lychee.d.ts` regenerated (`php artisan typescript:transform`, then `vp check --fix` on that file only).

## Dependencies
Feature 136 first: its table takes the hash of any file-bearing variant, and its N1 ("`live_photo_checksum` stays") ends with this feature.
