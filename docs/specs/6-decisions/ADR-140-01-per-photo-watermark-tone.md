# ADR-140-01: Per-photo watermark tone stored in `photos.watermark_tone`; changing it re-stamps the photo

- **Status:** Proposed
- **Date:** 2026-12-25
- **Related features/specs:** Feature 140 (docs/specs/4-architecture/features/140-watermark-light-dark/spec.md)
- **Related open questions:** Q-140-01, Q-140-03

## Context

Feature 140 stamps a light or a dark watermark on a photo, chosen once per photo from the brightness under the watermark on its reference variant (Q-140-03 B). The rule picks wrong on some photos (a busy area that is bright on average but reads better with the light logo, or the reverse). The owner needs to force the tone of one photo without changing the threshold for every photo.

Q-140-01 weighed two optional tag-name settings (A, no schema change), a per-photo field with a control in the photo edit form (B) and no override (C). The contributor chose B on 2026-12-25: tags are visible metadata (photo details, tag albums) and need a naming convention.

Affected modules: `photos` schema, `Photo` model, `EditPhotoRequest` / `PhotoController::update()`, v2 `PhotoResource`, v3 `PhotoDetailResource`, `SettingsController::PHOTO_LISTING_COARSE_FLUSH_CONFIGS`, `Watermarker`, `WatermarkerJob` (with `PhotoFileLock`), v8 photo edit form.

## Decision

1. `photos` gains `watermark_tone`, `string(5)`, not null, default `auto`, values of `App\Enum\WatermarkTone` (`auto`, `light`, `dark`), cast to that enum. Existing rows read `auto` through the default; no backfill. The migration is reversible: `down()` drops the column.
2. It is written only through `PATCH /api/v2/Photo` (optional `watermark_tone`; absent leaves the value unchanged, so v7 and other clients of the endpoint never touch it), under the existing `PhotoPolicy::CAN_EDIT`. Only the v8 photo edit form offers it; no bulk edit.
3. It is sent (`PhotoResource::$watermark_tone`, `PhotoDetailResource::$watermark_tones`) only to logged-in viewers while the light/dark choice is active (`watermark_enabled`, `watermark_auto_color` on, `watermark_photo_id_dark` set); `null` or absent otherwise. Changing one of the keys of that gate (with `imagick`, read by `is_module_enabled()`) flushes the cached photo listings through `PHOTO_LISTING_COARSE_FLUSH_CONFIGS`, as `lightroom_enabled` and `c2pa_enabled` do, so the cached details follow the gate.
4. The Watermarker reads it with one single-column query on `photos` by the variant's `photo_id`, once per photo, only after the dark watermark resolved, never through `$size_variant->photo` (`Model::shouldBeStrict()`). `light` and `dark` replace the measurement; `auto` keeps the brightness rule. With the choice inactive, the field has no effect.
5. Changing the value re-stamps the photo's existing watermarked copies (current version only): one `WatermarkerJob` with a new `replace` flag per copy. The job writes the new copy first: `Watermarker::do()` writes it to a new path, or, when the path stays the same (`watermark_random_path` off), to a temporary file moved onto that path once complete, and returns whether it succeeded. Only after a success with a changed path does the job dispatch `PhotoSaved` (cached listings drop the old URL) and delete the old file, unless it is the path derived from a `short_path` another photo's size shares, which that photo may point at or write under its own lock (a failed delete is only logged); a failure keeps the old copy and is recorded as `FAILURE`. While the choice is active, a size variant whose `short_path` another size variant shares (same-checksum duplicates after a rotation) gets its own watermarked file also with `watermark_random_path` off, so one photo's tone never rewrites another photo's copy. Every Watermark job that stamps, a replacement or a first copy, then reads the field again and stamps another round when it changed meanwhile: the per-variant `ShouldBeUnique` lock drops a dispatch made while a job runs, and a first copy saved after the edit was never seen as a copy to replace; for the same reason a later attempt of a first-copy job, after the worker ended the previous one, stamps an existing copy again instead of skipping it. Job history rows are not written in the constructor, because Laravel builds a job before it checks the lock and a dropped dispatch would otherwise leave a `READY` row behind; the constructor draws a random id for the row's text instead, and `handle()` and `failed()`, which run on fresh copies of the job, find the job's row by that text or create it, and `handle()` writes the row's status once, after the last round, so an attempt the worker ended, its retry and `failed()` keep one row. The job's uniqueness lock moves to the shared store of `HasSharedUniqueLockTrait` (ADR-090-01), so the worker releases the lock the web container took, whatever the cache driver. The job adds no retry, as the maintainers asked when it was added (#3642): `handle()` catches every exception of the rounds, records `FAILURE` and never calls `release()`. Every Watermark job, first copy or replacement, holds the photo's file lock (ADR-126-04) around reading its size again, `do()` and the save, so a stamp never interleaves with the S3 upload of the photo, which saves `storage_disk` under that lock; a lock still busy after 10 s ends the job as `FAILURE` with the old copy kept, on a worker as on the `sync` queue. The upload pipe stamps without a closing read, so a value changed while an upload is still stamping reaches only the sizes that had a copy at the edit (accepted). `ResizeOriginal::rewatermark()` (FR-126-05) is not the pattern: it deletes the old file before calling `do()`. This is the only path that redoes existing copies; settings changes still do not (FR-140-07).

## Consequences

### Positive
- The override is explicit, hidden from visitors and needs no naming convention.
- The owner sees the corrected logo right after saving, not only on photos watermarked later.
- No measurement and no reference read for a photo set to `light` or `dark`.

### Negative
- One more column on `photos`, one more optional field on the edit endpoint and two resources, with generated TypeScript types.
- Saving a changed value costs one watermark job per watermarked size; on the `sync` queue it runs inside the save request. A job stamps again when the value changed while it ran. Queued Watermark jobs appear in the job history only once they start. A Watermark job waits up to 10 s for another writer of the photo's files, then records `FAILURE`. A failed re-stamp is not retried: its copy keeps the old tone until the value changes again (a size without a copy until the Watermark action runs). On an asynchronous queue each Watermark dispatch writes one `cache_locks` row.
- No bulk edit until a follow-up adds it.

## Alternatives Considered

- **A: two tag-name settings** (`watermark_tag_light`, `watermark_tag_dark`): no schema change and bulk editing through tags; but tags are public metadata, a convention to explain, and an extra query per variant.
- **C: no override:** smallest change; a wrong choice can only be fixed by moving the threshold for every photo.
- **Store the computed tone per photo** (raised in Q-140-03): saves the reference read per job; rejected there, the tone is resolved again by each caller.

## Security / Privacy Impact

- No new route or permission: the field is written under `PhotoPolicy::CAN_EDIT` and validated against the enum.
- Guests never receive the value.
- While a copy is re-stamped, the old watermarked copy stays in place until the new one is completely written, also when the path stays the same (temporary file, then move): there is no moment where a watermarked size falls back to the unwatermarked file or to a partly written one.

## Operational Impact

- Migration: one column with a constant default on `photos`; no data rewrite.
- Re-stamping writes one job history row per size and, per size, the same image work as stamping it at upload; old copies and failed temporary files are deleted, so storage does not grow.
- With `watermark_random_path` off, a re-stamped copy keeps its URL and can be served from browser or proxy caches until they expire.

## Links

- Related spec sections: `docs/specs/4-architecture/features/140-watermark-light-dark/spec.md` FR-140-06, FR-140-09, FR-140-11, FR-140-12, FR-140-13, FR-140-14, FR-140-15, the `WatermarkerJob` lifecycle, NFR-140-05
- Related ADRs: ADR-090-01 (`WatermarkerJob` keeps its uniqueness lock in the shared store), ADR-126-01 (the resize remakes the watermarked original through `Watermarker::do()`), ADR-126-04 (`WatermarkerJob` becomes a further writer that takes the photo's file lock), ADR-134-01 (current-version variants)
- Related issues / PRs: –
