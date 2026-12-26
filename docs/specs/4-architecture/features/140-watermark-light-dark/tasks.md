# Feature 140 Tasks – Watermark Light/Dark

_Status: Implementation in progress (Q-140-01 … Q-140-03 resolved)_  
_Last updated: 2026-12-26_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist

### I1 – Settings and strings

- [x] T-140-01 – Red config test (FR-140-01, S-140-09).  
  _Intent:_ add `watermark_auto_color`, `watermark_photo_id_dark`, `watermark_dark_threshold` to `ConfigIntegrity::SE_FIELDS`; `ConfigIntegrityTest::testKeys` fails (keys not in the DB).  
  _Verification commands:_ `php artisan test --filter=ConfigIntegrityTest` (red).

- [x] T-140-02 – Migration and English strings (FR-140-01, FR-140-08, NFR-140-05, S-140-09, S-140-10).  
  _Intent:_ `database/migrations/<date>_000002_add_watermark_auto_color_configs.php` (`BaseConfigMigration`, `Mod Watermarker`, rows and texts of the spec, dated after the newest migration on master); `documentation` and `details` keys in `lang/en/all_settings.php` (`ConfigTranslationKeysTest` red before, green after).  
  _Verification commands:_  
  - `php artisan test --filter=ConfigIntegrityTest`  
  - `php artisan test --filter=ConfigTranslationKeysTest`  
  - `vendor/bin/php-cs-fixer fix`  
  - `make phpstan`

- [x] T-140-03 – Strings in every locale (FR-140-08, S-140-10).  
  _Intent:_ copy the six keys with the English text into the `documentation` and `details` sections of the 25 other `lang/<locale>/all_settings.php`.  
  _Verification commands:_ `php artisan test --filter=LangTest`.

### I2 – Decision helper

- [x] T-140-04 – Red unit tests for the choice (FR-140-05, FR-140-06, S-140-01, S-140-02, S-140-05, S-140-06, S-140-12).  
  _Intent:_ `tests/Unit/Enum/WatermarkToneTest.php` (`AbstractTestCase`), photo tone `AUTO` unless stated: auto off → light, closure not called; no dark watermark → light, closure not called; luma = threshold → light; threshold 100 / luma 100 → light; threshold 0 / luma 0 → light; threshold 0 / luma 0.1 → dark; luma 80 / threshold 55 → dark; closure returns `null` → light; photo `LIGHT` with luma 100 → light, closure not called; photo `DARK` with luma 0 → dark, closure not called; photo `DARK` with auto off or without dark watermark → light; never `AUTO`.  
  _Verification commands:_ `php artisan test --filter=WatermarkToneTest` (red).

- [x] T-140-05 – `App\Enum\WatermarkTone` with `choose()` (FR-140-06, NFR-140-02).  
  _Intent:_ string enum `AUTO` = `auto`, `LIGHT` = `light`, `DARK` = `dark`; pure static `choose(WatermarkTone $photo_tone, bool $auto_color, bool $has_dark_watermark, int $threshold, \Closure $measure_luma)`, no I/O.  
  _Verification commands:_  
  - `php artisan test --filter=WatermarkToneTest`  
  - `make phpstan`

### I3 – Per-photo tone and composition (Q-140-03 B)

- [x] T-140-06 – Fixtures and red image tests (FR-140-02 … FR-140-05, FR-140-11, S-140-03, S-140-04, S-140-07, S-140-08, S-140-14, S-140-15, S-140-16, S-140-39, S-140-41).  
  _Intent:_ `tests/Samples/watermark/white.jpg`, `black.jpg` (uniform, about 800 × 600) and `split.jpg` (about 1200 × 600, black left quarter, white elsewhere), constants in `TestConstants`; `tests/ImageProcessing/Image/WatermarkLightDarkTest.php`: upload with watermarking off; white = light, black = dark watermark, opacity 100, auto colour on;
  - centre position: `Watermarker::do()` on every watermarkable size; pixel at the watermark centre black on every size of the white photo, white on every size of the black photo;
  - top-left position on `split.jpg`: the thumbnail's watermark is not black although its own area is white (S-140-14);
  - a fresh `Watermarker` stamping one thumbnail of the white photo gives the dark watermark like its siblings (S-140-15);
  - reference variant's file missing → light on every other size, warning logged, those watermarked; the reference size itself gets no copy (S-140-16);
  - dark id pointing nowhere → light, variant watermarked (S-140-07);
  - dark id resolving, but the dark photo's original file removed → light on that variant, TE-140-01 logged, variant watermarked (S-140-41);
  - `white.jpg` uploaded as a new version of the black photo (Feature 134 version upload) with watermarking on: dark watermark on every size of the new version (S-140-39);
  - `meanLuma()` on a region half outside the image (value) and fully outside (exception) (S-140-08).  
  _Verification commands:_ `php artisan test --filter=WatermarkLightDarkTest` (red).

- [x] T-140-07 – `ImagickHandler::meanLuma()` (FR-140-03, S-140-08).  
  _Intent:_ crop a clone to the clipped region, read it as sRGB, return the mean Rec. 709 luma 0 … 100; `ImageProcessingException` when the region is empty or Imagick fails.  
  _Verification commands:_  
  - `php artisan test --filter=WatermarkLightDarkTest` (S-140-08 cases green)  
  - `make phpstan`

- [x] T-140-08 – Per-photo tone in `Watermarker` (FR-140-02, FR-140-03, FR-140-05, FR-140-11, NFR-140-02, NFR-140-03, S-140-16, S-140-39).  
  _Intent:_ one private method: dark lookup like `check_watermark_image()`; reference-variant query in the stamped variant's own version (`SizeVariant::allVersions()` by its `photo_id` and `version`; lowest `type` from `ORIGINAL` when `watermark_original` is on, else from `MEDIUM2X`, to `THUMB`); the measurement kept on the instance by photo id and version, a failed one too; `app/Image/Watermarker.php` added to `SizeVariantVersionGuardTest::OPT_OUTS` with its reason (reference variant of the stamped variant's own version, a pending set included; ADR-134-01 decision 6); measurement on the loaded image when the variant being stamped is the reference, otherwise one read of the reference file, under the light watermark's placed box; `WatermarkTone::choose()` with photo tone `AUTO` (T-140-13 passes the photo's field); TE-140-01 and light tone on any failure.  
  _Verification commands:_  
  - `php artisan test --filter=WatermarkLightDarkTest` (S-140-16, S-140-39 green)  
  - `php artisan test --filter=SizeVariantVersionGuardTest`  
  - `make phpstan`

- [x] T-140-09 – Stamp the photo's tone on every size (FR-140-02, FR-140-04, FR-140-05, FR-140-07, FR-140-11, NFR-140-01, S-140-01, S-140-03, S-140-04, S-140-07, S-140-14, S-140-15, S-140-41).  
  _Intent:_ in `do()`, one call for the tone and one swap of the watermark handler: for dark, load, scale into the variant's box, opacity, position for its own size; a dark image that cannot be used gives that variant the light watermark and TE-140-01.  
  _Verification commands:_  
  - `php artisan test --filter=WatermarkLightDarkTest`  
  - `php artisan test --filter=WatermarkerTest`  
  - `php artisan test --filter=WatermarkerJobTest`  
  - `vendor/bin/php-cs-fixer fix`  
  - `make phpstan`

### I4 – Per-photo field (Q-140-01 B, ADR-140-01)

- [x] T-140-10 – Red API tests for the field (FR-140-09, S-140-17, S-140-20, S-140-21).  
  _Intent:_ `tests/Feature_v3/Photo/PhotoWatermarkToneTest.php` (`Tests\Feature_v3\Base\BaseApiWithDataTest`, configs restored in `tearDown()` as `Photo360EditTest`):
  - a factory photo reads `auto` (S-140-21);
  - owner `PATCH /api/v2/Photo` with `light`, `dark`, `auto` → stored and returned; `bright` → 422; payload without the field → value unchanged; with `Event::fake([PhotoVersionChanged::class])` a changed value dispatches it for the photo, the same value does not (S-140-17);
  - with `watermark_enabled`, `watermark_auto_color` on and a dark id set: `watermark_tone` in the PATCH response and `watermark_tones` in `GET /api/v3/Albums/{album_id}/Photos/details` for the owner; as guest (public album) `null` / absent; with auto colour off `null` / absent for the owner too (S-140-20).  
  _Verification commands:_ `php artisan test --filter=PhotoWatermarkToneTest` (red).

- [x] T-140-11 – Column, request and controller (FR-140-09, NFR-140-05, S-140-17, S-140-21).  
  _Intent:_ `database/migrations/<date>_000003_add_watermark_tone_to_photos.php` (`string(5)`, not null, default `'auto'`; `down()` drops the column); `Photo` cast to `WatermarkTone` and `@property` line; `RequestAttribute::WATERMARK_TONE_ATTRIBUTE`; `EditPhotoRequest`: `?WatermarkTone $watermark_tone = null`, rule `['sometimes', new Enum(WatermarkTone::class)]`, set only when present; `PhotoController::update()`: `$photo->watermark_tone = $request->watermark_tone ?? $photo->watermark_tone`, `watermark_tone` added to the `wasChanged()` list of `PhotoSaved::dispatchIf`, and `PhotoVersionChanged::dispatchIf($photo->wasChanged('watermark_tone'), [$photo->id])` next to `PhotoPositionChanged` (FR-140-09); the docblocks of `PhotoVersionChanged` and `ManagedCachePhotoListingInvalidator::handlePhotoVersionChanged()` name this use and the replaced copy of lifecycle step 5c (Feature 140).  
  _Verification commands:_  
  - `php artisan test --filter=PhotoWatermarkToneTest` (S-140-17, S-140-21 green)  
  - `php artisan test --filter=Photo360EditTest`  
  - `vendor/bin/php-cs-fixer fix`  
  - `make phpstan`

- [x] T-140-12 – Resources and types (FR-140-09, S-140-20).  
  _Intent:_ static `Watermarker::is_tone_choice_enabled()` (config reads only); v2 `PhotoResource::$watermark_tone` (`?WatermarkTone`, set when `Auth::check()` and the choice is enabled); v3 `PhotoDetailResource::$watermark_tones` (`array|Optional`, filled in `QueryPhotoDetails::buildResource()` when `$user !== null` and the choice is enabled); `php artisan typescript:transform`; `adaptPhotoTile()` sets `watermark_tone: null` on bare tiles so `vp run typecheck` passes.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoWatermarkToneTest` (S-140-20 API cases green)  
  - `php artisan test --filter=PhotoDetailsV3Test`  
  - `php artisan typescript:transform`  
  - `vp run typecheck`  
  - `vendor/bin/php-cs-fixer fix`  
  - `make phpstan`

- [x] T-140-13 – Watermarker uses the photo's field (FR-140-06, FR-140-09, FR-140-11, NFR-140-03, S-140-12, S-140-38).  
  _Intent:_ red first in `WatermarkLightDarkTest`: white photo set to `light` → light on every size; black photo set to `dark` → dark on every size; `dark` with the dark id emptied → light; one `Watermarker` stamping two sizes of the white photo, its field set from `light` to `dark` in between → light, then dark (S-140-38). Then, in the tone method of T-140-08: after the dark watermark resolved, one `value('watermark_tone')` query on `photos` by `$size_variant->photo_id` on every call (never `$size_variant->photo`), a missing row read as `AUTO`, passed to `choose()`; only the measurement is kept (T-140-08).  
  _Verification commands:_  
  - `php artisan test --filter=WatermarkLightDarkTest`  
  - `php artisan test --filter=WatermarkToneTest`  
  - `php artisan test --filter=WatermarkerTest`  
  - `make phpstan`

- [x] T-140-21 – Gate settings flush the cached details (FR-140-09, S-140-24).  
  _Intent:_ red first in `PhotoWatermarkToneTest`: for each of `watermark_enabled`, `imagick`, `watermark_auto_color`, `watermark_photo_id_dark`, `Settings::setConfigs` under `Event::fake([PhotoListingCacheFlushRequested::class])` dispatches the event (as `PhotoDetailsC2paFlagTest::testChangingTheSwitchFlushesThePhotoListings`). Then add the four keys to `SettingsController::PHOTO_LISTING_COARSE_FLUSH_CONFIGS` with a `// Feature 140, FR-140-09` comment, as `lightroom_enabled` and `c2pa_enabled`.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoWatermarkToneTest`  
  - `vendor/bin/php-cs-fixer fix`  
  - `make phpstan`

### I5 – Re-stamp on change (FR-140-12, FR-140-14, FR-140-15)

- [x] T-140-22 – Fresh path for a re-stamp and the result of `do()` (FR-140-12, NFR-140-02, S-140-23).  
  _Intent:_ red first in `WatermarkLightDarkTest`, with `watermark_random_path` off: a first stamp is named as today and returns `true`; stamping a size that already has a copy writes a new random path, the row names it, the old file is byte-identical and the result is `true`; the same on a disk that refuses the write leaves the row and the old file unchanged and returns `false`; with the choice off, a first stamp of a size whose `short_path` a second photo's size shares and whose derived watermarked file that size's row already names, on a disk that refuses the write, returns `false` and leaves the other row and its file unchanged (this case covers only a refused write; one that fails part-way can truncate the shared file, as today, FR-140-12 **Paths of `do()`**). Then `Watermarker::do(): bool` follows FR-140-12 **Paths of `do()`**: a size that already has a copy gets a fresh random middle path from `WatermarkGroupedWithRandomSuffixNamingStrategy::setFromSizeVariant()` (one added `bool` parameter), as with `watermark_random_path` on; a failed write deletes nothing (today's behaviour, so a file another row names is never removed); `true` only after the row is saved. `ApplyWatermark` and `ResizeOriginal` ignore the result (`ResizeOriginal` clears the path before `do()`, so its naming is unchanged).  
  _Verification commands:_  
  - `php artisan test --filter=WatermarkLightDarkTest`  
  - `php artisan test --filter=WatermarkerTest`  
  - `php artisan test --filter=ApplyWatermarkTest`  
  - `make phpstan`

- [x] T-140-26 – Own watermarked file for a shared size (FR-140-12, NFR-140-01, NFR-140-03, S-140-31).  
  _Intent:_ red first in `WatermarkLightDarkTest`: a second photo whose size variants are pointed at the first photo's `short_path` values (as `Rotate` does for duplicates), `watermark_random_path` off, choice active, one photo `light` and the other `dark`: after `do()` on both, the two sizes have different `short_path_watermarked` and each file shows its photo's tone; with auto colour off both get the path derived from the shared `short_path`, as today. Then the second half of the fresh-path condition of T-140-22 (FR-140-12 **Paths of `do()`**): while `is_tone_choice_enabled()` holds and `watermark_random_path` is off, one `exists()` query on `size_variants` (`SizeVariant::allVersions()`, same `short_path` and `storage_disk`, another id), in one static `Watermarker` method (static as `is_tone_choice_enabled()`, so the fully mocked `Watermarker` of `WatermarkerJobTest` leaves its query real) that T-140-15 reuses, so `Watermarker` stays the only new entry of `OPT_OUTS` (its reason extended: files shared across versions); when it finds one, the same `bool` parameter of `setFromSizeVariant()` draws a fresh random middle path.  
  _Verification commands:_  
  - `php artisan test --filter=WatermarkLightDarkTest`  
  - `php artisan test --filter=WatermarkerTest`  
  - `php artisan test --filter=SizeVariantVersionGuardTest`  
  - `make phpstan`

- [x] T-140-25 – Uniqueness lock in the shared store (FR-140-15, S-140-29).  
  _Intent:_ red first in `WatermarkerJobTest`, as `RecomputeJobDispatchDedupTest`: with `Config::set('queue.default', 'database')` the job's `uniqueVia()->getStore()` is a `DatabaseStore`; with `sync` it is `Cache::store()`. Then `use HasSharedUniqueLockTrait;` in `WatermarkerJob`; `ShouldBeUnique`, `uniqueId()` and `uniqueFor` unchanged.  
  _Verification commands:_  
  - `php artisan test --filter=WatermarkerJobTest`  
  - `make phpstan`

- [x] T-140-23 – One history row per job that runs, no retry (FR-140-15, S-140-26, S-140-28, S-140-30, S-140-34, S-140-35).  
  _Intent:_ red first in `WatermarkerJobTest`:
  - under `Queue::fake()`, two dispatches of `WatermarkerJob` for one size push one job and write no history row (the fake never runs the first, so its unique lock stays held; the test releases it at the end); handling the pushed job writes exactly one row (S-140-26);
  - a mocked `do()` that throws: `handle()` returns, under `withFakeQueueInteractions()` the job is neither released nor failed (`assertNotReleased()`, `assertNotFailed()`), `Log` receives one `jobs` error, and the job's one row is `FAILURE` (S-140-30);
  - S-140-28 on restored copies, as the worker runs them: the real `WatermarkerJob` is serialized once before its first attempt (the mocked `Watermarker` bound with `$this->app->instance()`, which `getWatermarker()` resolves), and every attempt and `failed()` runs on its own `unserialize()` of that payload; no job is constructed again. The first copy's `handle()` opens the row, the test sets it back to `STARTED` as an attempt the worker ended leaves it, a second copy's `handle()` continues that row and a third copy's `failed()` sets it to `FAILURE`; one row in both cases (S-140-28);
  - S-140-35 on such restored copies with `Event::fake([PhotoSaved::class, PhotoVersionChanged::class])`: a copy whose fake job has `attempts` 2 (`withFakeQueueInteractions()`, then `FakeJob::$attempts`) has dispatched both for the photo when the mocked `do()` runs (asserted inside its callback), also when that `do()` throws; at attempt 1 it has not; `failed()` dispatches both, also for exception code 999 (S-140-35);
  - two jobs of one owner for two sizes whose `short_path` is the same: each `handle()` and `failed()` touches only its own row; one throwing and one succeeding leaves one `FAILURE` and one `SUCCESS` row (S-140-34).
  Then, as the spec lifecycle steps 1, 4 and 6 … 8 state: the constructor writes no row and keeps the row's text of FR-140-15 **History identity** (`Str::uuid()`) and `owner_id` as job properties; one private method used by `handle()` and `failed()` takes the owner's `STARTED` row with that text (filtered on `status` too, so the `(owner_id, status)` index applies), else creates it, and sets it `STARTED`; `handle()` runs, inside one `try`/`catch (\Throwable)` that logs on the `jobs` channel and gives `FAILURE`, first `PhotoSaved([$photo_id])` and `PhotoVersionChanged([$photo_id])` when `attempts()` is above 1, then its stamp, and writes the row's status once after it; `failed()` dispatches both after its status write, before its code-999 branch; no `release()`; the job keeps the size's id, photo id and row text instead of the model, as `UploadSizeVariantToS3Job` (`uniqueId()` unchanged), and reads the size by id in `handle()`. `testFailedMarksHistoryAndLogs` and `testFailedReleasesJobWhenExceptionCodeIs999` change: each gains `Event::fake([PhotoSaved::class, PhotoVersionChanged::class])`, because on the `sync` test queue a real `PhotoSaved` runs `RecomputeAlbumUserThumbsJob`, which logs on the `jobs` channel that their `Log` mocks restrict (`once()`, `never()`); their assertions stay (no open row, so `failed()` writes one `FAILURE` row; the code-999 branch keeps its `release()` and logs nothing).  
  _Verification commands:_  
  - `php artisan test --filter=WatermarkerJobTest`  
  - `make phpstan`

- [x] T-140-24 – Watermark jobs take the photo's file lock (FR-140-14, FR-140-15, S-140-27).  
  _Intent:_ red first in `WatermarkerJobTest`, with `PhotoFileLock` bound with a zero wait and its lock for the photo taken in the test (`Cache::lock(PhotoFileLock::key($photo_id))`): a job does not call `do()`, its row is `FAILURE`, the old path stays, and under `withFakeQueueInteractions()` it is not released, with `queue.default` set to a worker connection and on `sync`; once the lock is free it stamps; a size deleted before `handle()` reads it again ends `SKIPPED` with its row closed. Then in `handle()`: `resolve(PhotoFileLock::class)->hold($photo_id, …)` around reading the size again by id, `do()` and the save, as `UploadSizeVariantToS3Job::withPhotoLock()`; a `LockTimeoutException` is caught like every exception of the stamp (T-140-23): `jobs` log, `FAILURE`, no `release()`; the events and the delete of an old copy stay outside the lock (lifecycle step 5c, T-140-15).  
  _Verification commands:_  
  - `php artisan test --filter=WatermarkerJobTest`  
  - `vendor/bin/php-cs-fixer fix`  
  - `make phpstan`

- [x] T-140-14 – Red tests for the re-stamp (FR-140-12, FR-140-15, S-140-18, S-140-19, S-140-22, S-140-25, S-140-27, S-140-30, S-140-32, S-140-33, S-140-36, S-140-37, S-140-40).  
  _Intent:_ `WatermarkerJobTest` (mocked `Watermarker`, as the existing cases):
  - with `replace`, a watermarked variant calls `do()` with the size only; a `do()` that saves a new path dispatches `PhotoSaved` and `PhotoVersionChanged` for the photo (`Event::fake([PhotoSaved::class, PhotoVersionChanged::class])`) and then deletes the old file from the variant's disk (lifecycle step 5c); `do()` returning `false` keeps the old path and file and records `FAILURE`; on a size without a copy the job ends `SKIPPED` without calling `do()`, and once a first copy is saved a replace job replaces it (S-140-19, S-140-25);
  - auto colour turned off after the dispatch: a replace job ends `SKIPPED` without calling `do()` (S-140-40);
  - a replace job under the photo's file lock held in the test, as in T-140-24: no `do()`, row `FAILURE`, the copy kept (S-140-27);
  - on the `sync` queue, the real job with the mocked `Watermarker` bound in the container (as T-140-23): a mocked `do()` that switches to `Queue::fake()` and dispatches a replace job for its own size finds it pushed, and a second such dispatch dropped (S-140-22, S-140-37; the test releases the held locks at the end);
  - a mocked `do()` that throws, and a `PhotoSaved` listener that throws after a successful `do()`: the row is `FAILURE`; in the second case the new path stays and the old file is still on disk (S-140-30);
  - with the static check of T-140-26 running its real query under the mocked `Watermarker`: on a size whose `short_path` a size of a second photo shares, an old copy at the derived path is not deleted and one at a random path is; on a size whose `short_path` nobody else uses, a disk whose `delete()` returns `false` gives one `jobs` warning, the new path stays and the row is `SUCCESS` (S-140-32);
  - a job without `replace` whose `attempts()` returns 2 (`withFakeQueueInteractions()`, then `FakeJob::$attempts`) on a size that already has a copy ends `SUCCESS` without calling `do()` (S-140-33); without `replace` the existing skip stays (S-140-11);
  - under `Queue::fake()`, a first-copy dispatch for a size, then a replace dispatch for it pushes both, and a second replace dispatch is dropped (S-140-36);
  - `testMarksSuccessWhenWatermarkApplied` and `testMarksFailureWhenWatermarkNotApplied` add `andReturn(true)` / `andReturn(false)` to their mocked `do()`; their one-argument matcher and assertions stay.
  `PhotoWatermarkToneTest` with `Queue::fake()`, on a photo given a placeholder variant (the factory makes none): changing the field pushes one `WatermarkerJob` with `replace` per current-version size the Watermarker stamps, with or without a copy, none for the placeholder, `ORIGINAL` only with `watermark_original` on; no push when the value is unchanged or auto colour is off (S-140-18).  
  _Verification commands:_  
  - `php artisan test --filter=WatermarkerJobTest` (red)  
  - `php artisan test --filter=PhotoWatermarkToneTest` (red)

- [x] T-140-15 – `replace` flag, uniqueness until start and dispatch (FR-140-12, FR-140-14, FR-140-15, NFR-140-01, NFR-140-02, NFR-140-03, S-140-18, S-140-19, S-140-22, S-140-25, S-140-30, S-140-32, S-140-33, S-140-36, S-140-37, S-140-40).  
  _Intent:_ `WatermarkerJob::__construct(..., bool $replace = false)`; `ShouldBeUniqueUntilProcessing` instead of `ShouldBeUnique`, `uniqueId()` appending `:replace` for a replace job (FR-140-15); in the locked stamp of T-140-24, lifecycle step 5b: `SKIPPED` for a replace job while `Watermarker::is_tone_choice_enabled()` is false or on a size without a copy, the existing skip for a job without `replace` on a size with a copy, otherwise `do($variant)` on `getWatermarker()`, keeping the old `short_path_watermarked` (null before a first copy) and its disk; step 5c after the lock: `PhotoSaved([$photo_id])` and `PhotoVersionChanged([$photo_id])`, then `Storage::disk(...)->delete()` (the call `ResizeOriginal::rewatermark()` uses, but after the stamp, never before), skipped for the derived path of a shared `short_path` through the query of T-140-26, run only when the old path is the one the naming strategy derives from the size's `short_path`; a failed delete is one `jobs` warning with the disk, path and exception; the outcome (`SUCCESS` on `true`, `FAILURE` on `false`), written once by T-140-23. `PhotoController::update()`: when `wasChanged('watermark_tone')` and `Watermarker::is_tone_choice_enabled()`, dispatch `WatermarkerJob($variant, $user_id, replace: true)` for each eager-loaded size variant that passes the Watermark action's filter: not `PLACEHOLDER` (excluded by the action's query, not by `shouldWatermark()`), `RAW` or `LIVE`, `ORIGINAL` only with `watermark_original` (one private helper for both, the `is_watermarked` condition left in the action). The shared-path check of step 5c calls the static `Watermarker` method of T-140-26.  
  _Verification commands:_  
  - `php artisan test --filter=WatermarkerJobTest`  
  - `php artisan test --filter=PhotoWatermarkToneTest`  
  - `php artisan test --filter=SizeVariantVersionGuardTest`  
  - `vendor/bin/php-cs-fixer fix`  
  - `make phpstan`

### I6 – Edit form (FR-140-13)

- [x] T-140-16 – Red Vitest for the detail merge (FR-140-13, S-140-20).  
  _Intent:_ case in `resources/js/tests/v8/utils/adaptPhotoTile.test.ts`: `mergePhotoDetail()` copies `watermark_tones[i]` into `watermark_tone`; details without `watermark_tones` give `null`; a bare tile has `null`.  
  _Verification commands:_ `vp test resources/js/tests/v8/utils/adaptPhotoTile.test.ts` (red).

- [x] T-140-17 – Edit-form row and strings (FR-140-08, FR-140-13, UI-140-04, S-140-10, S-140-20).  
  _Intent:_ red first in the existing `resources/js/tests/v8/components/drawers/PhotoEdit.test.ts`, as its save-payload cases (`PhotoService.update` `toHaveBeenCalledWith`): `watermark_tone` is absent from the payload when the loaded value is `null` or unchanged and present when changed (S-140-20). Then `mergePhotoDetail()`; `PhotoUpdateRequest.watermark_tone?`; `PhotoEdit.vue`: form field `watermark_tone`, row "Set Watermark" after the license with a `UFieldGroup` of three `UButton`s (`aria-pressed`, as `GallerySizesPreview.vue`), shown when `photo.watermark_tone !== null` and `!photoStore.isDetailPending`, sent only when shown and different from the loaded value (FR-140-13), never as `null` (the rule `sometimes` without `nullable` would answer 422 on every save while the choice is off); keys `gallery.photo.edit.set_watermark` and `gallery.photo.edit.watermark_tone_options.{auto,light,dark}` in `lang/en/gallery.php` and copied into the 25 other locales; hand check at 390 px and desktop width.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/utils/adaptPhotoTile.test.ts`  
  - `vp test resources/js/tests/v8/components/drawers/PhotoEdit.test.ts`  
  - `vp check --fix`  
  - `vp run typecheck`  
  - `php artisan test --filter=LangTest`

### I7 – Preview (Q-140-02 A)

- [x] T-140-18 – Red Vitest for the browser-side choice (FR-140-10, S-140-13).  
  _Intent:_ `resources/js/tests/v8/utils/watermarkTone.test.ts`: `meanLuma()` of a white, black and mixed `ImageData`; `chooseTone()` edges as T-140-04 (equal → light, `null` → light).  
  _Verification commands:_ `vp test resources/js/tests/v8/utils/watermarkTone.test.ts` (red).

- [x] T-140-19 – Preview page (FR-140-08, FR-140-10, S-140-10, S-140-13, UI-140-02, UI-140-03).  
  _Intent:_ red first in the existing `resources/js/tests/v8/views/admin/WatermarkPreview.test.ts`, with `SettingsService.setConfigs` mocked: Save sends `watermark_photo_id_dark` only after the field changed from its loaded value (S-140-13). Then `resources/js/v8/utils/watermarkTone.ts`; `WatermarkPreview.vue`: "Dark Watermark Image ID" under the light id (load like the light image, reuse placeholder and load error), `watermark_photo_id_dark` read with the other settings and sent on Save only when it differs from the loaded value (FR-140-10); `watermark_auto_color` and `watermark_dark_threshold` read only; while auto colour is on and a dark image is loaded, the switch (`UFieldGroup`, default Automatic), the overlay image it selects and the brightness line (canvas read of the displayed photo under the overlay rectangle) or the unreadable message, which any image from another origin gives (the `<img>` keeps no `crossorigin` attribute, FR-140-10); nine `watermark.preview.*` keys of the spec Appendix in `lang/en/watermark.php` and copied into the 25 other locales; hand check at 390 px and desktop width.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/utils/watermarkTone.test.ts`  
  - `vp test resources/js/tests/v8/views/admin/WatermarkPreview.test.ts`  
  - `vp check --fix`  
  - `vp run typecheck`  
  - `php artisan test --filter=LangTest`

### I8 – Docs and drift gate

- [x] T-140-20 – Roadmap, knowledge map, drift gate (FR-140-07).  
  _Intent:_ roadmap row #140; knowledge-map line for the per-photo light/dark choice and the re-stamp; drift gate table in [plan.md](plan.md); note the documentation-site follow-up (Watermarker settings, per-photo field, preview and re-apply note on lycheeorg.dev, separate repository).  
  _Verification commands:_ full PHP and frontend gate of the plan's Implementation Drift Gate.

### I9 – First review of the implementation PR

- [x] T-140-27 – Fresh size variants after a re-stamp (FR-140-12, FR-140-13, S-140-42).  
  _Intent:_ red case in `PhotoWatermarkToneTest` (sync queue, a mocked `do()` saving a new path: the response named the old one), then `update()` loads `size_variants` again after its replace jobs; red case in `PhotoEdit.test.ts`, then the form takes the response's size variants after a changed value.  
  _Verification commands:_  
  - `php artisan test --filter=PhotoWatermarkToneTest`  
  - `vp test resources/js/tests/v8/components/drawers/PhotoEdit.test.ts`

- [x] T-140-28 – Preview measurement and image loading (FR-140-10, S-140-13).  
  _Intent:_ red cases in `WatermarkPreview.test.ts`, then the light image's area measured whichever image is shown, a measure after the photo's box resizes, the latest request per image field only, the decode failure routed by the tone shown.  
  _Verification commands:_  
  - `vp test resources/js/tests/v8/views/admin/WatermarkPreview.test.ts`  
  - `vp check`  
  - `vp run typecheck`

- [x] T-140-29 – Texts and accepted limits (FR-140-08, FR-140-10, FR-140-11, FR-140-12).  
  _Intent:_ threshold, auto-colour and unavailable texts in 26 locales, the migration and the spec; French labels and help swapped back (all locales checked by script); FR-140-12 **Accepted limits** (6) and lifecycle step 5c updated.  
  _Verification commands:_  
  - `php artisan test --filter=LangTest`  
  - `php artisan test --filter=ConfigTranslationKeysTest`

## Notes / TODOs
- S-140-11 is existing behaviour, covered by `WatermarkerJobTest::testSkipsWhenAlreadyWatermarked`; it must stay green after T-140-15.
- T-140-21 … T-140-26 were added after the spec PR reviews and sit where they run (end of I4, start of I5; T-140-26 after T-140-22, both in `do()`; T-140-25 before T-140-23, which builds on it); existing IDs were not renumbered.
- Both migrations' `down()` are reviewed, not run in the suite (NFR-140-05).
- `php artisan typescript:transform` after T-140-12; commit `resources/js/lychee.d.ts` with it.
- Never run `php artisan test` unscoped or two test commands at once (shared SQLite test DB).
