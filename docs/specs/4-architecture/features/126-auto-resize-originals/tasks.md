# Feature 126 Tasks – Auto-Resize Originals

_Status: Done (#5067 merged 2026-12-05)_  
_Last updated: 2026-12-05_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

Test commands run one at a time (shared SQLite test database). Test classes in `tests/ImageProcessing` and `tests/Feature_v2` extend `Tests\Feature_v2\Base\BaseApiWithDataTest`; `tests/Unit` extends `Tests\AbstractTestCase`. Low limits in tests (for example long 200, short 150) instead of large samples.

## Checklist

### I1 – Settings and translations
- [x] T-126-01 – Config migrations, SE protection and v8-only listing (FR-126-11, FR-126-12, FR-126-13, FR-126-14, S-126-20, S-126-21).  
  _Intent:_ `database/migrations/2026_12_04_000001_add_auto_resize_original_configs.php` (`BaseConfigMigration`, five keys of the spec's Settings table: category `Image Processing`, `level` 1, `is_expert` true, `required_keys` = `auto_resize_original_enabled` on the four dependent keys, `order` 42–46, after the embed-metadata settings). `2026_12_04_000002_extend_keep_original_untouched_details.php`: up sets the warning of FR-126-11, down restores "In case of auto rotation, the original image will be kept untouched.". Add the five keys to `ConfigIntegrity::SE_FIELDS` and to `SettingsController::V8_CONFIGS`. Test first: `tests/Feature_v3/Settings/AutoResizeSettingsTest.php` (model: `FrameOverlaySettingsTest`): `features.v8` off → none of the five keys in `GET /api/v2/Settings`; on with `requireSe()` → all five listed, the four dependent ones with `required_keys` = `[auto_resize_original_enabled]`; the five keys are all in `V8_CONFIGS`. No migration test (owner rule).  
  _Verification commands:_  
  - on the SQLite test database only (the dev `.env` is MySQL): `DB_CONNECTION=sqlite DB_DATABASE=$PWD/database/database.sqlite php artisan migrate --force`, then `… migrate:rollback --step=2 --force`, then `… migrate --force` again  
  - `php artisan test --filter=AutoResizeSettingsTest`  
  - `make phpstan`  
  - `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php <changed files>`

- [x] T-126-02 – Settings texts in every locale (FR-126-11, FR-126-13).  
  _Intent:_ descriptions and details of the five keys, and the extended `keep_original_untouched` details, in `lang/*/all_settings.php` (24 locales; English written from the spec drafts, others translated).  
  _Verification commands:_  
  - `php -l` on each changed lang file (never php-cs-fixer on lang files)  
  - `php artisan test --filter=LangTest`

### I2 – Pure helpers
- [x] T-126-03 – Resize target (FR-126-02, S-126-02, S-126-04).  
  _Intent:_ tests first (`tests/Unit/Image/ResizeTargetTest.php`): 6000 × 4000 → 3240 × 2160, 4000 × 6000 → 2160 × 3240, 12000 × 2000 → 3840 × 640 (long 3840, short 2160); long 0 short 1000: 1500 × 6000 → 1000 × 4000, 4000 × 800 → null; both 0 → null; within limits → null; never upscaled; rounding keeps at least 1 px. Then `App\Image\ResizeTarget::compute()`.  
  _Verification commands:_ `php artisan test --filter=ResizeTargetTest`, `make phpstan`

- [x] T-126-04 – Eligibility, formats and settings record (FR-126-02, FR-126-12, FR-126-14, S-126-07, S-126-17, S-126-21).  
  _Intent:_ tests first (`tests/Unit/Actions/Photo/ResizeEligibilityTest.php`): video, PDF, RAW, GIF, `is_360`, missing original, format the active handler cannot write → skip reason; JPEG, PNG, WebP → eligible; HEIC/AVIF eligible only with Imagick listing the format. `ResizeSettings`: inactive without licence, with `features.v8` off or with the setting off; `existingAllowed()` needs both settings. Then `App\Image\ResizableFormats`, `App\Enum\ResizeSkipReason`, `App\Actions\Photo\ResizeOriginal\Eligibility`, `ResizeSettings`.  
  _Verification commands:_ `php artisan test --filter=ResizeEligibilityTest`, `make phpstan`

### I3 – Handler save keeps metadata
- [x] T-126-05 – Failing tests for `keep_metadata` (FR-126-03, S-126-16).  
  _Intent:_ `tests/ImageProcessing/Image/KeepMetadataSaveTest.php`: Imagick save of `night.jpg` with `keep_metadata` keeps `Make`/`Model`/`DateTimeOriginal`; `orientation-90.jpg` loaded and saved with `keep_metadata` has orientation 1 and upright pixels; default save still strips (regression). GD with `keep_metadata` behaves as today (no exception). With `lossless_optimization` on, `keep_metadata` skips the optimiser (it strips EXIF).  
  _Verification commands:_ `php artisan test --filter=KeepMetadataSaveTest` (red)

- [x] T-126-06 – `save(..., bool $keep_metadata = false)` (FR-126-03).  
  _Intent:_ `ImageHandlerInterface`, `ImageHandler`, `ImagickHandler` (no `stripImage()`; orientation already top-left after load), `GdHandler` (no metadata written); both skip the lossless optimisation with `keep_metadata`.  
  _Verification commands:_ `php artisan test --filter=KeepMetadataSaveTest`, `--filter=PhotosAddHandlerImagickTest`, `--filter=PhotosAddHandlerGDTest`, `--filter=WatermarkerTest`, `make phpstan`

### I4 – exiftool tag copy
- [x] T-126-07 – Failing tests for `TagCopier` (FR-126-03, S-126-16).  
  _Intent:_ `tests/Unit/Metadata/TagCopierTest.php`: arguments with `Process::fake()` (`-overwrite_original`, `-TagsFromFile <from>`, `-all:all`, `-ICC_Profile`, `-Orientation#=1`, `-ExifImageWidth=`, `-ExifImageHeight=`, target last; empty `exiftool_path` → `exiftool`); non-zero exit → `ExternalComponentFailedException`. One real run on a stripped copy of `night.jpg` (skipped when exiftool is missing).  
  _Verification commands:_ `php artisan test --filter=TagCopierTest` (red)

- [x] T-126-08 – `App\Metadata\TagCopier` (FR-126-03).  
  _Verification commands:_ `php artisan test --filter=TagCopierTest`, `make phpstan`

### I5 – Resize action
- [x] T-126-09 – Failing tests: file and row (FR-126-02, FR-126-06, NFR-126-01, NFR-126-04, S-126-02, S-126-05, S-126-08, S-126-09).  
  _Intent:_ `tests/ImageProcessing/Photo/ResizeOriginalTest.php` on uploaded samples with auto-resize off at upload, then `ResizeOriginal::do()`: dimensions and file size updated on the same `ORIGINAL` row id, new `short_path`, old file deleted, file format unchanged (PNG stays PNG); within limits → skipped, nothing written; checksum setting off → both checksums unchanged, on → `checksum` = SHA-1 of the new file and `original_checksum` unchanged; symlinked original (created in the test) → skipped, linked file byte-identical; corrupt original → failed, old row and file unchanged, no new file left.  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalTest` (red)

- [x] T-126-10 – `ResizeOriginal::do()`: file and row (FR-126-02, FR-126-06, NFR-126-01).  
  _Intent:_ `App\Actions\Photo\ResizeOriginal\ResizeOriginal`, `ResizeOutcome`. Fresh file path: naming strategy `setPhoto(null)` then `setExtension(<original extension>)`, `CreateSizeVariantFlags(disk: <original disk>)`. Local working copy (`TemporaryLocalFile`) when the disk is not local. Transaction for the row and checksum; old file deleted after the commit; new file deleted on failure.  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalTest`, `make phpstan`

- [x] T-126-11 – Failing tests: metadata step (FR-126-03, S-126-16).  
  _Intent:_ `tests/ImageProcessing/Photo/ResizeOriginalMetadataTest.php`: Imagick keeps `Make`/`Model`, orientation 1, EXIF pixel dimensions = new size (exiftool present); GD with exiftool keeps them; GD with `has_exiftool` 0 → no metadata and a `jobs` warning (`Log::spy()`); exiftool failure logged, resized file kept.  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalMetadataTest` (red)

- [x] T-126-12 – Metadata step in the action (FR-126-03).  
  _Intent:_ save with `keep_metadata: true`; `TagCopier` when `hasExiftool()`; GD without exiftool → warning.  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalMetadataTest`, `php artisan test --filter=ResizeOriginalTest`, `make phpstan`

### I6 – After the resize
- [x] T-126-13 – Failing tests: variants, watermark, album sizes (FR-126-04, FR-126-05, FR-126-07, S-126-06, S-126-10).  
  _Intent:_ `tests/ImageProcessing/Photo/ResizeOriginalVariantsTest.php`: variants rejected by `isLargeEnough()` for the new size are deleted with their files, the others, the placeholder and `RAW` stay; `RecomputeAlbumSizeJob` dispatched for each album of the photo (`Queue::fake()` in that test only). `ResizeOriginalWatermarkTest.php` (setup as `PhotoUploadWithWatermarkTest`): old watermarked original file gone, new one made from the resized original; watermark disabled → old copy deleted, none made.  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalVariantsTest`, `php artisan test --filter=ResizeOriginalWatermarkTest` (red)

- [x] T-126-14 – Pruning, watermark and album sizes in the action (FR-126-04, FR-126-05, FR-126-07).  
  _Intent:_ pruning through `App\Actions\SizeVariant\Delete`; `Watermarker::do()` on the new original; `PhotoSaved` for the photo (its listeners dispatch `RecomputeAlbumSizeJob` per album and clear the listing caches). Each step logs and continues on failure.  
  _Verification commands:_ both classes above, `php artisan test --filter=ResizeOriginalTest`, `make phpstan`

### I7 – Job
- [x] T-126-15 – Failing tests for `ResizeOriginalJob` (FR-126-10, NFR-126-02, NFR-126-03, S-126-09, S-126-18).  
  _Intent:_ `tests/ImageProcessing/Jobs/ResizeOriginalJobTest.php`: job history success / failure; setting off → quick exit, no history; exception inside the action never escapes `handle()`; `uniqueId()` = `resize-original:<id>`; with `then_upload_to_s3` and `Bus::fake([UploadSizeVariantToS3Job::class])`: one upload per remaining local non-placeholder variant, none for pruned ones, also after a skip or failure; without the flag no upload.  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalJobTest` (red)

- [x] T-126-16 – `App\Jobs\ResizeOriginalJob` (FR-126-10, NFR-126-02, NFR-126-03).  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalJobTest`, `make phpstan`

### I8 – Upload pipe
- [x] T-126-17 – Failing upload tests (FR-126-01, FR-126-10, FR-126-11, FR-126-12, S-126-01, S-126-02, S-126-03, S-126-07, S-126-14, S-126-15, S-126-17, S-126-18, S-126-19, S-126-21).  
  _Intent:_ `tests/ImageProcessing/Photo/PhotoAutoResizeTest.php` (sync queue, `requireSe()`/`resetSe()`): setting off → original unchanged; on → resized (JPEG, PNG); within limits → unchanged; GIF, video, PDF, photosphere → unchanged; Google motion photo → still image resized, video untouched; duplicate upload of the full-size file after a resize with recompute hash on → duplicate; no licence with the keys forced on → unchanged; `features.v8` off with the keys forced on → unchanged; `keep_original_untouched` on → resized; with `use-s3` forced and `Bus::fake()` → no upload from `UploadSizeVariantsToS3`, the job dispatched with `then_upload_to_s3`.  
  _Verification commands:_ `php artisan test --filter=PhotoAutoResizeTest` (red)

- [x] T-126-18 – `Standalone\DispatchResizeOriginal` and the S3 hand-over (FR-126-01, FR-126-10).  
  _Intent:_ pipe after `ReplaceOriginalWithBackup` in `handleStandalone()` and `handlePhotoLivePartner()`; `StandaloneDTO::$s3_upload_deferred`; `UploadSizeVariantsToS3` returns early when the state is a `StandaloneDTO` with the flag set (only those pipelines run it). Dispatch errors logged, upload continues.  
  _Verification commands:_ `php artisan test --filter=PhotoAutoResizeTest`, `php artisan test --filter=PhotoAddTest`, `make phpstan`

### I9 – Maintenance endpoint
- [x] T-126-19 – Failing Maintenance tests (FR-126-08, FR-126-12, FR-126-14, S-126-11, S-126-12, S-126-17, S-126-21).  
  _Intent:_ `tests/Feature_v2/Maintenance/ResizeOriginalsTest.php`: `GET` counts only eligible originals above a non-zero limit (portable long/short side); `POST` dispatches at most `maintenance_processing_limit` jobs (`Queue::fake()`) without `then_upload_to_s3`; either setting off, both limits 0, no licence or `features.v8` off → 0 and nothing dispatched; guest 401, non-admin 403.  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalsTest` (red)

- [x] T-126-20 – `OversizedOriginalsQuery`, `Admin\Maintenance\ResizeOriginals`, routes (FR-126-08).  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalsTest`, `make phpstan`

### I10 – Artisan command
- [x] T-126-21 – Failing command tests (FR-126-09, FR-126-12, FR-126-14, S-126-13, S-126-17, S-126-21).  
  _Intent:_ `tests/ImageProcessing/Commands/ResizeOriginalsCommandTest.php`: dispatches up to `limit` jobs; `--dry-run` lists id, current and target size, dispatches nothing; a setting off, both limits 0, no licence or `features.v8` off → message and exit 1.  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalsCommandTest` (red)

- [x] T-126-22 – `lychee:resize-originals` (FR-126-09).  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalsCommandTest`, `make phpstan`

### I11 – v8 Maintenance card
- [x] T-126-23 – `MaintenanceResizeOriginals.vue` and translations (FR-126-08, UI-126-01, UI-126-02).  
  _Intent:_ `maintenance-service.ts` (`resizeOriginalsCheck`, `resizeOriginalsDo`), card modelled on `MaintenanceMissingPalettes.vue` with the full-size warning, registered in `resources/js/v8/views/admin/Maintenance.vue`; `maintenance.resize-originals.*` (title, description with the count, button, warning) in `lang/*/maintenance.php`.  
  _Verification commands:_  
  - `vp check --fix <changed frontend files>` (scoped paths, never the whole tree)  
  - `vp run typecheck`  
  - `php -l` on the lang files, `php artisan test --filter=LangTest`

### I12 – Docs and drift gate
- [x] T-126-24 – Knowledge map, roadmap, drift gate.  
  _Intent:_ knowledge-map entries (pipe, job, action, query, Maintenance controller, command, handler `keep_metadata`, `TagCopier`); roadmap row; Implementation Drift Gate report in plan.md; `_current-session.md`. Full rerun of the classes above (one at a time), `make phpstan`, `php8.4 vendor/bin/phpstan`, php-cs-fixer on changed PHP files.  
  _Verification commands:_ as listed.

### I13 – PR #5067 review fixes
- [x] T-126-25 – Animated PNG and WebP are skipped (FR-126-02, Q-126-05 A, S-126-22).  
  _Intent:_ tests first: `tests/Unit/Image/ImageHeaderTest.php` on hand-built headers (still, `acTL` APNG, `tRNS`, RGBA colour type, WebP `VP8 `, `VP8L` alpha bit, `VP8X` alpha and animation flags, JPEG, stream position restored); `ResizeOriginalTest` uploads a PNG with an `acTL` chunk and expects `SKIPPED`/`animated` with the file unchanged. Then `App\Image\ImageHeader` (stream probe, no decoding) and `ResizeSkipReason::ANIMATED`, checked in `ResizeOriginal` after the symlink check.  
  _Verification commands:_ `php artisan test --filter=ImageHeaderTest`, `php artisan test --filter=ResizeOriginalTest`, `make phpstan`

- [x] T-126-26 – GD keeps transparency when it scales a PNG or WebP (FR-126-02, S-126-23).  
  _Intent:_ tests first: `ResizeOriginalTest` with `imagick` off, a 400 × 300 PNG with a transparent border resized to 200 × 150 keeps a transparent corner pixel and an opaque centre, and an opaque PNG stays RGB (colour type 2); `tests/Unit/Image/Handlers/GdHandlerAlphaTest.php` scales transparent PNG and WebP on the direct and the two-step copy. Then `GdHandler::load()` records the alpha flag from `ImageHeader`, and `cloneAndScale()` turns off alpha blending and saves alpha on the clone (and the intermediate image of `fastImageCopyResampled`) only for such images.  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalTest`, `php artisan test --filter=GdHandlerAlphaTest`, `php artisan test --filter=PhotosAddHandlerGDTest`, `make phpstan`

- [x] T-126-27 – `lychee:resize-originals` refuses a `limit` below 1 (FR-126-09, S-126-13).  
  _Intent:_ test first in `ResizeOriginalsCommandTest` (`0` and `-1`: exit 1, no job dispatched), then the check in the command.  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalsCommandTest`, `make phpstan`

- [x] T-126-28 – Job history writes are best effort (NFR-126-02, S-126-24).  
  _Intent:_ test first in `ResizeOriginalJobTest`: a `JobHistory` save that throws: the original is resized, the deferred S3 uploads are dispatched once, `handle()` does not throw. Then a quiet history save and a catch-all in `handle()`.  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalJobTest`, `make phpstan`

- [x] T-126-29 – The Maintenance card leaves its spinner when a request fails without a response (FR-126-08).  
  _Intent:_ `e.response?.data?.message` in both catch handlers of `MaintenanceResizeOriginals.vue`.  
  _Verification commands:_ `vp check --fix resources/js/v8/components/maintenance/MaintenanceResizeOriginals.vue`, `vp run typecheck`

- [x] T-126-30 – Test hardening from the review.  
  _Intent:_ `ResizeTargetTest`: one pixel over the long limit (3841 × 2000 → 3840 × 1999), one pixel over the short limit (3000 × 2161 → 2999 × 2160), both limits negative (no resize). `ResizeOriginalMetadataTest`: exiftool required only by the tests that run it, so the GD-without-exiftool test runs on hosts without it. `ResizeOriginalTest`: both checksum tests assert `RESIZED` first.  
  _Verification commands:_ `php artisan test --filter=ResizeTargetTest`, `php artisan test --filter=ResizeOriginalMetadataTest`, `php artisan test --filter=ResizeOriginalTest`

- [x] T-126-31 – Failing tests for the recorded originals (FR-126-02, FR-126-08, FR-126-09, DO-126-02, S-126-25, Q-126-12 A).  
  _Intent:_ `tests/Unit/Actions/Photo/ResizeSkipsTest.php`: `ResizeSkips::reasonFor()` gives `symlink`, `animated`, `failed`, and null for a resize, a within-limits skip and a disabled skip. `ResizeOriginalJobTest`: a failed resize adds a `failed` row; a resize, a within-limits skip and a job turned off add none. `ResizeOriginalsTest` (Maintenance): `GET` leaves a recorded photo out of the count; with `maintenance_processing_limit` 1 and the first photo recorded, `POST` dispatches the second. `ResizeOriginalsCommandTest`: a recorded photo is neither listed by `--dry-run` nor dispatched.  
  _Verification commands:_ the four classes (red)

- [x] T-126-32 – Migration `create_original_resize_skips_table` (DO-126-02).  
  _Intent:_ modelled on `create_trashed_photos_table` (`char(24)` primary key, foreign key cascading on photo delete, `reason`, `created_at`). No migration test (owner rule): run `php artisan migrate` on the dev database, call `down()` then `up()` once, check the schema.  
  _Verification commands:_ `php artisan migrate`, schema check, `make phpstan`

- [x] T-126-33 – `ResizeSkips`, `OriginalResizeSkipReason`, the job records, the query leaves recorded photos out (FR-126-02, FR-126-08, FR-126-09).  
  _Intent:_ the job writes the row best effort after the outcome (same quiet wrapper as the history); `OversizedOriginalsQuery` adds `NOT EXISTS` on the table.  
  _Verification commands:_ the four classes of T-126-31, `ResizeOriginalTest`, `PhotoAutoResizeTest`, `make phpstan`

- [x] T-126-34 – Docs: knowledge map, roadmap, plan, `_current-session.md` (ADR-126-02 written with the spec).  
  _Verification commands:_ review the diff.

### I14 – Second PR #5067 review
- [x] T-126-35 – A disk that cannot be built fails the resize instead of escaping it (FR-126-02, NFR-126-02, DO-126-02).  
  _Intent:_ test first in `ResizeOriginalJobTest` (S3 disk unconfigured, original marked S3: history failure and a `failed` row), then `getFile()` and the symlink check inside the guarded block of `ResizeOriginal::do()`.  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalJobTest`, `php artisan test --filter=ResizeOriginalTest`, `make phpstan`

- [x] T-126-36 – `lychee:resize-originals` reports a dispatch error and goes on (FR-126-09).  
  _Intent:_ test first in `ResizeOriginalsCommandTest` (a dispatcher that throws once: error line, the second photo queued, "1 original(s) queued"), then a per-photo guard that counts only accepted dispatches.  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalsCommandTest`, `make phpstan`

- [x] T-126-37 – Plan and tasks no longer list TIFF.  
  _Intent:_ TIFF is not a Lychee photo type (`FileExtensionService::SUPPORTED_IMAGE_MIME_TYPES`), so `ResizableFormats` is right to leave it out. Listing it would count TIFF RAW files that the job always skips.

- [x] T-126-38 – Sold originals are never resized (FR-126-02, FR-126-08, S-126-26, Q-126-13 A).  
  _Intent:_ tests first: `ResizeEligibilityTest` (an order item on the `ORIGINAL` row → `sold`), `ResizeSkipsTest` (`sold` not recorded), `ResizeOriginalsTest` (a sold oversized photo is not counted nor dispatched). Then `ResizeSkipReason::SOLD`, the check in `Eligibility`, and `SizeVariant\Delete::orderItemOf()` in `OversizedOriginalsQuery`.  
  _Verification commands:_ `php artisan test --filter=ResizeEligibilityTest`, `php artisan test --filter=ResizeSkipsTest`, `php artisan test --filter=ResizeOriginalsTest`, `make phpstan`

- [x] T-126-39 – Failing tests for the per-photo file lock (FR-126-15, S-126-27, Q-126-14 B).  
  _Intent:_ `ResizeOriginalTest`: lock held → `busy`, file unchanged; a photo whose original is within the limits in the database once reloaded → `within_limits`. `ResizeSkipsTest`: `busy` not recorded. `PhotoRotateTest`: lock held → 409, original unchanged. `UploadSizeVariantToS3JobTest`: lock held → variant still local, history back to ready; variant deleted before the job runs its upload → nothing uploaded. Tests bind `PhotoFileLock` with a 0 s wait.  
  _Verification commands:_ the four classes (red)

- [x] T-126-40 – `PhotoFileLock` and its three users (FR-126-15).  
  _Intent:_ `App\Actions\Photo\PhotoFileLock` (`photo_files:<id>`, 600 s, wait 10 s, resolved from the container); `ResizeOriginal::do()` holds it, skips a photo gone or in the trash, and reloads the photo, `ResizeSkipReason::BUSY`; `PhotoController::rotate()` holds it around `Rotate` (409 via `ConflictingPropertyException`); `UploadSizeVariantToS3Job::handle()` holds it, reloads the variant, releases itself for 60 s when busy. The resize job still dispatches its S3 uploads after the action.  
  _Verification commands:_ the classes of T-126-39, `ResizeOriginalJobTest`, `PhotoAutoResizeTest`, `PhotoAddTest` (S3 path), `make phpstan`

- [x] T-126-41 – Docs: knowledge map, roadmap, plan, `_current-session.md` (ADR-126-03 and ADR-126-04 written with the spec).

- [x] T-126-42 – Table-count tests follow `original_resize_skips` (DO-126-02).  
  _Intent:_ CI (MySQL) counted 59 tables: `OptimizeDbTest` expects 3 or 59, `OptimizeTablesTest` 58 (PostgreSQL) or 59 (MySQL), as #5018 did for `trashed_photos`. The PostgreSQL value is inferred, not run locally.  
  _Verification commands:_ `php artisan test --filter=OptimizeDbTest`, `php artisan test --filter=OptimizeTablesTest`

- [x] T-126-43 – Failing tests: photos offered in the shop are never resized (FR-126-02, FR-126-08, S-126-28, Q-126-15 A).  
  _Intent:_ `ResizeEligibilityTest` (an offer on an album that contains the photo, on the photo itself, an inactive offer → `purchasable`; an offer on another album or on another photo of the album → eligible), `ResizeSkipsTest` (`purchasable` not recorded), `ResizeOriginalsTest` (an oversized photo in a shop album, or offered on its own, is not counted nor dispatched), `ResizeOriginalsCommandTest` (not listed), `PhotoAutoResizeTest` (an upload into a shop album keeps its full size).  
  _Verification commands:_ `php artisan test --filter=ResizeEligibilityTest`, `php artisan test --filter=ResizeSkipsTest`, `php artisan test --filter=ResizeOriginalsTest`, `php artisan test --filter=ResizeOriginalsCommandTest`, `php artisan test --filter=PhotoAutoResizeTest`

- [x] T-126-44 – `ResizeSkipReason::PURCHASABLE`, `Eligibility::shopOfferOf()` used by `Eligibility::check()` and `OversizedOriginalsQuery` (FR-126-02, FR-126-08).  
  _Verification commands:_ the four classes of T-126-43, `make phpstan`, `vendor/bin/php-cs-fixer fix`

- [x] T-126-45 – Docs: knowledge map, roadmap, plan, `_current-session.md` (ADR-126-03 amended with the spec).

### I15 – Third PR #5067 review, remaining findings
- [x] T-126-46 – Failing tests: the resize commit never overwrites a writer that bypassed the lock (FR-126-02, FR-126-15, S-126-29, Q-126-16 A).  
  _Intent:_ `ResizeOriginalTest` binds an `Eligibility` that runs the real check, then changes the rows as another writer would: the `ORIGINAL` row deleted and recreated (as `Rotate` does to a duplicate) → `changed`, the other writer's row kept, the old file kept, no new file left in the original's folder; the photo's checksum changed with "Recompute hash" on → `changed`, the other writer's checksum kept. `ResizeSkipsTest`: `changed` not recorded.  
  _Verification commands:_ `php artisan test --filter=ResizeOriginalTest`, `php artisan test --filter=ResizeSkipsTest` (red)

- [x] T-126-47 – `ResizeSkipReason::CHANGED` and the checked commit in `ResizeOriginal` (FR-126-15).  
  _Intent:_ the commit transaction reads the `ORIGINAL` row and the photo's checksum with `lockForUpdate()`, compares id, photo, `short_path`, `storage_disk` and checksum with what the action loaded, and returns false without writing; the action then deletes its new file and skips `changed`.  
  _Verification commands:_ the classes of T-126-46, `ResizeOriginalJobTest`, `ResizeOriginalVariantsTest`, `ResizeOriginalWatermarkTest`, `make phpstan`

- [x] T-126-48 – `Rotate` refuses a 360° photo read under the lock (FR-126-15, S-126-29).  
  _Intent:_ test first in `Photo360RotateTest`: a `PhotoFileLock` that sets `is_360` before it runs the callback (an edit during the wait) → 422 with the same message, checksum unchanged. Then the check moves from `PhotoController::rotate()` into the `Rotate` constructor, with the video, live and RAW checks.  
  _Verification commands:_ `php artisan test --filter=Photo360RotateTest`, `php artisan test --filter=PhotoRotateTest`, `make phpstan`

- [x] T-126-49 – `UploadSizeVariantToS3Job` keeps ids, not the model (FR-126-15, S-126-29).  
  _Intent:_ test first in `UploadSizeVariantToS3JobTest`: a job serialized, its variant deleted, then restored and run → nothing uploaded, history `skipped` (red: restoring fails on the missing model). Then the job stores the variant id, photo id and path, and loads the variant under the lock.  
  _Verification commands:_ `php artisan test --filter=UploadSizeVariantToS3JobTest`, `php artisan test --filter=ResizeOriginalJobTest`, `make phpstan`

- [x] T-126-50 – Docs: knowledge map, roadmap, plan, `_current-session.md` (Q-126-16 logged and resolved, spec and ADR-126-04 amended before the code).

- [x] T-126-51 – `TagCopier` passes `-api IgnoreGroups=JSON` (FR-126-03, CVE-2026-151084).  
  _Intent:_ test first in `TagCopierTest::testArguments` (red on the missing option), then the two arguments after the binary.  
  _Verification commands:_ `php artisan test --filter=TagCopierTest`, `php artisan test --filter=ResizeOriginalMetadataTest`, `make phpstan`

- [x] T-126-52 – Docker images ship ExifTool 13.68 from CPAN (CVE-2026-151084).  
  _Intent:_ an `exiftool` stage in `Dockerfile` and `Dockerfile-legacy` downloads `Image-ExifTool-13.68.tar.gz`, checks its SHA-256 and keeps `exiftool` and `lib/` in `/opt/exiftool`; the runtime stage copies it, links `/usr/local/bin/exiftool` and drops `libimage-exiftool-perl`.  
  _Verification commands:_ hadolint on both Dockerfiles (`docker run --rm -i hadolint/hadolint < Dockerfile`), a scratch build of the stage on each base image that runs `exiftool -ver`

- [x] T-126-53 – Diagnostics warning for exiftool 13.20 to 13.67 (CVE-2026-151084), logged-in administrators only.  
  _Intent:_ tests first in `ExiftoolVersionCheckTest` (affected and unaffected versions, configured path, no exiftool, non-admin, guest, failure, unparsable output, process error), then `ExiftoolVersionCheck` in `Errors`. `ExiftoolVersionDiagnosticTest` checks the public `GET /api/v2/Diagnostics`: no line for a guest or a non-admin, one for the admin.  
  _Verification commands:_ `php artisan test --filter=ExiftoolVersionCheckTest`, `php artisan test --filter=ExiftoolVersionDiagnosticTest`, `php artisan test --filter=ErrorsTest`, `make phpstan`, `php8.4 vendor/bin/phpstan analyze --memory-limit 512M`

## Notes / TODOs
- Tests that upload and then expect a Supporter Edition licence must call `requireSe()` before the first request: `ResolveVerify` scopes `VerifyInterface` to the licence it resolves, and that scope outlives the request in a test.
- About 9 date/bucket tests fail locally on a clean tree (`.env` `TIMEZONE=Europe/Paris`); not part of these classes. Quick check: rerun with `TIMEZONE=UTC`.
- `UploadSizeVariantsToS3` stays `@codeCoverageIgnore` for the real upload; FR-126-10 is covered on the dispatch list only.
