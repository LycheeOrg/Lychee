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
4. The Watermarker reads it with one single-column query on `photos` by the variant's `photo_id` on every `do()` call, only after the dark watermark resolved, never through `$size_variant->photo` (`Model::shouldBeStrict()`). Its reference-variant query reads the stamped variant's own version, also a pending set, and the shared-`short_path` lookup of decision 5 every version: `Watermarker` becomes a reviewed all-version reader under ADR-134-01 decision 6, listed in `SizeVariantVersionGuardTest::OPT_OUTS`. `light` and `dark` replace the measurement; `auto` keeps the brightness rule. With the choice inactive, the field has no effect.
5. Changing the value re-stamps the photo's existing watermarked copies (current version only): one `WatermarkerJob` with a new `replace` flag per size the Watermarker stamps, which replaces the copy the size has when it runs, as the spec's `WatermarkerJob` lifecycle states (the photo's file lock, the old copy, cache invalidation, failures, history). The decisions behind it, each with its reasons in the spec: a re-stamp is written to a fresh path, never onto a file a row names, and photos that share a `short_path` get their own copies while the choice is active (FR-140-12 **Paths of `do()`**); the job and the resize read the value and save the copy under the photo's file lock, and the job is unique only until it starts, with its own key for replacements, so neither a running nor a first-copy job drops an edit's dispatch (FR-140-12 **Edits during a job**, FR-140-15); every Watermark job holds the photo's file lock (ADR-126-04, FR-140-14); the job keeps its uniqueness lock in the shared store of ADR-090-01, adds no retry, as the maintainers asked when it was added (#3642), and finds its history row by a random id (FR-140-15). Copies can still keep an older tone in the cases FR-140-12 lists as **Accepted limits** (a new photo's upload, a new version, a replace job ending `FAILURE` or `SKIPPED`, a flushed queue); the next change of the value re-stamps them. `ResizeOriginal::rewatermark()` (FR-126-05) is not the pattern: it deletes the old file before calling `do()`. This is the only path that redoes existing copies; settings changes still do not (FR-140-07).

## Consequences

### Positive
- The override is explicit, hidden from visitors and needs no naming convention.
- The owner sees the corrected logo right after saving, not only on photos watermarked later.
- No measurement and no reference read for a photo set to `light` or `dark`.

### Negative
- One more column on `photos`, one more optional field on the edit endpoint and two resources, with generated TypeScript types.
- Saving a changed value costs one watermark job per size the Watermarker stamps (a size without a copy ends `SKIPPED`), and each replaced copy dispatches `PhotoSaved`, which recomputes the statistics and size of the photo's albums, and `PhotoVersionChanged`, which evicts the smart, tag and person listings `PhotoSaved` does not reach; on the `sync` queue all of it runs inside the save request, which can also wait up to 10 s per size for another writer of the photo's files (FR-140-12 **Cost**). A value changed while a job runs gets its own job. Queued Watermark jobs appear in the job history only once they start. Failures, retries and recovery follow the spec's lifecycle (steps 7 … 9): a re-stamp that fails in step 7, also one that waited 10 s for another writer of the photo's files, is not retried. Re-stamped copies get a random path also with `watermark_random_path` off. On an asynchronous queue each Watermark dispatch writes one `cache_locks` row.
- No bulk edit until a follow-up adds it.

## Alternatives Considered

- **A: two tag-name settings** (`watermark_tag_light`, `watermark_tag_dark`): no schema change and bulk editing through tags; but tags are public metadata, a convention to explain, and an extra query per variant.
- **C: no override:** smallest change; a wrong choice can only be fixed by moving the threshold for every photo.
- **Store the computed tone per photo** (raised in Q-140-03): saves the reference read per job; rejected there, the tone is resolved again by each caller.

## Security / Privacy Impact

- No new route or permission: the field is written under `PhotoPolicy::CAN_EDIT` and validated against the enum.
- Guests never receive the value.
- While a copy is re-stamped, the new copy is written to a fresh path and the old one stays in place until the row names the new one (FR-140-12 **Paths of `do()`**): there is no moment where a watermarked size falls back to the unwatermarked file or to a partly written one.

## Operational Impact

- Migration: one column with a constant default on `photos`; no data rewrite.
- Re-stamping writes one job history row per size and, per size, the same image work as stamping it at upload. Replaced copies are deleted, except the old files the lifecycle keeps (steps 5c, 7, 8); those stay on disk, so storage grows by one file per kept copy, and no row names them except a shared derived path step 5c keeps, which another size's row may still name. No Lychee command removes only those: `lychee:ghostbuster` lists every watermarked copy, live or old, as an orphan and with `--dryrun=0` would delete them all (lifecycle step 9, plan follow-up).
- A deleted old copy can still be named by a cached listing until the entry expires (`managed_cache_ttl`, default 3600 s), because cache eviction is best effort (lifecycle step 5c: a cache error, a listing stored after the eviction, or a worker whose cache the web container does not share, ADR-090-01).

## Links

- Related spec sections: `docs/specs/4-architecture/features/140-watermark-light-dark/spec.md` FR-140-06, FR-140-09, FR-140-11, FR-140-12, FR-140-13, FR-140-14, FR-140-15, the `WatermarkerJob` lifecycle, NFR-140-05
- Related ADRs: ADR-090-01 (`WatermarkerJob` keeps its uniqueness lock in the shared store), ADR-126-01 (the resize remakes the watermarked original through `Watermarker::do()`), ADR-126-04 (`WatermarkerJob` becomes a further writer that takes the photo's file lock), ADR-134-01 (current-version variants; `Watermarker` added to the reviewed all-version readers of its decision 6)
- Related issues / PRs: –
