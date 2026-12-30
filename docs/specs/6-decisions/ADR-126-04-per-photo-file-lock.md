# ADR-126-04: One File Lock per Photo

- **Status:** Accepted
- **Date:** 2026-12-04 (amended 2026-12-05, Q-126-16)
- **Related features/specs:** Feature 126 (docs/specs/4-architecture/features/126-auto-resize-originals/spec.md)
- **Related open questions:** Q-126-14, Q-126-16

## Context

Three operations rewrite the files of an existing photo and the size variant rows that point to them:
- the resize of Feature 126, which writes a new original, updates the `ORIGINAL` row in place, deletes the old file, and prunes variants;
- `Rotate`, which deletes every size variant, the `ORIGINAL` row included, and creates new ones with a new checksum;
- `UploadSizeVariantToS3Job`, which copies a local file to S3 under the same path, deletes the local file, then sets `storage_disk` to S3.

Only resize jobs were serialized (`ShouldBeUnique` per photo). A resize that committed after a rotation updated a row that no longer existed and could write its checksum over the rotated one. A resize and an S3 upload that overlapped could leave a row marked S3 that pointed to a local file. At upload, the S3 upload already waits for the resize (ADR-126-01). These races need an existing photo resized from Maintenance or the command while it is rotated or uploaded.

Album creation already serializes with `Cache::lock(...)->block(...)` and answers 409 when the lock is busy.

Two writers still bypass a photo's lock (third review of PR #5067, Q-126-16): `Rotate` also rewrites every photo that has the rotated photo's old checksum (legacy same-checksum duplicates) under the rotated photo's lock only, and any writer can take a lock that expired under a long write. Since [ADR-136-01](ADR-136-01-a-file-goes-with-its-last-row.md) (2026-12-29) `Rotate` writes only the photo whose lock it holds; the expired lock remains, and decision 7 still guards against it.

## Decision

1. **One cache lock per photo**, `photo_files:<photo id>` (`App\Actions\Photo\PhotoFileLock`), expiring after 600 s and waited for up to 10 s.
2. **Three writers take it:** the resize action (`ResizeOriginal::do()`), the rotate endpoint around `Rotate`, and `UploadSizeVariantToS3Job::handle()`. Each reads the photo or the size variant again once it holds the lock, so it works on the current rows.
3. **When the lock is busy:** the resize skips with `busy`, without a record, and the next batch tries again. `Rotate` answers 409 and changes nothing. The S3 upload goes back to the queue for 60 s.
4. **Nothing runs under the lock that takes it again.** The resize job dispatches its deferred S3 uploads after the action has released the lock, because on the sync queue they run at once.
5. An S3 upload whose variant was deleted meanwhile, or is already on S3, uploads nothing. The job keeps the variant's id and photo id, not the model, so a variant deleted before a worker runs the job reaches that check instead of failing when the job is restored. A variant without a photo (a sold variant kept by Feature 112) is uploaded without the lock.
6. **Preconditions are checked under the lock.** `Rotate` refuses a video, live, RAW or 360° photo on the photo read once the lock is held.
7. **The resize commit never overwrites a writer that bypassed the lock** (Q-126-16 A). In its transaction it reads the `ORIGINAL` row and the photo's checksum again with `lockForUpdate()`. If the row is gone, belongs to another photo, or has another `short_path` or `storage_disk`, or if the checksum changed, it writes nothing, deletes its new file and skips with `changed`, not recorded, so the next batch tries again.

## Consequences

### Positive
- One rule for every writer of a photo's files. Other writers can take the same lock later.
- The normal path is unchanged, apart from one lock round trip per operation and two reads in the resize commit.
- A rotated legacy duplicate or an expired lock costs a wasted resize, never a row that disagrees with its file.

### Negative
- The S3 uploads of one photo's variants run one after another, and a busy upload waits up to 10 s in a worker before going back to the queue.
- A rotation during a long resize can fail with 409 and must be retried.
- On the sync queue, an S3 upload that finds the lock busy ends there. The variant stays local until `lychee:s3_migrate` moves it.
- Needs a cache store with atomic locks (file, database, Redis, Memcached, DynamoDB, array). A lock held by a crashed worker blocks the photo's writers until it expires (600 s).
- `EmbedMetadataJob` (Feature 059) also rewrites originals, but it does not take the lock yet.
- A rotation of a legacy duplicate that deletes the original file before the resize reads it makes the resize fail, recorded `failed` (ADR-126-02).

## Alternatives Considered

- **Conditional writes (Q-126-14 A):** each writer updates a row only if it is still the one it loaded. No waiting, but a change to the S3 upload job's writes and a lost race wastes the resize.
- **Conditional write in the resize commit only (Q-126-14 C):** no change outside Feature 126, but an S3 upload that finishes after the resize still marks the local file as S3. Kept on top of the lock by Q-126-16 A, for the writers the lock does not reach.
- **`Rotate` also locks every duplicate it rewrites (Q-126-16 B):** a multi-lock in photo id order inside `Rotate`, outside Feature 126, and no help for an expired lock.

## Security / Privacy Impact

- None.

## Operational Impact

- One cache lock per write of a photo's files. A rotation answers 409 while the photo's files are being written.
- A released S3 upload leaves a `jobs` log line.

## Links

- Related spec sections: `docs/specs/4-architecture/features/126-auto-resize-originals/spec.md` (FR-126-02, FR-126-15, NFR-126-03, S-126-27, S-126-29)
- Related ADRs: ADR-126-01
- Related issues / PRs: #5067 (review)
