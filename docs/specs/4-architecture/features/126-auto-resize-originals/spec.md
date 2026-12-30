# Feature 126 – Auto-Resize Originals

| Field | Value |
|-------|-------|
| Status | Implemented (#5067; ADR-126-01 … ADR-126-04) |
| Last updated | 2026-12-05 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #126 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
Lychee keeps every original at its uploaded size. Admins who want to save disk space (phone and camera photos of 12 to 50 megapixels, shown on screens of 2 to 8 megapixels) have no way to cap it. This feature adds an opt-in resize of the original at upload time, done by a standalone job dispatched after the upload, and a way to apply it to photos already in the library (owner request, 2026-12-04). It is a Supporter Edition feature (Q-126-10 B) and v8 only (owner, 2026-12-04).

Five settings in the Image Processing category drive it: enabled (off by default), maximum long edge, maximum short edge (Q-126-09 C), recompute hash (off by default), apply to existing pictures. The job scales the original down to fit the limits, writes it in its own format with its metadata, points the original size variant at the new file and updates its width, height and file size. Variants larger than the new original are deleted (Q-126-01 A). It works on any storage disk (Q-126-07 A). See [ADR-126-01](../../../6-decisions/ADR-126-01-post-upload-original-resize.md).

Affected layers: a config migration (five keys, plus the details text of `keep_original_untouched`), a table of the originals the job could not resize (`original_resize_skips`, Q-126-12 A), a per-photo file lock also taken by `Rotate` and `UploadSizeVariantToS3Job` (Q-126-14 B), order items and shop offers (`purchasables`) read by the eligibility (Q-126-13 A, Q-126-15 A), `ConfigIntegrity::SE_FIELDS`, `SettingsController::V8_CONFIGS`, a new job, a new upload pipe and a change to `UploadSizeVariantsToS3` in `App\Actions\Photo\Create` (standalone and photo-live-partner pipelines), a resize action used by the job, an image-handler save path that keeps metadata, an admin Maintenance controller with two routes, an artisan command, the v8 Maintenance page (no v7 card, Q-126-08) and the `maintenance` and settings translations. No change to existing REST contracts.

Decisions: Q-126-01 A, Q-126-02 A, Q-126-03 A, Q-126-04 A with a clear warning, Q-126-05 A, Q-126-06 A, Q-126-07 A, Q-126-08 A with a v8-only card, Q-126-09 C, Q-126-10 B (owner, 2026-12-04). Owner follow-ups (2026-12-04): every dependent setting declares its `required_keys`; the feature is v8 only, so its keys join `SettingsController::V8_CONFIGS` and every entry point requires `features.v8` (FR-126-14). Q-126-11 A (owner, 2026-12-04): both edge limits apply together, 0 = no limit on that edge, defaults 3840 and 2160. Q-126-12 A without a retry option (owner, 2026-12-04): the originals the job could not resize are recorded and left out of the Maintenance count and batches. Q-126-13 A (owner, 2026-12-04): an original an order item references is never resized. Q-126-14 B (owner, 2026-12-04): the resize, `Rotate` and the S3 upload of a size variant share one lock per photo. Q-126-15 A (owner, 2026-12-05): a photo offered in the shop, on itself or on an album that contains it, is never resized.

## Goals
- With the setting on, every eligible new upload whose original exceeds the limits ends with an original that fits them, aspect ratio kept, never upscaled.
- The resize runs in a job after the upload: on an async queue the upload response does not wait for it, and a failed resize never fails the upload.
- The original size variant row matches the file after the resize; album sizes and the owner's quota reflect the smaller file.
- Checksums change only when "recompute hash" is on, and then only `checksum` (Q-126-06 A).
- With "apply to existing pictures" on, an admin resizes existing photos from the v8 Maintenance page or an artisan command (Q-126-08 A).
- The settings page shows which setting needs which (`required_keys`), and warns that the full-size file is not kept.

## Non-Goals
- Resizing videos, PDFs, RAW originals, GIFs, animated PNG or WebP files, 360° photos, or the `RAW` size variant (Q-126-05 A).
- Changing the original's file format (a PNG stays a PNG); `size_variant_format` does not apply to originals.
- Restoring the full-size file after a resize: the resize is lossy and not reversible.
- Writing to originals imported as symbolic links (Q-126-03 A).
- v7 (owner, 2026-12-04): no v7 Maintenance card (Q-126-08); with `features.v8` off the settings are hidden and nothing is resized (FR-126-14).
- Automatic processing of existing photos (Q-126-08 B rejected).
- Per-user or per-album limits; resizing in the browser before upload.
- Same-checksum duplicates sharing files (legacy, Feature 112 Non-Goals): not handled, beyond the resize commit that never overwrites a duplicate rotated meanwhile (FR-126-15, Q-126-16 A). Since [Feature 136](../136-move-photo-checksums/spec.md) the rotation changes only its photo (FR-136-05) and the resize keeps an old original or watermarked copy another row still names (FR-136-09).

## Settings

| Key | Type | Default | Description (settings page) | `required_keys` |
|-----|------|---------|-----------------------------|-----------------|
| `auto_resize_original_enabled` | bool | `0` | Resize the original image at upload when it exceeds the limits below. | — |
| `auto_resize_original_max_long_edge` | int (≥ 0) | `3840` (Q-126-11 A) | Maximum length of the longest side of the original image, in pixels. | `auto_resize_original_enabled` |
| `auto_resize_original_max_short_edge` | int (≥ 0) | `2160` (Q-126-11 A) | Maximum length of the shortest side of the original image, in pixels. | `auto_resize_original_enabled` |
| `auto_resize_original_update_checksum` | bool | `0` | Update the stored checksum after resizing. | `auto_resize_original_enabled` |
| `auto_resize_original_existing_enabled` | bool | `0` | Allow resizing photos already in the library (Maintenance page and command). | `auto_resize_original_enabled` |

All five: category `Image Processing`, orders 42–46 right after the embed-metadata settings (which also rewrite originals; the slots after `keep_original_untouched` hold only three keys), `is_expert` true, `level` 1 and listed in `ConfigIntegrity::SE_FIELDS` (Q-126-10 B), listed in `SettingsController::V8_CONFIGS` (FR-126-14). The type `int` accepts 0 ("positive integer or 0").

Details texts (drafts, final wording in the translation task):
- `auto_resize_original_enabled`: "⚠ Rewrites the original file of every new photo larger than the limits below. **The full-size file is not kept and cannot be restored.** This also applies when "Keep original image untouched" is on. Videos, PDFs, RAW files, GIFs, animated PNG and WebP images, 360° photos and photos imported as symbolic links are never resized. With the GD library, EXIF data is kept only when exiftool is available."
- `auto_resize_original_max_long_edge` / `_short_edge`: "0 means no limit on this side. Both 0: nothing is resized."
- `auto_resize_original_update_checksum`: "When on, the photo's checksum follows the resized file. The checksum of the uploaded file is always kept, so uploading the full-size file again is still found as a duplicate."
- `auto_resize_original_existing_enabled`: "Shows a task on the Maintenance page and allows `php artisan lychee:resize-originals`. Turning this on changes no file by itself."
- `keep_original_untouched` (existing, details text extended, Q-126-04): "⚠ Only about auto-rotation. With v8, when "Resize the original image at upload" is on, originals larger than its limits are rewritten anyway." (v7 installs see this text too, as the key is not v8 only.)

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-126-01 | A new upload pipe dispatches the resize job for the new photo. | In the standalone and photo-live-partner pipelines, after `ReplaceOriginalWithBackup` and before `UploadSizeVariantsToS3`. Dispatches when FR-126-12 and FR-126-02's eligibility hold and the original row exceeds the limits. When it dispatches and `use-s3` is active, it marks the DTO so `UploadSizeVariantsToS3` dispatches nothing for this photo: the job dispatches the S3 uploads itself once it ends (FR-126-10). | Not dispatched: setting off, no SE licence, not eligible, within the limits. Duplicates and video partners never reach the pipe. | A dispatch error is logged and the upload continues, as `ExtractColourPalette` does; the S3 uploads then go through `UploadSizeVariantsToS3` as today. | — | Owner request, Q-126-07 A, ADR-126-01 |
| FR-126-02 | The job resizes the original to fit the limits. | Scale factor = the smallest of `long_limit / long_side` and `short_limit / short_side`, a 0 limit left out, capped at 1 (Q-126-09 C, Q-126-11). Loads the original from its disk, scales it, saves it in the same format, transparency kept (GD included), with `compression_quality` and without the lossless optimisation (its `jpegoptim --strip-all` would drop the metadata of FR-126-03) under a new file name from the naming strategy, on the same disk. Then, in one transaction that first checks that the `ORIGINAL` row and the photo's checksum are still those it read (FR-126-15), the `ORIGINAL` row (same id) gets the new `short_path`, width, height and file size; after the commit the old file is deleted. | Skipped with a log line: photo or original gone; original is a symbolic link (Q-126-03 A); not eligible (Q-126-05 A: videos, PDFs, RAW originals, GIF, `is_360`, formats the active handler cannot write); animated PNG (`acTL` chunk) or WebP (`VP8X` animation flag), read from the file header (Q-126-05 A: still images only); sold, when an order item references the `ORIGINAL` row (Q-126-13 A); `purchasable`, when a `purchasables` row, active or not, exists for the photo itself or for an album that contains it (`photo_album`) (Q-126-15 A); `busy`, when another writer holds the photo's file lock for more than 10 s (FR-126-15); `changed`, when the commit finds the `ORIGINAL` row or the photo's checksum changed by a writer that bypassed the lock, the new file then deleted (FR-126-15, Q-126-16 A); already within the limits; setting turned off since the dispatch. Live photos: the still image is resized, the video is not. | Any exception is caught in `handle()`, logged, and the job history set to failure. A failure before the commit leaves the old file and row untouched (NFR-126-01); a written new file is deleted. A skip the file decides (symbolic link, animated) and a failed resize add an `original_resize_skips` row for the photo with the reason `symlink`, `animated` or `failed` (DO-126-02, Q-126-12 A); the write is best effort, like the job history. Other skips and resized originals add no row. | Job history row; `jobs` log channel. | Owner request, Q-126-03 A, Q-126-05 A, Q-126-09 C, Q-126-13 A, Q-126-15 A |
| FR-126-03 | The resized original keeps its metadata (Q-126-02 A). | Imagick: EXIF, IPTC, XMP and ICC are kept, orientation set to 1 (the pixels are already upright). GD with `has_exiftool`: exiftool copies the tags from the old file to the new one, orientation 1, with `-api IgnoreGroups=JSON`: ExifTool never parses JSON metadata embedded in the uploaded file (defence in depth against CVE-2026-151084 / GHSA-5w7m-q5vw-rhm2, ExifTool 13.20 to 13.67 runs code from it while copying tags). With exiftool available, the EXIF pixel-dimension tags are set to the new size. | — | GD without exiftool: the file is written without metadata and the job logs a warning. An exiftool failure is logged; the resized file stays. | Warning when metadata is dropped. | Q-126-02 A |
| FR-126-04 | Variants larger than the new original are deleted (Q-126-01 A). | After the resize, every size variant of type medium2x, medium, small2x, small, thumb2x, thumb that `SizeVariantDimensionHelpers::isLargeEnough()` rejects for the new dimensions is deleted with its file and watermarked copy. Placeholder and `RAW` variants are never touched. The others stay as they were made from the full-size image. | — | A failed deletion is logged; the resize stays. | — | Q-126-01 A, ADR-126-01 |
| FR-126-05 | The watermarked original follows the resize. | When the original had a watermarked copy (`short_path_watermarked`), the old copy is deleted and the watermark is applied again to the new file, inline, as `ApplyWatermark` does. | Watermarking off or not possible: the old copy is deleted, no new one. | A watermark failure is logged; the resize stays. | — | — |
| FR-126-06 | Checksums (Q-126-06 A). | "Recompute hash" off: no checksum column changes. On: `checksum` becomes the SHA-1 of the resized file (`StreamStat` of the save); `original_checksum` never changes. | — | — | — | Owner request, Q-126-06 A, ADR-126-01 |
| FR-126-07 | Album sizes follow the smaller file. | After a resize, `PhotoSaved` is dispatched for the photo: its listeners recompute the size statistics of the albums holding it (`RecomputeAlbumSizeJob`) and invalidate the managed listing caches, which hold the old size and URL. | — | — | — | — |
| FR-126-08 | v8 Maintenance task for existing photos (Q-126-08 A, v8 only). | `GET /api/v2/Maintenance::resizeOriginals` returns the number of eligible originals above the limits (photos not `is_360`, eligible MIME types, `ORIGINAL` rows whose long side or short side exceeds its non-zero limit, long side computed as `CASE WHEN width >= height THEN width ELSE height END` for MySQL, PostgreSQL and SQLite, and no `original_resize_skips` row for the photo, Q-126-12 A, and no order item referencing the `ORIGINAL` row, Q-126-13 A, and no `purchasables` row for the photo or for an album that contains it, Q-126-15 A). `POST` dispatches the resize job for up to `maintenance_processing_limit` of them, by photo id. The v8 card shows the count and is hidden when it is 0. | Admin only (`MaintenanceRequest`). No SE licence, either setting off, or both limits 0: `GET` returns 0 and `POST` dispatches nothing. | A per-photo dispatch error is logged; the loop continues. | — | Owner request, Q-126-08 A |
| FR-126-09 | Artisan command for existing photos. | `php artisan lychee:resize-originals {limit=100} {--dry-run}` selects photos as FR-126-08, by photo id, and dispatches the resize job for each; `--dry-run` lists them (id, current size, target size) without dispatching. | A `limit` below 1, no SE licence, either setting off, or both limits 0: message and exit code 1. | A per-photo dispatch error is logged; the loop continues. | Count of dispatched photos. | Owner request, Q-126-08 A |
| FR-126-10 | Any storage disk; no race with S3 (Q-126-07 A). | The job reads and writes the original on the disk the row names (local or S3), as `Rotate` does. When dispatched from the upload with `use-s3` active (FR-126-01), the job ends, whatever its outcome (resized, skipped or failed), by dispatching `UploadSizeVariantToS3Job` for each remaining non-placeholder variant still on the local disk. Jobs from Maintenance or the command dispatch no S3 upload. | — | If the S3 dispatch fails, the variants stay local and `lychee:s3_migrate` moves them later, as today. | — | Q-126-07 A, ADR-126-01 |
| FR-126-11 | `keep_original_untouched` does not block the resize (Q-126-04 A). | The resize runs whatever its value. The migration extends its details text with the warning of the Settings section, and `auto_resize_original_enabled`'s details repeat it. | — | — | — | Q-126-04 A, owner warning |
| FR-126-12 | Supporter Edition (Q-126-10 B). | The five keys are `level` 1 and in `ConfigIntegrity::SE_FIELDS`, so only an SE install changes them (existing `ConfigKeyRequireSupportRule`). The upload pipe, the Maintenance controller and the command also require `verify()->check()`. The job does not repeat the check (it is dispatched only from these three). | No licence: nothing dispatched (FR-126-01, FR-126-08, FR-126-09). | — | — | Q-126-10 B |
| FR-126-13 | Setting dependencies are declared. | The four dependent keys carry `required_keys = 'auto_resize_original_enabled'` (Settings table), so the v8 settings page dims them while it is off and highlights it on hover. With `features.v8` off they are not listed at all (FR-126-14). | — | — | — | Owner follow-up 2026-12-04 |
| FR-126-14 | v8 only (owner, 2026-12-04). | The five keys are in `SettingsController::V8_CONFIGS`, so `GET /api/v2/Settings` leaves them out when `features.v8` is off. The upload pipe, the Maintenance controller and the command also require `config('features.v8') === true`, as other v8-only features do (`Geodecoder`, `GeodecodeLocationJob`, the v3 requests), through the same `ResizeSettings` record as the licence check; the job does not repeat it. | `features.v8` off: keys not listed, nothing dispatched, Maintenance count 0, command exits 1. | — | — | Owner 2026-12-04 |
| FR-126-15 | One writer of a photo's files at a time (Q-126-14 B). | The resize action, `Rotate` (`POST Photo::rotate`) and `UploadSizeVariantToS3Job` run under the cache lock `photo_files:<photo id>` (expires after 600 s, waits 10 s), and read the photo or the size variant again once they hold it. `Rotate` checks its preconditions (video, live photo, RAW, 360°) on the photo read under the lock. The resize commit reads the `ORIGINAL` row and the photo's checksum again with `lockForUpdate()` and writes only when the row is the one it loaded (same id, photo, `short_path` and `storage_disk`) and the checksum is unchanged, so a writer that bypasses the lock (`Rotate` rewriting a same-checksum duplicate, an expired lock) is never overwritten (Q-126-16 A). The S3 upload job keeps the size variant's id and photo id, not the model, and loads the variant under the lock: the S3 upload of a size variant deleted before or after it was queued, or already on S3, uploads nothing and its history ends `skipped`. A size variant without a photo (a sold variant kept by Feature 112) is uploaded without the lock. | — | Lock not obtained within 10 s: the resize skips `busy` (not recorded, the next batch tries again); `Rotate` answers 409 and changes nothing; the S3 upload goes back to the queue for 60 s (on the sync queue it ends there, and `lychee:s3_migrate` moves the variant later). | `jobs` log line when an S3 upload is put back. | Q-126-14 B, Q-126-16 A, ADR-126-04 |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-126-01 | A resize never loses the original: the row points to the new file only once it is fully written; the old file is deleted only after the row is committed. | Data safety | Test: a save that throws leaves the old file and row unchanged, and no new file behind. | Image handlers, naming strategy | ADR-126-01 |
| NFR-126-02 | The job never throws out of `handle()`. Job history writes are best effort: a failed write is logged, and the resize and the S3 hand-over still run. | Sync queue runs it inside the upload request (as `EmbedMetadataJob`, `WatermarkerJob`); an exception there would let `UploadSizeVariantsToS3` dispatch a second S3 upload. | Test with a broken file: upload succeeds, job history failure. Test with a history write that throws: the original is resized, the S3 uploads are dispatched once. | — | Feature 059 NFR-059-07 pattern |
| NFR-126-03 | One resize per photo at a time, and one writer of a photo's files at a time (FR-126-15). | Upload, Maintenance and command may dispatch the same photo; `Rotate` and the S3 upload write the same files. | `ShouldBeUnique` keyed on the photo id; the per-photo file lock of FR-126-15. | — | — |
| NFR-126-04 | Within the GD limits. | Decompression bombs | Originals above `gd_max_megapixels` are refused by the handler as today; the job logs and skips. | Resource limit configs (2026-12-01) | — |
| NFR-126-05 | Static analysis and style. | Repository quality gate | `make phpstan` (and `php8.4 vendor/bin/phpstan`), php-cs-fixer, `vp check` on changed paths, `vp run typecheck`. | — | AGENTS.md |

## UI / Interaction Mock-ups

Settings page, Image Processing (v8; generic config rows). While the first setting is off, the four below it are dimmed and locked; hovering one highlights "Resize the original image…":

```
┌ Image Processing ────────────────────────────────────────────── SE ┐
│ [ ] Keep Original image untouched.                                  │
│     ⚠ Only about auto-rotation. When "Resize the original image    │
│     at upload" is on, originals larger than its limits are          │
│     rewritten anyway.                                               │
│ [x] Resize the original image at upload when it exceeds the limits. │
│     ⚠ The full-size file is not kept and cannot be restored. ...   │
│   ↳ Maximum longest side of the original (px)        [ 3840 ]      │
│   ↳ Maximum shortest side of the original (px)       [ 2160 ]      │
│   ↳ [ ] Update the stored checksum after resizing.                  │
│   ↳ [ ] Allow resizing photos already in the library.               │
└─────────────────────────────────────────────────────────────────────┘
  (↳ rows dimmed and locked while the "Resize" row is off)
```

v8 Maintenance page card (Q-126-08 A), shown when the count is above 0:

```
┌ Resize originals ─────────────────────────┐
│ 1,284 originals exceed 3840 / 2160 px.    │
│ Each click queues up to 100 of them.      │
│ ⚠ The full-size files are not kept.      │
│                          [ Resize ]       │
└───────────────────────────────────────────┘
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-126-01 | Setting off: upload a 6000 × 4000 JPEG; no job dispatched, original unchanged. |
| S-126-02 | Setting on, long 3840 and short 2160: a 6000 × 4000 JPEG ends 3240 × 2160; a 4000 × 6000 one 2160 × 3240; the `ORIGINAL` row (same id) has the new path, width, height and file size; the old file is gone. |
| S-126-03 | Setting on: a 2000 × 1500 upload dispatches no job. |
| S-126-04 | Long 0, short 1000: 1500 × 6000 ends 1000 × 4000; 4000 × 800 is untouched. Both limits 0: nothing is resized. |
| S-126-05 | Recompute hash off: `checksum` and `original_checksum` unchanged. On: `checksum` is the resized file's SHA-1, `original_checksum` unchanged. |
| S-126-06 | Variants: a medium2x the new dimensions would not produce is deleted with its file; smaller variants, the placeholder and `RAW` stay. |
| S-126-07 | Video, PDF, GIF, RAW original, 360° photo: no job dispatched; a job forced on them skips. |
| S-126-08 | Symlinked original: skipped, the linked file is byte-identical afterwards. |
| S-126-09 | Save throws: old original and row unchanged, no new file left, job history failure, upload succeeded. |
| S-126-10 | Watermarked original: the old watermarked file is replaced by one made from the resized original. |
| S-126-11 | Maintenance `GET` counts only eligible originals above the limits; `POST` dispatches at most `maintenance_processing_limit`. |
| S-126-12 | Maintenance with "apply to existing" off, or auto-resize off: `GET` 0, `POST` dispatches nothing. Non-admin: 403. |
| S-126-13 | Command: a setting off exits 1; `--dry-run` lists without dispatching; `limit` honoured; a `limit` of 0 or below exits 1 and dispatches nothing. |
| S-126-14 | Live photo: the still image is resized, the video untouched. |
| S-126-15 | After a resize with recompute hash on, uploading the full-size file again is found as a duplicate (`original_checksum`). |
| S-126-16 | Metadata: Imagick keeps EXIF with orientation 1; GD with exiftool keeps it; GD without exiftool strips it and logs a warning. |
| S-126-17 | No SE licence: settings cannot be changed; with the keys forced on in the database, the pipe dispatches nothing, Maintenance returns 0, the command exits 1. |
| S-126-18 | Upload with `use-s3` and a resize due: `UploadSizeVariantsToS3` dispatches nothing; the job dispatches the S3 uploads of the remaining variants after it ends, none for the variants it deleted. |
| S-126-19 | `keep_original_untouched` on: the resize still runs. |
| S-126-20 | Configs: the four dependent keys carry `required_keys = auto_resize_original_enabled`, all five are `level` 1 and in `SE_FIELDS`. Checked by running the migration up and down on the SQLite test database (no migration test, owner rule). |
| S-126-21 | `features.v8` off: the five keys are not in `GET /api/v2/Settings`; with the keys forced on, an upload is not resized, Maintenance returns 0, the command exits 1. `features.v8` on with an SE licence: the keys are listed, the four dependent ones with `required_keys` = `auto_resize_original_enabled`. |
| S-126-22 | Animated PNG (`acTL` before the first `IDAT`) or animated WebP (`VP8X` animation flag): the job skips with `animated`, the file is byte-identical. A still PNG or WebP is resized. |
| S-126-23 | GD, PNG or WebP with transparency (alpha colour type, `tRNS`, WebP alpha flag): transparent pixels stay transparent in the resized original. An opaque PNG is written without an alpha channel, as before. |
| S-126-24 | A job history write that throws: the original is still resized, the S3 uploads of a deferred upload are dispatched once, and `handle()` does not throw. |
| S-126-25 | A symbolic-link, animated or failed original gets an `original_resize_skips` row (`symlink`, `animated`, `failed`); a resized original, a within-limits skip and a job whose setting was turned off add none. Maintenance `GET` leaves recorded photos out of the count; with `maintenance_processing_limit` 1 and the first oversized photo recorded, `POST` dispatches the next one; the command neither lists nor dispatches recorded photos. |
| S-126-26 | Sold original (an order item references the `ORIGINAL` row): a forced job skips `sold` without a record; Maintenance `GET` leaves it out of the count and `POST` does not dispatch it. |
| S-126-27 | File lock held by another writer: the resize skips `busy` without a record, the file unchanged; `Photo::rotate` answers 409 with the original unchanged; the S3 upload of a variant goes back to the queue, the variant still local. A photo changed before the resize took the lock is read again: an original now within the limits is skipped `within_limits`. The S3 upload of a deleted variant uploads nothing. |
| S-126-28 | Photo offered in the shop (a `purchasables` row for an album that contains it, or for the photo itself, active or inactive): the eligibility skips `purchasable`, so the upload pipe dispatches no resize and a forced job changes nothing, without a record; Maintenance `GET` leaves it out of the count and `POST` does not dispatch it; the command neither lists nor dispatches it. An offer on an album that does not contain the photo changes nothing. |
| S-126-29 | Another writer bypassed the photo's file lock during a resize (the `ORIGINAL` row replaced, or the photo's checksum changed): the resize skips `changed` without a record, the row and the checksum keep the other writer's values, its new file is deleted and the old file is not. A `Photo::rotate` on a photo that became 360° while it waited for the lock is refused, the photo unchanged. A queued S3 upload of a size variant deleted before the worker runs it records `skipped`. |

## Test Strategy
- **Job and resize action (Feature_v2):** the resize job on `tests/Samples` images with low limits (for example long 200, short 150): dimensions, file size, row id kept, old file deleted, checksums, skips, failure path, variant deletion, watermark, metadata (Imagick; GD with and without exiftool where the test environment allows), S3 dispatch flag with `Queue::fake()`.
- **Upload pipeline (Feature_v2):** uploads with the setting on and off on the sync queue, live photo, duplicate upload after a resize, SE and non-SE.
- **REST (Feature_v2):** `Maintenance::resizeOriginals` `GET`/`POST`, admin and non-admin, settings off, no licence, `features.v8` off. Settings listing with `features.v8` off and on (model: `Feature_v3/Frame/FrameOverlaySettingsTest`).
- **Artisan command:** dry-run, limit, settings off, no licence.
- **Configs:** no migration test (owner rule): the migration is run up and down on the SQLite test database, and the keys are exercised through the feature tests above.
- **Frontend (v8):** Maintenance card; `vp check` on changed paths, `vp run typecheck`.
- **Lang:** `LangTest` for the new keys in every locale.

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-126-01 | The five config keys of the Settings table, with `required_keys` and `level` 1. | migration, `ConfigManager`, `ConfigIntegrity` |
| DO-126-02 | `original_resize_skips`: one row per photo whose original the job could not resize (`photo_id` primary key, foreign key to `photos` deleted with the photo; `reason` `symlink`, `animated` or `failed`; `created_at`). No retry option: a row stays until the photo is deleted (Q-126-12 A). | migration, `ResizeOriginal\ResizeSkips`, `ResizeOriginalJob`, `OversizedOriginalsQuery` |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-126-01 | REST GET /api/v2/Maintenance::resizeOriginals | Number of eligible originals above the limits (int). | `MaintenanceRequest`, FR-126-08 |
| API-126-02 | REST POST /api/v2/Maintenance::resizeOriginals | Dispatch up to `maintenance_processing_limit` resize jobs (no content). | `MaintenanceRequest`, FR-126-08 |

### CLI Commands / Flags
| ID | Command | Behaviour |
|----|---------|-----------|
| CLI-126-01 | php artisan lychee:resize-originals {limit=100} {--dry-run} | Dispatch resize jobs for existing originals above the limits, or list them (FR-126-09). |

### Telemetry Events
| ID | Event name | Fields / Redaction rules |
|----|-----------|---------------------------|
| TE-126-01 | Job history row "Resize original of photo: <id>." | Status ready, started, success, failure. |
| TE-126-02 | `jobs` log channel lines for skips, metadata loss and failures | `photo_id`, reason. No file paths outside the storage. |

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-126-01 | v8 Maintenance card visible | Count above 0. |
| UI-126-02 | v8 Maintenance card hidden | Count 0 (also when a setting is off or without licence). |
| UI-126-03 | Dependent settings dimmed | `auto_resize_original_enabled` off (existing `required_keys` behaviour). |

## Telemetry & Observability
No new metrics. Job history rows and `jobs` log channel lines (TE-126-01, TE-126-02).

## Documentation Deliverables
- Roadmap row, knowledge-map entry for the job, the pipe and the Maintenance controller.
- [ADR-126-01](../../../6-decisions/ADR-126-01-post-upload-original-resize.md): post-upload job, any disk with the S3 uploads after the resize, row updated in place, variant pruning, checksum rule.
- [ADR-126-02](../../../6-decisions/ADR-126-02-record-unresizable-originals.md): originals the job could not resize are recorded in `original_resize_skips` and left out of the Maintenance count and batches.
- [ADR-126-03](../../../6-decisions/ADR-126-03-sold-originals-never-resized.md): an original an order item references, or a photo offered in the shop, is never resized.
- [ADR-126-04](../../../6-decisions/ADR-126-04-per-photo-file-lock.md): the resize, `Rotate` and the S3 upload share one lock per photo.
- Settings details texts and Maintenance card translations in every locale.

## Fixtures & Sample Data
Existing `tests/Samples` JPEG, PNG, GIF, video, PDF and RAW files; tests set low limits instead of adding large samples.

## Spec DSL

```
domain_objects:
  - id: DO-126-01
    name: auto_resize_original configs
    category: Image Processing
    level: 1
    v8_only: true
    fields:
      - { name: auto_resize_original_enabled, type: bool, default: false, required_keys: [] }
      - { name: auto_resize_original_max_long_edge, type: int, constraints: ">= 0", default: 3840, required_keys: [auto_resize_original_enabled] }
      - { name: auto_resize_original_max_short_edge, type: int, constraints: ">= 0", default: 2160, required_keys: [auto_resize_original_enabled] }
      - { name: auto_resize_original_update_checksum, type: bool, default: false, required_keys: [auto_resize_original_enabled] }
      - { name: auto_resize_original_existing_enabled, type: bool, default: false, required_keys: [auto_resize_original_enabled] }
  - id: DO-126-02
    name: original_resize_skips
    fields:
      - { name: photo_id, type: char(24), primary: true, foreign_key: photos.id, on_delete: cascade }
      - { name: reason, type: string, values: [symlink, animated, failed] }
      - { name: created_at, type: datetime }
routes:
  - id: API-126-01
    method: GET
    path: /api/v2/Maintenance::resizeOriginals
  - id: API-126-02
    method: POST
    path: /api/v2/Maintenance::resizeOriginals
cli_commands:
  - id: CLI-126-01
    command: php artisan lychee:resize-originals {limit=100} {--dry-run}
telemetry_events:
  - id: TE-126-01
    event: job_history "Resize original of photo"
  - id: TE-126-02
    event: jobs log channel skip/failure lines
ui_states:
  - id: UI-126-01
    description: v8 Maintenance card visible
  - id: UI-126-03
    description: dependent settings dimmed while auto-resize is off
```
