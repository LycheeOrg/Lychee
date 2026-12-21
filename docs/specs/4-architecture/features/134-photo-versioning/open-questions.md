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
| ~~Q-134-12~~ | 134 | Medium | How the v8 upload row learns it became a version (v8 never queries upload statuses): the last chunk's answer carries the outcome when the queue is `sync`, async uploads show Done (A); finished rows ask `Photo::uploadStatus` in batches and relabel (B); no label in the upload list (C) | Resolved (A; owner 2026-12-20, spec FR-134-09, DO-134-05, UI-134-01, S-134-32) | 2026-12-17 | 2026-12-20 |
| ~~Q-134-13~~ | 134 | Medium | Where the before/after comparison of versions shows: a full-screen modal opened from a Compare button on an older version (A); in the photo view, in place of the photo (B); inline in the drawer, at drawer width (C) | Resolved (B; owner 2026-12-18, spec FR-134-19, UI-134-05, S-134-34, S-134-35) | 2026-12-18 | 2026-12-18 |
| ~~Q-134-14~~ | 134 | Medium | Which versions the comparison shows: the chosen version against the current one, each side switchable to any version (A); always the chosen version against the current one (B); the chosen version against the next newer one (C) | Resolved (A; owner 2026-12-18, spec FR-134-19, UI-134-05, S-134-34) | 2026-12-18 | 2026-12-18 |
| ~~Q-134-15~~ | 134 | Medium | How the photo view knows a photo has several versions, for the header's compare button: it asks the version list when an editor opens the photo on SE (A); `PhotoResource` carries a count of older versions (B); the button shows for every editor on SE (C) | Resolved (A; owner 2026-12-19, spec FR-134-18, S-134-32, S-134-37, UI-134-06) | 2026-12-19 | 2026-12-19 |
| ~~Q-134-16~~ | 134 | Medium | How the versions drawer and the comparison open and close: together, the header button, ✕ Close, Escape and closing the drawer end both (A); opened together, closed apart (B); the drawer alone, the comparison from ⇆ on a row (C) | Resolved (A; owner 2026-12-19, spec FR-134-18, FR-134-19, S-134-35, S-134-36, UI-134-05) | 2026-12-19 | 2026-12-19 |
| ~~Q-134-17~~ | 134 | Medium | When the versions drawer comes up from the bottom: the screen is taller than wide and narrower than `lg` (A); narrower than `lg`, any orientation (B); taller than wide, any width (C) | Resolved (A; owner 2026-12-19, spec FR-134-18, S-134-38, UI-134-02) | 2026-12-19 | 2026-12-19 |
| ~~Q-134-18~~ | 134 | Medium | An upload byte-identical to an older version (N6 today: a new version, the image stored twice): it makes that older version current, no new files (A); kept as is, pinned by a test (B); refused as a duplicate (C) | Resolved (B for now; owner 2026-12-19, spec N6, S-134-40; A kept in the plan's backlog) | 2026-12-19 | 2026-12-19 |
| ~~Q-134-19~~ | 134 | High | Where a manual version upload starts and shows progress: the versions drawer, its `[ \| ]` button shown to editors even with one version, plus a right-click shortcut (A); a menu entry sending the file through the upload panel (B); dropping a file on the open photo (C) | Resolved (A; owner 2026-12-20, spec FR-134-18, FR-134-21, UI-134-06 … 08, S-134-46) | 2026-12-20 | 2026-12-20 |
| ~~Q-134-20~~ | 134 | High | Who may upload a version by hand: SE, owner or admin, trusted, without `photo_versioning_enabled` (A); the same, and the setting also gates it (B); anyone with edit right on the photo, trusted (C) | Resolved (B; owner 2026-12-20, spec FR-134-01, FR-134-15, FR-134-20, S-134-42, S-134-45, ADR-134-01) | 2026-12-20 | 2026-12-20 |
| ~~Q-134-21~~ | 134 | Medium | Which files a manual version accepts: any name, same media kind, identical to the current version refused, duplicates of other photos accepted (A); same media kind, every checksum duplicate refused as today (B); any media kind (C) | Resolved (B; owner 2026-12-20, spec FR-134-20, S-134-43, S-134-44) | 2026-12-20 | 2026-12-20 |
| ~~Q-134-22~~ | 134 | Medium | How the photo view learns the manual version is ready: the drawer polls `Photo::uploadStatus` for that upload on async queues (A); reload on `sync` only, async waits for the next visit (B); manual versions processed in the request whatever the queue (C) | Resolved (A; owner 2026-12-20, spec FR-134-21, S-134-47) | 2026-12-20 | 2026-12-20 |
| ~~Q-134-23~~ | 134 | Medium | The file of an older version uploaded into another album (owner's scenario 4): it is a duplicate of its photo, which joins that album as for a current file (A); a new separate photo as today, the image stored twice (B); that version becomes current again and the photo joins the album (C) | Resolved (A; owner 2026-12-20, spec N6, FR-134-02, FR-134-20, DO-134-09, S-134-40, S-134-48 … 52, ADR-134-01 decision 7; supersedes Q-134-18 B) | 2026-12-20 | 2026-12-20 |
| ~~Q-134-24~~ | 134 | Medium | Which hashes an older version keeps, and where (prerequisite of Q-134-23 A/C): both of the photo row's (as received, as stored) in a small table keyed by the version's original variant, current version left on `photos` (A); the same two as columns on `size_variants` (B); only the as-received hash, in the small table (C) | Resolved (A; owner 2026-12-20, spec DO-134-09, FR-134-05, FR-134-07, FR-134-16, FR-134-17, ADR-134-01 decision 7) | 2026-12-20 | 2026-12-20 |
| ~~Q-134-25~~ | 134 | High | Where the current version's `checksum` and `original_checksum` live: moved off `photos` into the hash table, one row per original of every version, in this branch (A); left on `photos`, the table holding older versions only, as today (B); moved later as a feature of its own (C) | Resolved (C; owner 2026-12-21, plan Follow-ups) | 2026-12-21 | 2026-12-21 |
| ~~Q-134-26~~ | 134 | Medium | Restore and delete name a version by its rank (`version` = 1, 2, …), which shifts when a version is added or deleted: address a version by its original's `size_variants` id (A); keep the rank and add that id as a guard, 409 on mismatch (B); disable the drawer's actions while an upload or a refresh runs, client only (C); leave as is (D) | Resolved (A; owner 2026-12-21, spec FR-134-16, FR-134-17, DO-134-06, API-134-03, API-134-04, S-134-27, S-134-55) | 2026-12-21 | 2026-12-21 |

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

### ~~Q-134-12~~ — How the v8 upload row learns it became a version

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

Update 2026-12-20 (owner asked what Q-134-12 is): the versions drawer now follows one upload's status (FR-134-21, Q-134-22 A) through `PhotoVersionsService.uploadStatus()` and the store's outcome mapping, so option B could reuse that code; its cost in requests is unchanged. Option A still covers `sync` queues only. Still open; it blocks T-134-26 and the drift gate rerun.

Owner selected A on 2026-12-20. Normative outcome: spec FR-134-09 (`UploadMetaResource::$status` on the last chunk of a `sync` upload, the row reads "New version"), DO-134-05, UI-134-01 (mock-up), S-134-32.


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


### ~~Q-134-15~~ — How the photo view knows a photo has several versions

**Context.** Owner 2026-12-19: the Versions section leaves the details drawer for a drawer of its own, and the photo header gets a compare button `[ | ]` when the photo has several versions; it switches to the comparison at once, the versions listed beside it. Today the list is asked only when the details drawer opens (FR-134-18) and `PhotoResource` says nothing about versions, so the header cannot tell.

**Option A (recommended): the photo view asks the version list when an editor opens the photo.**
- Idea: on SE, for a logged-in user who may edit the photo (the header's `canEditCurrentPhoto`, a hint: the server still decides), the photo view calls `GET /Photo/{id}/versions` once per photo; the button shows when it lists more than one version, a refusal hides it. Thumbnails are read only when the drawer opens.
- Spec impact: FR-134-18, UI-134-02, UI-134-05, `PhotoVersionsState`, `PhotoHeader.vue`.
- Pros: no server change; the rule stays in one place (the list endpoint); the list is ready when the button is pressed.
- Cons: one more request per photo an editor opens, versions or not.

**Option B: `PhotoResource` carries a count of older versions.**
- Idea: a `version_count` (older versions) on the photo, filled for users who may edit it on SE, from a count subquery.
- Spec impact: FR-134-15, FR-134-18, `PhotoResource`, the generated TS types, album and photo queries.
- Pros: no extra request; the button shows with the photo.
- Cons: a subquery on every photo list (album pages, search, timeline) for a field few photos use; rights logic in the resource.

**Option C: the button shows for every editor on SE.**
- Idea: no lookup; the drawer says when the photo has no older version.
- Spec impact: FR-134-18, UI-134-05.
- Pros: nothing to fetch.
- Cons: the button shows on photos without versions, which the owner did not ask for.

Owner selected A on 2026-12-19. Normative outcome: spec FR-134-18, S-134-32, S-134-37, UI-134-06.

### ~~Q-134-16~~ — How the versions drawer and the comparison open and close

**Context.** Owner 2026-12-19: the header button "switches immediately to the comparison mode with the versions listed on the right". The comparison already has ✕ Close and Escape (FR-134-19), and the drawer can be closed on its own. Owner, same day: pressing the compare button again closes the comparison (done for ⇆ on a row; the header button follows). Whatever the option, the button compares the newest older version that has a file to compare with the current one (Q-134-14 A), and opens the drawer alone when no version can be compared (videos, RAW versions without a medium), so their versions keep download, make current and delete.

**Option A (recommended): together.**
- Idea: one mode. The header button opens the drawer and the comparison, and pressed again ends both; ✕ Close, Escape and closing the drawer end both too. ⇆ on a row puts that version on the left.
- Spec impact: FR-134-18, FR-134-19, UI-134-02, UI-134-05, S-134-34, S-134-35.
- Pros: one way in, one way out; nothing left half open.
- Cons: the list cannot be hidden to see the comparison wider, except on narrow screens where it comes up from the bottom (Q-134-17).

**Option B: opened together, closed apart.**
- Idea: the button opens both; ✕ Close and Escape end the comparison and leave the drawer; closing the drawer leaves the comparison; ⇆ on a row starts it again.
- Spec impact: same sections, plus the drawer following the photo when it changes.
- Pros: the list can be hidden while comparing, and kept while looking at the photo.
- Cons: two states to track; the header button means two things.

**Option C: the drawer alone.**
- Idea: the button opens the drawer; the comparison starts from ⇆ on a row, as today.
- Spec impact: FR-134-18, UI-134-02.
- Pros: closest to today.
- Cons: not the "switches immediately to the comparison" the owner asked for.

Owner selected A on 2026-12-19. Normative outcome: spec FR-134-18, FR-134-19, S-134-35, S-134-36, UI-134-05; ⇆ pressed again on the version compared ends the comparison only, the drawer staying open.

### ~~Q-134-17~~ — When the versions drawer comes up from the bottom

**Context.** Owner 2026-12-19: "in portrait mode (phone/narrow) the drawer pops from under". Below `lg` the drawers of the photo view are slide-overs that cover the photo (Nuxt UI `USidebar`); a bottom sheet (Nuxt UI `UDrawer`, bottom) keeps the comparison visible above it.

**Option A (recommended): taller than wide and narrower than `lg`.**
- Idea: a bottom sheet up to half the screen high, the comparison usable above it; a phone held sideways keeps the side drawer, which there leaves more of the photo visible than a sheet would.
- Spec impact: UI-134-02, UI-134-05, S-134-35.
- Pros: fits each way of holding the device.
- Cons: turning the device swaps the drawer's place.

**Option B: narrower than `lg`, any orientation.**
- Idea: the bottom sheet wherever the side drawer would cover the photo today.
- Spec impact: same sections.
- Pros: one breakpoint, like the other drawers.
- Cons: on a phone held sideways the sheet leaves a thin strip of photo.

**Option C: taller than wide, any width.**
- Idea: the bottom sheet on any portrait screen, a tablet included; landscape keeps the side drawer.
- Spec impact: same sections.
- Pros: the comparison keeps the full width on portrait tablets.
- Cons: a portrait tablet has room beside the photo; the sheet hides part of it.

Owner selected A on 2026-12-19. Normative outcome: spec FR-134-18, S-134-38, UI-134-02.

### ~~Q-134-18~~ — An upload identical to an older version

**Context.** Owner asked on 2026-12-19 what happens when someone uploads a photo that is an older version. Today (N6, 2026-12-15): `FindDuplicate` compares the upload's checksum with `photos.checksum`, `original_checksum` and `live_photo_checksum`, which describe the current version only; older versions keep no checksum (`size_variants` has none). So a file identical to the current version is a duplicate, and one identical to an older version goes on to `FindVersionTarget`: with the same name in the same album, by the owner (trusted), it becomes a new current version, and the same image is then stored twice (as version 0 and as an older version). Elsewhere or under another name it is a new photo, as today. No test pins the older-version case (`testTheSameFileAgainIsADuplicate` covers the current one).

**Option A (recommended): the upload makes that older version current.**
- Idea: the checksum of each version's original is kept (a nullable `checksum` on the original's `size_variants` row, written when a version is created; the Feature 134 migration is unreleased and can be edited in place). After `FindVersionTarget` matches, an older version with the same checksum is made current as by ⟲ (FR-134-16): no new files, the upload reported as `versioned`.
- Spec impact: N6, FR-134-05, FR-134-09, FR-134-16, DO-134 entries, new scenario; migration and `PromoteVersion`.
- Pros: what the user means (put that image back); no double storage; the version list stays clean.
- Cons: a schema column and a second path in the version branch (~2 increments).

**Option B: keep N6, pin it with a test.**
- Idea: no change; `PhotoVersionUploadTest` gains the case (upload of version 1's file → version 0 is that image, version 2 holds the same).
- Spec impact: a scenario for N6.
- Pros: nothing to build; simple rule.
- Cons: the image is stored twice and listed twice.

**Option C: refuse it as a duplicate.**
- Idea: like A, the checksums are kept, but a match skips the upload (or follows the duplicate settings); the user makes the older version current with ⟲.
- Spec impact: N6, FR-134-02, the checksum column.
- Pros: no double storage.
- Cons: same schema cost as A, and the upload looks like it did nothing.

Owner selected B "for now" on 2026-12-19. Normative outcome: spec N6, S-134-40 (`PhotoVersionUploadTest::testTheFileOfAnOlderVersionBecomesANewVersion`); option A stays in the plan's backlog.

Superseded on 2026-12-20 by Q-134-23 A: the file of an older version is a duplicate of its photo (no new version, nothing stored twice); S-134-40 rewritten, the test renamed `testTheFileOfAnOlderVersionIsADuplicate`.

### ~~Q-134-19~~ — Where a manual version upload starts and shows progress

**Context.** Owner asked on 2026-12-20 to add a new version by uploading a file on purpose, not only through a same-name upload into the album (FR-134-02). The versions drawer and its `[ | ]` header button exist only for a photo with more than one version (FR-134-18, Q-134-15 A), so they cannot start a photo's first version. The photo view's right-click menu answers the mouse only: a touch long-press keeps the browser's menu. Dropping files on the v8 album view already uploads new photos (`Album.vue`).

**Option A (recommended): the versions drawer is the place.**
- Idea: `[ | ]` shows for every editor of the photo on SE once the version list is granted, even with a single version (then it opens the drawer alone, nothing to compare). The drawer header gets an "Upload a new version" button; the right-click menu gets the same entry as a shortcut (it opens the drawer and the file picker). One file is picked; a progress row at the top of the list shows the upload, then the processing; once done the photo view shows the new image and the list reloads.
- Spec impact: FR-134-18 (the button no longer needs more than one version), new FR-134-20, UI-134-02, UI-134-06, new UI-134-07, S-134-32, S-134-36, S-134-37.
- Pros: one place for everything about versions; reachable on touch; progress next to the list it changes.
- Cons: `[ | ]` shows on every photo an editor opens on SE, even where versions were never used; reverses part of Q-134-15 A.

**Option B: a menu entry that sends the file through the upload panel.**
- Idea: "Upload a new version…" in the photo view's right-click menu and in the album grid's menu for one photo; the file goes through the existing upload panel, its row labelled "New version of IMG_1"; `[ | ]` unchanged.
- Spec impact: new FR-134-20, the two menus, `UploadPanel.vue` and `UploadingLine.vue`; Q-134-12 decides how the row learns the outcome.
- Pros: reuses the panel's progress, cancel and retry; works from the album grid without opening the photo.
- Cons: no entry on touch; the photo view does not refresh by itself; the panel is built around an album target.

**Option C: drop a file on the open photo.**
- Idea: dropping one file onto the photo view (or the drawer) makes it a new version after a confirmation; progress as in A; `[ | ]` unchanged.
- Spec impact: new FR-134-20, a drop zone in `PhotoPanel.vue`.
- Pros: fastest on a desktop; no new button.
- Cons: hidden, nobody guesses it; no touch; dropping on the album view means "new photos", easy to confuse.

Owner selected A on 2026-12-20. Normative outcome: spec FR-134-18 (`[ | ]` also with `can_upload`, the drawer kept open with one version), FR-134-21, UI-134-06 … 08, S-134-46.

### ~~Q-134-20~~ — Who may upload a version by hand

**Context.** Automatic versions need SE, `photo_versioning_enabled`, an uploader who owns the photo or is an admin, and a `trusted` upload (FR-134-01, FR-134-03; ADR-134-01 security note: guests with `grants_upload` and moderated users cannot replace an image). Listing, downloading, restoring and deleting versions need SE and the edit right on the photo (`PhotoPolicy::CAN_EDIT`, shared `grants_edit` included), not the setting (FR-134-15 … 17).

**Option A (recommended): SE, owner or admin, trusted; the setting not required.**
- Idea: the rule of automatic versions without the instance switch, which keeps governing same-name matching only. The version list tells whether the reader may upload (`can_upload`), so other editors see no upload button; the server checks again.
- Spec impact: FR-134-01 wording, new FR-134-20, DO-134-06 (`can_upload`), ADR-134-01 security note.
- Pros: a deliberate action needs no instance opt-in; only those who may already replace an image by upload can; moderation cannot be bypassed.
- Cons: an admin cannot turn manual versions off on an SE instance; shared editors see the drawer without the button.

**Option B: the same, and the setting also gates it.**
- Idea: as A, with `photo_versioning_enabled` required too.
- Spec impact: FR-134-01, new FR-134-20, DO-134-06.
- Pros: one switch says "this instance creates versions".
- Cons: whoever wants only deliberate versions must accept same-name matching on every upload.

**Option C: anyone with edit right on the photo, trusted.**
- Idea: `CAN_EDIT` like the other version actions, a `trusted` upload, no setting.
- Spec impact: new FR-134-20, ADR-134-01 security note widened.
- Pros: the same rights as list, restore and delete; no extra flag.
- Cons: a shared editor can put new content into the owner's photo, where today they can only go back to images the owner uploaded.

Owner selected B on 2026-12-20. Normative outcome: spec FR-134-01 (the setting governs both ways of creating a version), FR-134-15 (`can_upload`), FR-134-20, S-134-42, S-134-45; ADR-134-01 security note amended.

### ~~Q-134-21~~ — Which files a manual version accepts

**Context.** The target is explicit, so no name check is needed. Automatic versions keep the photo's media kind (FR-134-02), which the comparison relies on (`compare_variant`, FR-134-15). Today a checksum duplicate anywhere in the library (`FindDuplicate`) and a live partner (`FindLivePartner`) win over a version; a file identical to an older version becomes a new version (N6).

**Option A (recommended): any name, same media kind, only a no-op refused.**
- Idea: the file must be of the photo's media kind (image, video, other), else refused with a message; a file identical to the current version is refused ("already the current version"); a file identical to another photo of the library is accepted anyway, that photo left untouched; identical to an older version → a new version as N6; never paired as a live partner; a RAW upload follows the RAW rule (FR-134-05).
- Spec impact: new FR-134-20 validation path, scenarios.
- Pros: does what the user asked whatever the library holds; versions keep one media kind; a clear message when nothing would change.
- Cons: the same image may then sit in two photos.

**Option B: same media kind, every checksum duplicate refused.**
- Idea: as A, but a file matching any photo of the library follows today's duplicate rule and makes no version.
- Spec impact: new FR-134-20.
- Pros: one duplicate rule for every upload.
- Cons: a file also kept in another photo cannot become a version; the duplicate path may resync or add that other photo, surprising from the photo view.

**Option C: any media kind.**
- Idea: an image photo may get a video version and the other way round.
- Spec impact: new FR-134-20, FR-134-02 and FR-134-15 assumptions dropped.
- Pros: nothing refused.
- Cons: the photo view, the comparison and thumbnails mix kinds within one photo.

Owner selected B on 2026-12-20. Normative outcome: spec FR-134-20 (same media kind; every checksum duplicate follows today's duplicate rule, no album linked), S-134-43, S-134-44.

### ~~Q-134-22~~ — How the photo view learns the manual version is ready

**Context.** The upload is processed by `ProcessImageJob`: on a `sync` queue it has run when the last chunk is answered (`stage` done), on other queues it runs later (`stage` ready). Feature 116's `GET /api/v2/Photo::uploadStatus` reports the outcome by the upload's provisional id, `versioned` for a version (FR-134-09). Q-134-12 (the upload panel's label) is a related, separate question.

**Option A (recommended): the drawer asks the upload status until the version is ready.**
- Idea: on `sync` the last chunk's answer means finished; otherwise the progress row asks `Photo::uploadStatus` for that one upload every 2 s until `versioned` or `failed`, and stops when the photo is left. Then the photo view shows the returned photo and the list reloads, or the error shows.
- Spec impact: new FR-134-20, UI-134-07, the drawer's progress row.
- Pros: right on every queue; one small request every 2 s for one upload; the outcome API clients already read.
- Cons: a polling loop to build and test; on a busy queue the row waits.

**Option B: reload on `sync` only.**
- Idea: on `sync` the view reloads after the last chunk; on other queues the row says "Processing, the new version shows once done" and nothing reloads.
- Spec impact: new FR-134-20, UI-134-07.
- Pros: no polling.
- Cons: async instances keep showing the old image until the photo is opened again; a failure goes unseen.

**Option C: process manual versions in the request.**
- Idea: the last chunk runs the version pipeline before answering, whatever the queue.
- Spec impact: new FR-134-20, a second processing path in the controller.
- Pros: one answer carries the outcome.
- Cons: a large video can exceed request time limits; ignores the queue the admin chose.

Owner selected A on 2026-12-20. Normative outcome: spec FR-134-21 (status asked after the last chunk, then every 2 s while processing; `versioned` reloads as make current does), S-134-47.

### ~~Q-134-23~~ — The file of an older version uploaded into another album

**Context.** Owner's scenarios, 2026-12-20: (1) `photo_A.jpg`, then its edit, into album A → one photo, two versions; (2) the edit into album B instead → two photos; (3) after (1), the edit into album B → duplicate detection links photo A into B (with `skip_duplicates` on, the upload is skipped instead); (4) after (1), the **first** `photo_A.jpg` into album B → ? Today: `FindDuplicate` compares the upload with `photos.checksum`, `original_checksum` and `live_photo_checksum` across the library, and a new version rewrites both checksums from the edited file (FR-134-11), so no checksum of the first file is kept anywhere. Album B holds no `photo_A`, so no version either: a new, separate photo, the first image stored a second time. The outcome depends on order: the same upload into B *before* the edit would have linked photo A (scenario 3). Q-134-18 (B, "for now") covers the same file in the same album under the same name: it becomes a new version (N6, S-134-40); its option A (a checksum kept per version) is in the plan's backlog.

**Option A (recommended): an older version's file is a duplicate of its photo, like the current file.**
- Idea: `FindDuplicate` also matches the hashes kept for older versions (`photo_version_checksums`, Q-134-24 A), so scenario 4 follows today's duplicate rule: photo A joins album B (or the upload is skipped with `skip_duplicates`), showing its current version, nothing stored again. In album A the same file is a duplicate of a photo already there, so it no longer makes a new version: this replaces Q-134-18 B (S-134-40).
- Spec impact: N6, FR-134-05, FR-134-11, FR-134-16, FR-134-20, S-134-40, new scenarios; DO-134-01, migration; an index on the new column.
- Pros: one rule whatever the order of uploads; every file of photo A is photo A, as scenario 3 already says; no image stored twice.
- Cons: album B shows the edit although the original was uploaded; the original cannot be had as a photo of its own; a column and index on `size_variants`, and a second lookup in duplicate detection (~2 increments).

**Option B: keep today's rule, pinned by a test.**
- Idea: only the current files are duplicates (N6); scenario 4 makes a new photo in album B.
- Spec impact: N6 states the cross-album case; a scenario and a test.
- Pros: nothing to build; album B shows what was uploaded.
- Cons: the result depends on the order of uploads; the same image stored twice, as two unrelated photos.

**Option C: the older version becomes current again, and the photo joins the album.**
- Idea: as A, but a match on version k makes it current (as ⟲, FR-134-16) before photo A joins album B.
- Spec impact: as A, plus FR-134-16 reused from the upload path.
- Pros: album B shows what was uploaded; nothing stored twice.
- Cons: an upload into album B changes what album A (and every other album) shows; a restore triggered by an upload is hard to foresee.

Owner, 2026-12-20: first settle how the files are told apart and where their hashes live: Q-134-24.

Owner selected A on 2026-12-20, after Q-134-24 A. Normative outcome: spec N6 (any version's file is a duplicate of its photo; no metadata resync on an older version's match), FR-134-02, FR-134-20, DO-134-09, S-134-40 (rewritten), S-134-48 … 52; ADR-134-01 decision 7. Supersedes Q-134-18 B.

### ~~Q-134-24~~ — Which hashes an older version keeps, and where

**Context.** Owner, 2026-12-20, before Q-134-23: how do we tell the files apart, how many hashes, stored where? Code facts: hashes are SHA-1, 40 hex characters (`StreamStatFilter`). The photo row holds two per photo, each with its own index: `original_checksum`, the file as received (for a convertible RAW, of the JPEG made from it: no hash of a RAW file is kept anywhere), and `checksum`, the original as stored, which differs after a rotation at placement or later, a resize (Feature 126) or a metadata write (Feature 059). `live_photo_checksum` is the live video's, which is not versioned (Q-134-10). Both describe the current version only: a new version rewrites them (FR-134-11), and a restore hashes the restored file into both (`RestoreVersion`). Older versions' files never change (FR-134-08), so their two hashes would be final once kept. `size_variants` has about eight rows per photo; a sold original is kept detached (`photo_id` null). A match on `photos` means the current version; a match in the new store means an older one, whose photo and number come from its variant row.

**Option A (recommended): both hashes, in a small table keyed by the version's original.**
- Idea: `photo_version_checksums` (`size_variant_id` primary key and foreign key to the version's original row, cascade on delete; `checksum` and `original_checksum`, `char(40)` like `photos`, each indexed). One row per older version, none for the current one. Written at the switch from the photo row's pair before it is refreshed; a restore of version k puts k's pair back on the photo (no rehash) and writes the replaced current pair; deleting a version or a photo removes rows by cascade; `VersionShifter` is untouched (ids do not move). Duplicate detection adds one indexed lookup joined to `size_variants` (photo set, not trashed).
- Spec impact: DO-134 entry, FR-134-05, FR-134-11, FR-134-16, NFR-134-01 (shifts unchanged), the Feature 134 migration (unreleased, edited in place); versions made before on dev databases get no row.
- Pros: rows only for older versions, so small indexes; the current-version columns and their writers (rotate, resize, metadata write) stay as they are; restores keep the exact pair.
- Cons: a new table and model; a second lookup on every upload.

**Option B: the same two hashes as columns on `size_variants`.**
- Idea: nullable `checksum` and `original_checksum`, filled on the original row of each older version.
- Spec impact: DO-134-01, the same FRs, the migration.
- Pros: no new table; cascade and detach as for any variant.
- Cons: MySQL has no partial index, so both indexes cover every row of the largest table (NULLs included) for a handful of values; the migration alters that table again.

**Option C: as A, with only the as-received hash.**
- Idea: `original_checksum` only, one index.
- Spec impact: as A.
- Pros: half the storage and one index.
- Cons: the stored file of an older version (downloaded after a rotation, resize or metadata write, then uploaded again) is not recognised, while it is for the current version; restores keep hashing the file.

Owner selected A on 2026-12-20. Normative outcome: spec DO-134-09 (`photo_version_checksums`), FR-134-05 (pair kept at the switch), FR-134-07, FR-134-16 (restore takes the pair back), FR-134-17; ADR-134-01 decision 7. Whether duplicate detection reads it stays with Q-134-23.

### ~~Q-134-25~~ — Where the current version's hashes live

**Context.** Asked by the owner on 2026-12-21: `photos.checksum` and `photos.original_checksum` could move to `photo_version_checksums`, under the current original's `size_variants` id, so the table holds the pair of every original and not only of older versions (Q-134-24 A). Every photo has one current original, so the key exists. The live video is not a size variant: `photos.live_photo_checksum` stays where it is in every option. Today the two columns are written by the create pipeline, `Rotate`, `ResizeOriginal`, `EmbedMetadataJob`, `RefreshFileMetadata` and `RestoreVersion`; read by `FindDuplicate`, `DuplicateFinder` (groups and sorts by `photos.checksum`), `Rotate` (updates the photos sharing a checksum), `ResizeOriginal` (compare under lock), and returned by `PhotoResource`, the V3 `PhotoDetailResource` and the duplicates resource.

**Option A (recommended): move both, in this branch, before the table is released.**
- Idea: one row per original, current or not; the table and model are renamed (for example `original_checksums` / `OriginalChecksum`), since "version" no longer fits. A migration copies every photo's pair under its current original and drops the two columns and their indexes from `photos`. The API keeps its field names, filled from the current original's row.
- Spec impact: DO-134-09, FR-134-05, FR-134-11, FR-134-16 (a switch moves no hash any more), N6, ADR-134-01 decision 7; new increments; Feature 126 texts that name `photos.checksum`.
- Pros: a hash belongs to its file; a new version and a restore copy nothing (no `keepCurrent`, `kept`, `forget`, no rehash fallback); duplicate detection reads one table for both hashes; the name and meaning change before anyone has the table.
- Cons: about a dozen files outside Feature 134 change, the upload pipeline, rotate and resize among them; photo listings need the pair through the current original (a join or an eager load on a hot path, NFR-134-03); a data migration over every photo on upgrade, and its `down()`; three or four increments.

**Option B: leave it as today.**
- Idea: the photo row describes the current version, the table the older ones.
- Spec impact: none.
- Pros: nothing to build; listings read the pair from the row they already load; master's code untouched.
- Cons: the same pair lives in two places depending on the version's rank and is copied at each switch; duplicate detection runs two lookups.

**Option C: move later, as a feature of its own.**
- Idea: Feature 134 ships as B; the move is specified apart.
- Spec impact: none now; a new feature.
- Pros: this branch stays as reviewed; the move gets its own spec and measurements.
- Cons: the released table changes name and meaning afterwards, so two migrations instead of one; the copying code ships and is then removed.

Owner selected C on 2026-12-21 and asked why the released table would change name. It need not: the rename in A and the "changes name" in C's cons were the agent's naming preference, not a constraint. `photo_version_checksums` reads as "the checksums of a photo's versions" and still fits when version 0 has a row too. The later feature then needs one migration (copy each photo's pair under its current original, drop the two `photos` columns and their indexes) and no change to this table's structure; what changes is which originals have a row. Normative outcome: none for Feature 134 (spec DO-134-09 unchanged); the move is listed in plan Follow-ups.

### ~~Q-134-26~~ — Which version a restore or delete acts on

**Context.** Raised by CodeRabbit on PR 5145 (architecture finding, `PhotoVersions.vue:49` and `:205`); the owner asked for an explanation on 2026-12-21. `POST /Photo::restoreVersion` and `DELETE /Photo::version` take `version`, the rank (1 = previous, 2 = the one before, …). Ranks are positions, not identities: a new version shifts every older one up by one (`VersionShifter`), a delete closes the gap and shifts the later ones down. The server checks the rank under `PhotoFileLock`, but the rank the client sends was read earlier. Three ways the rank sent no longer names the version the user saw:
1. The drawer lists C (current), B (1), A (2). Another editor, or a same-name upload, adds D: now D (current), C (1), B (2), A (3). The user clicks Delete on the B row → `version = 1` → C is deleted.
2. The user's own manual upload is processing while the drawer still shows the old list (the drawer actions stay enabled, `PhotoVersions.vue:49`): same result as 1.
3. Delete B (1) succeeds, A moves to 1; the response is lost or the list is not yet refreshed (`busy` clears before the reload settles, `PhotoVersions.vue:205`); a second Delete on the stale B row sends `version = 1` → A is deleted.
Restore has the same flaw: the wrong image becomes current. Downloads by rank (`/versions/{version}/{size_variant}`) read the wrong file but change nothing.

**Option A (recommended): name a version by the id of its original.**
- Idea: `PhotoVersionResource` gains `id` (the `size_variants` id of the version's original, stable for the version's life: shifts change `version`, not ids). Restore and delete take that id instead of the rank; the server reads the rank of that row under the lock; a version already gone → 404. The file route may take it too.
- Spec impact: FR-134-16, FR-134-17, API-134-03, API-134-04 (and API-134-02 if the file route follows), DO-134 resource row, S-134 scenarios; v8 service, store and drawer.
- Pros: the action always hits the version the user saw, whoever changed the list meanwhile; a repeated delete is harmless (404); no extra field to keep in step.
- Cons: request and resource change (greenfield, nothing released); one more lookup under the lock.

**Option B: keep the rank, add the original's id as a guard.**
- Idea: requests send `version` and `expected_id`; under the lock the server checks the original at that rank has that id, else 409 "The versions changed, reload."
- Spec impact: as A, plus a 409 failure branch.
- Pros: ranks stay in URLs and messages.
- Cons: two fields saying the same thing; the client must handle 409 by reloading.

**Option C: client only.**
- Idea: disable compare, download, restore and delete while an upload of this photo runs and until the refreshed list has arrived; `load()` returns its promise.
- Spec impact: UI-134-03/04 behaviour, S-134-36, S-134-47.
- Pros: no API change; fixes cases 2 and 3 for a single user.
- Cons: case 1 (another editor or a same-name upload) and a lost response stay unsafe.

**Option D: leave as is.**
- Pros: nothing to build.
- Cons: a click can delete or restore a version other than the one shown.

A and B both pair well with C for a smoother drawer, but only A or B makes the server act on the version the user chose.

Owner selected A on 2026-12-21 ("use the size variant id for restore and delete"). Normative outcome: restore and delete take `size_variant_id`, the version's original; the list carries it (DO-134-06); the rank is read under the lock and an id naming no older version of the photo, the current one included, answers 404. The file route (API-134-02) keeps the rank: the owner scoped the change to restore and delete.
