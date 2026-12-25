# Feature Plan 140 – Watermark Light/Dark

_Linked specification:_ [spec.md](spec.md)  
_Status:_ Draft – ready for maintainer review; Q-140-01 … Q-140-03 resolved, implementation not started  
_Last updated:_ 2026-12-25

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
An administrator sets a dark watermark next to the light one, checks the choice on the preview page and turns on `watermark_auto_color`; from then on each watermarked photo gets, on all its sizes, the watermark that stays readable on its largest watermarked size (G1, Q-140-03 B). Where the rule is wrong, the owner sets the photo to Light or Dark in the edit form and its watermarked sizes are re-stamped (Q-140-01 B). Installations that do not turn it on see no change (G2). Success: `WatermarkToneTest` (S-140-01, 02, 05, 06, 12), `WatermarkLightDarkTest` (S-140-03, 04, 07, 08, 12, 14, 15, 16, 23), `PhotoWatermarkToneTest` (S-140-17, 18, 20, 21, 24), `WatermarkerJobTest` (S-140-11, 19, 22, 25, 26, 27, 28, 29, 30), Vitest `watermarkTone.test.ts` (S-140-13) and `adaptPhotoTile.test.ts` (S-140-20) green; `WatermarkerTest`, `ConfigIntegrityTest`, `ConfigTranslationKeysTest`, `LangTest` green; `make phpstan`, `vendor/bin/php-cs-fixer fix`, `vp check --fix`, `vp run typecheck` clean.

## Scope Alignment
- **In scope:** FR-140-01 … FR-140-15, NFR-140-01 … NFR-140-05.
- **Out of scope:** N1 … N6 (re-watermarking existing files when a setting changes, album rules, other metrics, visibility settings, v7 and GD, bulk edit of the per-photo field).

## Dependencies & Interfaces
- `App\Image\Watermarker`, `App\Image\CoordinateCalculator`, `App\Image\Handlers\ImagickHandler` (`cloneAndScale`, `cloneAndChangeOpacity`, `cloneAndCompose`).
- `App\Enum\SizeVariantType` order (`ORIGINAL` = 1 … `THUMB` = 7: a lower value is a larger size) for the reference-variant query; the current-version scope of `SizeVariant` (Feature 134) applies to it as to the light-watermark lookup.
- `App\Models\Extensions\BaseConfigMigration`, `App\Http\Middleware\ConfigIntegrity::SE_FIELDS`, `App\Repositories\ConfigManager` (scoped binding in `AppServiceProvider`).
- Callers of `Watermarker::do()`, unchanged apart from the job's `replace` path: `ApplyWatermark` pipe, `WatermarkerJob`, `ResizeOriginal` (Feature 126; its `rewatermark()` re-stamps the original through `do()` but deletes the old file first, so FR-140-12 does not copy its order). `do()` returning a `bool` leaves the two callers that ignore it unchanged.
- `App\Actions\Photo\PhotoFileLock` (ADR-126-04), taken by `WatermarkerJob` as `App\Jobs\UploadSizeVariantToS3Job::withPhotoLock()` takes it (FR-140-14); `UploadSizeVariantToS3Job` (size kept by id, not as a model) and `EmbedMetadataJob` / `ResizeOriginalJob` (every exception caught in `handle()`) as patterns; `App\Jobs\Traits\HasSharedUniqueLockTrait` (ADR-090-01), used by `WatermarkerJob` (FR-140-15).
- Per-photo field (Q-140-01 B, [ADR-140-01](../../../6-decisions/ADR-140-01-per-photo-watermark-tone.md)): `App\Models\Photo` (cast, docblock), `App\Contracts\Http\Requests\RequestAttribute`, `App\Http\Requests\Photo\EditPhotoRequest`, `PhotoController::update()`, `App\Jobs\WatermarkerJob`, `App\Http\Resources\Models\PhotoResource`, `App\Http\Resources\V3\PhotoDetailResource` with `App\Actions\Photo\StructOfArrays\QueryPhotoDetails` (cached by `PhotoChildrenController::details()` under photo-listing tags), `App\Http\Controllers\Admin\SettingsController::PHOTO_LISTING_COARSE_FLUSH_CONFIGS`, `App\Events\PhotoSaved`, `resources/js/lychee.d.ts` (`php artisan typescript:transform`), `resources/js/services/photo-service.ts` (`PhotoUpdateRequest`), `resources/js/v8/utils/adaptPhotoTile.ts` (`adaptPhotoTile()`, `mergePhotoDetail()`), `resources/js/v8/components/drawers/PhotoEdit.vue`, `lang/*/gallery.php`.
- Preview (Q-140-02 A): `resources/js/v8/views/admin/WatermarkPreview.vue`, `lang/*/watermark.php`.
- Tests: `tests/ImageProcessing/Image/WatermarkerTest.php` (pattern for the new image test), `tests/Unit/Jobs/WatermarkerJobTest.php`, `tests/Feature_v3/Photo/Photo360EditTest.php` (pattern for the new API test), `tests/Unit/Middleware/ConfigIntegrityTest.php`, `tests/Unit/ConfigTranslationKeysTest.php`, `tests/Unit/LangTest.php`, `resources/js/tests/v8/utils/adaptPhotoTile.test.ts`.
- No new dependency.

## Assumptions & Risks
- **Assumptions:** the dark watermark has the light one's aspect ratio (help text, FR-140-04); variants are readable as sRGB by Imagick (they are generated as JPEG/WebP; a CMYK original as reference variant with `watermark_original` on goes through the conversion or the failure path).
- **Risks / Mitigations:**
  - Colour-space or Imagick API differences between ImageMagick 6 and 7 in the channel mean → measure on a clone converted to sRGB; any exception is the light fallback (FR-140-05); the new image test runs in CI with the `ImageProcessing` suite (job `ImageProcessing-2`).
  - Watermark area outside the reference image after a large shift (`apply_shift()` clamps only the anchor) → the region is clipped; an empty region is a failure (S-140-08).
  - Extra reads on the Watermark-action path: each `WatermarkerJob` reads the photo's field and, on `auto`, the reference variant once unless its own variant is the reference (NFR-140-03) → accepted with Q-140-03 B instead of a stored tone; on upload, the last-photo memory keeps it to one field read and at most one extra file read per photo.
  - Square thumbnails and an absolute shift put the logo on other pixels than the measured area, so a thumbnail can get the tone of the larger sizes although its own area would call for the other (S-140-14) → accepted with Q-140-03 B (same colour on every size).
  - The reference variant can change between stamps (`watermark_original` toggled, original resized), so a variant stamped later on its own can differ from its siblings (FR-140-11) → stated in the spec; no redo of existing copies when a setting changes (N1).
  - Re-stamp on the `sync` queue runs inside the save request: up to seven sizes, seconds for a large original with `watermark_original` on (FR-140-12) → accepted, same work as the upload; with a queue worker the save returns at once.
  - `WatermarkerJob` is `ShouldBeUnique` per variant and keeps its lock until `handle()` returns: a dispatch is dropped while a job for the same size is queued or running → a queued job reads the field when it runs; a running job, replacement or first copy, reads the field again after each round and stamps another round when it changed (FR-140-12, S-140-22, spec lifecycle step 5), so the change is applied without a second dispatch. The uniqueness itself is unchanged; its lock moves to the shared store (FR-140-15). What remains is a save committed after that last read but before the framework releases the lock (no image or file work in between); closing it too would need `ShouldBeUniqueUntilProcessing` plus a per-variant run lock for every Watermark job, which this feature does not take on.
  - A first-copy job (Watermark action) can read the old value before the edit and save its copy after `update()` looked for copies to replace, so no replace job reaches it → the same closing read and extra round as a replace job (FR-140-12, S-140-25); with the choice off no field is read (NFR-140-01).
  - Laravel builds a job before it checks the uniqueness lock, so a history row written in the constructor stays `READY` for a dropped dispatch; and every attempt of `handle()` and the call of `failed()` run on a fresh copy of the job restored from the payload, so a row created in `handle()` is not on the copy that `failed()` or a later attempt gets → no row in the constructor; `handle()` and `failed()` find the owner's newest `STARTED` row with the job's text (fixed in the payload) or create one, and `handle()` writes the row's status once, after the last round and its closing read (FR-140-15, S-140-26, S-140-28, S-140-30). The uniqueness lock keeps one job per size, so the open row is that job's; an open row left by a job that died without `failed()` (a process that dies on `sync`) is taken over by the next job of the size and closed. Laravel releases the uniqueness lock just before it calls `failed()`, so a job of the same size started in that instant on a second worker can take the same open row, which then ends with that job's status (history only, no file affected) → accepted. Queued Watermark jobs appear in the job history only once a worker starts them.
  - With `watermark_random_path` off, a re-stamped copy keeps its URL and browsers or proxies may show the old copy until their cache expires → accepted; the default (on) gives the new copy a new URL.
  - A failed re-stamp keeps the old copy (FR-140-12): `do()` writes onto the row's own path only through a temporary file moved into place, so a write that fails half-way (`watermark_random_path` off) never leaves a partial copy behind, and it returns `false`, so the job records `FAILURE` although `is_watermarked` stays true. No window where a watermarked size falls back to the unwatermarked file.
  - Cached v3 details carry the size-variant URLs: with `watermark_random_path` on, a response cached while the jobs were pending holds the old URL whose file the job deletes → the job dispatches `PhotoSaved` after the path changed and before the delete (FR-140-12); the edit-time `PhotoSaved` alone would not cover it.
  - Cached v3 details carry `watermark_tones` under the gate of FR-140-09 → the gate's four settings flush the photo listings (`PHOTO_LISTING_COARSE_FLUSH_CONFIGS`, S-140-24).
  - An API client can send `watermark_tone` while the light/dark choice is off: stored, nothing re-stamped, used on copies stamped after the choice is turned on → by design (the field has no effect while off, FR-140-02).
  - Log noise when the dark id is wrong (one warning per variant) → same volume as today's error for a missing light id; a diagnostics check is a follow-up.
  - Preview: canvas cannot read cross-origin images (S3 without CORS) → UI-140-03 message, light shown.
  - Upload window: `SetParent` lists a new photo before `ApplyWatermark` stamps its sizes, and the upload keeps the tone it read first, so a value changed in those seconds reaches only the sizes that had a copy at the edit → accepted and stated in FR-140-12 (**Upload**). A closing read in `ApplyWatermark` is not a small change: a new version is stamped under the photo's file lock with sizes that are not current yet, so the replace jobs (which take that lock, FR-140-14) would have to be dispatched by a further pipe after the lock is released and the version promoted, with the tone carried in the pipe state of both upload paths. The window is seconds on one photo; any later change of the value re-stamps every copy.
  - S3 upload and watermark job on the same photo: `UploadSizeVariantToS3Job` copies both files and then saves `storage_disk` under `PhotoFileLock`; a `WatermarkerJob`, first copy or replacement, that read the size before that save writes its new copy on the old disk and saves its path, leaving a local path marked S3. A queued S3 upload can wait for a worker, so any stamp while the photo's S3 uploads are pending can hit it → every `WatermarkerJob` takes the lock around reading its size again, `do()` and the save (FR-140-14, S-140-27). A lock still busy after 10 s ends the job as `FAILURE` with the old copy kept, on a worker as on `sync`; the S3 upload's `release(60)` is not copied, so contention never uses up the worker's attempts (FR-140-15) → accepted: the supplied worker runs one process, so the job and the S3 upload never wait for each other there; a busy lock needs another writer of the same photo's files for more than 10 s (a rotation in the web container, a second worker), and the recovery is lifecycle step 9.
  - Default compose file: `file` cache and a separate worker container. A uniqueness lock in the default store is taken in the web container's cache and released in the worker's, where it does not exist, so every later dispatch for the size is dropped for up to an hour, today's Watermark action included → `WatermarkerJob` uses `HasSharedUniqueLockTrait` (FR-140-15, S-140-29), as the recompute jobs do (ADR-090-01): on an asynchronous queue one `cache_locks` insert per dispatch and one delete when the job ends, nothing extra on `sync`.
  - No retry (FR-140-15): a passing failure (a busy file lock, a storage error) is not tried again by itself, and the copy keeps its old tone until the field changes again → accepted: the maintainers asked for no retry logic in this job (#3642); the job history row and the `jobs` log show the failure, and the recovery is the Watermark action for a missing copy or another change of the field (lifecycle step 9).

## Migration & Rollout
- **Config file:** `database/migrations/<YYYY_MM_DD>_000001_add_watermark_auto_color_configs.php`, dated on the day the implementation PR is written so it sorts after the newest migration on master (`2026_12_24_160000_change_header.php` when this plan was written). License header, `declare(strict_types=1);`, anonymous class extending `App\Models\Extensions\BaseConfigMigration` with `CAT = 'Mod Watermarker'` (the category exists since `2025_08_16_224208_add_config_watermarker.php`); `getConfigs()` returns the three rows of FR-140-01 with `description` / `details` in English (spec Appendix).
- **Schema file (ADR-140-01):** `database/migrations/<YYYY_MM_DD>_000002_add_watermark_tone_to_photos.php`, same date, plain `Migration`, license header, `declare(strict_types=1);`. `up()` adds `watermark_tone` `string(5)`, not null, default `'auto'` to `photos`; `down()` drops it. No backfill: existing rows read the default. Approved by the contributor on 2026-12-25 (Q-140-01 B; AGENTS.md escalation policy for persistence changes).
- **up / down:** config rows inserted and deleted by key (inherited, final); the column added and dropped. `down()` loses the per-photo values (expected). No other table, column or row changes.
- **Rollout:** default off (`watermark_auto_color = 0`, `watermark_photo_id_dark = ''`, every photo `auto`): upgrading changes nothing (NFR-140-01). The administrator sets the dark id (preview page or settings), checks the choice on the preview, then turns auto colour on.
- **Config caching / queue:** `ConfigManager` is bound `scoped`; queue workers flush scoped instances between jobs (comment in `AppServiceProvider`), so a running worker applies changed settings from its next job on, like every existing watermark setting; no restart needed. DB settings are not part of `php artisan config:cache`.
- **Re-applying:** existing watermarked files are not redone when a setting changes (FR-140-07). New uploads use the settings; the Watermark action on a photo or album fills variants that have no watermarked copy yet, with the photo's current tone (FR-140-11); variants that already have one keep it (a "redo watermarks" action is in the backlog). A change of a photo's own field re-stamps that photo's copies (FR-140-12).
- **Documentation site:** after merge, the Watermarker page of lycheeorg.dev (separate docs repository) gains the three settings, the per-photo field and its re-stamp, the preview and the re-apply note; tracked in T-140-20, not part of this repository's diff.

## Implementation Drift Gate
After the last task: map every FR/NFR/S row to code and tests in a table here, rerun the quality gate (`vendor/bin/php-cs-fixer fix`, `make phpstan`, `php artisan test --filter=` for `WatermarkToneTest`, `WatermarkLightDarkTest`, `WatermarkerTest`, `WatermarkerJobTest`, `PhotoWatermarkToneTest`, `ConfigIntegrityTest`, `ConfigTranslationKeysTest`, `LangTest`; `vp check --fix`, `vp run typecheck`, `vp test resources/js/tests/v8/utils/watermarkTone.test.ts resources/js/tests/v8/utils/adaptPhotoTile.test.ts`), record the hand check of the edit-form row and the preview at 390 px and desktop width, and record results, reviewers and lessons.

_Drift gate record: not run (implementation not started)._

## Increment Map

1. **I1 – Settings and strings** (FR-140-01, FR-140-08, NFR-140-05)
   - _Preconditions:_ spec and ADR-140-01 accepted.
   - _Steps:_ add the three keys to `ConfigIntegrity::SE_FIELDS` first (red: `ConfigIntegrityTest::testKeys`); migration (green); English `documentation` / `details` (red then green: `ConfigTranslationKeysTest`); copy to the 25 other locales (`LangTest`).
   - _Commands:_ `php artisan test --filter=ConfigIntegrityTest`, `--filter=ConfigTranslationKeysTest`, `--filter=LangTest`, `vendor/bin/php-cs-fixer fix`, `make phpstan`.
   - _Exit:_ rows present with defaults; strings in 26 locales.
2. **I2 – Decision helper** (FR-140-06, NFR-140-02)
   - _Steps:_ `tests/Unit/Enum/WatermarkToneTest.php` red (S-140-01, 02, 05, 06, 12; closure-not-called assertions); then `App\Enum\WatermarkTone` (`AUTO`, `LIGHT`, `DARK`) with `choose()`.
   - _Commands:_ `php artisan test --filter=WatermarkToneTest`, `make phpstan`.
   - _Exit:_ helper green, no I/O in it.
3. **I3 – Per-photo tone and composition** (FR-140-02 … 05, FR-140-07, FR-140-11, NFR-140-01, NFR-140-03; Q-140-03 B)
   - _Steps:_
     - fixtures FX-140-01 … 03 and `tests/ImageProcessing/Image/WatermarkLightDarkTest.php` red (S-140-03, 04, 07, 08, 14, 15, 16);
     - `ImagickHandler::meanLuma()` (S-140-08 green);
     - per-photo tone in `Watermarker`: dark lookup, reference-variant query, last photo id and tone kept on the instance, measurement on the loaded image when the variant is the reference (else one read of the reference file), `WatermarkTone::choose()` with `AUTO` until I4 reads the field, TE-140-01 on failure (S-140-16 green);
     - composition: load/scale/opacity of the dark image per variant, position for its size, warnings for a dark image that cannot be used (S-140-03, 04, 07, 14, 15 green); regression `WatermarkerTest`, `WatermarkerJobTest`.
   - _Commands:_ `php artisan test --filter=WatermarkLightDarkTest`, `--filter=WatermarkerTest`, `--filter=WatermarkerJobTest`, `make phpstan`, `vendor/bin/php-cs-fixer fix`.
   - _Exit:_ every size of the white fixture gets the dark watermark, every size of the black fixture the light one, the split fixture's thumbnail follows its reference variant; failures fall back without failing.
4. **I4 – Per-photo field** (FR-140-06, FR-140-09, FR-140-11, NFR-140-05, S-140-12, S-140-17, S-140-20, S-140-21, S-140-24; Q-140-01 B, ADR-140-01)
   - _Steps:_ `tests/Feature_v3/Photo/PhotoWatermarkToneTest.php` red (store, 422, absent, resources, default, settings flush); schema migration, cast, `RequestAttribute::WATERMARK_TONE_ATTRIBUTE`, `EditPhotoRequest`, `update()` (S-140-17, 21 green); `Watermarker::is_tone_choice_enabled()`, v2/v3 resources, `php artisan typescript:transform`, `adaptPhotoTile()` sets `watermark_tone: null` (S-140-20 API part green); red image cases for the field in `WatermarkLightDarkTest`, then the field read in the Watermarker's tone method (S-140-12 green); the four gate keys in `SettingsController::PHOTO_LISTING_COARSE_FLUSH_CONFIGS` (S-140-24 green, T-140-21).
   - _Commands:_ `php artisan test --filter=PhotoWatermarkToneTest`, `--filter=WatermarkLightDarkTest`, `--filter=WatermarkToneTest`, `php artisan typescript:transform`, `vp run typecheck`, `vendor/bin/php-cs-fixer fix`, `make phpstan`.
   - _Exit:_ the field is stored, exposed under its gate and decides the tone without measurement.
5. **I5 – Re-stamp on change** (FR-140-12, FR-140-14, FR-140-15, NFR-140-01, NFR-140-02, NFR-140-03, S-140-18, S-140-19, S-140-22, S-140-23, S-140-25 … S-140-30)
   - _Steps:_ red write-first cases in `WatermarkLightDarkTest`, then `do()` returning `bool` and writing onto the row's own path through a temporary file (S-140-23, T-140-22); red uniqueness-store cases, then `HasSharedUniqueLockTrait` on the job (S-140-29, T-140-25); red dropped-dispatch, caught-exception and retry cases, then the history row found or created by `handle()` and `failed()`, every exception of the rounds caught and one status write at the end (S-140-26, S-140-28, S-140-30, T-140-23); red lock cases, then `PhotoFileLock` in the job (S-140-27, T-140-24); red `replace` and first-copy cases in `WatermarkerJobTest` and dispatch cases in `PhotoWatermarkToneTest` (`Queue::fake()`); then the `replace` flag in `WatermarkerJob` (skip check; rounds for every job that stamps, while the choice is active, with a fresh `Watermarker`, `FAILURE` on `false`, `PhotoSaved` then delete of an old copy at another path, a further round while the field changed) and the filtered dispatch in `update()`.
   - _Commands:_ `php artisan test --filter=WatermarkLightDarkTest`, `--filter=WatermarkerTest`, `--filter=WatermarkerJobTest`, `--filter=PhotoWatermarkToneTest`, `vendor/bin/php-cs-fixer fix`, `make phpstan`.
   - _Exit:_ changing the field re-stamps exactly the photo's watermarked sizes with the latest stored value, including copies a running first-copy job saves after the edit; a failure keeps the old copy and is recorded; one history row per job that runs, closed once, none for a dropped dispatch; the uniqueness lock is released in whichever container runs the job; no failure is retried or thrown at the caller; no stamp interleaves with an S3 upload of the photo; nothing else is redone; every path of the spec's `WatermarkerJob` lifecycle has a scenario.
6. **I6 – Edit form** (FR-140-08, FR-140-13, UI-140-04, S-140-10, S-140-20)
   - _Steps:_ red case in `adaptPhotoTile.test.ts` (merge of `watermark_tones`); `mergePhotoDetail()`; `PhotoUpdateRequest.watermark_tone`; `PhotoEdit.vue` row after the license, `UFieldGroup` segmented control as `GallerySizesPreview.vue`, shown with a value and loaded details, sent only when shown; `gallery.photo.edit.*` strings in 26 locales.
   - _Commands:_ `vp test resources/js/tests/v8/utils/adaptPhotoTile.test.ts`, `vp check --fix`, `vp run typecheck`, `php artisan test --filter=LangTest`.
   - _Exit:_ the row saves the value and is hidden while the choice is off.
7. **I7 – Preview** (FR-140-08, FR-140-10, S-140-10, S-140-13, UI-140-02, UI-140-03)
   - _Steps:_ Vitest `resources/js/tests/v8/utils/watermarkTone.test.ts` red (luma of an `ImageData`, choice, edges); util `resources/js/v8/utils/watermarkTone.ts`; `WatermarkPreview.vue`: dark id field and save of `watermark_photo_id_dark`, switch, overlay choice, brightness line or unreadable message; `watermark.preview.*` strings in 26 locales.
   - _Commands:_ `vp test resources/js/tests/v8/utils/watermarkTone.test.ts`, `vp check --fix`, `vp run typecheck`, `php artisan test --filter=LangTest`.
8. **I8 – Docs and drift gate**
   - _Steps:_ roadmap row, knowledge-map line, drift gate record; note the documentation-site follow-up.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-140-01 | I2 / T-140-04, T-140-05; I3 / T-140-09 | regression: `WatermarkerTest` |
| S-140-02 | I2 / T-140-04, T-140-05 | |
| S-140-03 | I3 / T-140-06, T-140-09 | white fixture, every size |
| S-140-04 | I3 / T-140-06, T-140-09 | black fixture, every size |
| S-140-05 | I2 / T-140-04, T-140-05 | |
| S-140-06 | I2 / T-140-04, T-140-05 | |
| S-140-07 | I3 / T-140-06, T-140-09 | |
| S-140-08 | I3 / T-140-06, T-140-07 | |
| S-140-09 | I1 / T-140-01, T-140-02 | |
| S-140-10 | I1 / T-140-02, T-140-03; I6 / T-140-17; I7 / T-140-19 | `LangTest` |
| S-140-11 | existing `WatermarkerJobTest::testSkipsWhenAlreadyWatermarked` | unchanged behaviour without `replace` |
| S-140-12 | I2 / T-140-04, T-140-05; I4 / T-140-13 | decision in the helper, field read in the Watermarker |
| S-140-13 | I7 / T-140-18, T-140-19 | |
| S-140-14 | I3 / T-140-06, T-140-09 | split fixture, thumbnail follows the reference |
| S-140-15 | I3 / T-140-06, T-140-09 | one variant stamped with a fresh Watermarker |
| S-140-16 | I3 / T-140-06, T-140-08 | reference variant missing |
| S-140-17 | I4 / T-140-10, T-140-11 | |
| S-140-18 | I5 / T-140-14, T-140-15 | `Queue::fake()` |
| S-140-19 | I5 / T-140-14, T-140-15 | `PhotoSaved` before the delete, `FAILURE` on `false` |
| S-140-20 | I4 / T-140-10, T-140-12; I6 / T-140-16, T-140-17 | API gate, detail merge, form row |
| S-140-21 | I4 / T-140-10, T-140-11 | `down()` reviewed (NFR-140-05) |
| S-140-22 | I5 / T-140-14, T-140-15 | second round while the field changed |
| S-140-23 | I5 / T-140-22 | write-first onto the same path |
| S-140-24 | I4 / T-140-21 | `Event::fake()`, as `PhotoDetailsC2paFlagTest` |
| S-140-25 | I5 / T-140-14, T-140-15 | first copy saved after the edit |
| S-140-26 | I5 / T-140-23 | `Queue::fake()`, two dispatches for one size |
| S-140-27 | I5 / T-140-24 | lock taken in the test, zero wait, `FAILURE` without release |
| S-140-28 | I5 / T-140-23 | `STARTED` row of an ended attempt, fresh job for the same size and owner |
| S-140-29 | I5 / T-140-25 | `uniqueVia()` store per queue connection |
| S-140-30 | I5 / T-140-23; T-140-14, T-140-15 | throwing `do()` in the first round (T-140-23) and in a second round (T-140-14) |

## Analysis Gate

First run 2026-12-25, spec contributor (self-review; maintainer review pending): items 1, 3–6 pass, item 2 fail (Q-140-01 … 03 open).

Rerun 2026-12-25 after Q-140-03 was resolved (B), same reviewer: items 1, 3–6 pass, item 2 fail (Q-140-01 and Q-140-02 open); implementation blocked until both were resolved and items 1 and 2 rerun.

Rerun 2026-12-25 after Q-140-01 (B) and Q-140-02 (A) were resolved, same reviewer:
1. Specification completeness: **pass**. Goals, FR, NFR populated; FR-140-09 and FR-140-10 written as decided, FR-140-12 (re-stamp) and FR-140-13 (edit form) added, FR-140-06 and FR-140-11 updated for the photo's field, the tag settings removed; ASCII mock-ups for the settings rows (UI-140-01), the preview (UI-140-02, UI-140-03) and the edit-form row (UI-140-04); no Clarifications section.
2. Open questions review: **pass**. No Open entry: Q-140-01 … 03 resolved and struck through. Q-140-01 B adds a column to `photos`: [ADR-140-01](../../../6-decisions/ADR-140-01-per-photo-watermark-tone.md) (Proposed, for maintainer review) records it and is linked from the spec and the open-questions log. The re-stamp on change was checked against the code before it was specified (FR-140-12), so no further question was logged. Q-140-02 A needs no ADR (frontend only, no contract change beyond a config key that already exists).
3. Plan alignment: **pass**. Links to spec and tasks; success criteria match G1 … G3 and the scenario IDs; dependencies list the edit, resource, job and frontend files.
4. Tasks coverage: **pass**. Every FR maps to tasks (table below); each increment starts with failing tests (T-140-01, T-140-04, T-140-06, T-140-10, T-140-13 red cases first, T-140-14, T-140-16, T-140-18); success, validation and failure branches listed (S-140-01 … 21, including 422 in S-140-17, the failed stamp in S-140-19, the unreadable canvas in S-140-13); the per-photo field is split into four tasks and the re-stamp into two to stay ≤ 90 minutes.
5. Working-agreement compliance: **pass**. No new dependency. The persistence change (`photos.watermark_tone`) was approved by the contributor (Q-140-01 B) and is recorded in ADR-140-01 and the intent log. The optional request field follows `is_360` (v7 shares the endpoint and never sends it), not a compatibility shim. Decision extracted into a pure helper; field read, reference lookup and memory in one private method; one flag in the job. ADRs reviewed: ADR-121-02 (watermarked file keeps its static URL: unchanged), ADR-126-01 (resize remakes the watermarked original through `Watermarker::do()`: picks up this feature, and its `rewatermark()` is the re-stamp pattern; corrected in the rerun below: it deletes the old file first, so it is not), ADR-131-01 (optional edit-request field, absent = untouched: same pattern), ADR-134-01 (re-stamp and reference query on current versions only), ADR-120-02 (no schema-changing test added). None constrains this feature further.
6. Tooling readiness: **pass**. Commands listed per increment and task, including `php artisan typescript:transform` and the Vitest files.

**Outcome:** ready for implementation once the maintainers accept the spec and ADR-140-01.

Rerun 2026-12-25 after review feedback on the spec PR (six findings: a re-stamp request dropped by the job's uniqueness lock; cached details not flushed by the gate settings; a cached old URL after a re-stamp; the in-place overwrite contradicting the failure promise; a failed re-stamp recorded as success; the delete-first `rewatermark()` cited as write-first), same reviewer. Each finding was checked against the code first (`WatermarkerJob`, `Watermarker::do()`, `WatermarkGroupedWithRandomSuffixNamingStrategy`, `FlysystemFile`, `SettingsController`, `PhotoChildrenController::details()`, `ResizeOriginal::rewatermark()`); all six hold:
1. Specification completeness: **pass**. FR-140-09 (cache flush), FR-140-12 (rounds, write first, `do()` result, `PhotoSaved` before the delete), NFR-140-02, DO-140-03 and DO-140-06 amended; S-140-19 amended, S-140-22 … 24 added; no UI change.
2. Open questions review: **pass**. No Open entry; the fixes reuse existing patterns (coarse flush list, `PhotoSaved` after a file change, write then move) and raise no new question. ADR-140-01 decisions 3 and 5 amended (still Proposed).
3. Plan alignment: **pass**. Success criteria, dependencies, risks, I4 and I5 updated.
4. Tasks coverage: **pass**. New T-140-21 (flush) and T-140-22 (write first), each red first; T-140-14 and T-140-15 extended; IDs added, none renumbered; tests stay before code.
5. Working-agreement compliance: **pass**. No new dependency, no change to the job's uniqueness; the round is one private method of the job. ADR-126-01 re-read: `rewatermark()` is no longer cited as the re-stamp pattern (it deletes before stamping).
6. Tooling readiness: **pass**. Commands listed in I5 and the new tasks.

**Outcome:** unchanged, ready for implementation once the maintainers accept the spec and ADR-140-01.

Rerun 2026-12-25 after the second review of the spec PR (two findings: a first-copy job that read the old value before the edit is never re-stamped; a dispatch dropped by the uniqueness lock leaves a `READY` history row), same reviewer. Both checked against the code first and both hold: `update()` dispatches only for sizes with a copy, and the closing read applied only to replace jobs; `WatermarkerJob` writes its history row in the constructor, and `WatermarkerJob::dispatch()` builds the job before `PendingDispatch` checks the lock, while `ResizeOriginalJob` and `EmbedMetadataJob` already write theirs in `handle()`. The lock window left after the first review stays an accepted risk for the maintainers to judge (above, unchanged).
1. Specification completeness: **pass**. FR-140-12 (rounds for every stamping job while the choice is active, history row in `handle()`), NFR-140-01 … 03, DO-140-06 and the DSL amended; S-140-25 and S-140-26 added.
2. Open questions review: **pass**. No Open entry; both fixes follow existing code (the round of the first review; the history pattern of two other unique jobs). ADR-140-01 decision 5 and its consequences amended (still Proposed).
3. Plan alignment: **pass**. Success criteria, risks and I5 updated.
4. Tasks coverage: **pass**. New T-140-23 (red first); T-140-14 and T-140-15 extended; two existing `WatermarkerJobTest` mocks state the result of `do()`, assertions unchanged; nothing renumbered.
5. Working-agreement compliance: **pass**. No new dependency, no change to the uniqueness; NFR-140-01 kept (no field read while the choice is off).
6. Tooling readiness: **pass**. Commands unchanged.

**Outcome:** unchanged, ready for implementation once the maintainers accept the spec and ADR-140-01.

Rerun 2026-12-25 after the third review of the spec PR (two findings: a stamp can interleave with the S3 upload of the photo; a history row created in `handle()` is not on the fresh copy `failed()` runs on), plus a note on the upload window, same reviewer. Checked against the code first: `UploadSizeVariantToS3Job` copies and saves `storage_disk` under `PhotoFileLock` while `WatermarkerJob` takes no lock and `do()` writes on the refreshed `storage_disk`; the worker runs with `--tries=3`, and every attempt and `failed()` restore the job from its payload; `ResizeOriginalJob` and `EmbedMetadataJob` never reach `failed()` because they catch everything in `handle()`, which would drop the retries `WatermarkerJob` has today, so the row is found again instead. Both findings hold. Then every changed section was read again for gaps of the same kind: a size deleted by a rotation while the job waited for the lock, or between two attempts, which would have failed the model restore and left an open row (now kept by id and `SKIPPED`), a busy lock on the `sync` queue (now `FAILURE`, no unresolved row), the scope line (now up to FR-140-14).
1. Specification completeness: **pass**. FR-140-14 added (lock, trigger, busy and gone cases); FR-140-12 (lock around the stamp, history lookup, upload window stated), NFR-140-01, NFR-140-02, DO-140-06 and the DSL amended; S-140-27 and S-140-28 added.
2. Open questions review: **pass**. No Open entry; the lock follows ADR-126-04 and the S3 upload job, the history lookup needs no new storage. ADR-140-01 decision 5, its consequences and links amended (still Proposed); ADR-126-04 gains a further lock holder, recorded in ADR-140-01.
3. Plan alignment: **pass**. Scope, success criteria, dependencies, risks and I5 updated.
4. Tasks coverage: **pass**. New T-140-24 (red first); T-140-23 rewritten for the lookup (red first, still open); T-140-15 extended; nothing renumbered.
5. Working-agreement compliance: **pass**. No new dependency, no schema change, no change to the uniqueness; nothing that holds the file lock dispatches a `WatermarkerJob`. ADR-126-04 reviewed.
6. Tooling readiness: **pass**. Commands listed in T-140-23 and T-140-24.

**Outcome:** unchanged, ready for implementation once the maintainers accept the spec and ADR-140-01.

Rerun 2026-12-25 after the fourth review of the spec PR (three findings: the job's uniqueness lock kept in a cache the worker does not share with the web container; a round recording `SUCCESS` before the job's closing read; requeues on a busy file lock using up the worker's attempts), plus the reviewer's note that the maintainers asked for no retry logic in `WatermarkerJob`, same reviewer. Checked against the code and configuration first: `config/cache.php`, `.env.example` and the compose file default to the `file` store, and the worker is its own container; `WatermarkerJob` has no `uniqueVia()`, while the recompute jobs use `HasSharedUniqueLockTrait` (ADR-090-01); the supplied worker runs one `queue:work --tries=3 --timeout=3600`; Laravel 13 re-queues a released job with its attempt count, counts one attempt per reservation and fails a job over the limit before `handle()`; `CallQueuedHandler` releases a `ShouldBeUnique` lock after `handle()` unless the job was released, and just before `failed()`; the maintainer's review comment on #3642, the PR that added the job, reads "We do not want a retry logic". All three findings hold. The design was simplified instead of patched: the job catches every exception of its rounds, as `EmbedMetadataJob` and `ResizeOriginalJob` do (this reverses the previous rerun's choice to keep the worker's retries), so no `release()`, no `READY` state and no `sync`-only branch remain, and the status is written once at the end. The whole job was then written down as one lifecycle (spec, nine steps), and every requirement, scenario and task of the job was checked against it: FR-140-12, FR-140-14, FR-140-15, NFR-140-01 … 03, DO-140-06 and the DSL; S-140-11, 18, 19, 22, 25 … 30, each mapped to the step it walks; T-140-14, T-140-15, T-140-22 … T-140-25. Gaps found and fixed on the way: the second-round exception case moved to T-140-14 (it needs the rounds of T-140-15); an exception after a successful stamp leaves the new copy, not the old one, and can leave the replaced file on disk; the overview, FR-140-15 and NFR-140-01 claim only what the catch covers (a database error on the row still ends the attempt, step 8); the instant between Laravel's release of the lock and `failed()` is stated as a risk.
1. Specification completeness: **pass**. FR-140-15 and the `WatermarkerJob` lifecycle added; FR-140-12, FR-140-14, NFR-140-01, NFR-140-02, DO-140-06, the DSL, the overview, N4, the test strategy and the telemetry text amended; S-140-27 and S-140-28 rewritten, S-140-29 and S-140-30 added.
2. Open questions review: **pass**. No Open entry: the shared store reuses ADR-090-01, the failure handling follows the maintainers' stated wish and two existing jobs, so no exception for lock contention has to be asked for. ADR-140-01 decision 5, its consequences and links amended (still Proposed).
3. Plan alignment: **pass**. Scope (FR-140-15), success criteria, dependencies, risks (shared store, no retry, the `failed()` instant), I5 and the tracking tables updated.
4. Tasks coverage: **pass**. New T-140-25 (red first); T-140-23 and T-140-24 rewritten (not started, red first); T-140-14 and T-140-15 extended; nothing renumbered.
5. Working-agreement compliance: **pass**. No new dependency, no schema change; `ShouldBeUnique`, `uniqueId()` and `uniqueFor` unchanged; one existing trait added to the job. ADR-090-01 and ADR-126-04 reviewed.
6. Tooling readiness: **pass**. Commands listed in T-140-23 … T-140-25.

**Outcome:** unchanged, ready for implementation once the maintainers accept the spec and ADR-140-01.

| FR | Tasks |
|----|-------|
| FR-140-01 | T-140-01, T-140-02 |
| FR-140-02 | T-140-06, T-140-08 |
| FR-140-03 | T-140-06, T-140-07, T-140-08 |
| FR-140-04 | T-140-06, T-140-09 |
| FR-140-05 | T-140-04, T-140-06, T-140-08, T-140-09 |
| FR-140-06 | T-140-04, T-140-05, T-140-13 |
| FR-140-07 | T-140-09 (no new code: unchanged callers), T-140-20 (docs) |
| FR-140-08 | T-140-02, T-140-03, T-140-17, T-140-19 |
| FR-140-09 | T-140-10, T-140-11, T-140-12, T-140-13, T-140-21 |
| FR-140-10 | T-140-18, T-140-19 |
| FR-140-11 | T-140-06, T-140-08, T-140-09, T-140-13 |
| FR-140-12 | T-140-22, T-140-23, T-140-14, T-140-15 |
| FR-140-13 | T-140-16, T-140-17 |
| FR-140-14 | T-140-24, T-140-15 |
| FR-140-15 | T-140-25, T-140-23, T-140-24, T-140-14, T-140-15 |

## Exit Criteria
- Quality gate green: `vendor/bin/php-cs-fixer fix`, `make phpstan`, scoped tests listed above, `vp check --fix`, `vp run typecheck`, the two Vitest files.
- Resources changed: `php artisan typescript:transform` run and `resources/js/lychee.d.ts` committed.
- Roadmap row, knowledge-map line, drift gate recorded; documentation-site follow-up noted.
- Open questions resolved and struck through with their outcomes; ADR-140-01 accepted by the maintainers.

## Intent Log
- 2026-12-25: specification drafted from the contributor's brief. Read: AGENTS.md, `docs/Contribute.md`, coding conventions, the four feature templates, the analysis-gate checklist, the translation how-to, Features 015, 017, 134, 135; code of `Watermarker`, `WatermarkerJob`, `CoordinateCalculator`, `ImagickHandler`, `ConfigIntegrity`, `BaseConfigMigration`, `ConfigManager` binding, `WatermarkerEnabledCheck`, `WatermarkPreview.vue`, the watermark tests. The contributor's decisions (three settings, default off, Rec. 709 luma under the placed watermark, strict threshold, light fallback, no automatic re-watermarking, pure helper, tests first) are recorded as FR-140-01 … 08; the three remaining choices are logged as Q-140-01 … 03.
- 2026-12-25: the contributor answered Q-140-03 with B (once per photo, on its largest variant). "Largest variant" is written down as the reference variant: the largest size the Watermarker would stamp, the original only when `watermark_original` is on. The tone is resolved again by each caller of `Watermarker::do()` (no stored tone, no change to callers or job payloads), with the last photo id and tone kept on the Watermarker instance. Folded into FR-140-03, FR-140-04, FR-140-05, the new FR-140-11, NFR-140-03, S-140-03/04/08 and the new S-140-14 … 16, FX-140-03, the setting text; I3 re-planned and the wiring task split (T-140-08, T-140-09; later tasks renumbered).
- 2026-12-25: the contributor answered Q-140-01 with B and Q-140-02 with A, both as in the contributor's draft mock-ups (edit-form row "Set Watermark" with Automatic | Light | Dark after the license; preview with the dark id field under the light one, the switch and the brightness line). Option A's tag settings removed everywhere (DO-140-01 back to three settings). Read for this: `PhotoController::update()` and `watermark()`, `EditPhotoRequest`, `PhotoResource`, `PhotoDetailResource` / `QueryPhotoDetails`, `ManagedCachePhotoListingInvalidator`, `ResizeOriginal::rewatermark()`, `WatermarkGroupedWithRandomSuffixNamingStrategy`, `ApplyWatermark`, `PhotoEdit.vue`, `adaptPhotoTile.ts`, `GallerySizesPreview.vue`, ADR-131-01. Re-stamping on change is possible with existing pieces (`do()` writes a new copy and repoints the row; the resize already re-stamps this way; only the job's skip check is in the way), so the contributor's decision is specified as FR-140-12 instead of a new question. The persistence change was approved by the contributor (escalation policy) and recorded as ADR-140-01. Auto colour and the threshold stay on the settings page (the draft preview has no controls for them). Bulk edit left as a follow-up (N6). New tasks T-140-10 … T-140-19, docs task renumbered to T-140-20.
- 2026-12-25: review feedback on the spec PR (six findings, see the last Analysis Gate rerun) checked against the code and folded in. A change saved while a replace job runs: the job reads the field again and stamps another round, because its `ShouldBeUnique` lock is held until `handle()` returns (a dispatch from inside the job would be dropped too) and a second job per size running at the same time would race on the same file. The in-place write: a temporary file moved onto the path, so the failure promise holds instead of documenting a partial copy. New IDs S-140-22 … 24, T-140-21, T-140-22; nothing renumbered.
- 2026-12-25: second review of the spec PR (two findings, see the last Analysis Gate rerun) checked against the code and folded in: the closing read and extra round now apply to first-copy jobs too (S-140-25), and the job history row is written when `handle()` starts, as in `ResizeOriginalJob` and `EmbedMetadataJob` (S-140-26). New IDs S-140-25, S-140-26, T-140-23; nothing renumbered.
- 2026-12-25: third review of the spec PR (two findings and an upload-window note, see the last Analysis Gate rerun) checked against the code and folded in: FR-140-14 (every Watermark job takes `PhotoFileLock`), the history row found again by `handle()` and `failed()` instead of kept on the instance, the upload window stated in FR-140-12 as accepted with the reason in the risks. New IDs FR-140-14, S-140-27, S-140-28, T-140-24; T-140-23 rewritten (not started); nothing renumbered.
- 2026-12-25: fourth review of the spec PR (three findings and the maintainers' no-retry wish, see the last Analysis Gate rerun) checked against the code, the compose file and Laravel's queue code and folded in by simplifying: `HasSharedUniqueLockTrait` on the job, every exception of the rounds caught with one status write at the end, no `release()`; the job's whole lifecycle written down in the spec (FR-140-15 and the lifecycle section) and every job requirement, scenario and task checked against it. New IDs FR-140-15, S-140-29, S-140-30, T-140-25; S-140-27, S-140-28, T-140-23 and T-140-24 rewritten (not started); nothing renumbered.
- A prototype patch of the light/dark choice has been running on one instance for at least two months (same three settings and formula, per-variant decision, fixed-tag override, plus a site-specific album rule that is not proposed here). Differences from the prototype in this spec: one decision per photo on its reference variant instead of one per variant (Q-140-03 B); position recomputed for the dark image's own size; per-photo field in the edit form instead of tags, with a re-stamp on change (Q-140-01 B); preview of the choice (Q-140-02 A).

## Follow-ups / Backlog
- Feature 126: `ResizeOriginal::rewatermark()` deletes the old watermarked original before `do()` writes the new one; with the write-first `do()` of FR-140-12 it could keep the old copy until the new one is in place.
- Feature 126: `PhotoFileLock` takes the default cache store, so on a `file` cache split between the web and worker containers a rotation in the web container does not see a worker's lock (ADR-090-01 asks worker set-ups for a shared store and Diagnostics warn); taking it from `SharedCacheStore` (ADR-116-01) would remove that condition for every holder.
- "Redo watermarks" action that replaces existing watermarked copies (photo, album, or maintenance), so settings changes can be applied to old photos (N1).
- Bulk edit of the per-photo field: several selected photos, album bulk edit, MCP photo tools (N6).
- Diagnostics warning in `WatermarkerEnabledCheck` when auto colour is on and the dark id is empty or does not resolve.
- Per-album watermark rules as a separate feature (N2).
- Documentation site (lycheeorg.dev): Watermarker settings page.
