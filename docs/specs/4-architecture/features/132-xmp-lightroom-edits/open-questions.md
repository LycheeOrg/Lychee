# Open Questions – Feature 132

Open questions for [Feature 132](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-132-01~~ | 132 | High | Edition of rating and label import: everything SE (A); rating and label import on every edition, Lightroom SE (B) | Resolved (B + the develop edit is stored on every edition, shown and exported on SE only; owner 2026-12-13, spec FR-132-02, FR-132-05, FR-132-06) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-02~~ | 132 | High | Label import vs Feature 129 gates: write whenever the import setting is on, Pro and `culling_enabled` only gate display (A); only on Pro with `culling_enabled` on, as a manual label (B); whenever `culling_enabled` is on, any edition (C) | Resolved (A: XMP data always kept, the import settings only gate the mapping to rating and label; owner 2026-12-13, spec FR-132-03, FR-132-04, ADR-132-01) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-03~~ | 132 | Medium | Labels beyond red, yellow, green, blue: ignore them, match the four case-insensitively (A); add `purple` to `ColourLabel` (B); A plus the localised Lightroom names (C) | Resolved (C + B: `purple` added, English and localised names of the default set matched; owner 2026-12-13, spec FR-132-04, FR-132-17, ADR-132-01) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-04~~ | 132 | Medium | XMP rating -1 (rejected) and 0: 1–5 only, 0 and -1 ignored (A); -1 also sets cull status rejected in the upload album, same gates as the label (B) | Resolved (B; owner 2026-12-13, spec FR-132-03, ADR-132-01) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-05~~ | 132 | High | Level `owner` in albums without an owner (smart albums, Unsorted): the photo owner there, as the v8 dock already does (A); nobody but admins (B); photo owner everywhere (C) | Resolved (A; owner 2026-12-13, spec FR-132-07, FR-132-08, FR-132-10) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-06~~ | 132 | Medium | XMP sidecars: php-exif reads them for every reader, sidecar wins, empty EXIF fields filled too (A); sidecar read only for rating, label and develop edit (B); embedded XMP only (C) | Resolved (A; owner 2026-12-13, spec FR-132-01) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-07~~ | 132 | Medium | Backfill scope: develop edit only (A); edit, plus rating and label that are missing (B) | Resolved (B, rating optional through a setting, follow-up Q-132-10; owner 2026-12-13, spec FR-132-12) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-08~~ | 132 | Medium | Where v8 shows the edit: a section in the photo details drawer (A); a dialog opened from the dock (B); a Basic summary in the drawer with a button to a full dialog (C) | Resolved (D: a drawer of its own; follow-up Q-132-09; owner 2026-12-13, spec FR-132-13, UI-132-01) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-09~~ | 132 | Medium | How the Lightroom drawer opens: dock button and `shift d`, shown only on photos with an edit (flag sent with the photo) (A); button whenever the album right holds, drawer says "no edit" (B); a link at the bottom of the details drawer, plus the key (C) | Resolved (A + B: dock button only on photos with an edit, `d` toggles the drawer whenever the right holds, empty state otherwise; owner 2026-12-13, spec FR-132-13, FR-132-18, UI-132-01, UI-132-02) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-10~~ | 132 | Medium | Which setting makes the backfill's rating optional: a dedicated `xmp_backfill_rating`, off by default, also covering -1 (A); the import settings `xmp_import_rating` / `xmp_import_colour_label` (B); dedicated backfill settings for rating and label (C) | Resolved (A + the maintenance card describes the switch; owner 2026-12-13, spec FR-132-06, FR-132-12, FR-132-14, UI-132-03) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-11~~ | 132 | Medium | Backfill failures: a `failure` reason on the `photo_lightroom_edits` row, counted apart and retryable from the card (A); a separate failures table like `original_resize_skips` (B); no row on failure, retried each run (C) | Resolved (A, owner 2026-12-13, spec DO-132-01, D2, FR-132-12, FR-132-14, UI-132-03, S-132-26) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-12~~ | 132 | High | Where the drawer's histogram is computed: in the browser from the image already shown (A); server-side in PHP by a queued job, stored per photo like the colour palette (B); a Rust extension or binary (C) | Resolved (A, in the browser; owner 2026-12-13, spec UI-132-01; language follow-up Q-132-14) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-13~~ | 132 | Medium | How much of Lightroom's Histogram panel: histogram, clipping triangles lit when clipped, ISO / focal length / aperture / shutter row, shown on every photo the drawer opens on (A); the histogram alone (B); A plus clicking a triangle overlays the clipped pixels on the photo (C) | Resolved (B, plus the histogram behind the tone curve; owner 2026-12-13, spec UI-132-01) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-14~~ | 132 | Medium | Language of the browser histogram: TypeScript on the main thread over a ≤ 512 px copy (A); TypeScript in a Web Worker with `OffscreenCanvas` (B); a Rust library compiled to WebAssembly (C) | Resolved (A for now, B if it ever janks; owner 2026-12-13, spec UI-132-01) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-15~~ | 132 | Medium | Who gets the Lightroom SE preview and how it opens: logged-in users on the photos they own, `d` and the dock button on each of them (A); same audience, `d` only (B); admins only, `d` and the dock button (C) | Resolved (A; owner 2026-12-13, spec FR-132-19, UI-132-06) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-16~~ | 132 | Medium | What the preview drawer shows: a random edit seeded by the photo id, a preview banner, the photo's real histogram, the Preset button disabled (A); A with a random histogram too (B); A with a new random edit at every opening (C) | Resolved (A; owner 2026-12-13, spec FR-132-19, UI-132-06) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-17~~ | 132 | Medium | Escape in the photo view with the Lightroom or details drawer open: never closes a drawer, goes back to the album, in Album, Timeline, Tag and Search (A); skips the drawers only when `enable_photo_details_always_open` is on, in all four views and for both drawers (B); only the Lightroom drawer stays open, details unchanged (C) | Resolved (A; owner 2026-12-13, spec FR-132-13, UI-132-01) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-18~~ | 132 | Medium | Lightroom in smart albums, per photo (PR #5114 review): v8 evaluates the visibility ladder per photo, the level sent to v8 (A); the details tier sends `can_see_lightroom[]` per photo (B); owners and admins only, guest / authenticated levels still own photos only in smart albums (C) | Resolved (A; owner 2026-12-13, spec FR-132-07, FR-132-13, DO-132-08) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-19~~ | 132 | Medium | SE preview on the v2 photo loader (struct-of-arrays off, or a tag / person filter): v2 `PhotoResource` sends `owner_id` for every photo, as the v3 ratios tier already does (A); preview only in smart albums on that loader, documented (B); album ownership on that loader (C) | Resolved (C: a regular album's photos are its owner's; the album head sends `owner_id` to logged-in users; owner 2026-12-13, spec FR-132-19, DO-132-08) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-20~~ | 132 | Medium | Narrow screens (< lg): the drawers close when the next photo opens after Escape (Nuxt's mobile sidebar starts closed): keep it, documented as the narrow-screen rule (A); keep the flag and reopen the overlay on the next photo (B); keep the flag, open nothing until the screen is wide (C) | Resolved (A; owner 2026-12-13, spec FR-132-13) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-21~~ | 132 | Medium | SE preview owner on the v2 loader, now that moves are known to keep the photo's owner (PR #5114 second review): keep the album-owner fallback, documented (A); v2 `PhotoResource` sends `owner_id` to logged-in users only, fallback dropped (B); no fallback, preview only where the photo's owner is sent (C). Sending `owner_id` to everyone refused by the owner (guests) | Resolved (A; owner 2026-12-13, spec FR-132-19) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-22~~ | 132 | Medium | Mapping effects after a dispatch fails post-commit (PR #5114 second review): leave it, documented, repaired by the recompute maintenance (A); the backfill re-dispatches the recomputations whenever the stored value is the file's (B); dispatch inside the transaction (C) | Resolved (A; owner 2026-12-13, spec FR-132-12) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-23~~ | 132 | Medium | What "the next x batches" counts in `lychee:extract_xmp_data` (sync queue): x batches of `maintenance_processing_limit` photos, as one press of "Check photos" (A); x photos (B); x batches and a batch size option (C) | Resolved (A; owner 2026-12-13, spec FR-132-20) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-24~~ | 132 | Medium | Queue drivers other than sync and database (redis, sqs, beanstalkd): every driver but sync queues all, as `FulfillPreCompute` (A); only database queues all, the others behave as sync (B); only sync and database, others refused (C) | Resolved (A; owner 2026-12-13, spec FR-132-20) | 2026-12-13 | 2026-12-13 |
| ~~Q-132-25~~ | 132 | Medium | Photos whose file could not be read: unchecked only, `--retry` takes the failed ones instead, least recently tried first (A); unchecked and failed together (B); unchecked only, no retry from the command (C) | Resolved (A; owner 2026-12-13, spec FR-132-20) | 2026-12-13 | 2026-12-13 |

## Question Details

### ~~Q-132-01~~ — Edition of rating and label import

**Context.** The owner asked for the two read endpoints to be SE gated; the request lists the Lightroom settings and, separately, the rating and label import with their own settings. Branch `feat/v8/se/develop-edit`. Writing labels by hand is Pro (Feature 129); rating by hand is free.

**Option A (recommended): everything SE.**
- Idea: the five settings are level 1; rating and label import run only on SE.
- Spec impact: FR-132-05, FR-132-06 levels all 1; `ConfigIntegrity::SE_FIELDS` gets five keys.
- Pros: one edition story for the whole feature; nothing new for free instances to support.
- Cons: free instances still drop the XMP rating.

**Option B: rating and label import on every edition, Lightroom SE.**
- Idea: `xmp_import_rating`/`xmp_import_colour_label` level 0.
- Spec impact: FR-132-05, FR-132-06; the import pipe checks SE only for the develop edit.
- Pros: every user keeps their Lightroom stars.
- Cons: labels are invisible without Pro anyway (Q-132-02); two editions in one feature.

Owner selected B on 2026-12-13, adding that the develop edit is also stored on every edition and only its display and export need SE. Normative outcome: spec FR-132-02, FR-132-05, FR-132-06.

### ~~Q-132-02~~ — Label import and the Feature 129 gates

**Context.** Colour labels live on `photo_album` (one per photo-in-album, FR-129-03). Setting one by hand needs Pro, `culling_enabled` on (off by default) and the cull right (FR-129-15, FR-129-21); while `culling_enabled` is off nobody sees labels but stored values are kept (FR-129-16). The label is only available at import, unless the backfill also reads it (Q-132-07).

**Option A (recommended): write whenever `xmp_import_colour_label` is on; Pro and `culling_enabled` only govern display.**
- Idea: import is not a user write; store the label so it shows once culling is on.
- Spec impact: FR-132-04 has no Pro / `culling_enabled` condition.
- Pros: the label is captured while the file is at hand; the default `true` does something on every instance.
- Cons: stored values a non-Pro user cannot see or change; departs from "setting culling values is Pro gated".

**Option B: only on Pro with `culling_enabled` on, as a manual label.**
- Spec impact: FR-132-04 adds both conditions.
- Pros: consistent with Feature 129's write rule.
- Cons: with defaults (culling off) the setting does nothing; labels imported earlier are lost unless the backfill reads them.

**Option C: whenever `culling_enabled` is on, any edition.**
- Pros: no invisible data.
- Cons: still a write without Pro; `culling_enabled` is itself a Pro setting.

Owner selected A on 2026-12-13: "we always keep the XMP data, the import gating is for the mapping to rating/label". Normative outcome: spec FR-132-03, FR-132-04, ADR-132-01.

### ~~Q-132-03~~ — Labels beyond the four colours

**Context.** Lightroom's default label set is Red, Yellow, Green, Blue, Purple; it writes the label's *text*, so custom sets ("To Do", "Approved") and localised sets ("Rot", "Rouge") write other words. `ColourLabel` has red, yellow, green, blue (Feature 129, N1 there).

**Option A (recommended): match red, yellow, green, blue case-insensitively, ignore anything else.**
- Spec impact: FR-132-04, S-132-09.
- Pros: no change to Feature 129; predictable.
- Cons: purple and localised labels are dropped.

**Option B: add `purple` to `ColourLabel`.**
- Spec impact: Feature 129 UI everywhere (filters, thumbnail shadow, context menu, search token, colour buttons; no Lightroom key for purple).
- Pros: Lightroom's default set fully kept.
- Cons: widens Feature 129 now.

**Option C: A plus the localised names of Lightroom's default set.**
- Pros: non-English catalogues work.
- Cons: a translation table to maintain; still no purple.

Owner selected C + B on 2026-12-13: `purple` joins `ColourLabel` and the English and localised names of Lightroom's default set are matched. Normative outcome: spec FR-132-04, FR-132-17, Appendix A, ADR-132-01; Feature 129 FR-129-03 and N1 amended.

### ~~Q-132-04~~ — Rating -1 (rejected) and 0

**Context.** XMP rating: 1–5 stars, 0 unrated, -1 rejected. Lychee ratings are 1–5 per user (0 deletes). Feature 129 has a per-album cull status `rejected` (`-1`), Pro gated.

**Option A (recommended): 1–5 only; 0 and -1 ignored.**
- Spec impact: FR-132-03, S-132-05.
- Pros: exactly the requested scope; no culling dependency.
- Cons: a Lightroom reject is not carried over.

**Option B: -1 also sets cull status rejected in the upload album, under the same gates as the label (Q-132-02).**
- Spec impact: FR-132-03, FR-132-04, S-132-05.
- Pros: maps Lightroom's reject onto Lychee's.
- Cons: rejected photos may be hidden from visitors at once (`rejected_photos_visibility`); more coupling to Feature 129.

Owner selected B on 2026-12-13; with Q-132-02 A the reject is written under `xmp_import_rating` alone, Pro and `culling_enabled` governing display. Normative outcome: spec FR-132-03, ADR-132-01.

### ~~Q-132-05~~ — Level `owner` in albums without an owner

**Context.** The owner asked for the album owner. Smart albums (Recent, Highlighted, On This Day…) and Unsorted have no owner. v8 already handles this for editing: in a smart album the dock also requires `photo.owner_id === user.id`, `owner_id` being sent only for smart albums (`PhotoPanel.vue`, `canEditCurrentPhoto`).

**Option A (recommended): album owner; in albums without an owner, the photo owner.**
- Idea: in owner-less albums, `can_see_lightroom` / `can_export_lightroom_preset` are true at level `owner` for a logged-in user; v8 also checks `photo.owner_id` there, and the endpoints check the photo owner.
- Spec impact: FR-132-07, FR-132-08, S-132-13.
- Pros: an uploader sees their own edits in Unsorted and Recent; same rule as the dock.
- Cons: the album right is optimistic in smart albums and needs the extra photo check.

**Option B: album owner; in albums without an owner only admins pass `owner`.**
- Pros: rights are exact, no photo check.
- Cons: non-admin users never see their own edits in Unsorted (their photos have no other album).

**Option C: photo owner everywhere.**
- Pros: one rule.
- Cons: contradicts the request; the album right can no longer be exact in any album.

Owner selected A on 2026-12-13. Normative outcome: spec FR-132-07, FR-132-08, FR-132-10, S-132-13.

### ~~Q-132-06~~ — XMP sidecars

**Context.** Lightroom keeps raw-file edits in sidecars (`photo.xmp`, `photo.CR2.xmp`); only server imports bring them (web uploads send single files). Today `Extractor` reads `<file>.xmp` only with exiftool, merges its EXIF fields, and drops its XMP object, so rating, label and develop edit of a sidecar are lost. php-exif 2.0 offers `xmpSidecar: true`: the sidecar wins over the embedded XMP, and fills EXIF fields the adapter left empty.

**Option A (recommended): turn on `xmpSidecar: true` for every reader.**
- Spec impact: FR-132-01; `Extractor`; the existing exiftool merge (`prefer_available_xmp_metadata`) stays for EXIF fields.
- Pros: raw + sidecar imports keep their edits; works without exiftool.
- Cons: without exiftool, sidecars now also fill empty EXIF fields (new behaviour for those instances).

**Option B: read the sidecar only for rating, label and develop edit (`XmpReader::fromFile($path, withSidecar: true)`).**
- Pros: EXIF behaviour unchanged.
- Cons: a second XMP read per import.

**Option C: embedded XMP only.**
- Pros: smallest change.
- Cons: raw files edited in Lightroom Classic (sidecars by default) lose their edit.

Owner selected A on 2026-12-13. Normative outcome: spec FR-132-01.

### ~~Q-132-07~~ — Backfill scope

**Context.** The request asks for a maintenance endpoint that fills "the data" of existing photos. A backfill reads the stored file (RAW variant, else ORIGINAL). Existing photos may already carry user ratings and per-album labels, and be in several albums.

**Option A (recommended): develop edit only.**
- Spec impact: FR-132-12.
- Pros: never touches what users set by hand.
- Cons: old photos do not get their XMP rating or label.

**Option B: edit, plus rating and label where missing.**
- Idea: owner rating only when the owner has none; label on every `photo_album` row without one, under the gates of Q-132-02.
- Pros: old imports catch up with new ones.
- Cons: a photo labelled "none" on purpose gets the file's label; labels on every album of the photo.

Owner selected B on 2026-12-13, with the rating made optional through a setting (which one: Q-132-10). Normative outcome: spec FR-132-12.

### ~~Q-132-08~~ — Where v8 shows the edit

**Context.** The v8 photo details drawer (`PhotoDetails.vue`) has sections (Albums loaded on open). A full edit can have about a hundred values (basic, curves, HSL, colour grading, detail, optics, geometry, effects, calibration, crop, masks).

**Option A (recommended): a section in the details drawer, collapsible groups, only values the edit has.**
- Spec impact: FR-132-13, UI-132-01.
- Pros: next to the EXIF data; one fetch on open; no new control.
- Cons: a long drawer for heavy edits (mitigated by collapsed groups).

**Option B: a dialog opened from a dock button.**
- Pros: room for curves and HSL side by side.
- Cons: new dock button and keyboard shortcut; one more surface to keep in sync.

**Option C: Basic values in the drawer, a button opens the full dialog.**
- Pros: short drawer, full detail on demand.
- Cons: two components to build.

Owner chose D on 2026-12-13: a drawer of its own. How it opens: Q-132-09. Normative outcome: spec FR-132-13, UI-132-01.

### ~~Q-132-09~~ — How the Lightroom drawer opens

**Context.** Q-132-08 D: the edit gets a drawer of its own, on the side of the details drawer, the two never open together (opening one closes the other). v8 cannot tell whether a photo has an edit before FR-132-10 answers: the photo resources carry no such flag. Keys in the photo view: `i` details, `e` edit, `v` sphere, `shift f` faces, `p x u 6–9` culling; `d` is free there but is the date scrubber in the album view; Lightroom's Develop module is `d`.

**Option A (recommended): a dock button and `shift d`, only on photos with an edit.**
- Idea: the photo carries `has_lightroom_edit` (one `EXISTS` on `photo_lightroom_edits` where `settings IS NOT NULL`, in the resource v8 opens the photo with); button and key work when `can_see_lightroom` (and, in a smart album, the photo owner check of Q-132-05) and the flag hold.
- Spec impact: FR-132-13, UI-132-01; the photo resource gains a boolean.
- Pros: no dead button; the user sees at a glance that a photo was edited in Lightroom.
- Cons: one extra subquery per photo resource; touches a hot resource.

**Option B: a dock button and `shift d` whenever the album right holds; the drawer says "No Lightroom edit for this photo" when empty.**
- Spec impact: FR-132-13, UI-132-02.
- Pros: no change to photo resources.
- Cons: a button on every photo that is often useless.

**Option C: a "Lightroom edit" link at the bottom of the details drawer opens it, plus `shift d`.**
- Spec impact: FR-132-13; the link appears once the details drawer has fetched FR-132-10.
- Pros: no dock button; no resource change.
- Cons: two drawers deep; the edit is not discoverable without opening the details.

Owner selected A + B on 2026-12-13: the dock button shows only on photos with an edit, and the drawer stays toggleable with `d` (not `shift d`: `d` is free in the photo view, the album's date scrubber key runs only while no photo is open), showing an empty state when the photo has no edit. Normative outcome: spec FR-132-13, FR-132-18, UI-132-01, UI-132-02, S-132-24.

### ~~Q-132-10~~ — Which setting makes the backfill's rating optional

**Context.** Q-132-07 B: the backfill also fills missing ratings and labels, "the rating optional via settings". Import already has `xmp_import_rating` (1–5 → owner rating, -1 → rejected, Q-132-04) and `xmp_import_colour_label`, both on by default. A backfill rating differs from an import rating: the owner may have removed a rating on purpose since the upload, and a backfilled -1 rejects the photo in every album it is in, possibly hiding it from visitors at once.

**Option A (recommended): a dedicated `xmp_backfill_rating`, off by default, covering 1–5 and -1; labels follow `xmp_import_colour_label`.**
- Spec impact: FR-132-06, FR-132-12; one more setting.
- Pros: the risky part is opt-in; import and backfill can differ.
- Cons: one more setting.

**Option B: the backfill follows the import settings.**
- Spec impact: FR-132-12.
- Pros: no new setting; one rule.
- Cons: with defaults, the first backfill run writes ratings and rejects on old photos.

**Option C: dedicated backfill settings for rating and for label, both off by default.**
- Spec impact: FR-132-06, FR-132-12; two more settings.
- Pros: everything the backfill writes beyond the edit is opt-in.
- Cons: two more settings; labels are harmless enough not to need it.

Owner selected A on 2026-12-13, and asked that the maintenance card describe the switch. Normative outcome: spec FR-132-06, FR-132-12, FR-132-14, UI-132-03, UI-132-04.

### ~~Q-132-11~~ — Telling backfill failures from photos without data

**Context.** `ExtractXmpDataJob` writes a `photo_lightroom_edits` row with `settings = NULL` both when the file has no Lightroom edit and when it could not be read (missing original, unreadable file, remote disk error). The photo leaves the maintenance count, is never retried, and nobody can tell it failed. Feature 126 records unresizable originals with a reason (`original_resize_skips.reason`, ADR-126-02). The table is not released yet: its migration can still change in place (dev DB adjusted by hand, as in Feature 129).

**Option A (recommended): a `failure` reason on the row.**
- Idea: `photo_lightroom_edits.failure` (string(20), nullable: `missing_file`, `unreadable`); `NULL` when the read succeeded. The card shows the photos not checked yet and, apart, those that could not be read, with "Check photos" and "Retry failed" (re-queues the failed ones; the job overwrites the row). The import pipe records failures the same way.
- Spec impact: DO-132-01, FR-132-02, FR-132-12, FR-132-14, UI-132-03, S-132-19, S-132-20; `GET Maintenance::lightroomEdits` returns both counts.
- Pros: failures visible and retryable; one table, one query; same pattern as Feature 126.
- Cons: one more column and endpoint shape; the card grows a second button.

**Option B: a separate failures table, like `original_resize_skips`.**
- Idea: `photo_xmp_failures (photo_id, reason, created_at)`; the edit row stays as today.
- Pros: the edit table keeps one meaning.
- Cons: two tables to keep in step (a retry deletes the failure, writes the edit); more joins for the counts.

**Option C: no row on failure, the photo is retried at each run.**
- Pros: smallest change; one-off errors heal by themselves.
- Cons: a file that is gone for good is retried forever; batches are taken in id order, so as soon as the failures fill a batch the backfill stops advancing.

Owner selected A on 2026-12-13. The column is part of `2026_12_13_000001` (owner: merged into it rather than a migration of its own); the dev and test databases, which had run a separate migration for it, keep the column and lost that migration's row. The import records no failure: php-exif swallows unreadable XMP (warning, no data), so only the backfill, which reads the stored file itself, can fail. Normative outcome: spec DO-132-01, D2, FR-132-12, FR-132-14, UI-132-03, S-132-19, S-132-26.

### ~~Q-132-12~~ — Where the histogram is computed

**Context.** Owner 2026-12-13: a histogram at the top of the Lightroom drawer, like Lightroom's (red, green and blue overlaid, the overlaps yellow, magenta, cyan and grey), and asked whether the computation would be better in Rust. A histogram is 3 × 256 counters filled in one pass over the pixels; almost all the cost is decoding the image, which is already native code everywhere (the browser's decoder, libjpeg behind GD and Imagick). The colour palette is computed server-side by `ExtractColoursJob` and stored per photo; the 360° viewer already reads image pixels in the browser (`crossOrigin = "anonymous"`, `useSphereViewer.ts`). The repository has no Rust.

**Option A (recommended): in the browser, from the image already shown.**
- Idea: when the drawer opens, draw the photo's `medium` (else `small`) variant scaled down to at most 512 px on an `OffscreenCanvas`, read its pixels, count 3 × 256 bins (a pure, unit-tested helper), draw the curves in SVG. A 512 px image is about 260 000 pixels: a few milliseconds in a typed-array loop.
- Spec impact: UI-132-01 (histogram at the top), one helper and one component; no API, no storage.
- Pros: nothing stored, no migration, no backfill, no job; every photo has it at once; no new dependency.
- Cons: a remote disk (S3) must send CORS headers, as the 360° viewer already needs; without them the histogram is hidden. Computed on the resized JPEG, close to but not exactly the original (the clipping indicators may differ by a few pixels).

**Option B: server-side in PHP, a queued job per photo, stored.**
- Idea: like `ExtractColoursJob`: decode the `small` variant with GD or Imagick, count in PHP, store 3 × 256 values per photo; a maintenance card fills existing photos.
- Spec impact: a column or table, a job at import, a maintenance card, the value in the API.
- Pros: computed once; no CORS; available to the API and other clients.
- Cons: a migration, a backfill and a job for every upload to show one panel; a per-pixel PHP loop is slow (tolerable only on a small variant).

**Option C: a Rust extension or binary.**
- Pros: the counting loop is as fast as it gets.
- Cons: the counting is not the cost (decoding is, and is native already); a new toolchain and per-platform builds for every install (zip, Docker, shared hosting), a new dependency needing approval, and B's storage and backfill on top. No measurable gain at this size.

### ~~Q-132-13~~ — How much of Lightroom's Histogram panel

**Context.** The owner's reference (Lightroom Classic's Histogram panel) shows the histogram, a triangle in each top corner (shadow and highlight clipping, lit when pixels clip, clicking it overlays the clipped pixels on the photo), and a row ISO · focal length · aperture · shutter speed, all of which the photo's EXIF already gives (`PhotoResource`). The drawer shows an empty state when the photo has no Lightroom edit; the histogram describes the photo, not the edit.

**Option A (recommended): histogram, clipping triangles as indicators, EXIF row, on every photo.**
- Idea: the triangles light up (white) when more than a small share of pixels sits at 0 or 255 in any channel, else stay dark; no click action. The EXIF row shows what the photo has (missing values left out). The histogram shows above the edit, and above the empty state when the photo has no edit.
- Pros: the panel reads like Lightroom's at a glance; no new data.
- Cons: the triangles inform but do nothing when clicked.

**Option B: the histogram alone.**
- Pros: smallest.
- Cons: further from the reference.

**Option C: A, plus clicking a triangle overlays the clipped pixels on the photo (blue shadows, red highlights).**
- Pros: Lightroom's full behaviour.
- Cons: an overlay layer on the photo view (zoom, pan, panoramas, video) for a read-only drawer; much more work for a rarely used aid.

Owner selected B on 2026-12-13 ("I only want the histogram"), and asked for the histogram under the tone curve too. Normative outcome: spec UI-132-01.

Q-132-12: owner selected A on 2026-12-13 ("the computation happens in browser"), and asked whether to write it as a Rust library compiled to WebAssembly (Q-132-14). Normative outcome: spec UI-132-01.

### ~~Q-132-14~~ — Language of the browser histogram

**Context.** Q-132-12 A: the histogram is computed in the browser. Owner 2026-12-13: should the computation be a Rust library compiled to WebAssembly? The work per photo: draw the `medium` variant scaled to at most 512 px on a canvas (the browser decodes and resamples, native code), read the pixels back (`getImageData`, about 1 MB), count 3 × 256 bins (one pass, about 260 000 pixels). Only the last step could run in WebAssembly; it takes about a millisecond in a typed-array loop. The frontend has no Rust or WebAssembly today; a new toolchain or dependency needs owner approval (AGENTS.md).

**Option A (recommended): TypeScript on the main thread, over a ≤ 512 px copy.**
- Idea: a pure helper `histogram(pixels: Uint8ClampedArray)` returning three `Uint32Array(256)`, unit-tested in Vitest; the component draws, reads and calls it.
- Pros: no new toolchain or dependency; trivially tested; the cost (a few ms, mostly the browser's own decode and readback) is below a frame.
- Cons: runs on the main thread (a few ms when the drawer opens or the photo changes).

**Option B: TypeScript in a Web Worker with `OffscreenCanvas`.**
- Idea: the same helper, run in a worker that fetches the image (`createImageBitmap`) and returns the bins.
- Pros: nothing on the main thread, whatever the image size.
- Cons: a worker file and message passing for work that fits in a frame; still worth it only if A shows jank.

**Option C: a Rust library compiled to WebAssembly.**
- Pros: the counting loop is at its fastest.
- Cons: saves a fraction of a millisecond at best, and the pixels must be copied into WebAssembly memory first, eating most of it; decode and readback stay the browser's; adds a Rust toolchain (cargo, wasm-bindgen) to the frontend build and CI, an asynchronous module to load, harder Vitest tests, and contributors needing Rust.

Owner selected A "for now" on 2026-12-13: TypeScript on the main thread; a Web Worker (B) is the next step if it ever janks, no Rust or WebAssembly. Normative outcome: spec UI-132-01.

### ~~Q-132-15~~ — Who gets the Lightroom SE preview and how it opens

**Context.** Owner 2026-12-13: an SE preview of the Lightroom drawer, its data generated at random in the browser. SE previews exist already: `is_se_preview_enabled` (`InitConfig`: not SE and `enable_se_preview` on) shows Statistics and live metrics with random data from `usePreviewData()` under a "this is a preview" banner; the album hero shows an "SE only" hint to logged-in users. Without SE, `can_see_lightroom` is false on every album and `has_lightroom_edit` false on every photo (FR-132-07, FR-132-18), so neither `d` nor the dock button works: the preview needs its own front-end gate.

**Option A (recommended): logged-in users, on the photos they own; `d` and the dock button.**
- Idea: when `is_se_preview_enabled`, a logged-in user on one of their own photos (the default `owner` level of the real feature) gets the dock button and `d`; the keybindings help lists `d` for them too.
- Pros: the same people as the real feature by default; discoverable from the dock.
- Cons: the dock button on every own photo, edit or not (no edit flag without SE).

**Option B: same audience, `d` only.**
- Pros: the dock stays as it is.
- Cons: hard to discover (the keybindings help only).

**Option C: admins only, `d` and the dock button.**
- Pros: the person who would buy SE sees it, nobody else.
- Cons: users who edit in Lightroom never see what they are missing.

### ~~Q-132-16~~ — What the preview drawer shows

**Context.** The preview must not call the Lightroom endpoints (SE-gated, 402). The histogram (Q-132-12 A) is computed in the browser from the photo already, with no SE data involved.

**Option A (recommended): a random edit seeded by the photo id, a banner, the real histogram, Preset disabled.**
- Idea: a front-end generator builds a plausible `LightroomEditResource` (every panel populated: white balance, tone, presence, a bent tone curve, HSL, colour grading, detail, optics, effects, calibration, a couple of masks) from a seed derived from the photo id, so a photo keeps its values while browsing; a banner at the top says it is a preview of Lychee SE with random data; the histogram is the photo's own; the Preset button shows, disabled, with an "SE" tooltip.
- Pros: the drawer looks exactly as it will with SE; values do not jump when reopening; the histogram ties the preview to the photo.
- Cons: the histogram works for free in the preview.

**Option B: A, with a random histogram too.**
- Pros: nothing real is computed outside SE.
- Cons: a histogram unrelated to the photo looks broken.

**Option C: A, with a new random edit at every opening.**
- Pros: makes the "random" obvious.
- Cons: values change each time the drawer opens on the same photo, which reads as a bug.

Q-132-15 and Q-132-16: owner selected A for both on 2026-12-13. Normative outcome: spec FR-132-19, UI-132-06.

### ~~Q-132-17~~ — Escape with a drawer open

**Context.** Owner 2026-12-13: with the Lightroom or details drawer open, Escape should go back to the album at once instead of closing the drawer. Today: Escape closes the Lightroom drawer first in Album, Timeline, Tag and Search (D9, this feature); the details drawer is closed first unless `enable_photo_details_always_open` is on ("Photo details always visible", admin, off by default, also opens the details on every photo), but only Album honours that setting: Timeline, Tag and Search always close the details first. Going back unmounts the photo view; the drawer flags stay set, so the next photo opens with the same drawer.

**Option A (recommended): Escape never closes a drawer in the photo view; it goes back, in the four views.**
- Idea: drop the drawer steps from the four Escape handlers; `i` and `d` (and the dock buttons) open and close the drawers; the setting keeps its other role (details open by default).
- Pros: what the owner asked; one rule everywhere; the drawers behave like Lightroom's panels, which stay as the user left them.
- Cons: a change for users who close the details with Escape today (setting off, the default).

**Option B: Escape skips the drawers only when `enable_photo_details_always_open` is on, in the four views, for both drawers.**
- Pros: nobody's Escape changes unless the admin turns the setting on; fixes Timeline, Tag and Search ignoring it.
- Cons: the owner's wish needs the setting, which also forces the details open on every photo.

**Option C: only the Lightroom drawer stays open on Escape; the details keep today's behaviour.**
- Pros: smallest change, limited to this feature.
- Cons: the two drawers behave differently; Timeline, Tag and Search keep ignoring the setting.

Owner selected A on 2026-12-13. Normative outcome: spec FR-132-13, UI-132-01.

### ~~Q-132-18~~ — Lightroom in smart albums, per photo

**Context.** CodeRabbit on PR #5114 (`resources/js/v8/utils/lightroomEdit.ts`, `lightroomControls`). In a smart album v8 lets `d` and the dock button through only when the viewer owns the photo. The server is wider: at `lightroom_visibility = guest` or `authenticated` anyone who can see the album sees every edit, and admins see every edit at every level (FR-132-07); v8 hides them. v8 only has the album-level `rights.can_see_lightroom`, which in a smart album at level `owner` is true for any logged-in user (the per-photo check is left to the request), so dropping the owner check alone would show the button on other users' photos and get 403.

**Option A (recommended): v8 evaluates the ladder per photo, the level sent to v8.**
- Idea: `InitConfig` gains `lightroom_visibility`; in a smart album `lightroomControls` lets through `rights.can_see_lightroom && allows(level, logged in, photo.owner_id === user, may_administrate)`, mirroring `LightroomAccess::allows()`. Regular albums unchanged.
- Spec impact: FR-132-07 (v8 per-photo rule), FR-132-13, FR-132-18 untouched.
- Pros: exact on both photo loaders (v2 sends `owner_id` for smart albums); no change to the cached tiers; small.
- Cons: the ladder exists twice (PHP and TS), kept in step by tests on both sides; the level is visible to every client (not sensitive).

**Option B: the details tier sends `can_see_lightroom[]` per photo.**
- Idea: `QueryPhotoDetails` computes the ladder per row from `owner_id` it already selects (as `metrics_access = owner` does), no extra query; v8 uses it in smart albums.
- Pros: one source of truth, server side.
- Cons: v3 loader only (v2 keeps the owner check); the cached tier must also flush when `lightroom_visibility` changes; a new field in a hot-path resource.

**Option C: owners and admins only.**
- Idea: v8 adds `may_administrate` to the smart-album rule; guest / authenticated levels still show only the viewer's own photos in smart albums, documented.
- Pros: a one-line change.
- Cons: still narrower than the server at guest / authenticated levels.

Owner selected A on 2026-12-13. Normative outcome: spec FR-132-07, FR-132-13, DO-132-08 (`InitConfig::$lightroom_visibility`, `lightroomLevelAllows()`).

### ~~Q-132-19~~ — SE preview on the v2 photo loader

**Context.** CodeRabbit on PR #5114 (`resources/js/v8/composables/photo/lightroom.ts`). The SE preview (FR-132-19, Q-132-15 A) needs `photo.owner_id`. v8 loads photos through the v3 tiers (which send `owner_ids[]` for every photo) unless struct-of-arrays is off or a tag / person filter is active; then the v2 `PhotoResource` sends `owner_id` for smart albums only, so in a regular album the owner never gets the preview. Album ownership is not the same as photo ownership.

**Option A (recommended): v2 `PhotoResource` sends `owner_id` for every photo.**
- Idea: drop the smart-album condition in `PhotoResource::__construct()`; v8's `canEditCurrentPhoto` reads it only in smart albums, so nothing else changes.
- Spec impact: FR-132-19; N4 noted (a general v2 field, no Lightroom data in v2).
- Pros: the preview works on both loaders; no new exposure (the v3 tiers already send every photo's owner id to the same viewers).
- Cons: touches a shared v2 resource; v2 responses grow by one integer per photo.

**Option B: preview only in smart albums on the v2 loader, documented.**
- Pros: no change.
- Cons: the preview silently disappears with struct-of-arrays off or a filter on.

**Option C: album ownership on the v2 loader.**
- Pros: no backend change.
- Cons: wrong for photos owned by someone else in the album; CodeRabbit advises against it.

Owner selected C on 2026-12-13: a photo's owner cannot differ from its album's owner. The album head carried no owner id (only `owner_name`, a display name), so `HeadAlbumResource` gains `owner_id`, sent to logged-in users only, as `owner_name`. v8 takes the photo's `owner_id` when sent, the album's otherwise. Normative outcome: spec FR-132-19, DO-132-08.

### ~~Q-132-20~~ — Narrow screens: drawers after Escape

**Context.** CodeRabbit on PR #5114 (Timeline, FR-132-13, Q-132-17 A). Below `lg`, Nuxt UI's `USidebar` shows its content in an overlay and, when it mounts, sets its bound `open` to `false` (it keeps the desktop state aside for when the screen widens). Going back with Escape unmounts the photo view; the next photo mounts new sidebars, which clear `are_details_open` and `is_lightroom_open`. So on a phone the drawers start closed on every photo opened from the album; moving to the next photo inside the photo view keeps them. Before Q-132-17 Escape cleared the flags anyway, so phones behave as they did.

**Option A (recommended): keep it, documented as the narrow-screen rule.**
- Idea: FR-132-13 says the drawers stay as left on wide screens; on narrow screens a photo opened from the album starts with them closed, as the overlay would cover it.
- Pros: no code; an overlay never pops over a photo the user just opened on a phone.
- Cons: two rules depending on the screen width.

**Option B: keep the flag and reopen the overlay on the next photo.**
- Idea: the drawer binding restores the flag the sidebar clears at mount, so the overlay opens again.
- Pros: one rule everywhere.
- Cons: on a phone the overlay covers each photo as soon as it opens; works against Nuxt UI's own behaviour.

**Option C: keep the flag, open nothing until the screen is wide.**
- Pros: the desktop state survives a narrow window.
- Cons: the flag says open while nothing shows, so the first `i` or `d` press closes an invisible drawer and seems to do nothing.

Owner selected A on 2026-12-13. Normative outcome: spec FR-132-13.

### ~~Q-132-21~~ — SE preview owner on the v2 loader, moves keep the owner

**Context.** CodeRabbit's second review on PR #5114 (`resources/js/v8/utils/lightroomEdit.ts`). Q-132-19 C rests on "a photo's owner is its album's owner". `MoveOrDuplicate` never changes `photos.owner_id`: a photo moved or copied into another user's album (by an admin, or a user with the move right there) keeps its owner. On the v2 loader (struct-of-arrays off, or a tag / person filter), the album owner then gets the SE preview on that photo; on the v3 loader they do not. Only generated values are shown: no stored edit is exposed. First proposal (v2 `PhotoResource` sends `owner_id` for every photo) refused by the owner on 2026-12-13: it would send owner ids to guests.

**Option A (recommended): keep the album-owner fallback (Q-132-19 C), documented.**
- Idea: FR-132-19 notes that on the v2 loader a photo moved into someone else's album offers the preview to the album's owner.
- Pros: no change; nothing more is sent to anyone; the mismatch only shows generated values, on a rare path.
- Cons: the v2 and v3 loaders disagree on moved photos.

Owner selected A on 2026-12-13 (after refusing to send `owner_id` to guests). Normative outcome: spec FR-132-19.

**Option B: v2 `PhotoResource` sends `owner_id` to logged-in users only; the album-head fallback is dropped.**
- Idea: `owner_id` set when `Auth::check()` (as `owner_name` in the album head), omitted for guests; `HeadAlbumResource::$owner_id` removed; the preview uses the photo's owner only.
- Pros: right on both loaders; guests receive nothing new.
- Cons: every v2 photo response grows for logged-in users (album listings, search, timeline, frame, flow, tags, edits, MCP) for a preview-only benefit.

**Option C: no fallback, preview only where the photo's owner is sent.**
- Idea: `HeadAlbumResource::$owner_id` and the fallback removed; on the v2 loader the preview shows in smart albums only.
- Pros: never wrong; sends less than today.
- Cons: no preview in regular albums on the v2 loader.

### ~~Q-132-22~~ — Mapping effects after a dispatch fails post-commit

**Context.** CodeRabbit's second review on PR #5114 (`ApplyXmpMapping`, `WriteRating`). Each write commits first, then dispatches what follows from it (`RecomputePhotoBucketsJob`, `PhotoRatingChanged`, `PhotoCullingChanged`, `RecomputeAlbumStatsJob`). If a dispatch throws (queue unreachable), the step fails and the backfill leaves the photo for the next run (T-132-66); but on that run the value is already stored, the fill-only write does nothing and dispatches nothing, and the row is stored as done. The photo's bucket keys (and, for a reject, the album's stats) stay stale. Interactive ratings (`Rating::do`) and `SetCullStatus` have the same gap today.

**Option A (recommended): leave it, documented.**
- Idea: FR-132-12 notes that the backfill cannot repair a dispatch that failed after its write; Maintenance "Timeline Buckets" (`lychee:recompute-buckets`) and `lychee:recompute-album-stats` repair it, as for any other write.
- Pros: no extra jobs; same rule as the rest of Lychee; the trigger (the queue refusing a dispatch) also breaks the job that would run the backfill.
- Cons: stale buckets until someone runs the repair.

**Option B: the backfill re-dispatches the recomputations whenever the stored value is the file's.**
- Idea: when the owner's rating equals the XMP rating, or the row is already rejected by -1, dispatch `RecomputePhotoBucketsJob` / `RecomputeAlbumStatsJob` again.
- Pros: a retry repairs the gap.
- Cons: extra jobs on every run, also when nothing failed (a hand-given rating equal to the file's); cannot tell the two apart.

**Option C: dispatch inside the transaction, so a failed dispatch rolls the write back.**
- Pros: write and dispatch succeed or fail together.
- Cons: a queued job may run before the commit and read the old values (unless the queue is the database queue); changes the shared `WriteRating` that interactive ratings use.

Owner selected A on 2026-12-13. Normative outcome: spec FR-132-12.

### ~~Q-132-23~~ — What "the next x batches" counts

**Context.** Owner 2026-12-13: a command that, with the sync queue, checks "the next x batches" of photos for XMP data, and with the database queue puts every unchecked photo on the queue (FR-132-20, amends N5). The maintenance card checks `maintenance_processing_limit` photos per press (FR-132-12). Comparable commands take either a photo count (`lychee:extract_motion_photos {limit=100}`) or a fixed chunk (`FulfillPreCompute`: 100 albums when sync).

**Option A (recommended): `{batches=1}`, a batch being `maintenance_processing_limit` photos.**
- Idea: `lychee:extract_xmp_data 5` checks 5 × the limit, batch after batch, with a progress line per batch.
- Pros: same unit as the card; one setting governs both.
- Cons: the batch size changes with a setting admins may not think of.

**Option B: x is a number of photos (`{limit=…}`).**
- Pros: plain; matches `lychee:extract_motion_photos`.
- Cons: not "batches"; a second way to size the work.

**Option C: `{batches=1}` and `--size=` (default `maintenance_processing_limit`).**
- Pros: both controllable.
- Cons: two knobs for one job.

### ~~Q-132-24~~ — Queue drivers other than sync and database

**Context.** FR-132-20: with the database queue the command queues every unchecked photo. Lychee also runs on redis, sqs or beanstalkd queues. `FulfillPreCompute` treats every driver but `sync` as asynchronous.

**Option A (recommended): every driver but `sync` queues all.**
- Pros: same rule as `FulfillPreCompute`; a worker handles any of them.
- Cons: none known.

**Option B: only `database` queues all; the others behave as `sync`.**
- Pros: exactly the request's words.
- Cons: a redis installation with workers would check photos in the command, slowly.

**Option C: only `sync` and `database`; the command refuses the others.**
- Pros: nothing implicit.
- Cons: refuses setups that would work.

### ~~Q-132-25~~ — Photos whose file could not be read

**Context.** FR-132-12 keeps failed photos apart (`failure` set) and the card retries them on request, least recently tried first.

**Option A (recommended): unchecked photos only; `--retry` takes the failed ones instead.**
- Idea: `--retry` mirrors the card's "Retry failed", same order, same sync / async rule.
- Pros: the two cases stay apart, as on the card; a run never loops on files that stay unreadable.
- Cons: one option more.

**Option B: unchecked and failed photos together.**
- Pros: one run does everything.
- Cons: every run takes the same unreadable files again.

**Option C: unchecked photos only, no retry from the command.**
- Pros: smallest.
- Cons: failures can only be retried from the card.

Q-132-23, Q-132-24, Q-132-25: owner selected A for all three on 2026-12-13. Normative outcome: spec FR-132-20, CLI-132-01.
