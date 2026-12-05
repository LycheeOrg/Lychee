# Open Questions – Feature 126

Open questions for [Feature 126](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-126-01~~ | 126 | High | Size variants made from the full-size image before the resize: delete those the resized original would not have produced, keep the rest (A); keep all (B); regenerate all from the resized original (C) | Resolved (A, owner 2026-12-04, spec FR-126-04, S-126-06, ADR-126-01) | 2026-12-04 | 2026-12-04 |
| ~~Q-126-02~~ | 126 | High | Metadata of the resized original: kept, orientation reset to 1 (Imagick natively, GD through exiftool when available, else stripped and logged) (A); stripped like size variants, ICC kept (B); resize skipped when metadata cannot be kept (C) | Resolved (A, owner 2026-12-04, spec FR-126-03, S-126-16) | 2026-12-04 | 2026-12-04 |
| ~~Q-126-03~~ | 126 | High | Originals imported as symbolic links (`import_via_symlink`): skipped (A); link replaced by a resized copy in Lychee storage (B); linked file resized in place (C) | Resolved (A, owner 2026-12-04, spec FR-126-02, S-126-08) | 2026-12-04 | 2026-12-04 |
| ~~Q-126-04~~ | 126 | Medium | `keep_original_untouched` (on by default, about auto-rotation): auto-resize ignores it (A); it blocks the resize (B) | Resolved (A + clear warning, owner 2026-12-04, spec FR-126-11, Settings) | 2026-12-04 | 2026-12-04 |
| ~~Q-126-05~~ | 126 | Medium | Which originals: still images the active handler re-encodes in their own format, except GIF and 360° photos (A); same but 360° photos included (B); JPEG only (C) | Resolved (A, owner 2026-12-04, spec FR-126-02, Non-Goals, S-126-07, S-126-14) | 2026-12-04 | 2026-12-04 |
| ~~Q-126-06~~ | 126 | High | "Recompute hash" on: update `checksum` only, `original_checksum` keeps the upload fingerprint (A); update both, as Feature 059 does (B) | Resolved (A, owner 2026-12-04, spec FR-126-06, S-126-05, S-126-15, ADR-126-01) | 2026-12-04 | 2026-12-04 |
| ~~Q-126-07~~ | 126 | High | Originals on S3: job works on any disk like `Rotate`, and at upload the original's S3 upload is chained after the resize (A); local disk only, S3 originals skipped (B) | Resolved (A, owner 2026-12-04, spec FR-126-01, FR-126-10, ADR-126-01) | 2026-12-04 | 2026-12-04 |
| ~~Q-126-08~~ | 126 | Medium | Setting "apply to existing": unlocks a Maintenance card (v8 and v7) and an artisan command, both run by the admin (A); existing photos processed automatically while on (B) | Resolved (A, Maintenance card v8 only, owner 2026-12-04, spec FR-126-08, FR-126-09, UI mock-up) | 2026-12-04 | 2026-12-04 |
| ~~Q-126-09~~ | 126 | Medium | Max width/height: fit-inside box, never upscaled, 0 = no limit on that axis, defaults 3840 × 3840 (A); same box, defaults 3840 × 2160 (B); long edge/short edge instead of width/height (C) | Resolved (C, owner 2026-12-04, spec Settings, FR-126-02, S-126-02, S-126-04; defaults and edge rule in Q-126-11) | 2026-12-04 | 2026-12-04 |
| ~~Q-126-10~~ | 126 | Medium | Edition: all five settings free, `level` 0 (A); Supporter Edition only, `level` 1 (B) | Resolved (B, owner 2026-12-04, spec Settings, FR-126-12, S-126-17) | 2026-12-04 | 2026-12-04 |
| ~~Q-126-11~~ | 126 | Medium | Long and short edge limits (Q-126-09 C): both apply together, 0 = no limit on that edge, defaults long 3840 and short 2160 (A); same rule, defaults long 3840 and short 0 (B); same rule, defaults long 0 and short 2160 (C) | Resolved (A, owner 2026-12-04, spec Settings, FR-126-02, S-126-02, S-126-04) | 2026-12-04 | 2026-12-04 |
| ~~Q-126-12~~ | 126 | High | Originals the job cannot resize (symlink, animated, GD size limit, unreadable) are picked again by every Maintenance and command batch: record them in a table that the selection leaves out (A); cursor by photo id in the cache (B); check the files before dispatching (C) | Resolved (A without `--retry-failed`, owner 2026-12-04, spec FR-126-02, FR-126-08, DO-126-02, S-126-25, ADR-126-02) | 2026-12-04 | 2026-12-04 |
| ~~Q-126-13~~ | 126 | High | Originals sold through the shop: never resize an original an order item references (A); also skip photos offered for sale with an ORIGINAL option (B); resize them anyway (C) | Resolved (A, owner 2026-12-04, spec FR-126-02, FR-126-08, S-126-26, ADR-126-03) | 2026-12-04 | 2026-12-04 |
| ~~Q-126-14~~ | 126 | Medium | Rotate or an S3 upload writing the same original during a resize: conditional writes in the resize commit and the S3 upload job (A); one lock per photo shared by the resize, Rotate and the S3 upload (B); conditional write in the resize commit only (C) | Resolved (B, owner 2026-12-04, spec FR-126-02, FR-126-15, NFR-126-03, S-126-27, ADR-126-04) | 2026-12-04 | 2026-12-04 |
| ~~Q-126-15~~ | 126 | High | A sale linked while its original is resized: never resize a photo offered in the shop, on the photo or on one of its albums (A); also count a paid ORIGINAL item not yet linked, and check again in the commit (B); take the photo's file lock when an order links the ORIGINAL (C) | Resolved (A, owner 2026-12-05, spec FR-126-02, FR-126-08, S-126-26, S-126-28, ADR-126-03) | 2026-12-05 | 2026-12-05 |
| ~~Q-126-16~~ | 126 | Medium | A writer that bypasses the photo's file lock (`Rotate` rewriting a same-checksum duplicate, a lock that expired) changes the original during a resize: the resize commit checks the rows it loaded and skips `changed` (A); `Rotate` also locks every duplicate it rewrites (B); leave it, duplicates are a Non-Goal (C) | Resolved (A, owner 2026-12-05, spec FR-126-02, FR-126-15, S-126-29, ADR-126-04) | 2026-12-05 | 2026-12-05 |

## Question Details

### ~~Q-126-01~~ — Size variants made from the full-size image

**Context.** The upload pipeline (`App\Actions\Photo\Create::handleStandalone()`) creates the size variants from the full-size source image (`CreateSizeVariants`, `SizeVariantDefaultFactory::createSizeVariantCond()`). A variant is created only when the image is larger than the variant's box (`SizeVariantDimensionHelpers::isLargeEnough()`): medium2x is 3840 × 2160 by default, medium 1920 × 1080. The resize job runs after the pipeline, so when it shrinks a 6000 × 4000 original to 2560 × 1707, the photo still has a medium2x of 3840 × 2560, larger than its original. A fresh upload of the 2560 px file would have no medium2x.

**Option A (recommended): delete the variants the resized original would not have produced, keep the others.**
- Idea: after the resize, apply the `isLargeEnough()` rule to the new dimensions. Variants that fail it are deleted with their files and watermarked copies. The others, made from the full-size image, stay.
- Pros: same set of variants as a fresh upload of the resized file. The kept variants were made from the better source. Cheap: no re-encoding.
- Cons: a photo can lose its medium2x (screens above 1920 px then load the original). Deleting files and rows adds a branch to test.

**Option B: keep every variant.**
- Pros: nothing to delete; the job only touches the original.
- Cons: a medium2x larger than the original, served to 2x screens instead of the smaller original. Inconsistent with photos uploaded already small.

**Option C: regenerate every variant from the resized original.**
- Pros: the variant set is exactly what a fresh upload gives.
- Cons: re-encodes all variants (CPU and time) for no visible gain; the variants are made from a lower-quality source. Watermarks and placeholders must be redone.

Owner selected A on 2026-12-04. Normative outcome: spec FR-126-04, S-126-06, ADR-126-01.

### ~~Q-126-02~~ — Metadata of the resized original

**Context.** `ImagickHandler::save()` strips all metadata except the ICC profile (`stripImage()`), as size variants should. `GdHandler` writes no metadata at all. Both handlers rotate the pixels from the EXIF orientation on load. The EXIF/IPTC/XMP values are already in the database (taken at upload), but a downloaded original is expected to carry them.

**Option A (recommended): keep the metadata, orientation reset to 1.**
- Idea: with Imagick, the save of the original keeps EXIF, IPTC, XMP and ICC, and sets the orientation to 1 (the pixels are already upright). With GD, exiftool copies the tags from the old file to the new one when `has_exiftool` is on (`-TagsFromFile`, orientation 1); without exiftool, the file is stripped and the job logs a warning.
- Pros: downloads of the original keep camera, date, GPS and copyright. Re-import of a downloaded original keeps its taken date.
- Cons: a `save()` option or a separate code path for originals. GD installs without exiftool still lose the metadata.

**Option B: strip, as size variants do (ICC kept).**
- Pros: reuses `save()` unchanged; smallest file.
- Cons: the original file loses camera, date, GPS and copyright data. Re-importing a downloaded original gives a photo without a taken date.

**Option C: resize only when the metadata can be kept.**
- Pros: never loses metadata.
- Cons: GD installs without exiftool never resize, silently or with a warning on every upload.

Owner selected A on 2026-12-04. Normative outcome: spec FR-126-03, S-126-16.

### ~~Q-126-03~~ — Originals imported as symbolic links

**Context.** With `import_via_symlink` (server import, `lychee:sync`), `PlacePhoto` makes the original a symbolic link to the user's own file outside Lychee storage. Writing through the link changes the user's file.

**Option A (recommended): skip symlinked originals.**
- Idea: the job checks the original's path; a link is skipped and logged.
- Pros: Lychee never writes outside its storage. Matches the meaning of a symlink import (the user keeps the files).
- Cons: the Maintenance count (Q-126-08) keeps counting those photos, because the database does not record links; the card shows a number it cannot reduce.

**Option B: replace the link with a resized copy in Lychee storage.**
- Pros: every photo shown by Lychee is within the limits; the user's file is untouched.
- Cons: uses more disk, not less (the user's file stays, plus a copy). Breaks the symlink import's promise that Lychee follows the user's files.

**Option C: resize the linked file in place.**
- Pros: the count goes to zero; disk space saved.
- Cons: rewrites files Lychee does not own, often a user's archive. Not reversible.

Owner selected A on 2026-12-04. Normative outcome: spec FR-126-02, S-126-08.

### ~~Q-126-04~~ — `keep_original_untouched`

**Context.** `keep_original_untouched` (default on, Image Processing) is about auto-rotation: when `auto_fix_orientation` rotates an upload, `ReplaceOriginalWithBackup` puts the un-rotated file back as the original. Its description says "Keep Original image untouched", which a resize contradicts.

**Option A (recommended): auto-resize ignores it.**
- Idea: the setting keeps its orientation-only meaning. Its details text gains one sentence: auto-resize, when enabled, still rewrites the original. The resized original is upright (orientation 1, Q-126-02).
- Pros: enabling auto-resize is enough; no second setting to find. The default (on) does not block the new feature.
- Cons: an admin who read "untouched" literally may be surprised; the details text must say it.

**Option B: it blocks the resize.**
- Pros: the word "untouched" stays literal.
- Cons: the default is on, so every install must turn off an unrelated orientation setting before auto-resize does anything. Needs a `required_keys` link and a warning in the settings.

Owner selected A on 2026-12-04, with a clear warning: the details texts of `keep_original_untouched` and `auto_resize_original_enabled` both say that auto-resize rewrites the original even when `keep_original_untouched` is on. Normative outcome: spec Settings, FR-126-11.

### ~~Q-126-05~~ — Which originals are resized

**Context.** Supported image types include JPEG, PNG, WebP, GIF, HEIC/HEIF, AVIF, JXL and TIFF (`FileExtensionService`). GD writes JPEG, PNG, WebP and GIF; Imagick writes most of them, HEIC/AVIF/JXL depending on its delegates. GIFs may be animated (one frame survives a resize). 360° photos (`photos.is_360`, Feature 082) are equirectangular panoramas, often 8000 px wide or more, shown as a sphere where the full width is visible detail. Videos, PDFs and RAW originals are not resizable images. When a RAW upload was converted, the RAW file is its own `RAW` size variant; the original is the converted image.

**Option A (recommended): still images the active handler can re-encode in their own format, except GIF and 360° photos.**
- Idea: the format is never changed (a PNG stays PNG; `size_variant_format` does not apply). Skipped: videos, PDFs, RAW originals, GIF, `is_360`, formats the handler cannot write. The `RAW` size variant is never touched. Live photos: the still image is resized, the video is not.
- Pros: no animation lost, panoramas keep their detail, no format surprise.
- Cons: a library of large 360° panoramas gains no space. The set depends on the handler (GD or Imagick and its delegates).

**Option B: as A, but 360° photos included.**
- Pros: more space saved; one rule for all still photos.
- Cons: a 12000 px panorama shrunk to 3840 px looks blurred in the sphere viewer.

**Option C: JPEG only.**
- Pros: simplest, the bulk of camera photos, both handlers write it well.
- Cons: large PNG, WebP or HEIC uploads (screenshots, phone photos) are never resized.

Owner selected A on 2026-12-04. Normative outcome: spec FR-126-02, Non-Goals, S-126-07, S-126-14.

### ~~Q-126-06~~ — Checksums when "recompute hash" is on

**Context.** A photo has `original_checksum` (the bytes uploaded, `SetOriginalChecksum`) and `checksum` (the file as placed, which differs after auto-rotation, `SetChecksum`; `Rotate` updates it). `FindDuplicate` matches an upload against both columns. Feature 059's `EmbedMetadataJob` updates both when `embed_metadata_update_checksum_enabled` is on. With the setting off (default), neither column changes: the stored checksum no longer matches the file.

**Option A (recommended): update `checksum` only.**
- Idea: `checksum` becomes the SHA-1 of the resized file, `original_checksum` stays the fingerprint of the upload.
- Pros: re-uploading the full-size file is still found as a duplicate (`original_checksum`), and re-uploading a downloaded resized original too (`checksum`). Same split as auto-rotation and `Rotate` today.
- Cons: differs from Feature 059, which updates both.

**Option B: update both, as Feature 059 does.**
- Pros: same behaviour as `embed_metadata_update_checksum_enabled`.
- Cons: re-uploading the full-size file is no longer found as a duplicate: it is imported again, then resized again.

Owner selected A on 2026-12-04. Normative outcome: spec FR-126-06, S-126-05, S-126-15, ADR-126-01.

### ~~Q-126-07~~ — Originals on S3

**Context.** With `use-s3` active, `UploadSizeVariantsToS3` dispatches one `UploadSizeVariantToS3Job` per variant at the end of the upload; each moves the local file to S3. On a queue with several workers, a resize job dispatched at the same time may read the local file while it is moved. `Rotate` already reads and writes the original on any disk (`getFile()`, `CreateSizeVariantFlags(disk: …)`). Feature 059's `EmbedMetadataJob` skips non-local files. Existing photos may already be on S3 (`lychee:s3_migrate`).

**Option A (recommended): any disk; at upload, the original's S3 upload is chained after the resize.**
- Idea: the job reads the original from its disk and writes the new file to the same disk, as `Rotate` does. At upload, when both auto-resize and S3 are on, the pipeline sends the resize and the original's S3 upload as one chain (`Bus::chain`), so they never run at the same time. Other variants upload as today.
- Pros: works for new and existing photos on every storage. No race.
- Cons: S3 originals are downloaded and uploaded again (traffic, cost). The upload pipe gets a branch for the chain.

**Option B: local disk only.**
- Idea: originals not on the local disk are skipped and logged, as in Feature 059. At upload with S3 on, the same chain as A runs, so new uploads are resized before leaving the disk.
- Pros: no S3 traffic; simpler job.
- Cons: libraries already on S3 cannot be resized; the Maintenance count keeps counting them unless the query excludes S3.

Owner selected A on 2026-12-04. Normative outcome: spec FR-126-01, FR-126-10, ADR-126-01.

### ~~Q-126-08~~ — Setting "apply to existing pictures"

**Context.** The owner's fifth setting is "apply to existing pictures", with "maintenance + command". Existing Maintenance cards (`MissingPalettes`, `GenSizeVariants`) count the work in `check` and dispatch up to `maintenance_processing_limit` jobs per click in `do`. Artisan commands such as `lychee:encode_placeholders {limit} {tm}` do the same from the CLI.

**Option A (recommended): the setting unlocks a Maintenance card and a command, run by the admin.**
- Idea: with auto-resize and this setting on, the Maintenance page (v8 and v7) shows a card with the number of originals larger than the limits and a button that dispatches up to `maintenance_processing_limit` resize jobs. `php artisan lychee:resize-originals {limit} {--dry-run}` does the same from the CLI. With either setting off, the card is hidden and the command exits with a message. Turning the setting on changes no file by itself.
- Pros: rewriting a whole library is a deliberate act, in batches the admin starts. Same pattern as the other Maintenance cards.
- Cons: large libraries need many clicks, or the command.

**Option B: existing photos processed automatically while the setting is on.**
- Idea: a scheduled task (or each upload) dispatches a batch of resize jobs for older photos until none is left.
- Pros: no admin action.
- Cons: rewrites the whole library without a confirmation; needs a scheduler, which the Docker image does not run. No Maintenance or command, contrary to the owner's wording.

Owner selected A on 2026-12-04, with the Maintenance card in v8 only (no v7 card). Normative outcome: spec FR-126-08, FR-126-09, UI mock-up.

### ~~Q-126-09~~ — Meaning and defaults of max width and max height

**Context.** Size variants use a fit-inside box: the image is scaled so both sides fit, aspect kept (`medium_max_width` 1920 × `medium_max_height` 1080), and `0` on one axis means "no limit" (`small_max_width` is 0). A landscape box (3840 × 2160) shrinks a portrait 4000 × 6000 photo to 1440 × 2160.

**Option A (recommended): fit-inside box, never upscaled, 0 = no limit on that axis, defaults 3840 × 3840.**
- Idea: an original is resized only when its width exceeds max width or its height exceeds max height. Both 0 means nothing is resized (the settings page warns). Defaults keep the long edge at 3840 px whatever the orientation.
- Pros: same rules as the size variant settings. Portrait and landscape photos are treated alike by default.
- Cons: a square box is not what "width" and "height" suggest at first; the details text must explain.

**Option B: same box, defaults 3840 × 2160 (UHD screen).**
- Pros: matches a 4K screen for landscape photos; same rules as A.
- Cons: portrait photos end at 2160 px tall, about a third of the pixels a landscape photo keeps.

**Option C: long edge / short edge instead of width / height.**
- Pros: orientation-independent by construction.
- Cons: the owner asked for width and height; differs from every other dimension setting in Lychee.

Owner selected C on 2026-12-04: the two limits are a maximum long edge and a maximum short edge. The combination rule and the defaults were not part of option C: logged as Q-126-11. Normative outcome: spec Settings, FR-126-02.

### ~~Q-126-10~~ — Edition

**Context.** Configs carry a `level`: 0 for everyone, 1 for the Supporter Edition (shown but locked otherwise). Feature 059's metadata embedding and the colour palette are level 0.

**Option A (recommended): all five settings at level 0.**
- Pros: storage savings help small self-hosted installs most, which are the least likely to have SE.
- Cons: none for the code; a product choice.

**Option B: Supporter Edition (level 1).**
- Pros: another SE incentive.
- Cons: the Maintenance card and command need the SE check too (`verify()->is_supporter()`), more branches to test.

Owner selected B on 2026-12-04. Owner follow-up (same day): every dependent setting declares its `required_keys`, so the settings page shows which setting needs which. Normative outcome: spec Settings, FR-126-12, S-126-17.

### ~~Q-126-11~~ — Long and short edge limits

**Context.** Q-126-09 C replaced max width and max height with a maximum long edge and a maximum short edge, so portrait and landscape photos follow the same limits. Option C fixed neither how the two limits combine nor their defaults. Below, "scaled to fit" means the factor is the smallest of `long_limit / long_side` and `short_limit / short_side` (a limit of 0 left out), capped at 1 (never upscaled). Example photos: a 6000 × 4000 camera photo (24 MP), a 4000 × 6000 portrait, a 12000 × 2000 panorama (not 360°; 360° photos are skipped, Q-126-05).

**Option A (recommended): both limits apply together, 0 = no limit on that edge, defaults long 3840 and short 2160.**
- Idea: an original is resized when its long side exceeds the long limit or its short side exceeds the short limit. The defaults are a UHD screen (3840 × 2160) in either orientation. Both limits 0: nothing is resized, and the settings text says so.
- Results: 6000 × 4000 → 3240 × 2160 (7 MP); portrait → 2160 × 3240; panorama → 3840 × 640.
- Pros: any photo fills a UHD screen in either orientation, no pixel beyond it. Same "0 = no limit" rule as the size variant settings.
- Cons: panoramas end very thin (the long limit wins). A 3:2 photo keeps less than its long edge suggests (3240, not 3840).

**Option B: same rule, defaults long 3840 and short 0 (long-edge cap only).**
- Results: 6000 × 4000 → 3840 × 2560 (9.8 MP); portrait → 2560 × 3840; panorama → 3840 × 640.
- Pros: the usual "long edge" convention of photo exports; more pixels kept for 3:2 photos.
- Cons: the short limit is unused by default; panoramas end very thin.

**Option C: same rule, defaults long 0 and short 2160 (short-edge cap only).**
- Results: 6000 × 4000 → 3240 × 2160; portrait → 2160 × 3240; panorama unchanged (short side 2000).
- Pros: panoramas keep their detail; normal photos are capped like A.
- Cons: very long images are never capped on length (a 30000 × 2000 scan stays as is). The long limit is unused by default.

Owner selected A on 2026-12-04. Normative outcome: spec Settings (defaults 3840 and 2160, "0 = no limit", both 0 resizes nothing), FR-126-02 (scale factor rule), S-126-02, S-126-04.

### ~~Q-126-12~~ — Originals the job cannot resize block the Maintenance batches

**Context.** The Maintenance batch (`POST Maintenance::resizeOriginals`) and `lychee:resize-originals` select the first `limit` oversized originals by photo id from the database (FR-126-08, FR-126-09). The job skips or fails some of them for reasons only the file shows: symbolic links (Q-126-03 A), animated PNG or WebP (S-126-22), originals above `gd_max_megapixels` on GD (NFR-126-04), unreadable files. The job writes only a job history row and a log line, which the selection does not read. The next batch selects the same originals again. If they fill the whole `limit`, every batch dispatches the same jobs and the originals after them are never reached. The Maintenance count keeps including them, so the card never goes away. Raised in the review of PR #5067.

**Option A (recommended): record the originals the job could not resize, and leave them out of the count and the batches.**
- Idea: a new table `original_resize_skips`, with `photo_id` as primary key (foreign key, deleted with the photo), `reason` and `created_at`. The job writes a row when the file decides the skip (symlink, animated) and when the resize fails. `OversizedOriginalsQuery` adds a `whereNotExists` on that table, so the count, the Maintenance batch and the command leave these originals out. `lychee:resize-originals --retry-failed` deletes the failure rows first, for failures that may pass later (S3 unreachable, `gd_max_megapixels` raised).
- Pros: batches always move forward. The count shows only what can still be resized, so the card hides when nothing is left. This also covers the backlog item "recording symlinked originals in the database".
- Cons: a migration and a new table. One more command option to test.

**Option B: keep a cursor, no schema change.**
- Idea: the Maintenance batch and the command start after the last photo id they dispatched (kept in the cache), and go back to the first photo once they reach the end.
- Pros: no migration. Batches move forward.
- Cons: the count still includes originals that will never be resized, so the card stays visible. Each full pass dispatches the skipped originals again. The cursor is lost when the cache is cleared.

**Option C: check the files before dispatching, no schema change.**
- Idea: before a photo counts toward `limit`, the batch checks its file for a symbolic link or an animation and passes over it. The query leaves out originals above `gd_max_megapixels` when GD is the handler.
- Pros: no migration. The common cases (symbolic links, animations, GD size limit) no longer stall a batch.
- Cons: unreadable files still come back in every batch, and the count still includes all of them. S3 originals need a header read per photo inside the HTTP request.

Owner selected A on 2026-12-04, without the `--retry-failed` option: a row stays until the photo is deleted. Normative outcome: spec FR-126-02, FR-126-08, DO-126-02, S-126-25, ADR-126-02.

### ~~Q-126-13~~ — Originals sold through the shop

**Context.** An order item links to the size variant it sells by `size_variant_id`. For an ORIGINAL product, the download reads that size variant's `short_path` (`OrderItem::getContentUrlAttribute()`). The resize updates the `ORIGINAL` row in place (same id) and deletes the old file, so a buyer who downloads after the resize gets the smaller file, and the full-size file is gone. Feature 112 already keeps every size variant an order item references when variants are deleted (`SizeVariant\Delete::orderItemOf()`). The resize changes the row in place, so it bypasses that guard. Photos can also be offered for sale with an ORIGINAL option (`PurchasableSizeVariantType::ORIGINAL`), on the photo or on an album that contains it, before anyone buys them. Raised in the second review of PR #5067.

**Option A (recommended): never resize an original that an order item references.**
- Idea: `Eligibility` skips with a new reason `sold`, and `OversizedOriginalsQuery` adds `NOT EXISTS` on `order_items.size_variant_id` with the same subquery as Feature 112 (`orderItemOf()`). Not recorded in `original_resize_skips`: the query already leaves these photos out.
- Pros: a file someone paid for never changes, the same rule as the Feature 112 delete guard. One subquery, no shop logic in the resize.
- Cons: a photo offered for sale but not sold yet is resized, so a later ORIGINAL sale delivers the resized file.

**Option B: also skip photos offered for sale with an ORIGINAL option.**
- Idea: as A, plus `NOT EXISTS` on an active `purchasables` row with an ORIGINAL price for the photo, or for an album that contains it.
- Pros: what the shop sells as the original stays the original, before and after a sale.
- Cons: a heavier query (purchasables on the photo and on its albums), so the resize depends on shop rules. Shop owners who want smaller originals can never get them for these photos.

**Option C: resize them anyway.**
- Idea: the settings warning tells shop owners that sold originals are resized too.
- Pros: no change.
- Cons: buyers can receive a file smaller than what they paid for, with no way back.

Owner selected A on 2026-12-04. Normative outcome: spec FR-126-02, FR-126-08, S-126-26, ADR-126-03.

### ~~Q-126-14~~ — Rotate or an S3 upload writing the same original during a resize

**Context.** Only resize jobs are serialized (`ShouldBeUnique` per photo). Two other writers can change the same original while a resize runs:
- `Rotate` deletes every size variant, the `ORIGINAL` row included, and creates new ones with a new checksum. A resize that commits afterwards updates a row that no longer exists, leaves its new file behind, and, with "Recompute hash" on, writes its checksum over the rotated one.
- `UploadSizeVariantToS3Job` copies the local file to S3 under the same path, deletes the local file, then sets `storage_disk` to S3. If the upload marks the row S3 after the resize committed, the row points to the resized local file but says S3. If the upload marked it first, the resize commit leaves `storage_disk` at S3 while writing a local file.

At upload the S3 upload already waits for the resize (ADR-126-01). These races need an existing photo resized from Maintenance or the command while it is rotated, or while its S3 upload or `lychee:s3_migrate` runs. Raised in the second review of PR #5067.

**Option A (recommended): conditional writes in the resize commit and the S3 upload job.**
- Idea: the resize commit updates the `ORIGINAL` row only where its id, `short_path` and `storage_disk` are still those it loaded, and the checksum only where it is unchanged. If the row changed, it deletes its new file and skips with a new reason `changed`, which is not recorded, so the next batch tries again with the current row. `UploadSizeVariantToS3Job` sets `storage_disk` only where `short_path` is still the path it copied; if not, it deletes its S3 copy.
- Pros: no locks and no waiting. The normal path is unchanged. Covers both writers.
- Cons: changes the S3 upload job, which belongs to another feature. A resize that loses the race has done its work for nothing.

**Option B: one lock per photo, shared by the resize commit, Rotate and the S3 upload job.**
- Idea: `Cache::lock('photo-files:<id>')` around each writer.
- Pros: one rule for every writer, easy to extend.
- Cons: three places to change. An S3 upload of a large file holds the lock for a long time, and the other writers wait or time out. Depends on a cache store with atomic locks.

**Option C: conditional write in the resize commit only.**
- Idea: the resize side of A. The S3 upload job is unchanged.
- Pros: no change outside Feature 126. Covers Rotate, and an S3 upload that finished before the commit.
- Cons: an S3 upload that finishes after the commit still marks the resized local file as S3.

Owner selected B on 2026-12-04. Normative outcome: spec FR-126-02, FR-126-15, NFR-126-03, S-126-27, ADR-126-04 (lock `photo_files:<photo id>`, 600 s expiry, 10 s wait).

### ~~Q-126-15~~ — A sale linked while its original is resized

**Context.** Q-126-13 A skips an original only once an order item references it by `size_variant_id`. `OrderCompletedListener::fullfillOrder()` writes that id when the order completes, without the photo's file lock. A sale linked after the eligibility check and before the resize commit points the buyer at the row that now holds the resized file, and the full-size file is deleted after the commit. A paid ORIGINAL item that has no `size_variant_id` yet is not seen either. Raised in the third review of PR #5067.

**Option A (owner): never resize a photo offered in the shop.**
- Idea: `Eligibility` skips with a new reason `purchasable` when a `purchasables` row exists for the photo itself, or for an album that contains it (`photo_album`), active or not. `OversizedOriginalsQuery` leaves these photos out with the same subquery. Not recorded in `original_resize_skips`: the photo becomes resizable again once it leaves the shop. The `sold` rule of Q-126-13 A stays, for originals sold from an album that is no longer in the shop.
- Pros: an original cannot be sold before or during its resize, because it is never resized while it can be bought. No shop code changes, no lock in the payment flow.
- Cons: uploads into a shop album keep their full size, so a shop library saves no space. A photo added to the shop during a resize (the offer, a purchase and its payment all within one resize) is not covered.

**Option B: count a paid ORIGINAL item not yet linked, and check again in the commit.**
- Idea: `sold` also matches a paid ORIGINAL order item for the photo without `size_variant_id`, and the check runs again in the commit transaction.
- Pros: photos offered for sale are still resized until someone buys them.
- Cons: a sale paid between the check and the commit still sees the resized file.

**Option C: take the photo's file lock when an order links the ORIGINAL.**
- Idea: `OrderCompletedListener` holds `PhotoFileLock` while it links an ORIGINAL item, and the resize checks `sold` again under the lock before its commit.
- Pros: closes the race completely.
- Cons: a busy lock throws `LockTimeoutException` while the payment completes.

Owner selected A on 2026-12-05 ("any photo in a purchasable album cannot be original resized"). An offer on the photo itself and an inactive offer count too (agent reading of "purchasable", reported to the owner on 2026-12-05). Normative outcome: spec FR-126-02, FR-126-08, S-126-26, S-126-28, ADR-126-03.

### ~~Q-126-16~~ — A writer that bypasses the photo's file lock

**Context.** Q-126-14 B serializes the writers of one photo's files with `photo_files:<photo id>`. Two writers can still change a photo's original while its resize holds that lock:
- `Rotate` rewrites every photo that has the rotated photo's old checksum (`Rotate::do()`, the duplicates loop): it deletes their size variants, the `ORIGINAL` row included, and sets their checksum. It holds the lock of the rotated photo only. Same-checksum duplicates are legacy data (a duplicate upload reuses the existing photo).
- Any writer, once the lock has expired (600 s) under a long resize.

The resize read the photo once, under the lock. Its commit then updates a row that is gone or detached, leaves its new file behind, and, with "Recompute hash" on, writes its checksum over the rotated one. Raised in the second and third reviews of PR #5067.

**Option A (recommended, owner): the resize commit checks the rows it loaded.**
- Idea: in the commit transaction, the resize reads the `ORIGINAL` row and the photo's checksum again with `lockForUpdate()`. If the row is gone, belongs to another photo, or has another `short_path` or `storage_disk`, or if the checksum changed, it writes nothing, deletes its new file and skips with a new reason `changed`. The skip is not recorded in `original_resize_skips`: the next batch tries again with the current rows.
- Pros: covers every writer that bypasses the lock, the expired lock included. No change to `Rotate`. The normal path costs two reads in the transaction.
- Cons: a resize that loses the race has done its work for nothing. When the other writer deletes the original file before the resize reads it, the resize fails and is recorded `failed` (legacy duplicates only).

**Option B: `Rotate` also locks every duplicate it rewrites.**
- Idea: `Rotate` finds the duplicates before it changes anything, takes their file locks in photo id order, reads them again, then rotates.
- Pros: the duplicates are never written under another writer's feet.
- Cons: changes `Rotate`, outside Feature 126, with a multi-lock and a deadlock rule. Does not cover an expired lock.

**Option C: leave it.**
- Idea: same-checksum duplicates are a Non-Goal of the spec.
- Pros: no change.
- Cons: a legacy duplicate rotated during a resize keeps a checksum that does not match its files, and an orphan file.

Owner selected A on 2026-12-05 ("Fix the missing parts", after the recommendation). Normative outcome: spec FR-126-02, FR-126-15, S-126-29, ADR-126-04 (amended).
