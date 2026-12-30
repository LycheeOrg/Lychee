# Open Questions – Feature 136

Open questions for [Feature 136](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-136-01~~ | 136 | High | What "attached to the original/raw size variant" gives a photo that has a RAW variant: one row under the `ORIGINAL`, none under the RAW, hashes meaning what they mean today (A); the same plus a row under the RAW with the RAW file's own hash, read by duplicate detection (B); the pair under the RAW when there is one, under the `ORIGINAL` otherwise (C) | Resolved (B; owner 2026-12-21, spec FR-136-01, FR-136-03, FR-136-06, N4) | 2026-12-21 | 2026-12-21 |
| ~~Q-136-02~~ | 136 | Medium | What the API returns for a photo whose current original has no row (no original at all, broken data): `null`, the fields becoming nullable (A); an empty string, types unchanged (B) | Resolved (B; owner 2026-12-21, spec FR-136-08) | 2026-12-21 | 2026-12-21 |
| ~~Q-136-03~~ | 136 | Medium | When a RAW upload is compared by its own hash: after its conversion, as the draft does (A: conversion still paid for a duplicate); before it, the conversion skipped on a match (B) | Resolved (B; owner 2026-12-21, spec FR-136-06, S-136-12) | 2026-12-21 | 2026-12-21 |
| ~~Q-136-04~~ | 136 | Medium | Hashes on the two map endpoints, which load only the small variants so the photo cannot read its original's row: `''` there, documented (A); one batched query for the hashes, independent of the loaded variants (B); the original loaded too (C); no hash in the photo responses at all, nothing in the frontend reads them (D) | Resolved (D; owner 2026-12-23, spec FR-136-08, ADR-137-01 decision 6) | 2026-12-21 | 2026-12-23 |
| ~~Q-136-05~~ | 136 | High | A rotation rewrites every photo with the same stored hash, whoever owns it, although two such photos need not share a file: only the photo asked for is rotated, and a file is deleted only when no other size variant names it (A); the rotation follows only the photos that name the same file (B); it follows the same stored hash among the owner's own photos only (C) | Resolved (A; owner 2026-12-29, spec FR-136-05, FR-136-09, R4, G4, N5, N6, NFR-136-02, S-136-05, S-136-14 … 16, ADR-136-01) | 2026-12-29 | 2026-12-29 |
| ~~Q-136-06~~ | 136 | Medium | Three more places delete a file a row named, outside the two delete paths of FR-136-09: the old original after a resize, the image of a placeholder once encoded, the local copy after a move to S3. The same rule there (A); left as they are, a Non-Goal for photos that older Lychee versions made share files (B) | Resolved (A; owner 2026-12-29, spec FR-136-09, N6, S-136-17 … 19, ADR-136-01 decision 3) | 2026-12-29 | 2026-12-29 |
| ~~Q-136-07~~ | 136 | Medium | Where the check of FR-136-09 runs for the two delete paths, after the review of PR #5237: where the file is deleted, after the commit, with the S3 move checking its copy after its save (A); the same plus a lock per disk and path shared by the file job on S3 and the S3 move (B); where it is, both cases documented (C) | Resolved (A; owner 2026-12-30, spec FR-136-09, NFR-136-02, S-136-16, S-136-20 … 22, ADR-136-01 decisions 2 and 3) | 2026-12-30 | 2026-12-30 |
| ~~Q-136-08~~ | 136 | Medium | The S3 window left by Q-136-07 A is not a few statements: `FileDeleterJob` checks its whole list once, then deletes up to 500 keys one after another. On S3 only, check each path just before its delete (A); keep one check per job and document the longer window (B); the lock per path of Q-136-07 B (C) | Resolved (B, accepted as low risk; owner 2026-12-30, spec FR-136-09, N7, ADR-136-01) | 2026-12-30 | 2026-12-30 |

## Question Details

### ~~Q-136-08~~ — The S3 window left by Q-136-07 A

**Context.** CodeRabbit's second review of PR #5237 (on db67e759f), checked against the code on 2026-12-30 and holding. Q-136-07 A was chosen on the agent's description that a file job on S3 could still remove a copy only when "its check and its delete fall between the S3 move's save and its re-check, a few statements apart". That is wrong. `FileDeleterJob::handle()` asks `UnnamedPaths` once for its whole list, then deletes the keys one after another, one S3 call each, up to 500 per job. A key checked at the start of the job can be deleted seconds later. In between, the other photo's move to S3 can copy the file to that key, save its row, find the copy there, and delete the local file; the job then deletes the key, and that photo has no file left. As before, it needs two photos whose rows name one file (older Lychee versions), a move to S3 of one of them and a delete of the other at the same time.

**Option A (recommended): on S3, each path is checked just before its delete.**
- Idea: `FileDeleterJob` on a remote disk asks `UnnamedPaths` for one path at a time, right before deleting that key; a job on the local disk keeps one check for its list (no local race: nothing makes a local row name an existing file).
- Spec impact: FR-136-09 (the window back to a few statements), NFR-136-02 (on S3, two indexed queries per key deleted, beside the S3 call per key that the job already makes).
- Pros: the window is back to what Q-136-07 A was chosen on; no lock; local deletes keep their cost.
- Cons: an album of 7000 photos on S3 costs about 112 000 small queries more, spread over the jobs, after the request; NFR-136-02's "never one per file" no longer holds on S3.

**Option B: one check per job, the longer window documented.**
- Idea: no code change; FR-136-09, ADR-136-01 and the plan say the window lasts up to the run of a file job.
- Pros: no cost.
- Cons: the case it leaves is the one Q-136-07 C was rejected for, only less likely.

**Option C: the lock per disk and path of Q-136-07 B.**
- Idea: the S3 file job takes `variant_file:s3:<path>` around its check and delete of each key, the S3 move around its copy, save and re-check.
- Pros: closed.
- Cons: as Q-136-07 B: one lock round trip per key deleted on S3, a busy lock makes the move wait or go back to the queue.

Owner asked whether the case could be ignored, then whether it is low risk, then "yes, record as low risk" (2026-12-30): B. Normative outcome: spec FR-136-09 (the window as it is), N7 (accepted low risks); ADR-136-01 consequences; no code change. The three other findings of the same review are accepted with it, as low risk, without a code change: a failed repair copy after the S3 save leaves the row on S3 without its object, the local file kept, and a retry skips the row; a worker stopped after the save leaves the local copy without a log line, and with the window above possibly no S3 copy; a local delete that returns `false` (the `images` disk does not throw) is not logged. Why low: each needs photos whose rows name one file (older Lychee versions only), a move to S3 and, for the first and the window, a delete at the same time; none can be started by another user; before Feature 136 every such move lost the other photo's local file.

### ~~Q-136-07~~ — Where the check of FR-136-09 runs for the two delete paths

**Context.** CodeRabbit's review of PR #5237 (on 414246487) raised two cases, both checked against the code on 2026-12-30 and holding. Both need two photos whose rows name one file, which only older Lychee versions made.
- **Two deletes at the same time leave the file.** `SizeVariant\Delete` and the purge ask `UnnamedPaths` inside their transaction, after their own row deletes. When two transactions each delete one of the two rows, each still sees the other's row: MySQL reads a snapshot (REPEATABLE READ), PostgreSQL sees only committed rows (READ COMMITTED). Neither queues the file, and once both commit no row names it. The file is left over, nothing is lost; `lychee:ghostbuster` removes it on the active upload disk. SQLite serialises its writes, so the tests cannot show it.
- **A queued S3 delete can remove a file another photo has just moved there.** Photos A and B name one local file. `lychee:s3_migrate` moves A: the file is copied to S3, A's row names S3, the local file stays for B. A is then deleted: no S3 row names the key, so a `FileDeleterJob` for it is queued. If B's move runs before that job (copy to the same key, B's row on S3, the local file deleted, as no local row names it any more), the job then deletes the key and B has no file left. `FileDeleterJob` does not look at the rows. Before this branch A's move already deleted B's local file, so B was lost in every such migration; now only in this order.

**Option A (recommended): the check runs where the file is deleted, after the commit.**
- Idea: `SizeVariant\Delete` and the purge queue every path of their deleted rows, as before Feature 136; `FileDeleterJob::handle()` asks `UnnamedPaths` for its paths and deletes only those. `UploadSizeVariantToS3Job`, after saving its row on S3, checks that the S3 copy is still there and copies it again if a delete took it, before it deletes the local copies.
- Spec impact: FR-136-09 (where callers 1 and 2 check), NFR-136-02 (the lookups move into the job: two per job of 500 paths), S-136-16, new scenarios for the two cases; ADR-136-01 decision 2; `PhotosToBeDeletedDTOTest` back to counting no lookup in the purge.
- Pros: the leak is gone, since the job that runs last sees no row and deletes the file. The S3 case is left only to a delete whose check and delete fall between the S3 move's save and its re-check, a few statements apart. The request no longer pays the lookups (the time limit of Feature 112). No lock.
- Cons: the file job reads the database; album track files go through it too and pay the two queries (no size variant names them, so they are deleted as before). Two writes of the same S3 key in that rare case. Not fully closed.

**Option B: A, and a lock per disk and path shared by the file job on S3 and the S3 move.**
- Idea: `FileDeleterJob` on S3 takes a cache lock `variant_file:s3:<path>` around its check and its delete; `UploadSizeVariantToS3Job` takes the same lock around its copy, save and re-check.
- Spec impact: as A, plus the lock in FR-136-09 and ADR-126-04 or ADR-136-01.
- Pros: the S3 case is closed.
- Cons: one lock round trip per file deleted on S3 (an album of 7000 photos is about 56 000); a busy lock makes the S3 move wait or go back to the queue; a second lock beside the photo's file lock (ADR-126-04).

**Option C: the check stays where it is, both cases documented.**
- Idea: FR-136-09 names the two cases; the leak is left to `lychee:ghostbuster`, the S3 case is a Non-Goal.
- Spec impact: FR-136-09, Non-Goals.
- Pros: no code change.
- Cons: a library from an older version can still lose a photo's only file during an S3 migration with deletes going on.

Owner selected A on 2026-12-30. Normative outcome: spec FR-136-09 (callers 1 and 2 queue every path, `FileDeleterJob` checks when it runs; the S3 move checks its copy after its save), NFR-136-02, S-136-16, S-136-20 … 22; ADR-136-01 decisions 2 and 3. Folded in with it, from the same review (findings 3 … 5, no alternative): a failed local cleanup after the S3 move is logged with its paths and the move stays a success, and the spec and plan no longer say that `lychee:ghostbuster` removes such a local copy while S3 is the upload disk.

### ~~Q-136-06~~ — The other places that delete a file a row named

**Context.** Q-136-05 A applies the rule "a file is deleted only when no other size variant names it" to `SizeVariant\Delete` and the purge (FR-136-09). Three more places delete the file a row named, after the row moved on to another file. Once the rotation no longer makes rows share files (FR-136-05), only photos from older Lychee versions can still share one, and for them:
- `ResizeOriginal` (Feature 126) writes the smaller original under a new path, points the row at it, then deletes the old file (`deleteQuietly($old_file)`). The other photo's original is then gone. The resize runs from Maintenance and from a command over every oversized original, so a library with such pairs loses one original of each pair that the resize reaches.
- `PlaceholderEncoder` writes the placeholder into its row as base64, then deletes the image file. The other photo's placeholder fails its own encode later, and that row is deleted (it is only the blurred preview).
- `UploadSizeVariantToS3Job` copies the local file to S3 under the same path, then deletes the local file. `lychee:s3_migrate` (`MoveToS3`) sends every local variant, so of a pair the first job moves the file and the second finds no local file; that row stays on the local disk, pointing at nothing.

The watermarker already keeps a copy another size variant shares (Feature 140, FR-140-12, `Watermarker::shares_short_path()`). A rewrite in place (`EmbedMetadataJob`) is not a delete: N6 of the spec. Read in the code on 2026-12-29, not reproduced.

**Option A (recommended): the same rule there.**
- Idea: each of the three asks the helper of FR-136-09 before deleting its file, after its row has moved on, and keeps the file when another row names it on that disk. For the S3 move the local copy stays while a local row names it.
- Spec impact: FR-136-09 names the three; one scenario each.
- Pros: one rule for every delete of a variant's file; the resize and the S3 move no longer break a photo of an old pair.
- Cons: three more call sites and their tests; a local copy kept after an S3 move takes space until its last local row goes.

**Option B: left as they are.**
- Idea: FR-136-09 covers the two delete paths only; the three go into the Non-Goals, with the effect on old pairs written down.
- Pros: the smallest change, limited to what Q-136-05 A named.
- Cons: an old pair still loses a file to a bulk resize or an S3 move, the case Feature 126 already lists as not handled.

Owner selected A on 2026-12-29. Normative outcome: spec FR-136-09 (callers 3 … 5), N6, S-136-17 … 19; ADR-136-01 decision 3. The agent's reading, not part of the answer: the resize's old watermarked copy (`rewatermark()`) follows the same rule as its old original, being the same kind of delete; the S3 job saves the row as S3 before it deletes the local copies, so the check sees its own move (today it deletes first, then saves); `lychee:extract_motion_photos --reencode` joins `EmbedMetadataJob` in N6, as a rewrite.

### ~~Q-136-05~~ — Which photos a rotation changes

**Context.** FR-136-05 and S-136-05: `Rotate` recreates the photo's variants, then does the same to every photo whose current original has the rotated one's stored hash (`VersionChecksums::photosStoring()`), with no condition on the owner. It deletes their variants and files and gives them rows that name the rotated photo's new files. The loop assumes that the same stored hash means the same file. That is no longer true:
- An upload whose EXIF orientation is not 1 is saved again by `Standalone\PlacePhoto` (`auto_fix_orientation`, on by default). The stored hash is that of the re-encoded pixels, so two different uploads of the same picture get the same stored hash. One byte added to the file is enough: the received hashes differ, so `FindDuplicate` does not catch it, and each upload gets its own photo and its own files.
- Rotating one of them then removes the other photo's files and makes its rows point at the rotated photo's files, whoever owns the other photo. Deleting either one afterwards deletes those files, so the other photo has no files left (`SizeVariant\Delete` and `PhotosToBeDeletedDTO` delete every path of the deleted rows; Feature 112 lists "files shared by same-checksum duplicates" as a Non-Goal, and Features 119 and 126 repeat it).
- A user with upload and edit rights can do this to another user's photo when they have its file, for example from an album shared with them for viewing and download only. The 403 on rotating or deleting that photo directly does not help.
- Nothing else in the code creates rows that share a file. Older Lychee versions did (duplicates of an upload or a copy pointed at the same files), so such photos can still exist in old libraries.

Read in the code on 2026-12-29, not reproduced. The current test `PhotoVersionChecksumsTest::testARotationUpdatesThePhotosSharingTheStoredHash` asserts the loop: its twin is a factory photo with files of its own, and it ends up with the rotated photo's hash.

Duplicate detection is not part of this question. A second upload whose received hash differs stays a photo of its own, under every option.

**Option A (recommended): only the photo asked for is rotated, and a file is deleted only when no other size variant names it.**
- Idea: the loop over `photosStoring()` goes, and so does `photosStoring()` (no other caller). `SizeVariant\Delete` (rotation, resize, version delete and discard, a single variant) and `PhotosToBeDeletedDTO` (the purge) keep a path that a row outside the deleted set still names on the same disk, as `short_path` or `short_path_watermarked`, of any version, a sold row detached from its photo included. One lookup per chunk and disk, on the two indexed columns.
- Spec impact: FR-136-05 and S-136-05 rewritten, new scenarios for the other owner's photo and for the delete; the Non-Goal of Feature 112 closed, with the lines in Features 119 and 126 (Non-Goals, the example in S-126-29); the docblock of `collectPathsOfChunk()` and the comment in `SizeVariants::deleteAll()`. An ADR for the delete rule if you want one, since it holds for every delete path.
- Pros: no action on a photo changes another photo. Old photos that share files keep working: rotating one gives it new files and leaves the other its old ones; deleting one leaves the files the other still uses. That also closes the known gap of Features 112, 119 and 126. `Rotate` then writes only the photo whose file lock it holds (FR-126-15).
- Cons: two old photos that share files are no longer rotated together; each is rotated on its own. A larger change: one action and two delete paths, with their tests.

**Option B: the rotation follows only the photos that name the same file.**
- Idea: the loop selects the photos whose current original has the same disk and `short_path` as the rotated one, in place of the same stored hash, whoever owns them. Delete unchanged.
- Spec impact: FR-136-05, S-136-05, one new scenario.
- Pros: small; old photos that share a file stay together, rotated as today; a photo with its own file is never changed by another photo's rotation.
- Cons: for an old pair with two owners, one owner's rotation still changes the other's photo, and deleting one photo still deletes the files the other uses (the gap of Feature 112 stays). The rotation still writes photos whose file lock it does not hold.

**Option C: the rotation follows the same stored hash among the owner's own photos only.**
- Idea: one condition on `photos.owner_id` in the loop. Delete unchanged.
- Spec impact: FR-136-05, S-136-05.
- Pros: the smallest change; another user's photo is never changed by a rotation.
- Cons: the owner's own photo with the same stored hash and files of its own still loses them and then shares the rotated ones, so deleting one later deletes both. An old pair with two owners that shares files: rotating one deletes the shared files and leaves the other photo pointing at files that are gone.

Owner selected A on 2026-12-29. Normative outcome: spec R4, G4, FR-136-05 (only the photo asked for; `photosStoring()` removed), FR-136-09 (a delete keeps a file another row names, in `SizeVariant\Delete` and the purge), N5, N6, NFR-136-02, S-136-05, S-136-14 … 16; [ADR-136-01](../../../6-decisions/ADR-136-01-a-file-goes-with-its-last-row.md). The agent's reading, not part of the answer: the check runs after the row deletes of the call, so two rows naming one file and deleted together leave nothing that keeps it; the three other places that delete a variant's file are Q-136-06.

### ~~Q-136-01~~ — What a RAW variant gets

**Context.** The owner asked for the checksums "attached to the original/raw size variant". For a convertible RAW upload (`DSC1.NEF`), `DetectAndStoreRaw` converts it to a JPEG before anything is hashed: the JPEG becomes the `ORIGINAL`, the NEF the `RAW` variant. `original_checksum` is therefore the hash of the converted JPEG, `checksum` that of the stored JPEG, and the NEF's own hash is stored nowhere: the same NEF uploaded again is a duplicate only if the conversion gives the same bytes. A RAW at version `0` can also serve several versions (Feature 134, Q-134-01).

**Option A (recommended): one row per `ORIGINAL`, nothing under the RAW.**
- Idea: the table's key stays the version's original, as today; the hashes keep their meaning.
- Spec impact: FR-136-01 as drafted.
- Pros: a pure move, behaviour unchanged; one row per version; the RAW shared by several versions raises no question.
- Cons: a RAW file is still not recognised by its own hash.

**Option B: A, plus a row under the RAW variant with the RAW file's hash.**
- Idea: the RAW row holds the hash of the file as uploaded (both columns equal). `FindDuplicate` hashes the upload before conversion too.
- Spec impact: FR-136-01, 03, 04, 06; a new requirement on the order of the init pipes (conversion happens before duplicate detection today); no backfill for existing RAW variants unless their files are hashed by a command.
- Pros: the same RAW uploaded again is a duplicate whatever the converter does, and before the conversion is paid.
- Cons: new behaviour, not a move; existing RAW variants have no row until hashed; one or two more increments.

**Option C: the pair under the RAW when the photo has one, under the `ORIGINAL` otherwise.**
- Idea: the row follows "the file the user sent".
- Spec impact: FR-136-01 … 06 rewritten around "RAW else original".
- Pros: none over A that B does not give.
- Cons: `checksum` describes the stored JPEG, not the RAW; a RAW kept at version `0` across versions would carry the hashes of several JPEGs; every reader needs the "RAW else original" rule.

Owner selected B on 2026-12-21. Normative outcome: spec FR-136-01 (a row under the RAW variant, both columns the RAW file's hash), FR-136-03, FR-136-06 (duplicate detection reads it), N4 (existing RAW variants are not hashed). The agent then wrote N5 (the RAW's hash compared after the conversion) into the spec as if it followed from this answer. It does not: option B above lists "before the conversion is paid" as a pro. Reopened as Q-136-03.

### ~~Q-136-02~~ — A photo whose current original has no row

**Context.** `photos.checksum` and `original_checksum` are `NOT NULL` today, and the API types are `string`. After the move the value comes from the row of the current original. At rest every photo has one: the upload pipeline creates the `ORIGINAL` row with the photo, a failed upload deletes the photo, and `PhotoFactory` gives every photo its seven variants unless a test asks for none (`without_size_variants()`). The row is missing only for a moment: during an upload, between saving the photo and creating its original, and inside `Rotate`, between deleting the variants and recreating them (not one transaction). A listing read in that moment must return something. (The first version of this context, 2026-12-21, wrongly said most factory photos have no original; the owner asked why a photo would have none.)

**Option A: `null`.**
- Idea: `PhotoResource::$checksum`, `$original_checksum` and the V3 `checksums`, `original_checksums` become nullable; `lychee.d.ts` regenerated; `adaptPhotoTile.ts` defaults to `null`.
- Pros: says what is true; no invented value.
- Cons: a type change in the API contract and the generated types.

**Option B (recommended, since the case is only transient): empty string.**
- Idea: types unchanged, `''` when the row is missing.
- Pros: no contract change for a case no client should ever see.
- Cons: a value that is not a hash where a hash is expected, for the length of that moment.

Owner selected B on 2026-12-21, on the corrected context. Normative outcome: spec FR-136-08 (the fields keep their `string` type and read `''` only while an upload or a rotation is writing the original). The draft code already does this.

### ~~Q-136-03~~ — When a RAW upload is compared by its own hash

**Context.** Option B of Q-136-01 promised that the same RAW uploaded again is a duplicate "before the conversion is paid". The init pipes run in this order: `DetectAndStoreRaw` (converts the RAW to a JPEG with ImageMagick and swaps the source file), `AssertSupportedMedia`, `FetchLastModifiedTime`, `MayLoadFileMetadata`, `FindDuplicate`. The draft code left the order alone and made `FindDuplicate` compare both hashes, so the conversion (seconds per file, the dominant cost of a RAW upload) still runs for a duplicate. The agent wrote this into the spec as N5 without asking (owner 2026-12-21: "??").

**Option A: after the conversion (the draft).**
- Idea: no change of order; `FindDuplicate` compares the converted file's hash and the RAW's.
- Pros: nothing else moves; the duplicate path sees the same files as today (the JPEG as source, its metadata for `--resync_metadata`).
- Cons: re-importing a folder of RAW files converts every one of them only to skip it; half of what option B was chosen for.

**Option B (recommended): before the conversion.**
- Idea: `DetectAndStoreRaw` hashes the RAW first and looks it up; on a match it sets the duplicate and does not convert; `FindDuplicate` does nothing when a duplicate is already set. When the RAW's hash matches nothing, everything is as in A (the conversion's hash is still compared).
- Spec impact: N5 removed; FR-136-06 gains the order; one scenario (a duplicate RAW is not converted). To settle in the plan: on a match the source file is still the RAW, so `AssertSupportedMedia` must not reject it, and an import with `--resync_metadata` reads the metadata from the RAW file instead of its conversion (or converts in that one case).
- Pros: what option B of Q-136-01 said; re-imports of RAW folders become cheap.
- Cons: the duplicate path meets a RAW source file, which it never did: two small cases to handle and test.

Owner selected B on 2026-12-21. Normative outcome: spec FR-136-06 (order), S-136-12; N5 removed. Settled in the spec without a further question: an import with `--resync_metadata` converts first as before; the supported-media check on a RAW already found as a duplicate is covered by T-136-13.

### ~~Q-136-04~~ — Hashes on the map endpoints

**Context.** `Photo::$checksum` and `$original_checksum` read the row of the current original through the loaded `size_variants`. `App\Actions\Album\PositionData` and `App\Actions\Albums\PositionData` (the map of an album, the map of the gallery) load only the variants from `SMALL2X` to `THUMB`, to stay light with thousands of photos. Their `PhotoResource` therefore returns `checksum: ''` and `original_checksum: ''` for photos that do have hashes; before Feature 136 the two fields came from the `photos` row. No frontend reads the hashes on the map. They are the only two places that build a `PhotoResource` from partly loaded variants. FR-136-08 says `''` happens only during an upload or a rotation, which is not true there. Raised by the PR #5163 review.

**Option D (recommended since 2026-12-23; the owner's suggestion, added on the review of PR #5145, which raised the map again): no hash in the photo responses.**
- Idea: `PhotoResource` loses `checksum` and `original_checksum`, the V3 details (`PhotoDetailResource`) lose `checksums` and `original_checksums`. The duplicates `checksum` stays: the duplicate finder shows it. `Photo::$checksum` and `$original_checksum` stay on the model, for the server (duplicate detection, the duplicate finder, rotation, resize).
- Pros: nothing in v7 or v8 reads the four fields (v8 only copies the V3 arrays into the photo object it builds, `adaptPhotoTile.ts`), and the MCP server does not send them; an endpoint cannot be wrong about a field it does not send, so the map needs no exception; the question of `''` (Q-136-02) is left to the duplicates. It also opens a later step, not part of this option: the hash rows are loaded with every load of `size_variants` (`HasManySizeVariants::withChecksums()`, NFR-136-01) so that a photo can report them; with no response reading them, only the server's own readers need them.
- Cons: a change of the API: a client outside this repository that reads a photo's hash gets none; FR-136-08 is rewritten; the tests of the V3 details (`PhotoDetailsV3Test`, `SearchV3ParityTest`, `QuerySearchPhotoDetailsTest`) and of `adaptPhotoTile` change, and the TypeScript types are generated again.

**Option A (recommended until 2026-12-23): `''` on the map, written down.**
- Idea: FR-136-08 gains the exception: the map responses carry no hashes.
- Pros: nothing to build; the map stays as light as it is; nothing reads the value.
- Cons: two fields that are empty on one pair of endpoints and filled everywhere else; an API client reading hashes from the map gets none.

**Option B: one batched query.**
- Idea: a relation from the photo to its current original's row (has-one-through), eager-loaded by the two map loaders; the photo reads it when its original is not loaded.
- Pros: the fields are right everywhere; one query per map request, no variant hydrated.
- Cons: a second way to reach the same row; one more query on the heaviest listing for a value nobody shows.

**Option C: load the original too.**
- Idea: the two loaders add `ORIGINAL` to the variants they load.
- Pros: no new code path.
- Cons: the map payload gains an `original` entry per photo (a URL for full-photo viewers) and one more model per photo, against the comment in those loaders; the largest change in behaviour of the three.

Owner asked on 2026-12-23 whether the hashes need to reach the frontend at all ("can't we skip those ?"), then selected D ("go for it yes"). Normative outcome: spec FR-136-08 (no hash in `PhotoResource` or in the V3 details; the duplicates `checksum` stays), NFR-136-01 and S-136-04, S-136-10 reworded; ADR-137-01 decision 6 amended. Not part of D: the rows are still loaded with every load of `size_variants` (plan, Follow-ups).
