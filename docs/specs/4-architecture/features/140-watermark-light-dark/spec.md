# Feature 140 – Watermark Light/Dark

| Field | Value |
|-------|-------|
| Status | Draft – specification ready for maintainer review; implementation not started (Q-140-01 … Q-140-03 resolved) |
| Last updated | 2026-12-25 |
| Owners | Siddo987 |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #140 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview

The SE Watermarker (`App\Image\Watermarker`, settings in category `Mod Watermarker`) stamps one watermark image on every size variant. A light logo disappears on bright photos and a dark logo on dark photos. With this feature (SE, off by default) an administrator sets a second, dark watermark; once per photo, Lychee measures the brightness of the area the watermark covers on the photo's largest watermarked size and stamps the dark watermark on all its sizes when that area is brighter than a threshold, the light one otherwise. Where the rule picks wrong, the owner sets the photo to Light or Dark in the v8 photo edit form, which re-stamps its watermarked sizes. The v8 watermark preview page shows the dark watermark, the measured brightness and the resulting choice before any photo is stamped.

Layers: one config migration (three rows) and one `photos` migration (`watermark_tone`, [ADR-140-01](../../../6-decisions/ADR-140-01-per-photo-watermark-tone.md)); `ConfigIntegrity::SE_FIELDS`; a new enum with a pure decision helper; one measuring method on `ImagickHandler`; `Watermarker::do()`; an optional `replace` flag on `WatermarkerJob`, which also takes the photo's file lock (`PhotoFileLock`, ADR-126-04), keeps its uniqueness lock in the shared store (`HasSharedUniqueLockTrait`, ADR-090-01) and catches every exception of its rounds (lifecycle below); four keys in `SettingsController::PHOTO_LISTING_COARSE_FLUSH_CONFIGS`; the optional `watermark_tone` field of `PATCH /api/v2/Photo` (`EditPhotoRequest`, `PhotoController::update()`), v2 `PhotoResource` and v3 `PhotoDetailResource` with their generated TypeScript types; the v8 photo edit form and the v8 watermark preview page; strings in every locale. No new route or CLI command; `ApplyWatermark` and the Watermark actions on photos and albums are unchanged, and no job carries a tone; `WatermarkerJob` itself changes (FR-140-12, FR-140-14, FR-140-15). v7 unchanged (it never sends the new field).

Decisions given by the contributor on 2026-12-25 (to be confirmed by the maintainers in review) are written as requirements below. All questions in [open-questions.md](open-questions.md) are resolved: Q-140-01 B (per-photo field, FR-140-09, FR-140-12, FR-140-13, ADR-140-01), Q-140-02 A (preview, FR-140-10), Q-140-03 B (once per photo, FR-140-03, FR-140-04, FR-140-11).

## Goals

- G1: a watermark stays readable on bright and on dark photos without manual work per photo, in the same colour on every size of a photo; where the automatic choice is wrong, the owner corrects that one photo without moving the threshold for all.
- G2: existing installations behave exactly as today until an administrator turns the feature on.
- G3: the choice is testable without images (pure helper), is measured once per photo with at most one extra image read, and can be checked on the preview page before any photo is stamped.

## Non-Goals

- N1: re-watermarking variants that already have a watermarked copy when a *setting* changes (same as every watermark setting today, FR-140-07). A "redo watermarks" action is a possible follow-up. Changing a photo's own field does re-stamp that photo (FR-140-12).
- N2: per-album rules (which albums get a watermark at all). The prototype has a site-specific album allow-list; a general version would be a separate feature.
- N3: more than two watermark images, colour (hue) matching, contrast or perceptual metrics (CIELAB L*), weighting the measurement by the logo's opaque pixels.
- N4: changes to who sees watermarked files (`watermark_public`, `watermark_logged_in_users_enabled`), to `watermark_original`, to the upload opt-out (Feature 015) or to the Watermark action and its confirmation (Feature 017); the `WatermarkerJob` it dispatches changes only as FR-140-12, FR-140-14 and FR-140-15 state.
- N5: v7 (its edit form gets no field and, never sending it, leaves the value as it is) and the GD handler (the Watermarker needs Imagick).
- N6: bulk edit of the per-photo field (several photos at once, album bulk edit, MCP tools): follow-up.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-140-01 | Three SE settings in `Mod Watermarker`, level 1, listed in `ConfigIntegrity::SE_FIELDS`, added by one `BaseConfigMigration` (DO-140-01): `watermark_auto_color` (`0\|1`, default `0`, order 16, requires `watermark_enabled`), `watermark_photo_id_dark` (`string`, default `''`, order 17, requires `watermark_enabled,watermark_auto_color`), `watermark_dark_threshold` (`int:0:100`, default `55`, order 18, requires `watermark_enabled,watermark_auto_color`). All `is_secret` and `is_expert` false. | Rows present after migrating; the settings page lists them under Watermarker (UI-140-01). | Standard config validation of `type_range` (a threshold outside 0 … 100 is refused). | — | None. | Contributor 2026-12-25 |
| FR-140-02 | The dark path is active only when watermarking runs today (unchanged guards: `watermark_enabled`, Imagick, light watermark resolved) and `watermark_auto_color` is on and `watermark_photo_id_dark` is not empty and resolves to the original size variant of a photo (current version, as the light lookup). Otherwise every variant gets the light watermark exactly as today, nothing is measured and the photo's field (FR-140-09) is not read. | Dark path active. | — | Dark id set but not found: light watermark, warning logged (FR-140-05). | `Log::warning`. | G2 |
| FR-140-03 | Measurement, once per photo whose field is `auto` (Q-140-03 B). The **reference variant** of a photo is the largest size variant the Watermarker would stamp: among its current-version size variants, the one with the lowest `type` from `ORIGINAL` to `THUMB` when `watermark_original` is on, from `MEDIUM2X` to `THUMB` when it is off; never `PLACEHOLDER`, `RAW` or `LIVE`. On the reference variant's own (unwatermarked) file, the light watermark is scaled and placed as today (`CoordinateCalculator::apply_scaling()`, `get_coordinates()`, `apply_shift()`); the mean Rec. 709 luma (0.2126 R' + 0.7152 G' + 0.0722 B' on the gamma-encoded sRGB values, scaled to 0 … 100) of its pixels inside that rectangle, clipped to the image bounds, is measured (DO-140-04). Alpha is ignored. A photo set to `light` or `dark` is not measured (FR-140-06). | One value 0 (black) … 100 (white) for the photo. | — | Reference variant missing or unreadable, Imagick error, empty clipped area, or a colour space that cannot be read as sRGB: no value (FR-140-05). | — | Contributor 2026-12-25; Q-140-03 B |
| FR-140-04 | Choice and composition. On `auto`, the photo's tone is dark when the measured luma is strictly greater than `watermark_dark_threshold`, light otherwise: threshold 100 never picks dark, threshold 0 picks dark unless the area is pure black. A photo set to `light` or `dark` gets that tone (FR-140-06, FR-140-09). The tone is used on every size variant of the photo that is watermarked. Per variant, the chosen image is scaled into that variant's box (`cloneAndScale`, aspect ratio kept) and given the same opacity (`cloneAndChangeOpacity(get_opacity())`); its position and shift are computed for its own scaled size. Both images should share the aspect ratio (the measured area is the light watermark's); the setting's help text says so. Square thumbnails and an absolute shift (in pixels) put the logo on other pixels than the measured area; the tone still follows the reference variant. File naming, disk and `short_path_watermarked` are unchanged. | Bright reference area: dark watermark on every size; dark reference area: light watermark on every size. | — | — | — | Contributor 2026-12-25; Q-140-03 B |
| FR-140-05 | Any failure in the dark path stamps the light watermark and logs a warning with the photo and variant ids and the reason; it never throws out of `do()` and never fails `WatermarkerJob` or the upload. A failed dark lookup or per-photo measurement gives the whole photo the light tone; a dark image that cannot be loaded or scaled for one variant gives that variant the light watermark. | Variants watermarked with the light image. | — | — | TE-140-01. | Contributor 2026-12-25 |
| FR-140-06 | The decision is taken by a pure helper (DO-140-02): `WatermarkTone::choose(WatermarkTone $photo_tone, bool $auto_color, bool $has_dark_watermark, int $threshold, \Closure $measure_luma): WatermarkTone`. It returns `LIGHT` without calling `$measure_luma` when auto colour is off or there is no dark watermark; `$photo_tone` without calling it when that is `LIGHT` or `DARK`; otherwise (`AUTO`) `DARK` when the closure returns a value greater than the threshold, `LIGHT` when it returns a smaller or equal value or `null` (measurement failed). It never returns `AUTO`. | Unit-tested without images. | — | — | — | AGENTS.md "Straight-line increments"; Q-140-01 B |
| FR-140-07 | No automatic re-watermarking when a setting changes. Changing any of the three settings leaves existing watermarked files as they are, as changing `watermark_photo_id`, size or position does today. The settings apply to variants watermarked afterwards: new uploads (`ApplyWatermark` pipe), the existing Watermark action on photos and albums (`Photo::watermark`, `Album::watermark`, which only fill variants without a watermarked copy), and the original remade by Feature 126's resize. Settings are read through `ConfigManager`, bound `scoped` (`AppServiceProvider`): a queue worker flushes it between jobs, so a running worker uses changed values from its next job on, without restart; a job already running keeps the values it loaded. The only re-stamp of existing copies is a change of a photo's own field (FR-140-12). | — | — | — | — | Contributor 2026-12-25 |
| FR-140-08 | Texts in `lang/en`: `documentation` and `details` keys for the three settings in `all_settings.php`; the edit-form keys in `gallery.php` (`photo.edit`); the preview keys in `watermark.php` (`preview`). Texts and keys in the Appendix. Each key is copied with the English text into the same place of the same file in every other `lang/<locale>/` (25 locales). | Settings page, edit form and preview show the texts. | `ConfigTranslationKeysTest`, `LangTest`. | — | — | [translating-lychee.md](../../../2-how-to/translating-lychee.md) |
| FR-140-09 | Per-photo field (Q-140-01 B, ADR-140-01). **Storage:** `photos.watermark_tone` (DO-140-05), `auto` (default), `light` or `dark`, cast to `WatermarkTone`; added by a reversible migration (`down()` drops the column); existing photos read `auto`, no backfill. **Edit:** `PATCH /api/v2/Photo` (API-140-01, `EditPhotoRequest`) takes an optional `watermark_tone` (`sometimes`, `Enum(WatermarkTone)`); absent leaves the value unchanged; `PhotoController::update()` stores it and adds it to the `wasChanged()` list that dispatches `PhotoSaved`, so the cached v3 details are evicted (as for `is_360`). **Read:** v2 `PhotoResource::$watermark_tone` and v3 `PhotoDetailResource::$watermark_tones` (API-140-02, API-140-03) carry the value only for a logged-in viewer while `Watermarker::is_tone_choice_enabled()` holds (module enabled as `is_module_enabled()`, `watermark_auto_color` on, `watermark_photo_id_dark` not empty; config reads only, no query); `null` / absent otherwise; TypeScript types regenerated. **Cache:** the cached v3 details follow that gate: changing `watermark_enabled`, `imagick`, `watermark_auto_color` or `watermark_photo_id_dark` in the settings flushes every cached photo listing, so `watermark_tones` appears or disappears at once (S-140-24). The four keys join `SettingsController::PHOTO_LISTING_COARSE_FLUSH_CONFIGS` (the details entries carry photo-listing tags, so the album-listing list would not reach them), as `lightroom_enabled` (FR-132-18) and `c2pa_enabled` (FR-138-08) do. **Watermarker:** reads the field with one single-column query on `photos` by `$size_variant->photo_id`, together with the tone (once per photo, FR-140-11) and only after the dark watermark resolved; never through `$size_variant->photo` (`Model::shouldBeStrict()` forbids lazy loading); a missing row reads as `auto`; the value goes to `choose()`. | A photo set to `light` or `dark` gets that watermark on every size watermarked afterwards and on its existing copies (FR-140-12), without measurement. | Unknown value: 422. | `dark` without a usable dark watermark: light (FR-140-02, FR-140-05). | TE-140-01 on fallbacks. | Q-140-01 B; contributor 2026-12-25; spec PR review feedback 2026-12-25 (cache) |
| FR-140-10 | Preview (Q-140-02 A), v8 `/admin/watermark` (`WatermarkPreview.vue`, UI-140-02). **Dark image:** a "Dark Watermark Image ID" input under "Watermark Image ID" (same placeholder, reload button, hint, load error), loading the photo's original like the light one; Save writes `watermark_photo_id_dark` with the other keys. **Choice:** while `watermark_auto_color` is on (read with the other Watermarker settings) and a dark image is loaded, a segmented "Watermark in preview: Automatic \| Light \| Dark" (default Automatic) sits above the preview and a line under it reads "Brightness under the watermark: 71 % (threshold 55 %) → dark watermark". Automatic shows the image the brightness rule picks: the mean Rec. 709 luma (formula of FR-140-03) of the displayed photo's pixels under the overlay rectangle, read from a canvas (DO-140-07), compared strictly with `watermark_dark_threshold`; Light and Dark show that image; the line stays. A photo's own field (FR-140-09) is not applied in the preview. `watermark_auto_color` and the threshold are edited on the settings page (UI-140-01) and only shown here. Otherwise the page is as today. The browser measures the variant it displays (medium or smaller), the server the reference variant: small differences are covered by the existing disclaimer. | Preview shows the dark or light watermark the rule picks and why. | — | Canvas unreadable (cross-origin image such as S3 without CORS, any exception): the line reads "Brightness not available in the browser for this photo: the light watermark is shown." and Automatic shows the light image (UI-140-03). | — | Q-140-02 A; contributor 2026-12-25 |
| FR-140-11 | Where the tone is resolved (Q-140-03 B). Inside `Watermarker::do()`: the Watermarker keeps the last photo id and its tone (a failed measurement kept as light); the photo's field (FR-140-09) is read in the same step. The upload pipe (`ApplyWatermark`, one Watermarker for all variants of a photo) therefore reads the field and measures once per photo; when the variant being stamped is the reference variant, the image already loaded is measured, otherwise the reference file is read once. `WatermarkerJob` (one per variant) and `ResizeOriginal` resolve the tone again the same way, from the same field, reference variant and settings, so all sizes get the same tone without passing anything: `ApplyWatermark` and the controllers' Watermark actions are unchanged, and no job payload carries a tone. `Watermarker` is not a container singleton (`resolve()` builds one per job), so the kept tone never outlives one job or one upload. A variant stamped on its own (the Watermark action filling a missing copy, the resize remaking the original, a re-stamp, FR-140-12) gets the tone of the current field, reference variant and settings: the same as the photo's other sizes unless the threshold, the dark id, size or position, `watermark_original` (which changes the reference variant) or the original changed in between. Sizes already watermarked are redone only by FR-140-12. | Every size of a photo gets the same tone. | — | Reference measurement failed: light for every size (FR-140-05). | — | Q-140-03 B |
| FR-140-12 | Re-stamp on change (decided, contributor 2026-12-25). When `update()` changes a photo's `watermark_tone` (`wasChanged`) while `Watermarker::is_tone_choice_enabled()` holds, it dispatches one `WatermarkerJob` with `replace: true` (DO-140-06) for each current-version size variant of the photo that has a watermarked copy (`is_watermarked`, from the `size_variants` relation `EditPhotoRequest` already eager-loads); sizes without a copy are left to the Watermark action (FR-140-07). The job runs as the [lifecycle](#watermarkerjob-lifecycle) below the table states; only the lifecycle describes its rounds, the old copy, cache invalidation, failures and the history row. **Why rounds:** every stamping job, first copy or replacement, reads the field again after each round (lifecycle step 5e), because the uniqueness lock (FR-140-15) drops the dispatch of a change saved while a job runs (a dispatch from inside `handle()` would be dropped too) (S-140-22), and a first-copy job that read the old value can save its copy after `update()` looked for copies to replace (S-140-25). **Paths of `do()`** (DO-140-03, every caller): `do()` returns `true` only when it wrote the copy and saved the row, and it never writes onto a file a row names: a size that already has a copy (a re-stamp) and, while the choice is active, a size whose `short_path` another size variant (any version, same disk) also uses get a fresh random path, as with `watermark_random_path` on; every other size is named as today. With `watermark_random_path` off the watermarked path is derived from `short_path` (`WatermarkGroupedWithRandomSuffixNamingStrategy::setFromSizeVariant()`): a re-stamp onto it would rewrite the served file before the new one is complete, and photos that share their files (`Rotate` gives every same-checksum duplicate of the rotated photo size variants with the rotated photo's `short_path`, `VersionChecksums::photosStoring()`) would share one watermarked file, so one photo's tone would rewrite the other's (S-140-31). With a fresh path the old copy stays served until the row names the new one, on every disk, without a move. Neither case changes today's files: no caller stamps a size that has a copy today (`ResizeOriginal` clears the path first, the job skips it), and with the choice off shared sizes all get the same image (NFR-140-01). Re-stamped copies therefore get a random path also with `watermark_random_path` off, which keeps naming first copies. A write that fails removes the file it started and leaves the row as it was (`false`, S-140-23). `ResizeOriginal::rewatermark()` (FR-126-05) also re-stamps through `do()` but deletes the old file first; the job does not follow that order. **Upload:** the upload pipe (`ApplyWatermark`) stamps through `do()`, not through this job, so it has no closing read: a value changed while an upload of the photo (or of a new version) is still stamping its sizes reaches the sizes that had a copy when `update()` ran; the others keep the value the upload read until the value changes again (accepted, plan risk). **Cost:** per watermarked size, the work of stamping it at upload (read the size's file and the chosen watermark, compose, write one JPEG), plus, on `auto`, one read of the reference variant unless the job's own variant is the reference (NFR-140-03); at most seven sizes per photo (`ORIGINAL` only with `watermark_original`); one job history row per size (FR-140-15); while the choice is active, two single-column reads of the field per round, and a further round only when the field changed during the previous one. On the `sync` queue this runs inside the save request; with a queue worker the save returns at once and the copies change when the jobs ran. | Existing copies show the latest stored tone, also when it changed while a job ran or before a first copy was saved (S-140-22, S-140-25); each photo sharing its files with another keeps its own copy (S-140-31); old copies and cached URLs as the lifecycle states (steps 4, 5d, 8). | — | Lifecycle steps 5c, 7 and 8 (S-140-19, S-140-23, S-140-30). | Lifecycle (job history row, `jobs` log). | Contributor 2026-12-25; Q-140-01 B; spec PR review feedback 2026-12-25 |
| FR-140-13 | v8 edit form (Q-140-01 B). `PhotoEdit.vue` gains a row "Set Watermark" after "Set License" with a segmented control Automatic \| Light \| Dark (`UFieldGroup` of `UButton`s with `aria-pressed`, as `GallerySizesPreview.vue`; UI-140-04), shown only when the photo carries a `watermark_tone` (FR-140-09) and its details are loaded (`!photoStore.isDetailPending`, as the GPS row). The value comes from the details merged into the photo (`mergePhotoDetail()` copies `watermark_tones[i]`; a bare tile has `null`); Save sends `watermark_tone` only while the row is shown (`PhotoUpdateRequest`), and the form reloads from the response. | Saved value shown after reload; changed copies re-stamped (FR-140-12). | Server 422 shown by the existing error toast. | — | — | Q-140-01 B; contributor 2026-12-25 |
| FR-140-14 | Watermark jobs take the photo's file lock (ADR-126-04; lifecycle steps 5b, 5c). `UploadSizeVariantToS3Job` copies a size's files to S3 and then saves `storage_disk` under `PhotoFileLock`; a stamp that reads the size before that save writes its new copy on the old disk and saves its path, so the row ends with a local path marked S3. A queued S3 upload can wait for a worker, so any stamp of the photo while its S3 uploads are pending can hit this, not only one right after an upload. Every `WatermarkerJob`, first copy or replacement, whatever the light/dark settings, therefore holds `PhotoFileLock` for its photo around reading its size again by id, `do()` and the row save, as the S3 upload does around its copy; nothing that may take the lock again runs under it (ADR-126-04). Only the two Watermark actions and `update()` dispatch a `WatermarkerJob`, none of them under the lock, so on the `sync` queue a job never waits for a lock its own caller holds. The lock lives in the default cache store (ADR-126-04): jobs of one worker always share it, and a writer in the web container shares it through a store common to both containers, which ADR-090-01 asks of every worker set-up (Diagnostics warn otherwise). The supplied worker runs one `queue:work` process, so the job and the S3 upload never wait for each other there; the 10 s wait matters for a writer in the web container (a rotation, a version change) or a second worker. | Path and `storage_disk` of a size always name the same disk; a stamp and an S3 upload of the photo never interleave (S-140-27). | — | Busy lock and a size gone: lifecycle steps 5b, 5c, 7 (S-140-27). | Lifecycle step 7. | ADR-126-04; spec PR review feedback 2026-12-25 |
| FR-140-15 | Identity, history and failure policy of `WatermarkerJob`, first copy or replacement, whatever the light/dark settings (lifecycle steps 1, 2, 4, 6 … 8). **Uniqueness store:** the job uses `HasSharedUniqueLockTrait` (ADR-090-01), so its uniqueness lock lives in the `database` cache store on an asynchronous queue and in the default store on `sync`, as for the recompute jobs. With the compose file's default `file` cache, the web container, which dispatches and takes the lock, and the worker container, which runs the job and releases it, keep separate caches: a lock in the default store is never released where it was taken and drops every later dispatch for the size for up to an hour (`uniqueFor`), today's Watermark action included. `ShouldBeUnique`, `uniqueId()` and `uniqueFor` stay as they are (S-140-29). **History identity:** Laravel builds the job before it checks the uniqueness lock, so the constructor writes no row (S-140-26); every attempt and `failed()` run on a fresh copy restored from the payload, so the row cannot be kept on the instance; and two sizes that share a `short_path` have different uniqueness locks, so a text made of the path alone would not tell their jobs apart (S-140-34). The constructor therefore draws a random id (`Str::uuid()`) for the row's text, `Watermark sizeVariant: <short_path> [<id>].` (the bracketed id as `GeodecodeLocationJob` writes its photo id; the path is shortened if needed so the id always fits the 200 characters of `jobs_history.job`); the text travels in the payload and finds the row again (S-140-28). **No retry:** the job catches every exception of its attempt and never calls `release()`, as `EmbedMetadataJob` and `ResizeOriginalJob` do and as the maintainers asked when the job was added (#3642: no retry logic in `WatermarkerJob`); the worker's attempt limit (`--tries=3`) then only applies to an attempt the worker ends itself (lifecycle step 8). `failed()` keeps its log and its existing branch for exception code 999 (nothing in `app/` throws that code). **Payload:** the job keeps its size's id, the photo id, the owner, `replace` and the row's text, not the model, as `UploadSizeVariantToS3Job`: a restored model fails before `handle()` when the size is gone, which would leave an open row behind; by id, a size deleted before the job or before a later attempt reaches the `SKIPPED` outcome (lifecycle step 5c). | One row per job that runs; a change saved after the size's previous job ended is stamped, whatever the cache driver (S-140-29); no exception of an attempt reaches the save request. | — | Lifecycle steps 7 and 8 (S-140-28, S-140-30). | Lifecycle step 7. | Maintainer review of #3642; ADR-090-01; spec PR review feedback 2026-12-25 |

### `WatermarkerJob` lifecycle

The only description of how a `WatermarkerJob` runs, first copy or replacement, whatever the light/dark settings: its rounds, the old copy, cache invalidation, failures and the history row. FR-140-12, FR-140-14 and FR-140-15 give the reasons; plan, tasks and ADR-140-01 refer to these steps.

1. **Dispatch.** Only `PhotoController::update()` (with `replace`, FR-140-12) and the Watermark actions on photos and albums (FR-140-07) dispatch the job, none of them under `PhotoFileLock`. The constructor keeps the size's id, the photo id, the owner, `replace` and the row's text with its random id (FR-140-15), and writes nothing.
2. **Uniqueness lock.** Laravel then takes `watermark:<size id>` for at most `uniqueFor` (3600 s) in the store of `uniqueVia()`: the `database` store on an asynchronous queue, the default store on `sync` (S-140-29). Lock held by an earlier job of the size: the dispatch is dropped and nothing is written (S-140-26). Otherwise the lock stays held until step 6, or until `failed()` in step 8, at the latest until it expires after `uniqueFor`.
3. **Queued.** On an asynchronous queue the job waits for the worker; on `sync` it runs at once inside the dispatching request. A change of the field while it waits needs no further job: the job reads the field when it runs.
4. **Attempt.** `handle()` runs on a copy restored from the payload. It takes the row with the job's text and owner, or creates it, and sets it `STARTED` (S-140-28, S-140-34). Everything after this, up to step 6, runs inside the catch of step 7. On an attempt after the first (`attempts()` above 1), the job first dispatches `PhotoSaved` for the photo, because the ended attempt may have saved a new path without step 5d (S-140-35).
5. **Rounds.** (a) While the choice is active, read the photo's field. (b) Take `PhotoFileLock` of the photo, waiting up to 10 s (FR-140-14); still busy: `LockTimeoutException`, step 7. (c) Under the lock, read the size by id in the current-version scope: gone, outcome `SKIPPED`; first round of a job without `replace` and the size already has a copy, outcome `SUCCESS` with nothing stamped (S-140-11), except on an attempt after the first while the choice is active, which stamps it again, because the copy may be the one its ended predecessor saved before a change of the field it never read (S-140-33); otherwise keep the old path and its disk and run `do()` on a new `Watermarker`, which writes to the path FR-140-12 gives (S-140-23, S-140-31): `false`, outcome `FAILURE`, the row and its file as they were (S-140-19). (d) After the lock, when `do()` replaced an old copy: dispatch `PhotoSaved` for the photo, so cached listings drop the old URL, then delete the old file from its disk (S-140-19), except when it is the path derived from a `short_path` another size variant shares, which another photo may point at or, with settings loaded before the choice was turned on, write under its own photo's lock (S-140-32). A delete that fails (`false` or an exception) is one `jobs` warning, as `ResizeOriginal::deleteQuietly()` logs for the resize's files, and changes nothing else. (e) While the choice is active, read the field again: changed since (a), next round, which replaces the copy just written (S-140-22, S-140-25); unchanged, or the choice off, outcome `SUCCESS`.
6. **End.** The outcome is written to the row, its only status write after step 4 (S-140-30); `handle()` returns and Laravel releases the uniqueness lock. A change saved after the last read of (e) and before that release is dropped (accepted, plan risk: no image or file work happens in that window).
7. **Exception after step 4's row** (the retry's `PhotoSaved`, a field read, the lock, `do()`, the round's `PhotoSaved`): caught and logged on the `jobs` channel with the size id and photo id; outcome `FAILURE`, then step 6. The size keeps the copy of the job's last completed `do()`, else its old one; an old file not deleted yet stays on disk, because cached listings may still name it. No `release()`, no new dispatch and no exception out of `handle()`: on a worker the attempt ends normally, on `sync` the dispatching request does not fail (S-140-27, S-140-30).
8. **Attempt ended outside step 7** (the worker's `--timeout`, a lost worker process, a database error on the row in step 4 or 6): that attempt writes no status, and the uniqueness lock stays held. If it ended after `do()` saved a new path and before step 5d, no later step deletes the old file (no row names it any more) and the cached listings keep its URL until the next `PhotoSaved`. On an asynchronous queue the worker starts the next attempt at step 4 (which dispatches that `PhotoSaved`), up to `--tries` (3 with the supplied worker); after the last, Laravel releases the uniqueness lock and calls `failed()` on a fresh copy, which takes the job's row, or creates it, sets `FAILURE` and dispatches `PhotoSaved` for the photo (S-140-28, S-140-35). On `sync` there is no next attempt: a database error reaches `failed()` at once, as above, and then the request; a process that dies runs neither, so its row stays `STARTED`, the cached listings keep their URLs until the photo's next `PhotoSaved`, and its uniqueness lock drops dispatches for the size until it expires (`uniqueFor`, one hour).
9. **Recovery and leftovers.** After `FAILURE` the job history shows the row and the `jobs` log the reason. A size still without a copy is filled by the Watermark action (FR-140-07); a copy that kept its old tone is stamped again by the next change of the field: choose another value, then the wanted one (saving the same value dispatches nothing), after a process that died on `sync` once its uniqueness lock has expired (step 8). An old file kept by step 5d, 7 or 8 stays on disk without a row naming it; nothing in Lychee removes it today (`lychee:ghostbuster` matches files against `short_path` only, plan follow-up).

Paths: S-140-18 (step 1); S-140-26, S-140-29 (2); S-140-28, S-140-34, S-140-35 (4, 8); S-140-11, S-140-23, S-140-31, S-140-33 (5c); S-140-19 (5c, 5d); S-140-32 (5d); S-140-22, S-140-25 (5e); S-140-27 (5b, 5c, 7); S-140-30 (7, 6).

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-140-01 | Default off: after the migrations `watermark_auto_color` is `0` and every photo's `watermark_tone` is `auto`; with auto colour off, no dark lookup, no read of the photo's field, no measurement, no re-stamp, and the watermarked files are produced exactly as today (whatever the setting, Watermark jobs follow the lifecycle, FR-140-14 and FR-140-15: lock, uniqueness store, history row and failure handling change, the file a first copy gets does not, and no caller stamps a size that has a copy while the choice is off); the field is neither sent nor offered in the edit form. | G2, safe rollout. | Existing `WatermarkerTest` unchanged and green; existing `WatermarkerJobTest` cases green with unchanged assertions (two mocks state the result of `do()`, FR-140-12); unit test asserts the measuring closure is not called (S-140-01); S-140-18 and S-140-20 cover the off state. | — | Contributor 2026-12-25 |
| NFR-140-02 | Straight-line code: the decision lives in `WatermarkTone::choose()`; the field read, the reference lookup and the last-photo memory in one private method of `Watermarker`; `do()` gains one call and one swap of the watermark handler, no nested branches; `do()` returns a `bool` and gains one fresh-path condition before it names the copy (FR-140-12 **Paths of `do()`**); `WatermarkerJob` gains the existing `HasSharedUniqueLockTrait` and implements the lifecycle with one private round method repeated while the field changed, one `try`/`catch` with a single status write after it, and one private find-or-create of its history row used by `handle()` and `failed()` instead of the row written in the constructor; `update()` one assignment and one filtered dispatch. | AGENTS.md | Review; phpstan. | — | AGENTS.md |
| NFR-140-03 | Cost: the measurement itself is one crop of the watermark area and a channel mean. On upload, one single-column read of the photo's field and at most one extra file read per photo (the reference variant, only when the photo is `auto` and the reference is not the variant being stamped); on the Watermark-action path, the same per `WatermarkerJob`. A photo set to `light` or `dark` is never measured. The dark image is loaded only when chosen. One lookup on the indexed `short_path` per size `do()` stamps without a copy while the choice is active and `watermark_random_path` is off (FR-140-12 **Paths of `do()`**), and one per replaced copy whose old path is the one derived from its `short_path` (lifecycle step 5d). With auto colour off, nothing extra is read. Re-stamping on change and the field reads of the job rounds: FR-140-12. | Upload throughput. | Review; S-140-15 shows the job path gives the same tone. | `ImagickHandler` | Q-140-03 B; Q-140-01 B |
| NFR-140-04 | Conventions and gates: license headers, `declare(strict_types=1)`, strict comparisons, no `empty()`, snake_case; `vendor/bin/php-cs-fixer fix`, `php artisan test --filter=<classes>`, `make phpstan`; `php artisan typescript:transform` after the resource changes; frontend gates `vp check --fix`, `vp run typecheck` and Vitest for the edit form and the preview page. | Quality | Gate output recorded in the plan's drift gate. | — | [coding-conventions.md](../../../3-reference/coding-conventions.md) |
| NFR-140-05 | Migrations reversible: the config migration's `down()` (inherited, final, from `BaseConfigMigration`) deletes its rows by key; the `photos` migration's `down()` drops `watermark_tone` (the per-photo values are lost with it, by design). No other table, column or row is touched. | Reversibility | `ConfigIntegrityTest`, `ConfigTranslationKeysTest` and `PhotoWatermarkToneTest` (column default) read the schema after the test DB migrates; both `down()` methods are reviewed, not run in the suite (the config one is the shared implementation; dropping a `photos` column would change the shared test database's schema). | `BaseConfigMigration`, ADR-140-01 | AGENTS.md |

## UI / Interaction Mock-ups

UI-140-01, Settings → Watermarker (rendered by the generic settings page from the config rows, no frontend code; the last two rows are greyed out until auto colour is on, through `required_keys`):

```
+------------------------------------------------------------------------+
| Watermarker                                                            |
|  …                                                                     |
|  Disable watermark opt-out during upload                    [ off ]    |
|  Choose the light or dark watermark automatically           [ off ]    |
|    Uses the dark watermark on a photo whose area under the watermark   |
|    is brighter than the threshold, otherwise the light one.            |
|  Dark watermark photo id           [                        ]  (grey)  |
|  Brightness from which the dark watermark is used, in %   [ 55 ] (grey)|
+------------------------------------------------------------------------+
```

UI-140-02, `/admin/watermark` with auto colour on and a dark image loaded (FR-140-10). New: the dark id field, the switch and the brightness line; everything else as today:

```
+--------------------------------+  +----------------------------------------------+
| Watermark Settings             |  | Live Preview                                 |
|  Watermark Image ID            |  |  Background Photo ID                         |
|  [ 24-character photo ID ] [↻] |  |  [ 24-character photo ID            ] [↻]    |
|  Dark Watermark Image ID   NEW |  |  Watermark in preview                   NEW  |
|  [ 24-character photo ID ] [↻] |  |  [*Automatic ][ Light ][ Dark ]              |
|  Photo ID of the dark version  |  |  ┌────────────────────────────────────────┐  |
|  of the watermark, …           |  |  │                                        │  |
|  Size (50%)    ─────●────      |  |  │             [ dark logo ]              │  |
|  Opacity (75%) ───────●──      |  |  │                                        │  |
|  Position  [3×3 grid]          |  |  └────────────────────────────────────────┘  |
+--------------------------------+  |  Brightness under the watermark: 71 %   NEW  |
| Shift / Offset   (unchanged)   |  |  (threshold 55 %) → dark watermark           |
+--------------------------------+  |  This preview gives an idea … (disclaimer)   |
                                    +----------------------------------------------+
                                                                 [ Save Settings ]
  Light / Dark: overlay shows that image, the brightness line stays.
  Auto colour off or no dark image loaded: no switch, no line, light overlay (as today).
  Phone width: the two columns stack (existing layout), switch buttons stay on one row.
```

UI-140-03, same page, brightness unreadable in the browser:

```
|  Watermark in preview                                   |
|  [*Automatic ][ Light ][ Dark ]                         |
|  ┌──────────────────────────────────────────────────┐   |
|  │              [ light logo ]                      │   |
|  └──────────────────────────────────────────────────┘   |
|  ⚠ Brightness not available in the browser for this     |
|    photo: the light watermark is shown.                 |
```

UI-140-04, v8 photo edit form (`PhotoEdit.vue`), last rows (FR-140-13):

```
+------------------------------------------------------------------------+
| Edit Photo: Sunset                                                [x]  |
|  …                                                                     |
|  360° photo         [ ]                                                |
|  Set License        [ CC BY-SA 4.0                          v ]        |
|  Set Watermark      [*Automatic ][ Light ][ Dark ]          NEW        |
|  [                              Save                                ]  |
+------------------------------------------------------------------------+
  Row shown only while the light/dark choice is active and the photo's
  details are loaded. Save with a changed value re-stamps the photo's
  watermarked sizes (FR-140-12).
  Phone width: label above the control (existing one-column layout).
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-140-01 | Auto colour off (default): light watermark on every variant, measuring closure not called, photo field not read, output as today. |
| S-140-02 | Auto colour on, dark id empty (or not resolving): light watermark, measuring closure not called. |
| S-140-03 | Auto colour on, dark id set, bright reference area (white fixture): dark watermark on every watermarked size. |
| S-140-04 | Auto colour on, dark id set, dark reference area (black fixture): light watermark on every watermarked size. |
| S-140-05 | Threshold edges: luma equal to the threshold → light; threshold 100 with luma 100 → light; threshold 0 with luma 0 → light, with luma > 0 → dark. |
| S-140-06 | Measurement fails (closure returns `null`): light. |
| S-140-07 | Dark id does not resolve to a photo: light watermark, warning logged, variant still watermarked, job succeeds. |
| S-140-08 | Watermark area partly outside the reference image (large shift): measured over the clipped part; nothing left after clipping → failure path, light. |
| S-140-09 | Config migration up: three rows with their defaults, level 1, listed in `SE_FIELDS`; down: rows gone, nothing else changed. |
| S-140-10 | Setting, edit-form and preview texts present in every locale. |
| S-140-11 | A variant that already has a watermarked copy is not redone by the Watermark action or a job without `replace` (existing `WatermarkerJobTest::testSkipsWhenAlreadyWatermarked`); a later attempt while the choice is active is the exception (S-140-33). |
| S-140-12 | Per-photo field: white photo set to `light` gets the light watermark on every size, black photo set to `dark` the dark one, measuring closure not called; `dark` with auto colour off or without a dark watermark → light; `auto` follows the brightness. |
| S-140-13 | Preview, auto colour on and a dark image loaded: Automatic shows the image the rule picks and the brightness line (strict comparison, edges as S-140-05); Light / Dark show that image; canvas unreadable → message and light; auto colour off or no dark image → page as today; Save writes `watermark_photo_id_dark`. |
| S-140-14 | Reference area dark while the thumbnail's own area is bright (FX-140-03, watermark top-left): the thumbnail gets the light watermark like the larger sizes. |
| S-140-15 | One variant stamped on its own with a fresh Watermarker (job path) gets the same tone as the photo's other sizes. |
| S-140-16 | Reference variant missing or unreadable: light watermark on every size, warning logged, variants still watermarked. |
| S-140-17 | `PATCH /api/v2/Photo` with `watermark_tone` `light`, `dark` or `auto` stores it; an unknown value → 422; field absent (v7 payload) → value unchanged. |
| S-140-18 | Changing the field on a photo with watermarked sizes while the choice is active: one `WatermarkerJob` with `replace` per watermarked current-version size, none for sizes without a copy; no job when the value did not change or the choice is off. |
| S-140-19 | Job with `replace`: a watermarked size is stamped again, not skipped, on a new path, also with `watermark_random_path` off; `PhotoSaved` is dispatched for the photo before the old file is deleted; when `do()` returns `false` the old copy, its file and the row stay and the history row is `FAILURE`. |
| S-140-20 | `watermark_tone` (v2) and `watermark_tones` (v3 details) carry the value for a logged-in viewer while the choice is active; `null` / absent for a guest or while it is off; the v8 detail merge copies it, a bare tile has `null`, and the edit-form row is shown only with a value. |
| S-140-21 | `photos` migration: existing photos read `auto`; `down()` drops the column. |
| S-140-22 | The photo's field changes while a job with `replace` runs, after the job read it: the job stamps a second round with the stored value before it ends; with an unchanged field it stamps once. |
| S-140-23 | `do()` on a size that already has a copy, `watermark_random_path` off: the copy is written to a new random path, the row names it, the old file is untouched, `true`; a write that fails leaves the row and the old file unchanged and no new file, `false`; a first stamp is named as today and returns `true`. |
| S-140-24 | Changing `watermark_enabled`, `imagick`, `watermark_auto_color` or `watermark_photo_id_dark` through the settings dispatches `PhotoListingCacheFlushRequested`, so cached details gain or lose `watermark_tones` at once. |
| S-140-25 | A job without `replace` stamps a first copy; the photo's field changes after the job read it and before the copy's path is saved: the job stamps a second round with the stored value, dispatches `PhotoSaved` and deletes the first copy when the path changed; with the choice off it stamps once without reading the field. |
| S-140-26 | A replace dispatch for a size whose job is still queued or running is dropped by the uniqueness lock and leaves no job history row; the job that runs writes exactly one. |
| S-140-27 | `PhotoFileLock` of the photo is held (an S3 upload): a `WatermarkerJob`, first copy or replacement, does not call `do()` before the lock is free, then stamps on the disk the row names; still busy after the wait: its row `FAILURE`, the old copy kept and the job neither released nor failed, on a worker connection as on `sync`; a size deleted while the job waited or before it started: `SKIPPED`, its row closed. |
| S-140-28 | An attempt ended by the worker after the job opened its `STARTED` row (timeout, lost process): the next attempt, a copy restored from the job's original payload (same random id), continues that row, and `failed()` on another copy restored from that payload sets it to `FAILURE`; one row in both cases; `failed()` without a row writes one `FAILURE` row. |
| S-140-29 | On an asynchronous queue (`queue.default` not `sync`) the job's uniqueness lock is in the `database` store, on `sync` in the default store, as for the recompute jobs. |
| S-140-30 | An exception inside a round (a mocked `do()` that throws, also in a second round after the first replaced the copy): `handle()` returns normally, the job is neither released nor failed, the exception is logged on the `jobs` channel and the job's one row ends as `FAILURE`; during a second round the row is still `STARTED` (no round writes `SUCCESS` before the job's last step). |
| S-140-31 | Two photos whose size variants share a `short_path` (as `Rotate` leaves same-checksum duplicates), `watermark_random_path` off, choice active, one photo set to `light`, the other to `dark`: `do()` gives each size its own watermarked file, and each photo's copy shows its own tone; with the choice off both get today's derived path. |
| S-140-32 | A replace job on a size whose `short_path` a size of another photo shares: an old copy at the path derived from that `short_path` is not deleted (the other photo may point at it or write it), an old copy at a fresh random path is; for an old copy of a size whose `short_path` nobody else uses, `delete()` returning `false` or throwing gives a `jobs` warning, the new copy stays and the outcome is `SUCCESS`. |
| S-140-33 | A first-copy job saved its copy, the field changed (the replace dispatch dropped by the job's uniqueness lock) and the worker ended the attempt before the closing read: the next attempt (`attempts()` 2) stamps the copy again with the stored value instead of skipping it, on the same history row; with the choice off it skips as today. |
| S-140-34 | Two jobs of one owner for two sizes that share a `short_path` (photos left sharing their files by `Rotate`), both with an open row: each job finds only its own row (its random id), so one ending `FAILURE` and the other `SUCCESS` leaves one row of each; `failed()` of one closes only its own. |
| S-140-35 | An attempt saved a new path and was ended by the worker before step 5d: the next attempt dispatches `PhotoSaved` for the photo before its rounds, also when its own stamp then fails; `failed()` after the last attempt dispatches it too. |

## Test Strategy

Failing tests are written before the code of each increment ([plan.md](plan.md)).
- **Models / Actions:** `tests/Unit/Enum/WatermarkToneTest.php` (`AbstractTestCase`) for S-140-01, 02, 05, 06, 12 (decision part). `tests/ImageProcessing/Image/WatermarkLightDarkTest.php` (as `WatermarkerTest`: `BaseImageHandler`, `RequiresImageHandler`, `RequireSE`) for S-140-03, 04, 07, 08, 12, 14, 15, 16, 23, 31: uploads FX-140-01, FX-140-02 and FX-140-03 with watermarking off, sets the white photo as light and the black photo as dark watermark (opacity 100), calls `Watermarker::do()` on their variants, and reads the pixel at the watermark centre of each watermarked file (black on every size of the white photo, white on every size of the black photo; on FX-140-03 with the watermark top-left, not black on the thumbnail although its own area is white; the reverse on photos whose field is `light` / `dark`). S-140-15 stamps one thumbnail with a fresh `Watermarker`; S-140-16 removes the reference variant's file; S-140-23 stamps one size again with `watermark_random_path` off, once normally and once on a disk that refuses the write; S-140-31 points a size of a second photo at the same `short_path` and stamps both, with the choice on and off. Regression: `WatermarkerTest` unchanged.
- **Jobs:** `tests/Unit/Jobs/WatermarkerJobTest.php` gains the re-stamp cases (S-140-19 with `Event::fake([PhotoSaved::class])`; S-140-22 and S-140-25 with a mocked `do()` that changes the photo's field on its first call, S-140-25 before it saves the first path; S-140-26 with `Queue::fake()`, two dispatches for one size; S-140-27 with the lock taken in the test, `PhotoFileLock` bound with a zero wait and `withFakeQueueInteractions()` (`assertNotReleased()`, `assertNotFailed()`); S-140-28 and S-140-35 with the job serialized before its first attempt and every later attempt and `failed()` run on a copy restored from that payload, the mocked `Watermarker` bound in the container; S-140-35 with `Event::fake([PhotoSaved::class])` and `attempts()` 2; S-140-29 as `RecomputeJobDispatchDedupTest` (`Config::set('queue.default', …)`, `uniqueVia()`); S-140-30 with a mocked `do()` that throws, once in the first round and once in a second round after it changed the field; S-140-32 with a second photo whose size shares the `short_path`, an old copy at the derived and at a random path, and a disk mock whose `delete()` returns `false`; S-140-34 with two jobs for two sizes sharing a `short_path`; S-140-33 with a job whose `attempts()` returns 2 on a size that already has a copy); its existing cases keep their assertions (S-140-11), and the two that mock a stamp state the result of `do()`.
- **REST API (v2/v3):** `tests/Feature_v3/Photo/PhotoWatermarkToneTest.php` (`BaseApiWithDataTest` of Feature_v3, as `Photo360EditTest`) for S-140-17, 18 (`Queue::fake()`, pushed jobs and their `replace` flag), 20 (v2 resource and v3 details, logged in and guest, choice on and off), 21 (default of a factory photo), 24 (`Settings::setConfigs` per gate key with `Event::fake([PhotoListingCacheFlushRequested::class])`, as `PhotoDetailsC2paFlagTest`).
- **Config / migration / strings:** `ConfigIntegrityTest`, `ConfigTranslationKeysTest`, `LangTest` (S-140-09, S-140-10).
- **Artisan commands:** none.
- **Frontend (v8):** Vitest `resources/js/tests/v8/utils/watermarkTone.test.ts` for the browser-side luma and choice (S-140-13); a case in `resources/js/tests/v8/utils/adaptPhotoTile.test.ts` for the detail merge (S-140-20); `vp check --fix`, `vp run typecheck`. The edit-form row and the preview page are checked by hand at phone (390 px) and desktop width; the result goes into the drift gate.
- **Docs/Contracts:** `php artisan typescript:transform` regenerates `resources/js/lychee.d.ts` (`App.Enum.WatermarkTone`, the two resource fields).

## Interface & Contract Catalogue

### Domain Objects
| ID | Description | Modules |
|----|-------------|---------|
| DO-140-01 | Configs `watermark_auto_color`, `watermark_photo_id_dark`, `watermark_dark_threshold` (FR-140-01). | migration, `ConfigIntegrity`, `lang/*/all_settings.php` |
| DO-140-02 | Enum `App\Enum\WatermarkTone: string` (`AUTO` = `auto`, `LIGHT` = `light`, `DARK` = `dark`) with the pure static `choose()` (FR-140-06), in the style of `MediaKind::of()`; `choose()` never returns `AUTO`. | enum, `Watermarker`, `Photo` cast, TypeScript |
| DO-140-03 | `Watermarker`: static `is_tone_choice_enabled()` (config reads only, FR-140-09); `do(SizeVariant): bool` and its paths (FR-140-12 **Paths of `do()`**); `do()` extended: dark lookup (as `check_watermark_image()`); tone per photo (field read, reference-variant query, last photo id and tone kept on the instance, measure through DO-140-04, `WatermarkTone::choose()`); swap of the scaled watermark handler, position for the chosen size, warnings (FR-140-02 … 05, FR-140-09, FR-140-11). | `App\Image\Watermarker` |
| DO-140-04 | `ImagickHandler::meanLuma(ImageDimension $area, int $x, int $y): float` (0 … 100, region clipped to the image, throws `ImageProcessingException` when nothing is left or Imagick fails). Imagick-only like `cloneAndCompose()`, not added to `ImageHandlerInterface`. | `App\Image\Handlers\ImagickHandler` |
| DO-140-05 | Column `photos.watermark_tone`, `string(5)`, not null, default `auto`, cast to `WatermarkTone` (FR-140-09, ADR-140-01). | migration, `App\Models\Photo` |
| DO-140-06 | `WatermarkerJob::__construct(SizeVariant $variant, int $owner_id, bool $replace = false)`, using `HasSharedUniqueLockTrait`; runs the [lifecycle](#watermarkerjob-lifecycle) (FR-140-12, FR-140-14, FR-140-15); keeps the size's id, photo id, owner, `replace` and row text, not the model. Existing callers unchanged. | `App\Jobs\WatermarkerJob` |
| DO-140-07 | `resources/js/v8/utils/watermarkTone.ts`: `meanLuma(data: ImageData): number` (0 … 100, formula of FR-140-03) and `chooseTone(luma: number \| null, threshold: number): "light" \| "dark"` (strict comparison, `null` → light) (FR-140-10). | `WatermarkPreview.vue` |

### API Routes / Services
| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-140-01 | REST PATCH /api/v2/Photo | Optional `watermark_tone` (`auto` \| `light` \| `dark`); absent = unchanged; a change re-stamps the photo's watermarked sizes (FR-140-12). | `EditPhotoRequest`, `RequestAttribute::WATERMARK_TONE_ATTRIBUTE`, response `PhotoResource` |
| API-140-02 | v2 `PhotoResource` (every endpoint returning it) | `watermark_tone: WatermarkTone \| null`, gated as FR-140-09. | `App\Http\Resources\Models\PhotoResource` |
| API-140-03 | REST GET /api/v3/Albums/{album_id}/Photos/details (and the search details tier, same builder) | `watermark_tones?: WatermarkTone[]`, gated as FR-140-09; the details cache key already contains the user id. | `QueryPhotoDetails::buildResource()`, `PhotoDetailResource` |

### CLI Commands / Flags
None.

### Telemetry Events
| ID | Event name | Fields / Redaction rules |
|----|-----------|---------------------------|
| TE-140-01 | `Log::warning` "Watermark light/dark: using the light watermark" | `photo_id`, `variant_id`, `reason` (dark photo not found, reference variant missing, measurement failed, dark image unusable). No paths, no user data. |

### Fixtures & Sample Data
| ID | Path | Purpose |
|----|------|---------|
| FX-140-01 | `tests/Samples/watermark/white.jpg` | Uniform white JPEG (about 800 × 600, a few KB): bright photo and light watermark. |
| FX-140-02 | `tests/Samples/watermark/black.jpg` | Uniform black JPEG, same size: dark photo and dark watermark. |
| FX-140-03 | `tests/Samples/watermark/split.jpg` | Landscape JPEG (about 1200 × 600), black on the left quarter, white elsewhere: with the watermark top-left, the reference variant's area is mostly black while the thumbnail's centre crop sees only white (S-140-14). |

### UI States
| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-140-01 | Settings rows | Three rows under Watermarker; dark id and threshold greyed out while auto colour is off. |
| UI-140-02 | Preview with light/dark | Auto colour on and a dark image loaded: Automatic / Light / Dark switch, overlay with the chosen image, brightness line. |
| UI-140-03 | Preview, brightness unreadable | Canvas cannot be read: message instead of the brightness line; Automatic shows the light watermark. |
| UI-140-04 | Edit-form row | "Set Watermark" with Automatic / Light / Dark after "Set License", only while the choice is active and the details are loaded. |

## Telemetry & Observability

No new events or metrics. Fallbacks to the light watermark log TE-140-01 so an administrator can see why a bright photo kept the light logo. Watermark jobs write the existing job history rows and log to the `jobs` channel as the `WatermarkerJob` lifecycle states (steps 5d, 7, 8). A diagnostics warning for an unresolvable dark id (mirroring `WatermarkerEnabledCheck` for the light one) is left as a follow-up.

## Documentation Deliverables

- [ADR-140-01](../../../6-decisions/ADR-140-01-per-photo-watermark-tone.md): per-photo `photos.watermark_tone`, its exposure, and the re-stamp on change.
- Implementation PR: roadmap row #140; knowledge-map line for the light/dark choice in the Watermarker; drift gate in [plan.md](plan.md).
- Follow-up outside this repository: the Watermarker settings page of the documentation site (lycheeorg.dev, separate docs repository) gains the three settings, the per-photo field with its re-stamp and the recovery of a failed one (lifecycle step 9), the preview and the note on re-applying (FR-140-07).

## Spec DSL

```
domain_objects:
  - id: DO-140-01
    configs:
      - {key: watermark_auto_color, type_range: "0|1", default: "0", level: 1, order: 16, required_keys: watermark_enabled}
      - {key: watermark_photo_id_dark, type_range: string, default: "", level: 1, order: 17, required_keys: "watermark_enabled,watermark_auto_color"}
      - {key: watermark_dark_threshold, type_range: "int:0:100", default: "55", level: 1, order: 18, required_keys: "watermark_enabled,watermark_auto_color"}
  - id: DO-140-02
    name: App\Enum\WatermarkTone
    cases: [auto, light, dark]
    method: "choose(WatermarkTone photo_tone, bool auto_color, bool has_dark_watermark, int threshold, Closure(): ?float measure_luma): WatermarkTone (never auto)"
  - id: DO-140-03
    name: Watermarker
    static: "is_tone_choice_enabled(): bool"
    do: "do(SizeVariant): bool; paths per FR-140-12 (fresh random path for a size with a copy, and for a shared short_path while the choice is active)"
    tone: "once per photo: photo field, else measured on the reference variant"
    reference_variant: "lowest type in ORIGINAL..THUMB if watermark_original, else MEDIUM2X..THUMB"
  - id: DO-140-04
    name: ImagickHandler::meanLuma
    returns: "float 0..100 (Rec. 709 luma, gamma-encoded sRGB)"
  - id: DO-140-05
    column: {table: photos, name: watermark_tone, type: "string(5)", nullable: false, default: auto, cast: WatermarkTone}
    adr: ADR-140-01
  - id: DO-140-06
    name: WatermarkerJob
    constructor: "(SizeVariant variant, int owner_id, bool replace = false)"
    unique: "ShouldBeUnique per size, uniqueFor 3600; uniqueVia from HasSharedUniqueLockTrait"
    runs: "the WatermarkerJob lifecycle of this spec (steps 1 to 9)"
    keeps: "size id, photo id, owner, replace, history text with a random id (not the model)"
  - id: DO-140-07
    name: resources/js/v8/utils/watermarkTone.ts
    functions: ["meanLuma(ImageData): number", "chooseTone(number|null, number): light|dark"]
routes:
  - {id: API-140-01, method: PATCH, path: /api/v2/Photo, field: watermark_tone, optional: true}
  - {id: API-140-02, resource: PhotoResource, field: watermark_tone}
  - {id: API-140-03, method: GET, path: "/api/v3/Albums/{album_id}/Photos/details", field: watermark_tones}
cli_commands: []
telemetry_events:
  - id: TE-140-01
    event: log.warning
fixtures:
  - {id: FX-140-01, path: tests/Samples/watermark/white.jpg}
  - {id: FX-140-02, path: tests/Samples/watermark/black.jpg}
  - {id: FX-140-03, path: tests/Samples/watermark/split.jpg}
ui_states:
  - {id: UI-140-01, description: Settings rows under Watermarker}
  - {id: UI-140-02, description: Preview with light/dark choice}
  - {id: UI-140-03, description: Preview brightness unreadable}
  - {id: UI-140-04, description: Edit-form row Set Watermark}
```

## Appendix

**Setting texts (`lang/en/all_settings.php`, FR-140-08; the migration's `description` / `details` columns carry the same English text):**

| Key | `documentation` | `details` |
|-----|-----------------|-----------|
| `watermark_auto_color` | Choose the light or dark watermark automatically | Uses the dark watermark on a photo when the area under the watermark on its largest watermarked size is brighter than the threshold, otherwise the light one (Watermark photo id); all sizes of a photo get the same one. A photo can be set to Light or Dark in its edit form. Applies to photos watermarked from now on; existing watermarked photos keep their watermark. |
| `watermark_photo_id_dark` | Dark watermark photo id | Photo Id (24 character sequence) of the dark version of the watermark, with the same aspect ratio as the light one. Empty: the light watermark is always used. |
| `watermark_dark_threshold` | Brightness from which the dark watermark is used, in % | Mean brightness of the area under the watermark: 0 = black, 100 = white. Lower values use the dark watermark more often; 100 never uses it. |

**Edit-form texts (`lang/en/gallery.php`, under `photo.edit`, FR-140-08, FR-140-13):**

| Key | Text |
|-----|------|
| `set_watermark` | Set Watermark |
| `watermark_tone_options.auto` | Automatic |
| `watermark_tone_options.light` | Light |
| `watermark_tone_options.dark` | Dark |

**Preview texts (`lang/en/watermark.php`, under `preview`, FR-140-08, FR-140-10; the dark id field reuses `watermark_photo_id_placeholder` and `watermark_load_error`):**

| Key | Text |
|-----|------|
| `watermark_photo_id_dark` | Dark Watermark Image ID |
| `watermark_photo_id_dark_hint` | Photo ID of the dark version of the watermark, with the same aspect ratio. Used on photos that are bright under the watermark. |
| `tone` | Watermark in preview |
| `tone_options.auto` | Automatic |
| `tone_options.light` | Light |
| `tone_options.dark` | Dark |
| `brightness_dark` | Brightness under the watermark: :value % (threshold :threshold %) → dark watermark |
| `brightness_light` | Brightness under the watermark: :value % (threshold :threshold %) → light watermark |
| `brightness_unavailable` | Brightness not available in the browser for this photo: the light watermark is shown. |

Every key above is copied with the English text into the same file and place of the 25 other locales (`ar`, `bg`, `cz`, `de`, `el`, `es`, `fa`, `fr`, `hu`, `id`, `it`, `ja`, `ko`, `nl`, `no`, `pl`, `pt`, `ru`, `sk`, `sv`, `tr`, `uk`, `vi`, `zh_CN`, `zh_TW`) so `LangTest` passes.

**Provenance.** Written from the SDD templates, following [AGENTS.md](../../../../../AGENTS.md). A prototype patch of the light/dark choice (same three settings, same formula, measured per size variant, with a fixed-tag override) has been running in production on one instance for at least two months. This specification decides once per photo instead (Q-140-03 B) and replaces the tags with a per-photo field in the edit form (Q-140-01 B).
