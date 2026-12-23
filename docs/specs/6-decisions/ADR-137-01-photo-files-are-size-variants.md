# ADR-137-01: Every File of a Photo Is a Size Variant, Its Hashes in One Table

| Field | Value |
|-------|-------|
| Status | Accepted |
| Date | 2026-12-21 |
| Related features/specs | [Feature 136](../4-architecture/features/136-move-photo-checksums/spec.md), [Feature 137](../4-architecture/features/137-live-video-size-variant/spec.md), [Feature 134](../4-architecture/features/134-photo-versioning/spec.md), Feature 121 |
| Related open questions | Q-134-25, Q-136-01, Q-136-02, Q-136-04, Q-137-01, Q-137-02, Q-137-03 |

## Context
The `photos` row carried file facts next to photo facts: the two hashes of the current original (`checksum`, `original_checksum`) and the path and hash of the live video (`live_photo_short_path`, `live_photo_checksum`). Feature 134 added `photo_version_checksums` for the hashes of older versions only, so a pair of hashes lived in one place or the other depending on the version's rank and was copied at each switch. The live video had no row, disk or size of its own, and each piece of file-handling code carried a branch for it.

## Decision
1. A file that belongs to a photo is a row of `size_variants`: original, RAW, generated variants, and the live video (type `LIVE`).
2. The hashes of a file are a row of `photo_version_checksums` keyed by its size variant: the original of every version (as stored, as received), the RAW and the live video (their own hash in both columns). `photos` holds no file hash and no file path. The table keeps its name.
3. `Photo::$checksum` and `$original_checksum` are read-only, derived from the current original's row; the size-variants relation loads the originals' rows in one query.
4. A switch of version moves no hash. The RAW (when the upload brings none) and the live video (always, Q-137-01 A) stay at version `0`.
5. A RAW upload is also recognised by the hash of the RAW file (Q-136-01 B), looked up before the RAW is converted (Q-136-03 B). Duplicate detection reads one table.
6. In the API the live video is `size_variants.live`, given to full-photo viewers only; `live_photo_url` and `live_photo_checksum` are removed (Q-137-02 B). No photo response carries a hash of the photo (amended 2026-12-23, Q-136-04 D): `checksum` and `original_checksum` leave `PhotoResource`, `checksums` and `original_checksums` the V3 details; no client read them, and the map endpoints, which load only the small variants, could not fill them. The duplicates `checksum` keeps its name and `string` type (Q-136-02 B).
7. The live video counts in the storage figures as its own type (Q-137-03 A).
8. `photos.live_photo_content_id` stays: it describes the still and exists before the video.

## Consequences

### Positive
- One model for files: disk, size, path, hash, version and deletion follow the same code for every file.
- No copy of hashes at a version switch; no special branch for the live video in S3 upload, delete, download and clean-up.
- The storage figures include live videos.

### Negative
- Two data migrations over `photos` (drop of indexed columns) and one more query for every Eloquent load of `size_variants`.
- A contract change in v2 and V3 for the live video, and for the hashes of a photo, which are no longer returned (Q-136-04 D); both frontends change.
- Migrated live rows have no file size until the maintenance runs; RAW files and Motion Photo videos stored before have no hash.

## Alternatives Considered
- Hashes left on `photos` for the current version (Q-134-25 B): two places, copied at each switch.
- Hash columns on `size_variants` (Q-134-24 B): two mostly empty indexed columns on the largest table.
- The live video kept as photo columns with only its hash moved: the file-handling branches stay.
- `live_photo_url` kept on the photo, filled from the row (Q-137-02 A): no contract change, but the API keeps a second model.

## Security / Privacy Impact
The live video is part of the original (ADR-121-01): `size_variants.live` is null for a viewer without full-photo access, and the live flags follow. Its URL is built like the other variants' URLs; Feature 121's guard test covers it.

## Operational Impact
After upgrading: fill the file sizes of the migrated live rows, then run the album-size recomputation, for the "Live" figures. The missing-file-sizes maintenance page fills rows on the local disk only; `php artisan lychee:variant_filesize 0` fills them on every disk, S3 included. `down()` of both migrations restores the columns from the rows.

## Links
- [ADR-134-01](ADR-134-01-size-variant-versions.md) decision 7 (hashes of older versions), which decision 2 here extends.
- ADR-121-01 (the live video is part of the original).
