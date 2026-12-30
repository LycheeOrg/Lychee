# ADR-136-01: A Rotation Changes Only Its Photo, and a File Goes with Its Last Row

- **Status:** Accepted
- **Date:** 2026-12-29 (decision 3 settled the same day, Q-136-06 A; decisions 2 and 3 amended 2026-12-30, Q-136-07 A)
- **Related features/specs:** Feature 136 (docs/specs/4-architecture/features/136-move-photo-checksums/spec.md), Feature 112 (docs/specs/4-architecture/features/112-fix-album-delete-timeout/spec.md), Feature 119 (docs/specs/4-architecture/features/119-background-photo-delete/spec.md), Feature 126 (docs/specs/4-architecture/features/126-auto-resize-originals/spec.md), Feature 140 (docs/specs/4-architecture/features/140-watermark-light-dark/spec.md)
- **Related open questions:** Q-136-05, Q-136-06, Q-136-07, Q-136-08

## Context

`Rotate` recreated the rotated photo's size variants, then did the same to every photo whose current original had the rotated one's stored hash (`VersionChecksums::photosStoring()`), whoever owned it. It deleted their variants and files and gave them rows naming the rotated photo's new files. The loop assumed that the same stored hash means the same file.

It does not. An upload whose EXIF orientation is not 1 is saved again upright (`Standalone\PlacePhoto`, `auto_fix_orientation` on by default), so its stored hash is that of the pixels. Two different uploads of one picture, for example the same file with one byte added, are not duplicates (their received hashes differ), get their own photos and files, and the same stored hash. A rotation of one then replaced the other's files, and since the delete paths remove every path of the rows they delete (`SizeVariant\Delete`, `PhotosToBeDeletedDTO`), deleting either photo afterwards removed the files of both. That works across owners: the second user needs upload and edit rights and the file, for example from an album shared with them for viewing and download only.

Feature 112 listed "files shared by same-checksum duplicates" as a Non-Goal; Features 119 and 126 repeated it. Nothing but the rotation creates rows that share a file today; older Lychee versions did, so old libraries can hold such photos.

## Decision

1. **A rotation reads and writes the photo it is asked for only** (FR-136-05). No other photo is selected by its hash, its files or its owner. `VersionChecksums::photosStoring()` is removed. The rotated photo gets new files under a new random path, as before.
2. **A file a row named is removed only when no size variant row names it any more** (FR-136-09). One helper answers which of a list of paths on a disk no row names, as `short_path` or `short_path_watermarked`, of any photo and any version, a sold row detached from its photo included. The lookup is by disk, in chunks of `QueryLimits::ID_CHUNK_SIZE` paths, one query per column (NFR-136-02). A caller asks once its own row is deleted or names another file, so its own row never keeps the file, and after the commit that did so, never inside the deleting transaction (Q-136-07 A): there, a concurrent delete of the other row is not seen (MySQL reads a snapshot, PostgreSQL committed rows only), and both deletes would keep the file.
3. **Every place that deletes a variant's file asks it** (Q-136-06 A): `SizeVariant\Delete` and the purge (`PhotosToBeDeletedDTO`) queue every path of their deleted rows, and `FileDeleterJob` asks when it runs (Q-136-07 A); `ResizeOriginal`, for the old original and the old watermarked copy after its commit; `PlaceholderEncoder`, for the image once its row holds the encoded placeholder; `UploadSizeVariantToS3Job`, for the local copies once the row names S3 (it saves the row first, then checks that its S3 copies are still there and copies again one a file job took meanwhile). The watermarker keeps its own rule for the copies it replaces (Feature 140, FR-140-12). Rewrites in place (`EmbedMetadataJob`, `lychee:extract_motion_photos --reencode`) delete nothing and are outside the rule (N6).

## Consequences

### Positive
- No action on a photo changes another photo or removes a file another photo uses.
- Photos of older versions that share files keep working: rotating one gives it new files and leaves the other its own; deleting one leaves the files the other names; the last delete removes them.
- `Rotate` writes only the photo whose file lock it holds (FR-126-15, ADR-126-04), so a resize no longer meets a row it rewrote under another photo's lock.
- The Non-Goal of Feature 112 on shared files, and its copies in Features 119 and 126, are closed for the delete paths.

### Negative
- Two old photos that share files are no longer rotated together; each is rotated on its own.
- Every delete of size variants pays two indexed lookups per disk and per chunk of paths.
- A local copy kept after a move to S3, because a local row still names it, takes space until that row moves or goes.
- Every new place that deletes a variant's file must ask the helper; nothing enforces it but review.
- The file job reads the database, album track files included (two queries per job).
- On S3, a file job checks its list once, when it starts, then deletes up to 500 keys: a key another row's move writes and re-checks meanwhile can still be removed, for up to the run time of the job. Accepted as low risk (Q-136-08 B, spec N7), with a failed repair copy, a stopped worker and an unlogged local delete returning `false`. Closing the window needs a lock per path (Q-136-07 B, not chosen).
- While S3 is the upload disk, a local copy left by a failed cleanup or a stopped worker after a move is not seen by `lychee:ghostbuster`; the job logs the paths of a failed cleanup.

## Alternatives Considered

- **Q-136-07 B: the check in the file job, plus a lock per disk and path shared by the file job on S3 and the S3 move.** Closes the S3 window. Rejected: one lock round trip per file deleted on S3, a second lock beside the photo's file lock.
- **Q-136-07 C: the check inside the deleting transaction, both cases documented.** Rejected: concurrent deletes leave the file, and an S3 migration with deletes going on can lose a photo's only file.
- **B: the rotation follows only the photos naming the same file (same disk and `short_path`).** Small, keeps old pairs rotated together. Rejected: in an old pair with two owners one owner still changes the other's photo, and deleting one still deletes the files the other uses.
- **C: the rotation follows the same stored hash among the owner's own photos only.** The smallest change. Rejected: the owner's photo with files of its own still loses them, and an old pair with two owners ends with one photo pointing at deleted files.

## Security / Privacy Impact

- Trust boundary: a photo's files can only be changed or removed through an action on that photo, which its own authorisation guards (rotate and delete rights). A user's upload can no longer reach another user's photo through an equal hash.
- No secret or personal data is involved.

## Operational Impact

- Deletes of many photos (album delete, trash purge) cost two more queries per file job of 500 paths, run by the job after the request, on indexed columns (`size_variants_short_path_index`, `size_variants_short_path_watermarked_index`); a resize, a placeholder encoding and an S3 move run two each.
- A file named by rows of two photos is deleted with the last of them, so the disk usage of an old library drops only then.

## Links

- Related spec sections: `docs/specs/4-architecture/features/136-move-photo-checksums/spec.md` (R4, G4, FR-136-05, FR-136-09, N5, N6, NFR-136-02, S-136-05, S-136-14 … 19)
- Related ADRs: ADR-137-01 (the hashes of every file of a photo in one table), ADR-126-04 (one file lock per photo), ADR-119-01 (trash and background purge)
- Related issues / PRs: —
