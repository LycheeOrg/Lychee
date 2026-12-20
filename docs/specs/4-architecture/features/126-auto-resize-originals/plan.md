# Feature Plan 126 – Auto-Resize Originals

_Linked specification:_ [spec.md](spec.md)  
_Tasks:_ [tasks.md](tasks.md)  
_Decision:_ [ADR-126-01](../../../6-decisions/ADR-126-01-post-upload-original-resize.md)  
_Status:_ Complete (analysis gate and drift gate passed 2026-12-04; #5067 merged 2026-12-05, owner closed the feature)  
_Last updated:_ 2026-12-05

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
An SE admin turns on one setting and every eligible new upload ends with an original that fits the long/short edge limits (default 3840 / 2160), its metadata kept, the variant set consistent with the smaller file, and the disk usage, album sizes and quota smaller. The same resize runs for existing photos from the v8 Maintenance page or `lychee:resize-originals`. A failed resize never loses a file and never fails an upload.

Success signals: the scenarios S-126-01 … 20 pass; `make phpstan` (and `php8.4 vendor/bin/phpstan`), php-cs-fixer, `vp check` on changed paths, `vp run typecheck` and `LangTest` are green.

## Scope Alignment
- **In scope:** FR-126-01 … 14, NFR-126-01 … 05: five SE, v8-only configs with `required_keys` and the `keep_original_untouched` warning; a resize action, a job and an upload pipe; metadata kept through the handler and exiftool; variant pruning, watermark and album sizes after a resize; S3 uploads after the resize; v8 Maintenance task; artisan command; translations in 24 locales.
- **Out of scope:** spec Non-Goals (videos, PDFs, RAW, GIF, 360°, format change, restore, symlinked originals, v7 card, automatic processing, per-user limits, browser-side resize, legacy shared files).

## Dependencies & Interfaces
- Upload pipeline: `App\Actions\Photo\Create` (`handleStandalone()`, `handlePhotoLivePartner()`), `StandaloneDTO`, `Contracts\PhotoCreate\PhotoDTO`, `Shared\UploadSizeVariantsToS3`, `Standalone\ReplaceOriginalWithBackup`, `Standalone\ApplyWatermark`.
- Images: `Contracts\Image\ImageHandlerInterface` (`load`, `cloneAndScale`, `save`, `getDimensions`), `Image\Handlers\ImageHandler`, `ImagickHandler::save()` (`stripImage()`), `GdHandler`, `Image\Files\TemporaryLocalFile`, `FlysystemFile`, `StreamStat`, `ImageDimension`, `SizeVariantDimensionHelpers` (`getMaxDimensions`, `isLargeEnough`, `isEnabledByConfiguration`).
- Naming: `AbstractSizeVariantNamingStrategy` / `SizeVariantGroupedWithRandomSuffixNamingStrategy`. `setPhoto($photo)` reuses the original's random middle path, so `createFile(ORIGINAL)` would return the current path; the resize uses `setPhoto(null)` then `setExtension(<original extension>)` to draw a fresh path (NFR-126-01).
- Metadata: `App\Metadata\Writer` (exiftool through `Process`, Feature 059), `ConfigManager::hasExiftool()`, config `exiftool_path`.
- Variants and files: `App\Actions\SizeVariant\Delete` (rows, files and watermarked files through `FileDeleterJob`), `Image\Watermarker::do()`, `Jobs\UploadSizeVariantToS3Job`, `Jobs\RecomputeAlbumSizeJob`, `Models\JobHistory`, `Enum\JobStatus`.
- Configs: `BaseConfigMigration`, `ConfigType::INT` (≥ 0), `required_keys`, `Http\Middleware\ConfigIntegrity::SE_FIELDS`, `Rules\ConfigKeyRequireSupportRule`, `Http\Controllers\Admin\SettingsController::V8_CONFIGS` (test model: `tests/Feature_v3/Frame/FrameOverlaySettingsTest.php`), `config('features.v8')`, `lang/*/all_settings.php`.
- Licence: `LycheeVerify\Contract\VerifyInterface::check()`; tests through `Tests\Traits\RequireSE` (`requireSe()`, `resetSe()`).
- Maintenance: `Http\Requests\Maintenance\MaintenanceRequest`, `Admin\Maintenance\*` (`check`/`do`), `routes/api_v2.php`, `resources/js/services/maintenance-service.ts`, `resources/js/v8/views/admin/Maintenance.vue`, `resources/js/v8/components/maintenance/*` (`MaintenanceMissingPalettes.vue` as the model), `lang/*/maintenance.php`, config `maintenance_processing_limit`.
- Test bases: `Tests\Feature_v2\Base\BaseApiWithDataTest` (Feature_v2 and ImageProcessing suites), `Tests\AbstractTestCase` (Unit). Samples: `night.jpg` (Canon EXIF), `png.png` (400 × 300), `webp.webp`, `gif.gif`, `photosphere.jpg`, `orientation-90.jpg`, `google_motion_photo.jpg`, `gaming.mp4`, `pdf.pdf`.
- Local tools (2026-12-04): GD and Imagick loaded, Imagick writes JPEG, PNG, WebP, HEIC, AVIF, TIFF (no JXL), `exiftool` at `/usr/bin/exiftool`.

## Assumptions & Risks
- **Sync queue in tests.** The upload runs the job inline, so upload tests assert the resized state directly. `Queue::fake()` / `Bus::fake()` cover the dispatch-only branches (S3, Maintenance, command).
- **S3 not testable end to end.** `UploadSizeVariantsToS3` is `@codeCoverageIgnore` today. FR-126-10 is tested on the dispatch list (`Bus::fake()`, `Features::active('use-s3')` forced), not on a bucket.
- **Imagick orientation.** `ImagickHandler` rotates pixels on load; keeping the EXIF profile without resetting the orientation would rotate the image twice. Mitigation: `save(..., keep_metadata: true)` sets orientation top-left, tested with `orientation-90.jpg` (S-126-16).
- **exiftool and ICC.** `-TagsFromFile … -all:all` does not copy the ICC profile; the copy names `-ICC_Profile` explicitly so GD output regains it.
- **Stale EXIF dimensions.** Imagick keeps the EXIF blob as is; the exiftool step rewrites `ExifImageWidth`/`ExifImageHeight`. Without exiftool they stay stale (documented in FR-126-03).
- **Format support differs by handler.** `ResizableFormats` (I2) lists JPEG, PNG and WebP always and HEIC, HEIF, AVIF, JXL only when Imagick is active and lists the format (TIFF is not a Lychee photo type). Maintenance counts only those, so photos a handler cannot write are never counted.
- **Symlinks are invisible to SQL.** Maintenance and the command count symlinked originals (Q-126-03 cons); the job skips them each time. Accepted.
- **Pre-existing failures.** About 9 date/bucket tests fail locally on a clean tree (CET); they are not part of the filtered classes here.
- **PHPStan version.** Local php 8.6 vs CI 8.4: run `php8.4 vendor/bin/phpstan` too.

## Implementation Drift Gate
After T-126-24, rerun every test class listed in tasks.md (one at a time, never concurrently), `make phpstan`, `php8.4 vendor/bin/phpstan`, php-cs-fixer on the changed PHP files, `vp check --fix` on the changed frontend paths and `vp run typecheck`. Record in this plan: a table FR/NFR → classes → tests, any divergence (logged in open-questions.md when medium or high), and lessons learned.

## Increment Map

1. **I1 – Settings and translations** (FR-126-11, FR-126-12, FR-126-13, FR-126-14, S-126-20, S-126-21)
   - _Steps:_ migration `2026_12_04_000001_add_auto_resize_original_configs.php` (`BaseConfigMigration`, five keys, `level` 1, `is_expert`, `required_keys`, orders 42–46 after the embed-metadata settings); a second migration extends the details of `keep_original_untouched` (down restores the old text). Add the five keys to `ConfigIntegrity::SE_FIELDS` and `SettingsController::V8_CONFIGS`, settings listing test first (`AutoResizeSettingsTest`). Descriptions and details in `lang/*/all_settings.php` (en written, other locales translated).
   - _Commands:_ migration up/down on the SQLite test DB, `php artisan test --filter=AutoResizeSettingsTest`, `php -l` on the lang files, `php artisan test --filter=LangTest`, `make phpstan`.
   - _Exit:_ keys present with the right level and dependencies; rollback clean.
2. **I2 – Pure helpers** (FR-126-02, FR-126-12, S-126-02, S-126-04, S-126-07)
   - _Steps (tests first):_ `App\Image\ResizeTarget::compute(ImageDimension $dim, int $long, int $short): ?ImageDimension` (null when nothing to do; factor min of the non-zero ratios, capped at 1, rounded, at least 1 px). `App\Image\ResizableFormats::mimeTypes(): list<string>`. `App\Actions\Photo\ResizeOriginal\Eligibility::check(Photo): ?ResizeSkipReason` (enum: not_photo, gif, is_360, raw, unsupported_format, no_original, symlink checked later in the action). `App\Actions\Photo\ResizeOriginal\ResizeSettings` record read once from `ConfigManager`, the licence and `features.v8` (`isActive()`, `existingAllowed()`, `long`, `short`, `updateChecksum`).
   - _Commands:_ `php artisan test --filter=ResizeTargetTest`, `--filter=ResizeEligibilityTest`, `make phpstan`.
3. **I3 – Handler save keeps metadata** (FR-126-03, S-126-16)
   - _Steps (tests first):_ `ImageHandlerInterface::save(MediaFile $file, bool $collect_statistics = false, bool $keep_metadata = false)`; `ImageHandler` forwards it; `ImagickHandler` skips `stripImage()` when `keep_metadata` (the orientation is already top-left after the load's auto-rotation); both handlers skip the lossless optimisation then, as it strips metadata; `GdHandler` writes no metadata anyway. Default behaviour unchanged.
   - _Commands:_ `php artisan test --filter=KeepMetadataSaveTest`, existing `--filter=PhotosAddHandlerImagickTest`, `--filter=PhotosAddHandlerGDTest`, `--filter=WatermarkerTest`, `make phpstan`.
4. **I4 – exiftool tag copy** (FR-126-03, S-126-16)
   - _Steps (tests first):_ `App\Metadata\TagCopier::copy(NativeLocalFile $from, NativeLocalFile $to, ImageDimension $dim, string $exiftool_path): void` running `exiftool -api IgnoreGroups=JSON -overwrite_original -TagsFromFile <from> -all:all -ICC_Profile -Orientation#=1 -ExifImageWidth=<w> -ExifImageHeight=<h> <to>`; throws `ExternalComponentFailedException` on a non-zero exit, as `Writer`. Unit test of the arguments with `Process::fake()`, one real run on `night.jpg` (skipped when exiftool is missing).
   - _Commands:_ `php artisan test --filter=TagCopierTest`, `make phpstan`.
5. **I5a – Resize action: file and row** (FR-126-02, FR-126-06, NFR-126-01, S-126-02, S-126-04, S-126-05, S-126-08, S-126-09)
   - _Steps (tests first):_ `App\Actions\Photo\ResizeOriginal\ResizeOriginal::do(Photo): ResizeOutcome` (enum resized / skipped + reason / failed). Eligibility, target, symlink check (local disk, `is_link`), local working copy (`TemporaryLocalFile` when the disk is not local), load, `cloneAndScale`, save to a temporary file with `keep_metadata`, new target file from a fresh naming path on the original's disk, stream with `StreamStat`, transaction (same `ORIGINAL` row: `short_path`, `width`, `height`, `filesize`; `checksum` when the setting is on), old file deleted after the commit, new file deleted on failure.
   - _Commands:_ `php artisan test --filter=ResizeOriginalTest`, `make phpstan`.
6. **I5b – Resize action: metadata step** (FR-126-03, S-126-16)
   - _Steps (tests first):_ after the save: exiftool available → `TagCopier` (both handlers); not available and GD → warning on the `jobs` channel. Tests: Imagick keeps `Make`/`Model` and orientation 1 on `orientation-90.jpg`; GD with exiftool keeps them; GD without exiftool (config `has_exiftool` 0) strips and logs.
   - _Commands:_ `php artisan test --filter=ResizeOriginalMetadataTest`, `make phpstan`.
7. **I6 – After the resize: variants, watermark, album sizes** (FR-126-04, FR-126-05, FR-126-07, S-126-06, S-126-10)
   - _Steps (tests first):_ prune generated variants that `isLargeEnough()` rejects for the new dimensions through `SizeVariant\Delete` (placeholder and RAW untouched); watermark: delete the old watermarked original file, `Watermarker::do()` on the new original when enabled and possible; dispatch `RecomputeAlbumSizeJob` for each album of the photo.
   - _Commands:_ `php artisan test --filter=ResizeOriginalVariantsTest`, `--filter=ResizeOriginalWatermarkTest`, `make phpstan`.
8. **I7 – Job** (FR-126-02, FR-126-10, NFR-126-02, NFR-126-03, S-126-09, S-126-18)
   - _Steps (tests first):_ `App\Jobs\ResizeOriginalJob` (`ShouldQueue`, `ShouldBeUnique`, `uniqueId` = `resize-original:<photo id>`, constructor `Photo $photo, bool $then_upload_to_s3 = false`): quick exit when the setting is off, `JobHistory` row, `ResizeOriginal::do()` inside a top-level try/catch, `finally` dispatches `UploadSizeVariantToS3Job` for the remaining local non-placeholder variants when `then_upload_to_s3`.
   - _Commands:_ `php artisan test --filter=ResizeOriginalJobTest`, `make phpstan`.
9. **I8 – Upload pipe** (FR-126-01, FR-126-10, FR-126-11, FR-126-12, S-126-01, S-126-02, S-126-03, S-126-07, S-126-14, S-126-15, S-126-17, S-126-18, S-126-19)
   - _Steps (tests first):_ `Standalone\DispatchResizeOriginal` after `ReplaceOriginalWithBackup` in both pipelines; `StandaloneDTO::$s3_upload_deferred`, read by `UploadSizeVariantsToS3` (`instanceof StandaloneDTO`: only the standalone and photo-live-partner pipelines run that pipe, both on a `StandaloneDTO`). Upload tests on the sync queue with low limits.
   - _Commands:_ `php artisan test --filter=PhotoAutoResizeTest`, existing `--filter=PhotoAddTest`, `make phpstan`.
10. **I9 – Maintenance endpoint** (FR-126-08, FR-126-12, S-126-11, S-126-12, S-126-17)
    - _Steps (tests first):_ `App\Actions\Photo\ResizeOriginal\OversizedOriginalsQuery` (eligible MIME types, not `is_360`, `ORIGINAL` above a non-zero limit with portable `CASE`), `Admin\Maintenance\ResizeOriginals` (`check`, `do`), two routes.
    - _Commands:_ `php artisan test --filter=ResizeOriginalsTest` (Feature_v2/Maintenance), `make phpstan`.
11. **I10 – Artisan command** (FR-126-09, FR-126-12, S-126-13, S-126-17)
    - _Steps (tests first):_ `App\Console\Commands\ImageProcessing\ResizeOriginals` (`lychee:resize-originals {limit=100} {--dry-run}`) on `OversizedOriginalsQuery`.
    - _Commands:_ `php artisan test --filter=ResizeOriginalsCommandTest`, `make phpstan`.
12. **I11 – v8 Maintenance card** (FR-126-08, UI-126-01, UI-126-02)
    - _Steps:_ `maintenance-service.ts` (`resizeOriginalsCheck`, `resizeOriginalsDo`), `MaintenanceResizeOriginals.vue` (model: `MaintenanceMissingPalettes.vue`), registered in `v8/views/admin/Maintenance.vue`; `maintenance.resize-originals.*` in `lang/*/maintenance.php`.
    - _Commands:_ `vp check --fix <changed paths>`, `vp run typecheck`, `php artisan test --filter=LangTest`.
13. **I12 – Docs and drift gate**
    - _Steps:_ knowledge map (pipe, job, action, query, Maintenance controller, command, handler `keep_metadata`), roadmap, drift gate report below, `_current-session.md`.
14. **I13 – PR #5067 review fixes** (FR-126-02, FR-126-08, FR-126-09, NFR-126-02, S-126-13, S-126-22 … 24)
    - _Steps (tests first):_ `App\Image\ImageHeader` (PNG chunk walk and WebP header, no decoding) and `ResizeSkipReason::ANIMATED`; GD `cloneAndScale()` keeps alpha when the header declares it; `lychee:resize-originals` refuses a `limit` below 1; quiet job history writes and a catch-all in `ResizeOriginalJob::handle()`; optional chaining in the card's error toasts; test hardening. Q-126-12 A without a retry option (T-126-31 … 34): migration `create_original_resize_skips_table`, `ResizeSkips` and `OriginalResizeSkipReason`, the job records symbolic-link, animated and failed originals, `OversizedOriginalsQuery` leaves them out (ADR-126-02).
    - _Commands:_ the classes listed in tasks T-126-25 … 30, one at a time on `php8.4`, `make phpstan`, php-cs-fixer on changed PHP files (never lang files), `vp check --fix` on the card, `vp run typecheck`.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-126-01 | I8 / T-126-17 | `PhotoAutoResizeTest` |
| S-126-02 | I2, I5a, I8 / T-126-03, T-126-09, T-126-17 | `ResizeTargetTest`, `ResizeOriginalTest`, `PhotoAutoResizeTest` |
| S-126-03 | I8 / T-126-17 | |
| S-126-04 | I2 / T-126-03 | pure helper |
| S-126-05 | I5a / T-126-09 | |
| S-126-06 | I6 / T-126-13 | `ResizeOriginalVariantsTest` |
| S-126-07 | I2, I8 / T-126-04, T-126-17 | |
| S-126-08 | I5a / T-126-09 | symlink created in the test |
| S-126-09 | I5a, I7 / T-126-09, T-126-15 | corrupt original |
| S-126-10 | I6 / T-126-13 | `ResizeOriginalWatermarkTest` |
| S-126-11 | I9 / T-126-19 | |
| S-126-12 | I9 / T-126-19 | |
| S-126-13 | I10 / T-126-21 | |
| S-126-14 | I8 / T-126-17 | `google_motion_photo.jpg` |
| S-126-15 | I8 / T-126-17 | |
| S-126-16 | I3, I4, I5b / T-126-05, T-126-07, T-126-11 | |
| S-126-17 | I2, I8, I9, I10 / T-126-04, T-126-17, T-126-19, T-126-21 | `resetSe()` |
| S-126-18 | I7, I8 / T-126-15, T-126-17 | `Bus::fake()` |
| S-126-19 | I8 / T-126-17 | |
| S-126-20 | I1 / T-126-01 | migration up/down, no test |
| S-126-21 | I1, I2, I8, I9, I10 / T-126-01, T-126-04, T-126-17, T-126-19, T-126-21 | `AutoResizeSettingsTest`, `Config::set('features.v8', false)` |
| S-126-22 | I13 / T-126-25 | `ImageHeaderTest`, `ResizeOriginalTest::testAnimatedPngIsSkipped` (APNG made by inserting `acTL`) |
| S-126-23 | I13 / T-126-26 | `ResizeOriginalTest` (GD), `GdHandlerAlphaTest` |
| S-126-24 | I13 / T-126-28 | `ResizeOriginalJobTest::testHistoryWriteFailureDoesNotStopTheResize` |
| S-126-25 | I13 / T-126-31 … 33 | `ResizeSkipsTest`, `ResizeOriginalJobTest`, `ResizeOriginalsTest`, `ResizeOriginalsCommandTest` |
| S-126-26 | I14 / T-126-38 | `ResizeEligibilityTest`, `ResizeSkipsTest`, `ResizeOriginalsTest` |
| S-126-27 | I14 / T-126-39, T-126-40 | `ResizeOriginalTest`, `PhotoRotateTest`, `UploadSizeVariantToS3JobTest` (lock bound with a 0 s wait) |
| S-126-28 | T-126-43, T-126-44 | `ResizeEligibilityTest`, `ResizeOriginalsTest`, `ResizeOriginalsCommandTest`, `PhotoAutoResizeTest` |
| S-126-29 | I15 / T-126-46 … 49 | `ResizeOriginalTest` (an `Eligibility` that changes the rows after its check), `ResizeSkipsTest`, `Photo360RotateTest` (a `PhotoFileLock` that sets `is_360` before the callback), `UploadSizeVariantToS3JobTest` (serialize, delete, restore) |

## Analysis Gate
Run 2026-12-04 by the agent, before implementation.

1. Specification completeness: ✅ goals, FR-126-01 … 13, NFR-126-01 … 05 populated; Q-126-01 … 11 folded into normative sections; ASCII mock-ups for settings and the v8 card.
2. Open questions: ✅ none open (Q-126-01 … 11 resolved). ✅ ADR-126-01 covers the architecturally significant answers (Q-126-01, 06, 07) and is linked from spec and open-questions.
3. Plan alignment: ✅ plan links spec, tasks and ADR; success criteria use the spec's wording.
4. Tasks coverage: ✅ every FR maps to a task (FR-126-01 T-126-17/18, 02 T-126-03/04/09/10, 03 T-126-05 … 12, 04, 05 and 07 T-126-13/14, 06 T-126-09/10, 08 T-126-19/20/23, 09 T-126-21/22, 10 T-126-15 … 18, 11 T-126-01/17, 12 T-126-01/04/17/19/21, 13 T-126-01, 14 T-126-01/04/17/19/21; NFR-126-01 T-126-09, 02 and 03 T-126-15, 04 T-126-09, 05 every task). ✅ tests precede code in each increment; increments planned at ≤ 90 min. ✅ success, validation and failure branches listed per task.
5. Working agreements: ✅ no new dependency; no migration test (owner rule); branching kept in small helpers (`ResizeTarget`, `Eligibility`, `ResizeSettings`, `ResizeOutcome`). ✅ ADR-126-01 reviewed; Feature 059 (`EmbedMetadataJob`) and Feature 119 (Maintenance pattern) used as references.
6. Tooling: ✅ commands listed per increment and in tasks.md.

Result: passed, no findings.

Re-run 2026-12-04 after the owner made the feature v8 only (FR-126-14, S-126-21): mapped to T-126-01, 04, 17, 19, 21; same convention as the other v8-only features. Passed.

## Implementation Drift Gate Report
Run 2026-12-04 by the agent after T-126-01 … 23 (owner: "implement, commit after every increment").

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-126-01 | `Pipes\Standalone\DispatchResizeOriginal`, `Create` (both pipelines) | `PhotoAutoResizeTest` |
| FR-126-02 | `ResizeOriginal\ResizeOriginal`, `Image\ResizeTarget`, `ResizeOriginal\Eligibility`, `Image\ResizableFormats` | `ResizeTargetTest`, `ResizeEligibilityTest`, `ResizeOriginalTest` |
| FR-126-03 | `ImageHandlerInterface::save(keep_metadata)`, `ImagickHandler`, `GdHandler`, `Metadata\TagCopier`, `ResizeOriginal::copyMetadata()` | `KeepMetadataSaveTest`, `TagCopierTest`, `ResizeOriginalMetadataTest` |
| FR-126-04 | `ResizeOriginal::pruneVariants()` | `ResizeOriginalVariantsTest` |
| FR-126-05 | `ResizeOriginal::rewatermark()` | `ResizeOriginalWatermarkTest` |
| FR-126-06 | `ResizeOriginal::commit()` | `ResizeOriginalTest`, `PhotoAutoResizeTest` (duplicate) |
| FR-126-07 | `PhotoSaved` after the resize | `ResizeOriginalVariantsTest` (album sizes) |
| FR-126-08 | `Admin\Maintenance\ResizeOriginals`, `ResizeOriginal\OversizedOriginalsQuery`, routes, `MaintenanceResizeOriginals.vue` | `ResizeOriginalsTest`; card: `vp check`, typecheck (no browser check yet) |
| FR-126-09 | `Console\Commands\ImageProcessing\ResizeOriginals` | `ResizeOriginalsCommandTest` |
| FR-126-10 | `ResizeOriginal` (disk-agnostic), `ResizeOriginalJob::dispatchS3Uploads()`, `StandaloneDTO::$s3_upload_deferred`, `UploadSizeVariantsToS3` | `ResizeOriginalJobTest`, `PhotoAutoResizeTest` (dispatch lists only, no real bucket) |
| FR-126-11 | migration `2026_12_04_000002`, lang `all_settings` | `PhotoAutoResizeTest::testKeepOriginalUntouchedDoesNotBlock` |
| FR-126-12 | `ResizeSettings`, `ConfigIntegrity::SE_FIELDS` | `ResizeEligibilityTest`, `AutoResizeSettingsTest`, upload/Maintenance/command tests |
| FR-126-13 | migration `2026_12_04_000001` (`required_keys`) | `AutoResizeSettingsTest`; migration run up/down |
| FR-126-14 | `SettingsController::V8_CONFIGS`, `ResizeSettings` | `AutoResizeSettingsTest`, upload/Maintenance/command tests |
| NFR-126-01 | `ResizeOriginal` (fresh path, commit, then delete) | `ResizeOriginalTest::testCorruptOriginalFailsAndKeepsEverything` |
| NFR-126-02, 03 | `ResizeOriginalJob` (try/finally, `ShouldBeUnique`) | `ResizeOriginalJobTest` |
| NFR-126-04 | handler limits unchanged; failure path of the action | `ResizeOriginalTest` (failure path) |
| NFR-126-05 | — | `make phpstan`, `php8.4 vendor/bin/phpstan`, php-cs-fixer, `vp check`, typecheck |

Divergences and adjustments (low impact, fixed in the docs):
- Settings order 42–46 after the embed-metadata settings, not right after `keep_original_untouched` (three free slots only).
- FR-126-02: resized originals skip the lossless optimiser (it strips metadata).
- FR-126-07 goes through `PhotoSaved`, which also clears the listing caches holding the old size and URL.
- S3 hand-over flag read with `instanceof StandaloneDTO` instead of a new `PhotoDTO` method (only those pipelines run the S3 pipe).
- T-126-21: the command test was written together with the command and not seen red first.
- T-126-22: a PHPStan finding slipped into commit 28c2839a9 (the command chain did not stop on it); fixed in a1119082c.

Not covered by automated tests: a real S3 bucket, and the v8 card in a browser (owner check).

Results (one class at a time): AutoResizeSettingsTest 3, FrameOverlaySettingsTest 18, LangTest 2, ResizeTargetTest 12, ResizeEligibilityTest 17, KeepMetadataSaveTest 5, TagCopierTest 4, WriterTest 7, ResizeOriginalTest 7, ResizeOriginalMetadataTest 5, ResizeOriginalVariantsTest 4, ResizeOriginalWatermarkTest 2, ResizeOriginalJobTest 8, PhotoAutoResizeTest 14, PhotoAddTest 10, PhotoUploadWithWatermarkTest 4, PhotoRotateTest 4, ResizeOriginalsTest 9, ResizeOriginalsCommandTest 8, MissingPalettesTest 3, EmbedMetadataJobTest 12, PhotosAddHandlerImagickTest 40 (5 skipped), PhotosAddHandlerGDTest 34 (5 skipped), WatermarkerTest 39 (5 skipped): all passed; the skips are pre-existing (no JXL coder locally). `make phpstan` and `php8.4 vendor/bin/phpstan` clean; php-cs-fixer clean; `vp check` (changed paths) and `vp run typecheck` pass; migrations run up, down and up on the SQLite test database.

Lessons:
- `requireSe()` must run before the first request of a test that later needs the licence (`ResolveVerify` scopes `VerifyInterface`).
- Tests that mock the `Log` facade break when new listeners log; spy instead.
- A model loaded from `$photo->size_variants` is updated in place by the action: tests copy it before comparing.

## Review Fixes – PR #5067 (2026-12-04)
Prompt: "See comments https://github.com/LycheeOrg/Lychee/pull/5067" (CodeRabbit review of f37e1ff66: 5 major, 2 minor, 3 nitpicks). Comments read with `gh api repos/LycheeOrg/Lychee/pulls/5067/comments` and `…/reviews`.

| Finding | Outcome |
|---------|---------|
| GD drops PNG/WebP transparency | Fixed (T-126-26). Alpha kept only when the header declares it, so opaque PNGs stay RGB; thumbnails (`cloneAndCrop`) unchanged. Also benefits GD medium variants and watermark scaling of transparent sources. |
| Animated WebP/APNG lose frames | Fixed by skipping them (T-126-25), as Q-126-05 A limits the resize to still images. |
| Skipped originals stall the command batch | Fixed (T-126-31 … 33): Q-126-12 A without `--retry-failed`, ADR-126-02. |
| Negative `limit` removes the bound | Fixed (T-126-27); `0` and non-integers refused too. |
| Skipped symlinks stall the Maintenance batch | Fixed with the same table. |
| History write failure escapes `handle()` | Fixed (T-126-28). |
| Card spinner stuck on network errors | Fixed (T-126-29). |
| `ResizeTarget` boundary and negative cases | Added (T-126-30). The review expected 3840 × 2160 for 3841 × 2161; the short limit binds, so the pinned result is 3839 × 2160. Green on first run: no code change. |
| exiftool prerequisite too broad | Fixed (T-126-30): checked per test; the GD-without-exiftool test sets `has_exiftool` 0 before its upload. |
| Checksum tests may pass on a no-op | Fixed (T-126-30): `RESIZED` asserted first. |

Red before green: `ImageHeaderTest` (class missing), `ResizeOriginalTest` (animated, GD transparency), `GdHandlerAlphaTest` (4 failed against the old `GdHandler`), `ResizeOriginalsCommandTest` (3), `ResizeOriginalJobTest` (1, also red against the old job).

Q-126-12 (owner: "A but only the table part, not the --retry-failed"): tests first (`ResizeSkipsTest` failed on the missing class, the job, Maintenance and command tests on the missing table and rows), then the migration, run with `php artisan migrate` on the dev database (no migration test, owner rule), `down()` then `up()` once through a bootstrap script, schema checked with `php artisan db:table original_resize_skips` (char(24) primary key, foreign key cascading on delete).

Not done: the settings help text in the 21 other locales still lists GIFs without animated PNG and WebP (English updated).

## Second Review – PR #5067 (2026-12-04)
Prompt: the review link `pullrequestreview-6196603522` (CodeRabbit on 4495d163b: 2 major, 4 minor), read with `gh api …/reviews/6196603522/comments`.

| Finding | Outcome |
|---------|---------|
| Resize overwrites a sold ORIGINAL | Fixed (T-126-38): Q-126-13 A, ADR-126-03. |
| Resize and S3 upload overlap | Fixed (T-126-39, T-126-40): Q-126-14 B, per-photo file lock, ADR-126-04. |
| TIFF missing from `ResizableFormats` | Not a code change: TIFF is not a Lychee photo type; plan and tasks corrected (T-126-37). |
| Rotation during a resize leaves a stale checksum | Fixed by the same lock: Rotate holds it and reads the photo again. |
| Unavailable disk leaves no skip record | Fixed (T-126-35), red first. |
| Dispatch error stops the command | Fixed (T-126-36), red first; FR-126-09 already required it. |

Owner answers "A B": Q-126-13 A, Q-126-14 B. Tests first for T-126-38 (eligibility, skip records, Maintenance) and T-126-39 (resize busy and reload, rotate 409, S3 upload put back and deleted variant), all red, then green. PHPStan flagged a catch of `ModelNotFoundException` around `refresh()` as dead (Laravel does not declare it): replaced by an existence check that also skips photos in the trash. CI then failed `OptimizeDbTest` and `OptimizeTablesTest` (59 tables on MySQL): counts bumped (T-126-42).

Not done: `EmbedMetadataJob` (Feature 059) also rewrites originals but does not take the lock (ADR-126-04).

## Third Review – PR #5067 (2026-12-05)
Prompt: "check comments" on PR #5067. CodeRabbit review 6197445279 on f2e74c3da (3 major, 3 minor); CodeRabbit resolved 5 earlier threads on the owner's request. Threads read with `gh api …/pulls/5067/comments` and their state with the `reviewThreads` GraphQL query.

| Finding | Outcome |
|---------|---------|
| Resizing can replace an original while its sale is being linked | Fixed (T-126-43, T-126-44): owner decision Q-126-15 A, photos offered in the shop are never resized; ADR-126-03 amended. |
| Photo lock can expire while its callback runs | Thread resolved by the owner, no lock renewal. The resize commit no longer overwrites a writer that took an expired lock (Q-126-16 A, T-126-47). |
| Rotating a duplicate changes a photo under another photo's lock | Fixed (T-126-46, T-126-47): owner decision Q-126-16 A, the resize commit checks the rows it loaded and skips `changed`; ADR-126-04 amended. `Rotate` unchanged. |
| `is_360` not checked again after the refresh | Fixed (T-126-48): the check moved from `PhotoController::rotate()` into the `Rotate` constructor, which runs on the photo read under the lock. |
| S3 upload: pruned variant fails on deserialization | Fixed (T-126-49): the job keeps the variant id, photo id and path, not the model. |
| S3 upload: lock-timeout retry needs `--tries` | Thread resolved by the owner, no code change. |

Owner: "any photo in a purchasable album cannot be original resized". A photo-level offer and an inactive offer count too: agent reading, reported to the owner. Tests first (eligibility, skip records, Maintenance, command, upload), red on the missing enum case and on the count; the upload test red against the previous `Eligibility`, then all green. The local `storage/logs/daily-2026-12-05.log` was owned by `www-data` and not writable by the test user (507 and `UnexpectedValueException` in tests that log); renamed to `*.www-data-owned`, as earlier days were.

Remaining findings (owner: "Fix the missing parts", after the recommendation for the duplicates): Q-126-16 logged, resolved A, folded into FR-126-02, FR-126-15, S-126-29 and ADR-126-04 before the code. Tests first, all red: `ResizeSkipsTest` (missing `CHANGED`), `ResizeOriginalTest` (both resizes returned `resized` over the other writer), `Photo360RotateTest` (the rotation went on with the flag set during the wait), `UploadSizeVariantToS3JobTest` (`ModelNotFoundException` when the job was restored). Then green, with `ResizeOriginalJobTest`, `ResizeOriginalVariantsTest`, `ResizeOriginalWatermarkTest`, `PhotoRotateTest`, `MoveToS3Test`, `PhotoAutoResizeTest`, php-cs-fixer on the changed PHP files, `make phpstan` and `php8.4 vendor/bin/phpstan`. The other writer is simulated by an `Eligibility` that changes the rows after its check, the edit during the lock wait by a `PhotoFileLock` that sets `is_360` before the callback.

## Security Fix – CVE-2026-151084 (2026-12-17)
Prompt: the owner asked whether the ExifTool RCE fixed in Immich v3.4.3 affects Lychee, then: "Add -api IgnoreGroups=JSON to TagCopier", "Ship ExifTool 13.68 or newer in both images", "add a Diagnostics warning when exiftool -ver is between 13.20 and 13.67".

- Advisory CVE-2026-151084 / GHSA-5w7m-q5vw-rhm2: ExifTool 13.20 to 13.67 evaluates Perl code from a JSON object (for example in EXIF `XiaomiSettings`, 0x9999) when the Struct option is on, which `-tagsFromFile` enables by default. Fixed in 13.68. Debian trixie ships 13.25 (vulnerable, no Debian fix yet).
- Exposure: `TagCopier` runs `-TagsFromFile <uploaded original>`, the named trigger. The php-exif reader (`-j -a -G1`, no `-struct`) and `Writer` are not on the described path. #5067 is in no release yet.
- `TagCopier` passes `-api IgnoreGroups=JSON` (T-126-51), the stopgap Immich shipped in v3.4.3; checked with a harmless `XiaomiSettings` JSON: the JSON tags are no longer extracted, and `SetNewValuesFromFile` passes `IgnoreGroups` to the source reader. ExifTool before 12.83 (no such option) stores it silently. Not proven against every variant: defence in depth only.
- `Dockerfile` and `Dockerfile-legacy` install ExifTool 13.68 from CPAN (checksum checked, matches CPAN `CHECKSUMS`) in an `exiftool` stage, copied to `/opt/exiftool` and linked from `/usr/local/bin/exiftool`, instead of `libimage-exiftool-perl` (T-126-52). `perl` is now listed in `Dockerfile-legacy` (the package used to pull it in).
- `App\Actions\Diagnostics\Pipes\Checks\ExiftoolVersionCheck` warns administrators when `exiftool -ver` is 13.20 to 13.67 (T-126-53). Admins only: the list of diagnostics errors is public. A distribution package that backported the fix still reports its old version. The owner asked again for logged-in admins only: `ExiftoolVersionDiagnosticTest` checks the public endpoint for a guest, a non-admin and the admin.
- Commands: `php artisan test --filter=TagCopierTest`, `--filter=ResizeOriginalMetadataTest`, `--filter=ExiftoolVersionCheckTest`, `--filter=ExiftoolVersionDiagnosticTest`, `--filter=ErrorsTest`, `--filter=DiagnosticsTest` (one at a time), `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php` on the changed PHP files, `make phpstan`, `php8.4 vendor/bin/phpstan analyze --memory-limit 512M`, `docker run --rm -i hadolint/hadolint hadolint --failure-threshold warning - < Dockerfile` (and `Dockerfile-legacy`), `docker build --target exiftool` for both files, plus a scratch runtime build running `exiftool -ver`, a read and a `-TagsFromFile` copy as uid 1000.

## Exit Criteria
- All tasks `[x]`; every listed test class green (run one at a time).
- `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php` on changed PHP files (never lang files), `make phpstan`, `php8.4 vendor/bin/phpstan`.
- `vp check --fix` on changed frontend paths, `vp run typecheck`, `LangTest`.
- Migration up/down on the SQLite test DB.
- Knowledge map, roadmap and drift gate report updated.

## Follow-ups / Backlog
- A v7 Maintenance card if the owner wants parity later (not planned, Q-126-08).
- Recording symlinked originals in the database so Maintenance stops counting them (Q-126-03 cons): done with Q-126-12 A.
- A way to retry recorded failures (left out on purpose, Q-126-12): today only deleting the row by hand.
- `EmbedMetadataJob` could take the per-photo file lock too (ADR-126-04).
- Same pruning and metadata rules could serve `Rotate` (today it regenerates everything and strips metadata).
