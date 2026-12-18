# Open Questions – Feature 134

Open questions for [Feature 134](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-134-01~~ | 134 | High | "Same photo raw": the photo row is kept and every size variant, RAW included, is versioned (A); the RAW variant stays current when the new upload brings none (B) | Resolved (B; owner 2026-12-15, spec FR-134-05, FR-134-16, S-134-11, S-134-12, ADR-134-01) | 2026-12-15 | 2026-12-15 |
| ~~Q-134-02~~ | 134 | High | What "same name" compares: the upload's file name without extension against the photo title (A); a new `photos.original_name` column, backfilled from the title (B); the title the upload would get, EXIF title first (C) | Resolved (A; owner 2026-12-15, spec FR-134-02, S-134-05) | 2026-12-15 | 2026-12-15 |
| ~~Q-134-03~~ | 134 | High | Who creates a version: the uploader owns the matched photo and the upload is trusted, else a new photo as today (A); also users with edit rights on the album (B); anyone who may upload into the album (C) | Resolved (A; owner 2026-12-15, `trusted` trust level only; spec FR-134-03, S-134-13 … 15) | 2026-12-15 | 2026-12-15 |
| ~~Q-134-04~~ | 134 | High | What a new version changes on the photo: file-derived fields and derived data (faces, NSFW, palette, Lightroom edit) refreshed, user-set fields kept (A); only checksums, type and size variants (B); everything as a fresh upload, except id and albums (C) | Resolved (A; owner 2026-12-15, spec FR-134-11, FR-134-12, S-134-18) | 2026-12-15 | 2026-12-15 |
| ~~Q-134-05~~ | 134 | High | Older versions in the UI: a v8 Versions section with download, make current and delete (A); stored only, no UI or API yet (B); listed and downloadable, no restore or delete (C) | Resolved (A; owner 2026-12-15, spec FR-134-15 … 18, API-134-01 … 04, UI-134-02 … 04) | 2026-12-15 | 2026-12-15 |
| ~~Q-134-06~~ | 134 | High | Edition of the setting: Pro (A); Supporter Edition (B); every edition (C) | Resolved (B; owner 2026-12-18, replacing A of 2026-12-15; spec FR-134-01, FR-134-15 … 18, DO-134-02) | 2026-12-15 | 2026-12-18 |
| ~~Q-134-07~~ | 134 | Medium | Several photos in the album share the name: no version, a new photo as today (A); the most recently uploaded one gets the version (B); the upload fails (C) | Resolved (A; owner 2026-12-15, spec FR-134-04, S-134-16) | 2026-12-15 | 2026-12-15 |
| ~~Q-134-08~~ | 134 | Medium | Retention: every version kept (A); a setting caps the number kept, oldest deleted at the shift (B); only one previous version (C) | Resolved (A; owner 2026-12-15, spec N8) | 2026-12-15 | 2026-12-15 |
| ~~Q-134-09~~ | 134 | Medium | Older versions in storage figures: counted in quota, user and album statistics (A); in quota and per-user totals only (B); never counted (C) | Resolved (A; owner 2026-12-15, spec FR-134-12, S-134-28) | 2026-12-15 | 2026-12-15 |
| ~~Q-134-10~~ | 134 | Medium | Matched photo has a live video: it stays attached to the photo (A); it is deleted with the new version (B); live photos are never versioned (C) | Resolved (A; owner 2026-12-15, spec FR-134-11, S-134-17) | 2026-12-15 | 2026-12-15 |
| ~~Q-134-11~~ | 134 | Medium | Upload outcome: a new `versioned` upload status, shown as "New version" in the v8 upload list (A); reported as `completed` (B) | Resolved (A; owner 2026-12-15, spec FR-134-09, UI-134-01) | 2026-12-15 | 2026-12-15 |
| Q-134-12 | 134 | Medium | How the v8 upload row learns it became a version (v8 never queries upload statuses): the last chunk's answer carries the outcome when the queue is `sync`, async uploads show Done (A); finished rows ask `Photo::uploadStatus` in batches and relabel (B); no label in the upload list (C) | Open | 2026-12-17 | 2026-12-17 |
| ~~Q-134-13~~ | 134 | Medium | Where the before/after comparison of versions shows: a full-screen modal opened from a Compare button on an older version (A); in the photo view, in place of the photo (B); inline in the drawer, at drawer width (C) | Resolved (B; owner 2026-12-18, spec FR-134-19, UI-134-05, S-134-34, S-134-35) | 2026-12-18 | 2026-12-18 |
| ~~Q-134-14~~ | 134 | Medium | Which versions the comparison shows: the chosen version against the current one, each side switchable to any version (A); always the chosen version against the current one (B); the chosen version against the next newer one (C) | Resolved (A; owner 2026-12-18, spec FR-134-19, UI-134-05, S-134-34) | 2026-12-18 | 2026-12-18 |

## Question Details

### ~~Q-134-01~~ — What "same photo raw" means

**Context.** The request says "new version, same photo raw, but new size variants". It may mean the photo *row* (the `photos` record keeps its id, albums, title, ratings), or the RAW size variant (`SizeVariantType::RAW = 0`, the camera file kept next to a converted JPEG original since Feature 020). A pro workflow fits the second reading: upload `DSC001.NEF`, edit it, export `DSC001.jpg`, upload that as a new version and still offer the NEF for download.

**Option A (recommended): the photo row is kept; every size variant is versioned, RAW included.**
- Idea: all rows of the photo in `size_variants` shift up by one; the new upload's variants (with a RAW only if the upload is a RAW file) become version 0.
- Spec impact: FR-134-05 shifts every row; no type is special.
- Pros: one rule, matches "pushes all the current versions up by 1"; making an older version current again restores exactly what it had.
- Cons: a JPEG export uploaded over a RAW photo leaves the current version without a RAW to download.

**Option B: the RAW stays current when the new upload brings none.**
- Idea: the RAW row is left at version 0 when the upload is not a RAW file; only the other variants shift.
- Spec impact: FR-134-05 excludes RAW from the shift in that case; restoring an older version needs a rule for which RAW goes with it.
- Pros: the camera file stays downloadable next to the edited export.
- Cons: versions no longer hold complete sets; restore and delete get special cases.

Owner selected B on 2026-12-15. The RAW stays at version 0 when the new upload brings none; a version restored without a RAW of its own keeps the current RAW (same rule). Normative outcome: spec FR-134-05, FR-134-16, ADR-134-01.

### ~~Q-134-02~~ — What "same name" compares

**Context.** No column stores the uploaded file name. The title is the EXIF/XMP title when the file has one, otherwise the file name without extension, cut to 100 characters (`LoadFileMetadata`, `HydrateMetadata`); users can rename photos. MySQL compares case-insensitively by default, SQLite and PostgreSQL do not.

**Option A (recommended): the upload's file name without extension against the photo title.**
- Idea: `IMG_1234.jpg` matches a photo titled `IMG_1234` in the album, whatever the extensions; exact, case-sensitive comparison (checked in PHP after the SQL lookup so every database agrees).
- Spec impact: FR-134-02; no schema change on `photos`.
- Pros: what users see as the name; a `.NEF` and its `.jpg` export match; no migration of existing photos.
- Cons: a renamed photo, or one titled from EXIF, no longer matches its file name.

**Option B: a new `photos.original_name` column.**
- Idea: store the file name without extension at upload; match on it; existing photos backfilled from their title.
- Spec impact: DO-134-04 new column and index, set in the create pipeline and the migration.
- Pros: survives renames and EXIF titles for new uploads.
- Cons: backfill is wrong for photos already renamed or titled from EXIF; one more column to keep in step.

**Option C: the title the upload would get (EXIF title first, then the file name).**
- Idea: compare the incoming photo's computed title with the album's titles.
- Spec impact: FR-134-02 runs after metadata extraction.
- Pros: consistent with how titles are made.
- Cons: two exports with the same EXIF title but different files collide; the file name the user sees in the upload list may not be what matched.

Owner selected A on 2026-12-15. Normative outcome: spec FR-134-02. Implementation note (2026-12-17): a web upload keeps the extension in the title (`IMG_1.jpeg`, `PhotoAddTest`), an import does not; to keep "whatever the extensions", a trailing media extension is dropped from the title too before comparing.

### ~~Q-134-03~~ — Who creates a version

**Context.** Albums can be shared with `grants_upload` (Feature 118), so the album can hold photos of other owners. Untrusted uploads are held for review (Feature 033, `is_validated = false`); a version would change a photo visitors already see without review. Duplicates of photos owned by someone else are already refused (`ThrowUnownedDuplicate`).

**Option A (recommended): owner of the matched photo, trusted upload only.**
- Idea: a version is made only when the uploader owns the matched photo (admins included) and the upload is trusted; otherwise a new photo is created as today.
- Spec impact: FR-134-03.
- Pros: nobody replaces another user's image; moderation stays intact.
- Cons: a collaborator with upload rights cannot push an edit of the owner's photo.

**Option B: also users with edit rights on the album.**
- Idea: owner, admin or `grants_edit` on the album; trusted uploads only.
- Spec impact: FR-134-03 checks `AlbumPolicy::CAN_EDIT`.
- Pros: a retoucher sharing the album can deliver edits.
- Cons: edit rights today do not let anyone change another user's image file.

**Option C: anyone who may upload into the album.**
- Idea: no extra check beyond the upload right.
- Spec impact: FR-134-03 is a no-op.
- Pros: simplest.
- Cons: any guest uploader can replace any photo with the same name.

Owner selected A on 2026-12-15; "trusted" is read as the `trusted` trust level (MONITOR and TRUST_BUT_VERIFY uploads make a new photo). Normative outcome: spec FR-134-03.

### ~~Q-134-04~~ — What a new version changes on the photo

**Context.** The photo row holds file-derived data (EXIF fields, `taken_at`, GPS, `mime_type`, `checksum`, `original_checksum`, 360° data, duration), user-set data (title, description, tags, licence, ratings, highlight and culling per album, purchasables), and data derived from the image in other tables (faces and their person links, NSFW findings, colour palette, Lightroom edit from Feature 132, placeholder). `HydrateMetadata` only fills empty fields, so a version has to overwrite on purpose.

**Option A (recommended): refresh what comes from the file, keep what the user set.**
- Idea: file-derived fields are rewritten from the new file (a field missing in the new file becomes empty); title, description, tags, licence, ratings, culling, albums and purchasables are kept; palette, placeholder and Lightroom edit are replaced; faces and NSFW findings of the photo are deleted and scanned again when auto-scan is on.
- Spec impact: FR-134-11.
- Pros: the photo describes the image it shows; face boxes never point at the wrong place.
- Cons: a date or location fixed by hand is lost; people tagged on the photo must be confirmed again.

**Option B: only checksums, type and size variants change.**
- Idea: every other field and every derived row stays.
- Spec impact: FR-134-11 limited to `checksum`, `original_checksum`, `mime_type`.
- Pros: nothing the user curated is lost.
- Cons: EXIF, palette, faces and Lightroom edit describe the previous image.

**Option C: everything as a fresh upload, except id and albums.**
- Idea: title and description too come from the new file.
- Spec impact: FR-134-11 runs the full standalone hydration.
- Pros: simplest to reason about.
- Cons: loses titles and descriptions the user wrote.

Owner selected A on 2026-12-15. The XMP rating and label mapping (Feature 132) is not applied to a version, as ratings and labels are kept; the Lightroom edit is replaced. Normative outcome: spec FR-134-11, FR-134-12.

### ~~Q-134-05~~ — Older versions in the UI

**Context.** The request describes the upload behaviour only. Without a way to see or get back an older version, its files only use disk space.

**Option A (recommended): a v8 Versions section with download, make current and delete.**
- Idea: the photo details drawer lists the versions (number, dimensions, size; the current one marked) for users who may edit the photo; each older version can be downloaded, made current (it moves to 0, the ones above it shift up by one) or deleted. New v3 endpoints; v7 unchanged.
- Spec impact: FR-134-10, API-134-01 … 04, UI-134-01.
- Pros: versions are useful, not only stored; restore uses the same shift.
- Cons: the largest scope; restore and delete need their own rules (sold variants, gaps in numbers).

**Option B: stored only, no UI or API now.**
- Idea: this feature only creates and keeps versions; a later feature exposes them.
- Spec impact: FR-134-10 deferred, a non-goal.
- Pros: the smallest increment.
- Cons: no way to undo an unwanted version.

**Option C: listed and downloadable, no restore or delete.**
- Idea: Option A without the two write actions.
- Spec impact: FR-134-10 read-only, API-134-01 … 02.
- Pros: older files reachable at little cost.
- Cons: undo means downloading and uploading again, which creates yet another version.

Owner selected A on 2026-12-15. Restore reads the photo metadata from the restored original; delete closes the gap in numbers; the setting governs creation only, managing versions needs Pro. Normative outcome: spec FR-134-15 … 18.

### ~~Q-134-06~~ — Edition of the setting

**Context.** Recent features: culling Pro (129), magic link Pro (130), Lightroom display SE (132). `pro.md` lists versions among the gaps for professional photographers.

**Option A (recommended): Pro.**
- Idea: `photo_versioning_enabled` level 2.
- Spec impact: FR-134-01, `ConfigIntegrity` Pro list.
- Pros: aligned with the pro workflow features it belongs to.
- Cons: SE and free instances cannot use it.

**Option B: Supporter Edition.**
- Idea: level 1.
- Pros: a wider audience.
- Cons: none specific.

**Option C: every edition.**
- Idea: level 0.
- Pros: available to everyone.
- Cons: no edition incentive.

Owner selected A on 2026-12-15. Normative outcome: spec FR-134-01.

Owner changed the answer to B on 2026-12-18 ("let's downgrade to SE instead of Pro"): the setting is level 1, creating and managing versions need SE (Pro and Signature included). Normative outcome: spec FR-134-01, FR-134-15 … 18, DO-134-02; plan I15.

### ~~Q-134-07~~ — Several photos in the album share the name

**Context.** Albums can already hold photos with the same title (duplicates by name are allowed today).

**Option A (recommended): no version, a new photo as today.**
- Idea: versioning applies only when exactly one photo matches.
- Spec impact: FR-134-04.
- Pros: never picks the wrong photo.
- Cons: albums that already have duplicate names never get versions for them.

**Option B: the most recently uploaded photo gets the version.**
- Idea: order matches by `created_at`, newest first.
- Pros: always versions.
- Cons: may pick a photo the user did not mean.

**Option C: the upload fails.**
- Idea: an error naming the conflict.
- Pros: explicit.
- Cons: breaks batch and server imports.

Owner selected A on 2026-12-15. Candidates are counted after the media-kind filter. Normative outcome: spec FR-134-04.

### ~~Q-134-08~~ — Retention

**Context.** The requested shift needs no maximum, so nothing limits the count.

**Option A (recommended): every version kept.**
- Idea: no limit; deleting older versions comes from Q-134-05.
- Spec impact: none beyond FR-134-05.
- Pros: as requested; nothing lost silently.
- Cons: storage grows with every re-upload.

**Option B: a setting caps the number kept.**
- Idea: `photo_versions_max` (for example default 0 = keep all); after the shift, versions above the cap are deleted (sold variants kept, as on photo delete).
- Spec impact: FR-134-05 adds a delete step; one more setting.
- Pros: bounded storage.
- Cons: deletion during upload; a sentinel value for "no cap".

**Option C: only one previous version.**
- Idea: cap fixed at 1.
- Pros: bounded and simple.
- Cons: no history beyond the last edit.

Owner selected A on 2026-12-15. Normative outcome: spec N8.

### ~~Q-134-09~~ — Older versions in storage figures

**Context.** The quota check (`Create::checkQuota()` through `Spaces::getFullSpacePerUser()`), the per-user and per-album space figures (`Spaces`) and `album_size_statistics` (`RecomputeAlbumSizeJob`) sum `size_variants.filesize`.

**Option A (recommended): counted in quota, user and album statistics.**
- Idea: every version's files count wherever disk use is shown.
- Spec impact: FR-134-12; these readers skip the current-version scope.
- Pros: figures match the disk; quota cannot be bypassed by re-uploading.
- Cons: an album's size grows although it shows the same photos.

**Option B: counted in quota and per-user totals only.**
- Idea: album figures show the current version.
- Pros: album sizes stay what visitors see.
- Cons: two definitions of size.

**Option C: never counted.**
- Pros: no change to statistics code.
- Cons: hidden disk use; quota bypass.

Owner selected A on 2026-12-15. Normative outcome: spec FR-134-12.

### ~~Q-134-10~~ — Matched photo has a live video

**Context.** The live video of a live photo is not a size variant: it sits on the photo row (`live_photo_short_path`, `live_photo_checksum`, `live_photo_content_id`). An upload that pairs as a live partner (`FindLivePartner`) is never a version (spec FR-134-02).

**Option A (recommended): the live video stays attached to the photo.**
- Idea: the version replaces the still only; the video and its columns are untouched.
- Pros: no schema change; a re-edited still keeps its motion.
- Cons: the video may not match the edited still.

**Option B: the live video is deleted with the new version.**
- Pros: the photo shows only the new image.
- Cons: the motion is lost and not versioned.

**Option C: live photos are never versioned.**
- Idea: a match that has a live video makes a new photo as today.
- Pros: no ambiguity.
- Cons: creates two photos with the same name, which then blocks versioning (Q-134-07).

Owner selected A on 2026-12-15. The Google Motion Photo extraction is skipped for a version. Normative outcome: spec FR-134-11.

### ~~Q-134-11~~ — Upload outcome

**Context.** Feature 116 reports each upload as `processing`, `completed`, `duplicate`, `skipped`, `failed` (`UploadStatus`), queried by provisional id; the v8 upload list shows it.

**Option A (recommended): a new `versioned` status.**
- Idea: `UploadStatus::VERSIONED`, with the existing photo id; v8 shows "New version".
- Spec impact: FR-134-09, `UploadStatus`, v8 upload row, translations.
- Pros: the user sees that no new photo was made.
- Cons: one more status for clients to handle.

**Option B: reported as `completed`.**
- Pros: no API change.
- Cons: the user cannot tell a new photo from a new version.

Owner selected A on 2026-12-15. Normative outcome: spec FR-134-09.

### Q-134-12 — How the v8 upload row learns it became a version

**Context.** Found while implementing I11 (2026-12-17). The v8 upload row turns Done when the server accepts the last chunk (`UploadingLine.vue`); it never calls `GET /api/v2/Photo::uploadStatus`, which Feature 116 built for API clients. Q-134-11 A asked for a "New version" label, so the row needs the outcome from somewhere. On a `sync` queue the job has run when the last chunk is answered; on an async queue it may not have started.

**Option A (recommended): the last chunk's answer carries the outcome on a `sync` queue.**
- Idea: after dispatching on `sync`, the controller reads the recorded status for `expected_id` and returns it in `UploadMetaResource.status`; the row shows "New version" for `versioned`. Async uploads show Done as today.
- Spec impact: FR-134-09, UI-134-01, `UploadMetaResource`, `UploadingLine.vue`.
- Pros: no extra request; exact where the outcome is known.
- Cons: async instances never see the label.

**Option B: finished rows ask `Photo::uploadStatus` in batches.**
- Idea: the upload list collects the `expected_id`s of finished rows and asks for their statuses (up to the endpoint's limit per call), relabelling rows that became versions, polling those still `processing`.
- Spec impact: FR-134-09, UI-134-01, `uploadList.ts`, a polling loop.
- Pros: works on every queue.
- Cons: extra requests and polling for every upload, versioning on or off.

**Option C: no label in the upload list.**
- Idea: `versioned` stays an API outcome; users see versions in the details drawer.
- Spec impact: UI-134-01 removed.
- Pros: nothing to build.
- Cons: a re-upload looks like any other upload.


### ~~Q-134-13~~ — Where the comparison of versions shows

**Context.** Asked by the owner on 2026-12-18: support a before/after slider modelled on OpenVue's ImageCompare (a PrimeVue 4.5.5 fork: two images in `left`/`right` slots, a native range input, arrow/Home/End/Page keys), rebuilt with Nuxt UI and Tailwind for v8, no new dependency. The Versions section (UI-134-02) sits in the narrow details drawer and shows each version as a 40 px thumbnail.

**Option A (recommended): a full-screen modal opened from a Compare button on each older version.**
- Idea: a Compare button next to download opens a `UModal fullscreen` (the pattern of `PhotoEdit.vue`, `AlbumEdit.vue`) holding the slider at screen size, each side labelled with its version; closing it returns to the photo and the drawer.
- Spec impact: FR-134-19, UI-134-05, a new `ImageCompare.vue` (generic) and `PhotoVersionCompare.vue`.
- Pros: images large enough to see an edit; a pattern v8 already uses; same on phones and desktops.
- Cons: the photo view is hidden while comparing.

**Option B: in the photo view, in place of the photo.**
- Idea: Compare turns the photo box into the slider while the drawer stays open; a close button returns to the photo.
- Spec impact: FR-134-19, UI-134-05, `ImageCompare.vue`, a compare mode in `PhotoBox.vue` / `PhotoPanel.vue`.
- Pros: in context, with the version list beside it.
- Cons: the photo box also handles zoom, swipe to next/previous, overlays and video; a compare mode must turn each off, so more can break. On phones the drawer covers the photo.

**Option C: inline in the drawer, at drawer width.**
- Idea: the slider appears under the version list when Compare is pressed.
- Spec impact: FR-134-19, UI-134-05, `ImageCompare.vue`.
- Pros: the smallest change.
- Cons: images about 350 px wide; small edits are hard to see.

Owner selected B on 2026-12-18. The comparison replaces the photo in the photo view; zoom, swipe, wheel and key navigation, overlays, dock and right-click menu are off while it shows. The con on phones is met by closing the drawer below `lg` when the comparison opens (the selects live in the comparison, so the drawer is not needed there). Normative outcome: spec FR-134-19, UI-134-05, S-134-35.

### ~~Q-134-14~~ — Which versions the comparison shows

**Context.** Same request as Q-134-13. A photo may have any number of versions (Q-134-08); the comparison shows two at a time.

**Option A (recommended): the chosen version against the current one, each side switchable.**
- Idea: the comparison opens with the chosen older version on the left and the current version on the right; a select above each side picks any other version (the two sides cannot show the same one).
- Spec impact: FR-134-19, UI-134-05.
- Pros: the common case in one click; any pair after that.
- Cons: two selects to build and keep in step.

**Option B: always the chosen version against the current one.**
- Idea: as A without the selects; another pair means closing and pressing Compare on another version.
- Spec impact: FR-134-19, UI-134-05.
- Pros: the simplest screen.
- Cons: two older versions can be compared only by making one of them current first.

**Option C: the chosen version against the next newer one.**
- Idea: version `k` on the left, version `k-1` on the right, so each comparison shows what one re-upload changed.
- Spec impact: FR-134-19, UI-134-05.
- Pros: shows each edit step.
- Cons: comparing an old version with the current one takes several steps.

Owner selected A on 2026-12-18. Normative outcome: spec FR-134-19, UI-134-05, S-134-34.
