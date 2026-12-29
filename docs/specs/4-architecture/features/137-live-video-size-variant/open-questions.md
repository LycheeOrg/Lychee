# Open Questions – Feature 137

Open questions for [Feature 137](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-137-01~~ | 137 | High | The live video and versions, now that it has a `version` column: it stays at version `0` whatever happens to the still, as today (A); it belongs to the version it was current with and moves with it (B) | Resolved (A; owner 2026-12-21, spec FR-137-08, ADR-137-01) | 2026-12-21 | 2026-12-21 |
| ~~Q-137-02~~ | 137 | High | Shape of the API: `live_photo_url` and `live_photo_checksum` keep their place on the photo, filled from the row (A); the live video is an entry of `size_variants` like the others and the two fields go, v7 and v8 updated (B) | Resolved (B; owner 2026-12-21, spec FR-137-10, UI-137-01, ADR-137-01) | 2026-12-21 | 2026-12-21 |
| ~~Q-137-03~~ | 137 | Medium | Storage figures: the live video counts, as its own type (A); it has a row but is left out of the figures, as today (B) | Resolved (A; owner 2026-12-21, spec FR-137-11, DO-137-03, UI-137-02) | 2026-12-21 | 2026-12-21 |
| ~~Q-137-04~~ | 137 | Medium | A still uploaded after its video (`Create::handlePhotoLivePartner`), now that the video is a row: the video photo's ORIGINAL row becomes the still's LIVE row where the file is, then the rest of the video photo is deleted (A); the same, and the file is still renamed under the still's stem (B); the three passes stay (C); no delete, the video photo itself becomes the live photo (D) | Resolved (A; owner 2026-12-23, spec FR-137-04, FR-137-13, N2, S-137-02, S-137-15 … 18) | 2026-12-23 | 2026-12-23 |
| ~~Q-137-05~~ | 137 | Medium | A video uploaded by a user whose uploads need approval (`check`), for a still of theirs that is already approved: paired, and the still waits for approval again (A); paired only with a still that is itself still waiting, otherwise the video stays a photo of its own, held like any upload (B); paired as today, nothing held (C) | Resolved (A; owner 2026-12-28, spec FR-137-05, S-137-25) | 2026-12-28 | 2026-12-28 |

## Question Details

### ~~Q-137-01~~ — The live video and versions

**Context.** Feature 134 decided that a new version replaces the still and the live video stays attached to the photo (Q-134-10 A, S-134-17); the live video was a column of the photo, so it had no version. As a `size_variants` row it has one. No version ever brings a live video: pairing never makes a version (S-134-08) and Motion Photo extraction is not applied to a version (FR-134-11).

**Option A (recommended): it stays at version `0`.**
- Idea: like a RAW when the upload brings none: the shifter leaves the LIVE row alone on a new version, a restore and a version delete.
- Spec impact: FR-137-08 as drafted; `VersionShifter` excludes the type.
- Pros: behaviour unchanged, Q-134-10 A stands; one rule, no new case.
- Cons: after a new version the motion can show something else than the still (true today).

**Option B: it belongs to its version.**
- Idea: the LIVE row shifts with the still. A new version has no live video, so the photo stops being live; restoring the older version brings the motion back; deleting that version deletes the video.
- Spec impact: FR-137-08 rewritten; Q-134-10 changes from A to B-like; FR-134-11, S-134-17; `ListPhotoVersions` shows which version has a motion.
- Pros: the motion always matches its still; versions are complete sets of files.
- Cons: a retouched export of a live photo silently loses its motion; reverses a decision of last week.

Owner selected A on 2026-12-21. Normative outcome: spec FR-137-08; Q-134-10 A stands.

### ~~Q-137-02~~ — Shape of the API

**Context.** `PhotoResource` returns `live_photo_url`, `live_photo_checksum`, `live_photo_content_id`; the V3 details return the same as arrays, and the V3 listings an `is_live_photos` flag. `SizeVariantsResouce` lists raw, original, medium, small, thumb and placeholder entries, each with a URL, dimensions and a file size. v7 and v8 read `live_photo_url` in the photo view, the dock, the tile hover and the download modal (twelve frontend files).

**Option A: the fields stay where they are.**
- Idea: only the storage changes; `live_photo_url` and `live_photo_checksum` are filled from the LIVE row.
- Spec impact: FR-137-10 as drafted. No frontend change.
- Pros: a backend refactor with no contract change; small and safe.
- Cons: the API still shows the live video as a property of the photo, not as one of its files; no file size for it.

**Option B (chosen): an entry of `size_variants`.**
- Idea: `size_variants.live` (URL, file size) like `size_variants.raw`, present only for full-photo viewers; `live_photo_url` and `live_photo_checksum` leave the photo; the V3 arrays follow. `live_photo_content_id` stays.
- Spec impact: FR-137-10 rewritten; `lychee.d.ts`; v7 and v8 photo view, dock, hover, download modal and their tests; MCP presenter.
- Pros: one model end to end; the client gets the size of the video.
- Cons: a contract change in v2 and v3 and two frontends for no visible gain; two or three more increments.

Owner selected B on 2026-12-21, against the recommendation. Normative outcome: spec FR-137-10 (v2 `size_variants.live`, V3 the same entry in the details; `live_photo_url`, `live_photo_checksum` and the V3 `live_photo_urls`, `live_photo_checksums` removed; `live_photo_content_id` and the `is_livephoto` / `is_live_photos` flags stay), UI-137-01; ADR-137-01.

### ~~Q-137-03~~ — Storage figures

**Context.** The live video has no file size anywhere today, so it is absent from the storage statistics, the album sizes and anything built on them. As a row it has a `filesize`. The migration reads no file (NFR-137-03): migrated rows start at `0` and the existing maintenance for missing file sizes fills them.

**Option A (recommended): it counts, as its own type.**
- Idea: the statistics gain a "live" entry beside raw, original and the others; album sizes include it.
- Spec impact: FR-137-11 as drafted; `Spaces`, `RecomputeAlbumSizeJob` and the statistics resource gain the type; one label in 25 locales; album size columns if they are per type.
- Pros: the figures say what is on disk; a library of live photos can be half video.
- Cons: totals rise after the upgrade, once the sizes are filled; a schema touch if album sizes are stored per type.

**Option B: left out.**
- Idea: the row exists, the figures ignore the type (as they ignore the placeholder).
- Spec impact: FR-137-11 rewritten; an exclusion in the statistics queries.
- Pros: figures unchanged; no label, no schema touch.
- Cons: the figures keep missing real disk use, now knowingly.

Owner selected A on 2026-12-21. Normative outcome: spec FR-137-11, DO-137-03 (`album_size_statistics.size_live`), UI-137-02.

### ~~Q-137-04~~ — A still uploaded after its video

**Context.** Owner, 2026-12-23: "now that the live variants are different, do we still need the double flow with delete?" `Create::handlePhotoLivePartner()` runs three passes. (1) The still is imported as a new photo, by a copy of the stand-alone pipe list. (2) The video photo's original file goes through the video-partner pipes: `GetVideoPath`, `PlaceVideo` (a rename under the still's stem), `UpdateLivePartner` (a LIVE row with size `0`, no hash, and a disk taken from the `use-s3` flag). (3) `SetOldChecksum` copies the size and the hash from the video photo's ORIGINAL row, `DeleteOldVideoPartner` deletes that photo. Passes 2 and 3 exist because the video used to be two columns of `photos`: the file had to be handed over and described again. It is now a row with its own path, disk and size, and a hash row keyed by the variant id.

Read in the code on 2026-12-23, not reproduced:
- The copied pipe list lacks `Shared\NotifyAlbums`, `Standalone\AutoScanFacesOnUpload` and `Standalone\AutoScanNsfwOnUpload` (the last one also sets `upload_trust_level` and hides on scan): a still paired this way is not announced, not scanned, not hidden on scan.
- S3 with a queue that is not `sync`: a video still on `local` is renamed on `local`, its LIVE row says `s3`, and no upload job exists for that row.
- A failure after the rename leaves the video photo naming a path the file has left; the new still is deleted, with the video file if its LIVE row was written.

**Option A (recommended): the row is handed over, the file stays.**
- Idea: the still is imported by the stand-alone pipe list (one list, shared with `handleStandalone`). Then, in one transaction under the photo lock, the video photo's ORIGINAL row gets the still's `photo_id`, `type = LIVE` and the still's dimensions. What is left of the video photo (thumbs, album link, statistics) is deleted as today.
- Spec impact: FR-137-04 (still after video), N2 (a live video paired this way keeps the video's own path), S-137-02. `PhotoAddTest::testAppleLivePhoto2` stops asserting the shared stem. Gone: `PhotoPartner\SetOldChecksum`, `PhotoPartner\DeleteOldVideoPartner`, `PhotoPartnerDTO`, `PhotoPartnerPipe`, the rename branch of `PlaceVideo`.
- Pros: size, hash, disk and a pending S3 upload follow the row; no storage operation (a rename is a copy and a delete on S3); file and row never disagree; the three missing pipes come back with the shared list.
- Cons: for these photos the LIVE file is not under the still's stem; the video photo is still deleted (`photo.delete` webhook fires for it, as today).

**Option B: as A, and the file is renamed under the still's stem.**
- Idea: A, then the rename, then the new path on the row.
- Spec impact: FR-137-04 only; N2 and the test stay.
- Pros: one path convention for every live video.
- Cons: the storage operation stays, and with it a moment where the row names the old path while the file moves.

**Option C: the three passes stay.**
- Idea: nothing changes; the missing pipes can be fixed alone by sharing the list.
- Pros: no change to a flow that works on `local`.
- Cons: the S3 and failure cases above stay; two DTOs, two contracts and two pipes kept for a size and a hash copy.

**Option D: no delete, the video photo becomes the live photo.**
- Idea: the still replaces the video photo's original and that original is kept as LIVE; the id, album links, title and comments survive.
- Spec impact: Feature 134: S-134-08 (pairing never makes a version) and Q-134-21 B (a version has the media kind of its photo) reversed; the metadata is read again from the still.
- Pros: nothing attached to the video photo is lost; no photo deleted.
- Cons: the largest change; a photo changes media kind; the video is usually seconds old, so little is attached to it.

Owner selected A on 2026-12-23. Normative outcome: spec FR-137-13 (the hand-over), FR-137-04, N2, S-137-02, S-137-15 … 18. Two points of FR-137-13 are the agent's reading, not part of the answer: a still that already has a live video of its own is not paired, and a failed delete of the video photo after the hand-over keeps the still.

### ~~Q-137-05~~ — A video for an approved still, from an upload that needs approval

**Context.** FR-137-05 pairs only the uploader's own halves, whatever the trust level, so that a `check` user's live photo still comes together (both halves held, or a still uploaded after its video and held as any upload, S-137-15). One order is not held: the still was approved earlier, then the video arrives. `handleVideoLivePartner` attaches it to the still and runs no `SetUploadValidated`, so the motion shows at once to everyone who may see the still. Photo versions avoid this by allowing only trusted uploads (`FindVersionTarget::mayVersion`), but the same rule here would end pairing for `monitor` users (S-137-15) and for `check` users even when both halves are held.

**Option A (recommended): paired, and the still waits for approval again.**
- Idea: when a `check` upload attaches a video, the still's `is_validated` becomes `false`; the live photo comes back once an admin approves it.
- Spec impact: FR-137-05 (one sentence), a scenario S-137-25; a pipe in the video-partner list.
- Pros: the live photo stays one photo; everything a `check` user adds is seen before it is shown.
- Cons: an approved photo disappears from view until approved again.

**Option B: paired only with a still that is itself still waiting.**
- Idea: for a `check` upload of a video, `FindLivePartner` skips stills that are approved; the video becomes a photo of its own, held like any upload.
- Spec impact: FR-137-05, S-137-25; the query only.
- Pros: nothing approved changes; one condition in the query.
- Cons: that live photo stays two photos for good, even after approval.

**Option C: as today.**
- Idea: the video is attached and shown, since the user owns both halves.
- Spec impact: FR-137-05 says so.
- Pros: no change.
- Cons: a `check` user can show a clip nobody approved, behind a still that was approved.

Owner selected A on 2026-12-28. Normative outcome: spec FR-137-05, S-137-25. The agent's reading, not part of the answer: the still is held in the transaction of the attach, before it, so the clip is never shown unapproved and a failure undoes the hold too; a still that is already waiting stays so and gets no second event; `monitor` and `trust_but_verify` uploads hold nothing, as `SetUploadValidated`.
