# ADR-126-01: Resize Originals in a Post-Upload Job

- **Status:** Accepted
- **Date:** 2026-12-04
- **Related features/specs:** Feature 126 (docs/specs/4-architecture/features/126-auto-resize-originals/spec.md)
- **Related open questions:** Q-126-01, Q-126-06, Q-126-07

## Context

Feature 126 lets an admin cap the size of originals (longest and shortest side) to save disk space, at upload and for existing photos. The original is the one file Lychee otherwise never shrinks, and several parts of the system depend on it:
- The upload pipeline (`App\Actions\Photo\Create`) makes every size variant from the full-size image, then `UploadSizeVariantsToS3` dispatches one `UploadSizeVariantToS3Job` per variant when `use-s3` is active. On a queue with several workers these jobs run at any time after the upload.
- A variant exists only when the image is larger than the variant's box (`SizeVariantDimensionHelpers::isLargeEnough()`), so a resized original can be smaller than variants made before the resize.
- `photos.original_checksum` fingerprints the uploaded bytes and `photos.checksum` the placed file; `FindDuplicate` matches uploads against both. Auto-rotation and `Rotate` change `checksum` only; Feature 059's `EmbedMetadataJob` changes both when its checksum setting is on.
- Under the default `QUEUE_CONNECTION=sync`, a job runs inside the upload request.

Affected modules: upload pipeline (application), a new job and resize action (application, image handlers, storage), configs (persistence), Maintenance REST and CLI.

## Decision

1. **A standalone job after the upload.** A new pipe, placed after the size variants, watermark, placeholder and backup pipes, dispatches a resize job for the new photo when the feature applies. The same job serves the v8 Maintenance task and `lychee:resize-originals`. The job never throws out of `handle()`.
2. **Any disk, row updated in place (Q-126-07 A).** The job reads the original from the disk its row names and writes the resized file to the same disk under a new name from the naming strategy, as `Rotate` does. In one transaction the existing `ORIGINAL` row (same id) gets the new path, width, height and file size; the old file is deleted after the commit. A failure before the commit leaves the old file and row as they were.
3. **S3 uploads after the resize.** When the upload pipe dispatches the resize and `use-s3` is active, `UploadSizeVariantsToS3` dispatches nothing for that photo; the job, whatever its outcome, ends by dispatching `UploadSizeVariantToS3Job` for each remaining non-placeholder variant still on the local disk. Q-126-07 A chained only the original's upload; with step 4, other variants can be deleted by the resize, so all of the photo's uploads wait for it.
4. **Variants the new original would not produce are deleted (Q-126-01 A).** After the resize, every generated variant that `isLargeEnough()` rejects for the new dimensions is deleted with its file and watermarked copy. Smaller variants, made from the full-size image, are kept. Placeholder and `RAW` are never touched.
5. **Checksum rule (Q-126-06 A).** `original_checksum` never changes. `checksum` becomes the SHA-1 of the resized file only when `auto_resize_original_update_checksum` is on.

## Consequences

### Positive
- The upload response does not wait for the resize on an async queue; a failed resize never fails the upload.
- One code path for new and existing photos, on local and S3 storage.
- No two jobs write or move the same file at the same time.
- Each photo ends with the variant set a fresh upload of the resized file would produce, made from the better source.
- Uploading the full-size file again is still found as a duplicate.

### Negative
- On an async queue, a photo is briefly served at full size, and its S3 upload waits for the resize.
- S3 originals of existing photos are downloaded and uploaded again (traffic, cost).
- The job holds more responsibilities (variants, watermark, S3 dispatch, album sizes) than the other post-upload jobs.
- `checksum` and Feature 059's rule differ: Feature 059 updates both columns.

## Alternatives Considered

- **Resize inside the pipeline, before the size variants:** no race and no variant pruning, but the upload waits for it, and existing photos need a second code path. Owner asked for a standalone job.
- **Local disk only (Q-126-07 B):** simpler, no S3 traffic, but libraries already on S3 cannot be resized.
- **Keep every variant (Q-126-01 B):** some variants larger than the original. **Regenerate all (Q-126-01 C):** re-encoding for no visible gain, from a worse source.
- **Update both checksums (Q-126-06 B):** matches Feature 059, but re-uploads of the full-size file are imported again.
- **Chain only the original's S3 upload (literal Q-126-07 A):** pending uploads of variants deleted by step 4 would fail on missing models or upload deleted files.

## Security / Privacy Impact

- Lychee never writes outside its storage: originals imported as symbolic links are skipped (Q-126-03 A).
- Metadata, GPS included, is kept in the resized original as in the uploaded file (Q-126-02 A); no new exposure.
- Admin-only Maintenance routes; Supporter Edition settings protected by the existing config level rule.

## Operational Impact

- One job per resized photo, visible in the job history; skips and failures in the `jobs` log channel.
- CPU and memory per job as for size variant generation of the full-size image; GD limits (`gd_max_megapixels`) apply.
- Rewriting a library is an admin action in batches (Maintenance, `maintenance_processing_limit`) or by command. Not reversible: the settings warn.

## Links

- Related spec sections: `docs/specs/4-architecture/features/126-auto-resize-originals/spec.md#functional-requirements` (FR-126-01, FR-126-02, FR-126-04, FR-126-06, FR-126-10)
- Related ADRs: none
- Related issues / PRs: —
