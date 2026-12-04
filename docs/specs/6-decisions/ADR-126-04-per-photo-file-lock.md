# ADR-126-04: One File Lock per Photo

- **Status:** Accepted
- **Date:** 2026-12-04
- **Related features/specs:** Feature 126 (docs/specs/4-architecture/features/126-auto-resize-originals/spec.md)
- **Related open questions:** Q-126-14

## Context

Three operations rewrite the files of an existing photo and the size variant rows that point to them:
- the resize of Feature 126, which writes a new original, updates the `ORIGINAL` row in place, deletes the old file, and prunes variants;
- `Rotate`, which deletes every size variant, the `ORIGINAL` row included, and creates new ones with a new checksum;
- `UploadSizeVariantToS3Job`, which copies a local file to S3 under the same path, deletes the local file, then sets `storage_disk` to S3.

Only resize jobs were serialized (`ShouldBeUnique` per photo). A resize that committed after a rotation updated a row that no longer existed and could write its checksum over the rotated one. A resize and an S3 upload that overlapped could leave a row marked S3 that pointed to a local file. At upload, the S3 upload already waits for the resize (ADR-126-01). These races need an existing photo resized from Maintenance or the command while it is rotated or uploaded.

Album creation already serializes with `Cache::lock(...)->block(...)` and answers 409 when the lock is busy.

## Decision

1. **One cache lock per photo**, `photo_files:<photo id>` (`App\Actions\Photo\PhotoFileLock`), expiring after 600 s and waited for up to 10 s.
2. **Three writers take it:** the resize action (`ResizeOriginal::do()`), the rotate endpoint around `Rotate`, and `UploadSizeVariantToS3Job::handle()`. Each reads the photo or the size variant again once it holds the lock, so it works on the current rows.
3. **When the lock is busy:** the resize skips with `busy`, without a record, and the next batch tries again. `Rotate` answers 409 and changes nothing. The S3 upload goes back to the queue for 60 s.
4. **Nothing runs under the lock that takes it again.** The resize job dispatches its deferred S3 uploads after the action has released the lock, because on the sync queue they run at once.
5. An S3 upload whose variant was deleted meanwhile, or is already on S3, uploads nothing. A variant without a photo (a sold variant kept by Feature 112) is uploaded without the lock.

## Consequences

### Positive
- One rule for every writer of a photo's files. Other writers can take the same lock later.
- The normal path is unchanged, apart from one lock round trip per operation.

### Negative
- The S3 uploads of one photo's variants run one after another, and a busy upload waits up to 10 s in a worker before going back to the queue.
- A rotation during a long resize can fail with 409 and must be retried.
- On the sync queue, an S3 upload that finds the lock busy ends there. The variant stays local until `lychee:s3_migrate` moves it.
- Needs a cache store with atomic locks (file, database, Redis, Memcached, DynamoDB, array). A lock held by a crashed worker blocks the photo's writers until it expires (600 s).
- `EmbedMetadataJob` (Feature 059) also rewrites originals, but it does not take the lock yet.

## Alternatives Considered

- **Conditional writes (Q-126-14 A):** each writer updates a row only if it is still the one it loaded. No waiting, but a change to the S3 upload job's writes and a lost race wastes the resize.
- **Conditional write in the resize commit only (Q-126-14 C):** no change outside Feature 126, but an S3 upload that finishes after the resize still marks the local file as S3.

## Security / Privacy Impact

- None.

## Operational Impact

- One cache lock per write of a photo's files. A rotation answers 409 while the photo's files are being written.
- A released S3 upload leaves a `jobs` log line.

## Links

- Related spec sections: `docs/specs/4-architecture/features/126-auto-resize-originals/spec.md` (FR-126-02, FR-126-15, NFR-126-03, S-126-27)
- Related ADRs: ADR-126-01
- Related issues / PRs: #5067 (review)
