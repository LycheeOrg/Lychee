# Open Questions – Feature 140

Open questions for [Feature 140](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-140-01~~ | 140 | Medium | Per-photo override of the automatic choice: two optional settings naming a "force light" and a "force dark" tag, empty = off, no schema change (A); a per-photo field with a control in the photo edit form (B); no override in this feature (C) | Resolved (B; contributor 2026-12-25, spec FR-140-06, FR-140-09, FR-140-11, FR-140-12, FR-140-13, NFR-140-05, S-140-12, S-140-17 … 21, UI-140-04; ADR-140-01) | 2026-12-25 | 2026-12-25 |
| ~~Q-140-02~~ | 140 | Medium | Watermark preview page: show the dark watermark, the measured brightness and the computed choice on the sample photo, with a light/dark switch (A); leave the preview as it is, follow-up later (B) | Resolved (A; contributor 2026-12-25, spec FR-140-10, S-140-13, UI-140-02, UI-140-03, DO-140-07; no ADR) | 2026-12-25 | 2026-12-25 |
| ~~Q-140-03~~ | 140 | Medium | Granularity of the choice: measure and decide per size variant (A); decide once per photo on its largest watermarked variant and use that tone on every size (B) | Resolved (B; contributor 2026-12-25, spec FR-140-03, FR-140-04, FR-140-05, FR-140-11, NFR-140-03, S-140-14 … 16; no ADR, no schema change) | 2026-12-25 | 2026-12-25 |

## Question Details

### ~~Q-140-01~~ — Per-photo override

**Outcome (contributor 2026-12-25): B.** A `photos.watermark_tone` column (`auto` default, `light`, `dark`; reversible migration, ADR-140-01), set in the v8 photo edit form by a row "Set Watermark" after the license field with a segmented control Automatic | Light | Dark, as in the contributor's draft mock-up (UI-140-04). `PATCH /api/v2/Photo` takes it as an optional field (absent = unchanged); the v2 photo resource and the v3 details send it to logged-in viewers while the light/dark choice is active. `WatermarkTone::choose()` takes the photo's value instead of a tag-forced tone; the Watermarker reads it with one query by `photo_id`, never by lazy-loading the photo. Option A's two tag settings are dropped. Changing the value re-stamps the photo's existing watermarked copies (decided, contributor 2026-12-25): checked in the code, `Watermarker::do()` already writes a new copy and points `short_path_watermarked` at it, and `ResizeOriginal::rewatermark()` (FR-126-05) already re-stamps an existing copy (it deletes the old file first; FR-140-12 writes the new copy first and deletes after, as amended after the spec PR review); only `WatermarkerJob::handle()` skips watermarked variants, so the job gains a `replace` flag. No new question (no Q-140-04). Bulk edit of the field is a follow-up (N6). (FR-140-06, FR-140-09, FR-140-11, FR-140-12, FR-140-13, NFR-140-05, S-140-12, S-140-17 … 21.)

**Context.** The brightness rule fails on some photos: a busy area that is bright on average but where the light logo reads better, or the reverse. The prototype lets the owner force a colour with two fixed tags (`wm-light` forces light, `wm-dark` dark, light wins when both are set) and re-applies the watermark afterwards. Tags are an existing per-photo field, edited in bulk, normalised to lower case (`Tag::from()`). Already-watermarked variants are not redone by the Watermark action (FR-140-07), so an override takes effect on variants watermarked afterwards.

**Option A (recommended): two optional tag-name settings.**
- Idea: `watermark_tag_light` and `watermark_tag_dark` (`string`, default `''` = disabled, SE, `Mod Watermarker`, orders 19 and 20). A photo carrying the named tag gets that watermark, whatever the brightness; light wins when both are present; forcing dark still needs the dark watermark.
- Spec impact: FR-140-09, DO-140-01 (five rows instead of three), `WatermarkTone::choose()` gains `?WatermarkTone $forced`; `Watermarker` reads the photo's tag names from `photos_tags` (no lazy loading of `$size_variant->photo`); S-140-12.
- Pros: ✅ no schema change, no UI work: tags are edited where they already are, in bulk too; ✅ proven in the prototype; ✅ off unless an administrator names a tag.
- Cons: ❌ tags are visible metadata (they show in the photo details and in tag albums); ❌ a convention to explain in the help text; ❌ one extra query per watermarked variant while a tag is configured.

**Option B: a per-photo field with UI.**
- Idea: a `photos.watermark_tone` column (`auto` / `light` / `dark`) with a selector in the v8 photo edit form and its own request validation.
- Spec impact: migration on `photos`, model cast, edit request and resource, TypeScript types, v8 form, ADR (schema change).
- Pros: ✅ explicit and hidden from visitors; ✅ no naming convention.
- Cons: ❌ schema change and API surface for a niche need; ❌ more code to review and maintain; ❌ no bulk edit without more UI.

**Option C: no override in this feature.**
- Idea: ship the automatic choice only; revisit an override when users ask.
- Spec impact: FR-140-09 and S-140-12 dropped.
- Pros: ✅ smallest change.
- Cons: ❌ a wrong automatic choice cannot be corrected except by changing the threshold for every photo.

**Next action**
None: B is folded into the spec and ADR-140-01 (status Proposed); maintainers confirm both in the spec PR review with the other contributor decisions. Implemented by T-140-10 … T-140-17.

### ~~Q-140-02~~ — Preview of the dark watermark

**Outcome (contributor 2026-12-25): A,** laid out as the contributor's draft mock-up (UI-140-02, UI-140-03): a "Dark Watermark Image ID" field under the existing image id, a segmented "Watermark in preview: Automatic | Light | Dark" and, under the preview, the line "Brightness under the watermark: 71 % (threshold 55 %) → dark watermark". The switch and the line appear while auto colour is on and a dark image is loaded; Automatic shows the image the brightness rule picks, measured in the browser with the server's formula; an unreadable canvas shows a message and the light watermark. Save writes the dark id with the other keys. Unlike the option text, auto colour and the threshold are not edited on the preview page (the draft has no controls for them): they stay on the settings page and the threshold is shown in the brightness line. (FR-140-10, S-140-13, DO-140-07.)

**Context.** `/admin/watermark` (`WatermarkPreview.vue`, v8) previews one watermark over a chosen photo with CSS and saves the watermark settings. It knows nothing of a second image. The three settings are editable on the generic settings page either way (UI-140-01).

**Option A (recommended): preview both and the computed choice.**
- Idea: a "Light / dark" box with auto colour, dark id and threshold; the overlay shows the watermark the server would choose for the preview photo, computed in the browser on a canvas with the same formula; a line shows the area brightness against the threshold; an Automatic / Light / Dark switch compares the images; Save writes the three settings (UI-140-02, UI-140-03).
- Spec impact: FR-140-10, S-140-13; about eight `watermark.preview.*` strings in every locale; a small pure util with Vitest; frontend gates.
- Pros: ✅ an administrator can tune the threshold before any photo is watermarked; ✅ shows why a given photo gets the dark or the light logo.
- Cons: ❌ frontend work in the same feature; ❌ the browser measures the medium variant, the server the photo's largest watermarked size, so values can differ slightly (the existing disclaimer covers it); ❌ images from another origin (S3) cannot be measured in a canvas.

**Option B: follow-up later.**
- Idea: ship the backend and the settings rows; extend the preview in a separate feature.
- Spec impact: FR-140-10, S-140-13, UI-140-02, UI-140-03 move to a follow-up; no frontend gates in this feature.
- Pros: ✅ backend-only PR, smaller review; ✅ the preview can be designed with feedback from real use.
- Cons: ❌ the threshold is tuned by trial on real uploads; ❌ the preview shows only the light logo meanwhile, which can mislead.

**Next action**
None: A is folded into the spec; maintainers confirm it in the spec PR review with the other contributor decisions. Implemented by T-140-18 and T-140-19.

### ~~Q-140-03~~ — Per size variant or per photo

**Outcome (contributor 2026-12-25): B.** The tone is decided once per photo and used on every size. "Largest variant" is defined as the **reference variant**: the largest size variant the Watermarker would stamp, i.e. the current-version variant with the lowest `type` from `ORIGINAL` to `THUMB` when `watermark_original` is on, from `MEDIUM2X` to `THUMB` when it is off (never `PLACEHOLDER`, `RAW`, `LIVE`); not the original when the original is not watermarked. The tone is not stored: each caller of `Watermarker::do()` resolves it again from the same reference variant and settings, and the Watermarker keeps the last photo id and its tone so the upload pipe measures once per photo. No schema change, no ADR (FR-140-03, FR-140-04, FR-140-05, FR-140-11, NFR-140-03, S-140-14 … 16).

**Amended 2026-12-25 after spec review:** the reference variant is taken from the stamped variant's own version, because a new version is stamped while it is still the pending set; only the measurement of an `auto` photo is kept, keyed by photo id and version, and the field is read on every call, because a web request shares one Watermarker across the jobs it runs on the `sync` queue (FR-140-03, FR-140-11, S-140-38, S-140-39).

**Context.** `Watermarker::do()` handles one size variant at a time: in the upload pipe (`ApplyWatermark` loops over the variants) and in `WatermarkerJob` (one job per variant). Thumbnails are square crops, so the area under the logo differs from the medium variant's. The prototype decides per variant.

**Option A (recommended): decide per size variant.**
- Idea: each variant is measured where its own watermark lands (FR-140-03).
- Spec impact: none beyond FR-140-03 as written.
- Pros: ✅ the logo is readable on each variant as it is actually shown; ✅ no state shared between jobs; ✅ simplest, proven in the prototype.
- Cons: ❌ a photo can show a dark logo on one size and a light one on another (for example thumb vs medium).

**Option B: decide once per photo.**
- Idea: measure the largest variant being watermarked (or the medium) and use that tone for every size of the photo.
- Spec impact: FR-140-03 changes; each `WatermarkerJob` would read the reference variant again, or the tone would be stored (new column, ADR).
- Pros: ✅ the same logo colour on every size of a photo.
- Cons: ❌ an extra image read per job or a schema change; ❌ the chosen tone can be wrong for a crop (thumb) where the logo lands on different pixels.

**Next action**
None: B is folded into the spec; maintainers confirm it in the spec PR review with the other contributor decisions.
