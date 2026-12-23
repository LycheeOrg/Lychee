# ADR-134-01: Size Variant Versions by Shift on Insert

- **Status:** Accepted
- **Date:** 2026-12-15
- **Related features/specs:** Feature 134 (docs/specs/4-architecture/features/134-photo-versioning/spec.md), Feature 119 (`NotTrashedScope`), Feature 126 (`PhotoFileLock`), Feature 112 (sold variants)
- **Related open questions:** Q-134-01, Q-134-05, Q-134-09, Q-134-20, Q-134-23, Q-134-24

## Context

Feature 134 keeps the previous image of a photo when a file with the same name is uploaded into its album. The photo row stays; only its size variants change. Constraints:

- The owner fixed the storage model: `size_variants` gains `version`, `0` by default; a new version pushes the current versions up by one and inserts the new variants at `0`, so the current version is found without computing `MAX(version)`.
- About 137 files touch `size_variants`; about 15 of them join it in raw SQL, outside any Eloquent scope. All of them must keep showing only the current image.
- `size_variants` has a unique index on (`photo_id`, `type`). MySQL, PostgreSQL and SQLite check a unique index row by row during an `UPDATE`, so `SET version = version + 1` collides with the next row (the same problem migration `2026_02_28_000001` solved for the RAW type shift).
- Generating variants takes seconds (minutes for video). Rotate today deletes the variants before regenerating them, leaving a window without image; an upload batch must not do that for every versioned photo.
- The RAW variant stays current when the new upload brings none (Q-134-01): an edited JPEG export keeps the camera file next to it.
- Older versions take disk space, are counted in quota and statistics (Q-134-09), and can be made current again or deleted (Q-134-05).

## Decision

1. **Column and indexes.** `size_variants.version`, signed integer, not null, default `0`. `0` is current, `n` ≥ 1 the n-th previous version, `-1` the pending set of a running upload; values below `-1` exist only inside a shift transaction. The unique index becomes (`photo_id`, `type`, `version`); `version` joins the ratio covering index.
2. **Pending set.** A new version's variants are generated at `version = -1`, installed as the photo's in-memory `size_variants` relation so the existing pipes (`CreateOriginalSizeVariant`, watermark, placeholder) work unchanged and the naming strategy draws a new random folder. The smaller sizes go through `Version\CreateVersionSizeVariants`, the generation of `CreateSizeVariants` without the catch that lets a new photo keep its original: a version never becomes current without its sizes (amended 2026-12-22, S-134-65). Nothing reads `-1`.
3. **Switch in one short transaction**, photo row locked, with three statements (no `MAX`, no loop), `R` meaning "except the RAW variant when the pending set has none":
   - `version = -version - 2` where `version >= 0` and `R` (0 → -2, 1 → -3, …);
   - `version = -version - 1` where `version <= -2` (-2 → 1, -3 → 2, …);
   - `version = 0` where `version = -1`.
   The photo row is saved in the same transaction.
4. **Restore of version k** uses the same statements: version `k` first moves to `-1`, the first statement is bounded to `version < k`, and `R` means "except the RAW when version `k` has none". **Delete of version k** deletes its rows through `SizeVariant\Delete` (sold rows detached, Feature 112), then closes the gap: `version = -version - 1` where `version > k`, then `version = -version - 2` where `version <= -2`.
5. **One writer at a time.** Version creation, restore and delete run under `PhotoFileLock` (Feature 126), like rotate, resize and S3 upload, so only one pending set can exist per photo. Pending rows found under the lock are leftovers of an interrupted upload: they are deleted with their files before a new pending set is written.
7. **Hashes of older versions** (amended 2026-12-20, Q-134-24 A). The photo row's `checksum` (file as stored) and `original_checksum` (file as received) describe the current version only. When a version stops being current, that pair is kept in a narrow table `photo_version_checksums` (model `PhotoVersionChecksum`), keyed by the version's original `size_variants` row (cascade on delete), each hash indexed; a restore takes it back onto the photo. Duplicate detection reads it too (Q-134-23 A): a file of any version is a duplicate of its photo, so an image is never stored twice through versions. Columns on `size_variants` were rejected: MySQL has no partial index, so two indexes would cover every row of the largest table for a few values. Extended by [ADR-137-01](ADR-137-01-photo-files-are-size-variants.md) (Feature 136): the current version's pair lives in the same table, under its original, and a switch copies nothing.
6. **Reads.** `CurrentVersionScope`, a global scope on `SizeVariant` (`version = 0`), plus a static helper for raw joins, as `NotTrashedScope` does for trashed photos. All-version readers opt out explicitly: photo delete and purge, `SizeVariant\Delete`, `lychee:ghostbuster`, DB integrity diagnostics, storage figures (quota, `Spaces`, `album_size_statistics`), order items, and the version routes. A guard test keeps the list of raw reads and all-version readers closed.

## Consequences

### Positive
- The current version is a constant filter (`version = 0`), served by the existing indexes with one more column.
- Readers never see a photo without image or with two versions mixed. An upload failing before or during the switch (the reload of the current variants included, amended 2026-12-21) leaves the photo untouched. The switch is the commit point: a failure after it, in the cleanup of the replaced image's data or the later pipes, leaves the new version current with its files and reports the upload failed, the derived data left undone not retried.
- New versions, restores and deletes reuse one shifting routine.
- Existing pipes keep working on the pending set without knowing about versions.

### Negative
- Every raw `size_variants` join must remember the filter; the guard test is the safety net.
- Scratch negative values make the shift statements less obvious; they live in one class.
- A crash leaves pending rows and files until the next new version or restore of that photo, which deletes them under the file lock, or until the photo is purged (amended 2026-12-21). `lychee:ghostbuster` does not remove them: their rows reference the files, which it keeps.
- Versions carry no date and no per-version metadata: a restore reads the metadata again from the restored original.

## Alternatives Considered

- **A (chosen): `version` column, shift on insert, pending set, read scope.** As above.
- **B: separate archive table (`size_variant_versions`), `size_variants` holding only the current set.** No reader changes at all, but every delete, storage and order path reads two tables, and the owner chose the column.
- **C: shift first, then generate at `0`.** No pending state, but the photo shows no image (or only its RAW) while variants are generated, for every versioned photo of a batch.
- **D: `version` counting up with `MAX(version)` for the current one.** Rejected by the owner: every reader would need a correlated maximum.

## Security / Privacy Impact

- Older versions are reachable only through the version routes, which require SE (Q-134-06 B, 2026-12-18) and `PhotoPolicy::CAN_EDIT`. Every other route serves version `0`, so a replaced image is no longer visible to visitors, including through `/Asset`, `/image` or ZIP downloads.
- Only the owner of a photo (or an admin), with a `trusted` upload, can create a version: guest uploads with `grants_upload` and moderated uploads cannot replace an image.
- Amended 2026-12-20 (Q-134-20 B): a version uploaded on purpose (`POST /api/v2/Photo::version`, FR-134-20) follows the same rule, plus SE and `photo_versioning_enabled`; editors who hold the edit right through a share may list, restore and delete versions but not upload one. The rule lives in `VersionUploadRight` and is checked when the upload is received and again when the job runs.

## Operational Impact

- Disk use grows with every version; quota and statistics count it. `lychee:ghostbuster` keeps the files of every version.
- The migration rewrites two indexes of `size_variants`; on large MySQL instances it takes as long as an index rebuild of that table.

## Links

- Related spec sections: `docs/specs/4-architecture/features/134-photo-versioning/spec.md` FR-134-05, FR-134-06, FR-134-16, FR-134-17, FR-134-20, NFR-134-01, NFR-134-02, NFR-134-05
- Related ADRs: ADR-119-01 (trash scope pattern), ADR-126-04 (photo file lock)
