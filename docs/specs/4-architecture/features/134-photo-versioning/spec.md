# Feature 134 – Photo Versioning

| Field | Value |
|-------|-------|
| Status | In progress (Q-134-12 open: upload row label) |
| Last updated | 2026-12-19 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #134 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview

Re-uploading an edited photo today creates a second photo, so ratings, tags, culling values, shares and purchases stay on the first one. With this feature (SE, off by default) a file uploaded into an album that already holds a photo with the same name becomes a **new version** of that photo: the photo row (id, albums, title, ratings, …) is kept, new size variants are generated from the file, and the previous size variants are kept as an older version. On v8, users who may edit the photo list its versions, compare two of them with a before/after slider in the photo view, download them, make an older one current again or delete it.

`size_variants` gains a `version` column. `0` is the current version, `1` the one before it, and so on. A new version shifts the existing versions of the photo up by one and inserts the new size variants at `0`, so the current version is always `version = 0` and no `MAX(version)` is ever computed (owner, 2026-12-15). The RAW variant stays current when the new upload brings none (Q-134-01). The storage model and the read rule are recorded in [ADR-134-01](../../../6-decisions/ADR-134-01-size-variant-versions.md).

Layers: a migration and a setting, the `SizeVariant` model and a current-version read scope, the photo create pipeline, photo delete and `lychee:ghostbuster`, orders, the upload status (Feature 116), four API routes, the v8 upload list, photo details drawer and photo view. v7 is unchanged.

Q-134-01 … 11, 13 and 14 are resolved; Q-134-12 (how the v8 upload row learns the outcome) is open. History in [open-questions.md](open-questions.md).

## Goals

- G1: an SE instance setting turns versioning on; off by default, and with it off uploads behave exactly as today.
- G2: with it on, an upload by the owner into an album holding one photo of the same name gives that photo a new version instead of creating a second photo.
- G3: the previous size variants are kept as older versions; the shift needs no maximum.
- G4: everything that lists, shows or serves a photo reads only version `0`; older versions are read only by the code that deletes, cleans up, measures storage, delivers orders or manages versions.
- G5: on v8, users who may edit a photo list, compare, download, make current and delete its older versions.
- G6: deleting a photo deletes every version's files.

## Non-Goals

- N1: other changes to the image (rotate, resize original from Feature 126, metadata write-back from Feature 059, `lychee:generate_thumbs`) do not create versions: they keep acting on version `0` in place.
- N2: uploads to Unsorted, smart albums, tag albums and person albums keep today's behaviour.
- N3: no matching across albums or in sub-albums: only the photos directly in the target album are candidates.
- N4: v7 gets no version UI; the upload status `versioned` is read by v8 only (v7 does not query upload statuses).
- N5: a new version, a restore or a version delete sends no webhook (Feature 031) and no new-photos e-mail (`PhotosAddedNotification`): no photo is added or removed.
- N6: duplicate detection keeps comparing with the current file only. A file byte-identical to the current version is a duplicate as today; one identical to an older version becomes a new version, the image then stored twice (confirmed for now, Q-134-18 B, S-134-40).
- N7: no per-album override: the setting is instance-wide.
- N8: no limit on the number of versions kept (Q-134-08); older versions are deleted only by hand (FR-134-17) or with the photo.
- N9: no per-version date: `size_variants` has no timestamps and none is added.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-134-01 | Setting `photo_versioning_enabled` (bool, default `0`, level 1 = SE, category Image Processing, instance-wide). It governs the creation of versions only (FR-134-02); listing, downloading, restoring and deleting existing versions need SE, not the setting (owner 2026-12-18: SE instead of Pro, Q-134-06). | On, on SE (Pro and Signature included): uploads are checked for a same-name photo. | Standard config validation (bool); listed in `ConfigIntegrity::SE_FIELDS`, so it reads as off on other editions. | — | — | Owner 2026-12-15; Q-134-06 |
| FR-134-02 | Matching. With the setting on and a regular `Album` as target, after duplicate detection (checksum, `FindDuplicate`) and live-partner detection (`FindLivePartner`, no partner found), the pipeline reads the photos directly in that album (`photo_album`), not in the trash, whose title equals the upload's name: the original file name (of the RAW file when the upload is one), cut to 100 characters like a title, both without a trailing media file extension (image, video, convertible RAW or accepted raw format; `Holiday.2024` keeps its suffix). The extension is dropped on both sides because a web upload keeps it in the title (`IMG_1.jpeg`) while an import does not (`IMG_1`), so `DSC1.NEF` and its export `DSC1.jpg` match on every channel (found during implementation, 2026-12-17; follows Q-134-02 A "whatever the extensions"). Equality is exact and case-sensitive, checked in PHP after the SQL lookup so every database agrees. Candidates keep only photos of the same media kind as the upload (image, video, or other, from the MIME type). | Exactly one candidate → FR-134-03. | Zero candidates, or the target is Unsorted or not a regular album → a new photo as today. A checksum duplicate or a live partner never reaches this step. | — | Span `photo.find_version_target`. | Owner 2026-12-15; Q-134-02 |
| FR-134-03 | Who may create a version: the uploading user (the import's intended owner) owns the candidate or is an administrator, and the upload's trust level is `trusted`. | → FR-134-05. | Otherwise → a new photo as today. | — | — | Q-134-03 |
| FR-134-04 | Two or more candidates → no version, a new photo as today. | — | — | — | — | Q-134-07 |
| FR-134-05 | Version creation. Under the photo's file lock (`PhotoFileLock`, Feature 126), the size variants generated from the upload are written as a pending set (`version = -1`, invisible to every reader), under new file paths (the naming strategy draws a new random folder instead of reusing the current original's). Then, in one transaction that locks the photo row: every existing variant of the photo with `version` ≥ 0 moves up by one, **except the RAW variant when the upload brings no RAW** (it stays at `0` and serves the new version, Q-134-01); the pending set becomes version `0`; the photo row is saved (FR-134-11). Pending rows left by an interrupted upload are deleted, files included, before a new pending set is written. The photo id, album memberships and `photo_album` values stay. | The photo shows the new image everywhere; the older variants keep their rows and files with `version` ≥ 1. | — | Lock not obtained within 10 s → the upload fails with "The files of this photo are being changed, please retry." Any failure before the switch → the pending rows and their files are deleted, the photo stays on its current version, the upload reports `failed`. Unlike a new photo, the photo is never deleted on failure. | Span `photo.create_version`. | Owner 2026-12-15; Q-134-01 |
| FR-134-06 | Current-version reads. Every read that lists, shows or serves a photo's size variants sees only `version = 0`: a global scope on `SizeVariant` (`CurrentVersionScope`) and, for the raw `size_variants` joins, its static helper (the pattern of `NotTrashedScope`, Feature 119). Readers that see every version, through `withoutGlobalScope` or without the helper: photo delete and the trash purge, `SizeVariant\Delete`, `lychee:ghostbuster` (a broken file of an older version removes that variant only, never the photo; pending rows are skipped), storage figures and the filesize repairs (FR-134-12), `lychee:s3_migrate` and the S3 upload job (by variant id; pending rows skipped), order items (FR-134-14) and the version routes (FR-134-15 … 17). The DB integrity check looks for a current original. | Album, timeline, search, map, RSS, covers, `/Asset`, `/image`, ZIP download, MCP, embeds, frame, webhook payloads show version `0`. | — | — | — | G4 |
| FR-134-07 | Photo delete removes every version's rows and files, pending ones included. Sold variants (referenced by an order item) keep their row and file, detached from the photo, as today (Feature 112). | No file of any version is left once the photo is purged. | — | As today. | — | G6 |
| FR-134-08 | Operations on the image (rotate, resize original, watermark, S3 upload, placeholder encoding, face and NSFW scans, colour palette, `lychee:generate_thumbs`, the missing-size-variant maintenance, XMP backfill) act on version `0` only. | Older versions are untouched. | — | — | — | N1 |
| FR-134-09 | Upload outcome: new `UploadStatus::VERSIONED` (`versioned`), with the existing photo id, in the status query (Feature 116, `GET /api/v2/Photo::uploadStatus`). How the v8 upload list shows it as "New version" is pending Q-134-12: v8 does not query upload statuses today. | — | — | — | — | Q-134-11 |
| FR-134-10 | Matching happens on every channel that ends in `Photo\Create::add()` with a regular album as target: v7 and v8 web upload, import from URL, import from server, `lychee:sync`, ZIP extraction, MCP upload. | The same rule everywhere. | — | — | — | G2 |
| FR-134-11 | Photo row on a new version. Refreshed from the new file, a field the file lacks becoming empty: camera and exposure fields (`iso`, `make`, `model`, `lens`, `aperture`, `shutter`, `focal`), position (`latitude`, `longitude`, `altitude`, `img_direction`, `location` decoded again), `taken_at`, `taken_at_orig_tz`, `initial_taken_at`, `initial_taken_at_orig_tz` and the keys derived from them (`taken_key`, `month_day_key`, `title_date_key`), `mime_type`, `checksum`, `original_checksum`, `duration`, `fps`, the 360° fields; `face_scan_status`, `face_count` and `nsfw_status` reset; `upload_trust_level` becomes the upload's (`trusted`, FR-134-03), as the NSFW scan step records it. Kept: `title` (and `title_base`, `title_index`), `description`, tags, `license`, owner, ratings, `is_validated`, `created_at`, album memberships and their `photo_album` values (highlight, culling, labels), purchasables, statistics, the live video (Q-134-10). A title or description sent with the upload (Feature 041), the XMP rating and label mapping (Feature 132, `ApplyXmpData`), the file's tags and the Google Motion Photo extraction are not applied to a version. | — | — | — | — | Q-134-04, Q-134-10 |
| FR-134-12 | Data derived from the image on a new version: the Lightroom edit (Feature 132) is replaced from the new file (deleted when it has none); the colour palette and the placeholder are made again; the photo's faces are deleted as on photo delete (embeddings, person statistics) and its NSFW findings deleted; then the face and NSFW scans run as on a new upload when their auto-scan settings are on. Storage figures count every version: the quota check, `Spaces` (user and album sizes) and `album_size_statistics`. | — | — | — | — | Q-134-04, Q-134-09 |
| FR-134-13 | After a new version, a restore or a version delete, `PhotoSaved` is dispatched for the photo with its previous `created_at`/`taken_key`, so every album holding it has its listing caches flushed and its covers and size statistics recomputed. | Visitors see the current image on their next load. | — | — | — | G2 |
| FR-134-14 | Order items reach their size variant whatever its version: a buyer keeps the file they bought after a new version arrives. | — | — | — | — | G4 |
| FR-134-15 | List and download versions (API-134-01, API-134-02), SE only, for users who may edit the photo (`PhotoPolicy::CAN_EDIT`). The list gives each version (current first): number, dimensions and file size of its original, whether it holds a RAW of its own, the URL of its thumbnail, and the file the comparison shows (`compare_variant`, FR-134-19): none when the photo is a video, else the version's medium when it has one, else its original when the photo is an image, else none (a RAW or PDF version without a medium); the rule of the photo view (`imageViewModeOf`), and versions share the photo's media kind (FR-134-02). A version's variant (original, RAW, thumb, …) is served like `/Asset` (local file, or S3 URL as JSON, Feature 113). | — | Unknown photo → 404; version or variant absent → 404; not SE → 402; no edit right → 403 (401 for guests). | — | — | Q-134-05 |
| FR-134-16 | Make a version current (API-134-03), SE, `CAN_EDIT`, under the photo's file lock, in one transaction: version `k` (≥ 1) moves to `0`, versions `0 … k-1` move up by one, versions above `k` stay. The RAW at `0` stays at `0` when version `k` holds no RAW of its own (the same rule as FR-134-05). The photo row and the derived data are then refreshed from the restored original as on a new version (FR-134-11, FR-134-12): its metadata is read from the file (a local copy for S3), `checksum` and `original_checksum` both set to that file's checksum. Returns the photo like `Photo::rotate`. | — | `version` < 1 or absent → 422 / 404; not SE → 402; no edit right → 403. | Lock timeout → 409 "The files of this photo are being changed, please retry." | Span `photo.restore_version`. | Q-134-05 |
| FR-134-17 | Delete an older version (API-134-04), SE, `CAN_EDIT`, under the photo's file lock: the rows and files of version `k` (≥ 1) are deleted (sold variants detached and kept, as on photo delete), and the versions above `k` move down by one so numbers stay contiguous. The current version cannot be deleted: deleting the photo does that. | 204. | `version` < 1 → 422; absent → 404; not SE → 402; no edit right → 403. | Lock timeout → 409. | Span `photo.delete_version`. | Q-134-05 |
| FR-134-18 | v8 versions drawer (owner 2026-12-19; Q-134-15 A, Q-134-16 A, Q-134-17 A): on SE, for a logged-in user who may edit the photo (`canEditCurrentPhoto`, a hint: the server checks the edit right, and a refusal counts as no versions, so the rule lives in one place), the photo view asks the version list once per photo when it opens it; an answer for another photo than the open one is ignored. With more than one version, the photo header shows a Versions button `[ \| ]` (UI-134-06), pressed while the drawer is open. The button opens the versions drawer and, when an older version has a `compare_variant` while the current version has one too, the comparison of the newest such version with the current one (FR-134-19); pressed again, it closes both. The drawer lists the versions, current first, with thumbnails (read when the drawer opens), dimensions, size and RAW; each older version has compare (FR-134-19), download, make current (with confirmation) and delete (with confirmation). It sits on the end side, beside the photo, which narrows to make room (the drawer never covers it); when the screen is taller than wide and narrower than `lg` it comes up from the bottom instead, at most half the screen high, the photo or comparison above it (UI-134-02). One end-side drawer at a time: opening the versions drawer closes the details and Lightroom drawers, and opening either of them closes the versions drawer and ends the comparison. Its ✕, Escape (when no comparison is shown), changing photo and leaving the view close the drawer and end the comparison. The wheel over the drawer scrolls it and never changes photo. After make current, the photo view shows the returned photo; after delete, the list is reloaded and the drawer closes once a single version is left. The details drawer lists no versions. | — | — | Errors shown as toasts. | — | Q-134-05, Q-134-15, Q-134-16, Q-134-17 |
| FR-134-19 | Compare two versions in the v8 photo view (UI-134-05), with the rights of FR-134-18. An older version with a `compare_variant` has a Compare button while the current version has one too. Compare turns the photo view into a before/after slider in place of the photo (Q-134-13): the chosen version on the left, the current version on the right (Q-134-14), the handle in the middle. A select above each side switches that side to any version with a `compare_variant` except the one on the other side. Each side shows its version's `compare_variant` file, both fitted in the same frame, so versions of different shapes stay centred. The slider is a native range input (arrows, Home, End, Page Up/Down, mouse, touch), focused when the comparison opens and laid out left to right in every locale; the wheel moves the handle too, by the distance scrolled, down or right moving it right (owner 2026-12-19). A button beside Close puts the versions side by side (the default) or one above the other, the left select's version on top and the range then vertical, counted from the bottom so the up key moves the handle up; the choice holds for the next comparisons until the page reloads (owner 2026-12-19). While comparing, the photo view's zoom, swipe, wheel and key navigation, overlays, dock, previous/next arrows and right-click menu are off; Escape and a close button labelled Close end the comparison and close the versions drawer, and do nothing else (Q-134-16 A); Compare pressed again on the version compared ends the comparison only, the drawer staying open (owner 2026-12-19); changing photo and leaving the photo view end both (FR-134-18); making a version current and deleting a version end the comparison. The pointer over one side of the comparison (the top one when stacked) emphasises that version's row in the versions drawer with a primary-tinted background (no ring, owner 2026-12-19), until it leaves the comparison; it follows the handle when the wheel or a key moves it under a pointer at rest; while a press drags the handle nothing changes, and on release the side under the pointer counts (owner 2026-12-19). Hovering a row does not mark the comparison (tried, then removed by the owner the same day). | The two images meet at the handle; moving it shows more of one side. | — | A side whose file fails to load shows an image icon. | — | Q-134-13, Q-134-14, Q-134-16 |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-134-01 | No shift computes `MAX(version)`; each shift is a fixed number of `UPDATE` statements, whatever the number of versions. Because MySQL, PostgreSQL and SQLite check a unique index row by row, shifts go through negative scratch values below `-1` (the two-step approach of migration `2026_02_28_000001`), `-1` being reserved for the pending set. | Owner's design; portability. | Tests with three versions on SQLite; query log shows no `MAX(`. | `size_variants` unique index | Owner 2026-12-15; ADR-134-01 |
| NFR-134-02 | Readers never see a photo without current variants or with two versions mixed: new variants are generated as the pending set and made current in one short transaction. All version operations of a photo (create, restore, delete) and the existing file writers (rotate, resize, S3 upload) run one at a time under `PhotoFileLock`; two uploads versioning the same photo give versions in arrival order. | Consistency. | Tests: failure during generation leaves version `0` intact and no pending row; two sequential versions give 0, 1, 2. | `PhotoFileLock` | G2 |
| NFR-134-03 | Listing queries keep their plans: `version` joins the unique index (`photo_id`, `type`, `version`) and the covering index used by the ratio tier (`JoinsRatioSizeVariants`). The matching lookup reads only the target album's `photo_album` rows. | Feature 064/103 speed. | `EXPLAIN` of the ratio and placeholder queries on MySQL before and after. | Migration | NFR-064-01 |
| NFR-134-04 | With the setting off or without SE, behaviour and queries of the upload are unchanged (no matching lookup). | Opt-in. | Existing upload tests pass unchanged; test asserting a second photo with the setting off. | — | Owner 2026-12-15 |
| NFR-134-05 | A guard test lists every raw `size_variants` read and every `SizeVariant` read without the scope, and fails when a new one neither applies the current-version filter nor is on its allow-list of all-version readers. | About 137 files touch `size_variants`; a missed filter shows an old image. | `tests/Unit/SizeVariantVersionGuardTest` (pattern of `ProtectedPhotoUrlGuardTest`). | FR-134-06 | G4 |
| NFR-134-06 | Migration: existing rows get `version = 0`. `down()` deletes the rows with `version` ≠ 0 (their files are left to `lychee:ghostbuster`), restores the unique index on (`photo_id`, `type`) and the covering index, and drops the column. | Reversibility. | Run up and down on the SQLite test DB (no migration test). | — | AGENTS.md |
| NFR-134-07 | New translation keys (upload status, Versions section, comparison, dialogs, toasts, the setting) exist in every locale and are translated outside `en`. | i18n parity. | Lang key check used by previous features. | `lang/*` | Convention |
| NFR-134-08 | No new frontend dependency: the slider is a v8 component of its own (`ImageCompare.vue`), the behaviour of OpenVue's ImageCompare (a PrimeVue 4.5.5 fork: two stacked images, the top one clipped at the range value, a transparent full-height range input whose thumb is the handle) rebuilt with Nuxt UI and Tailwind. | Owner 2026-12-18 ("converted in Nuxt UI"); AGENTS.md dependency rule. | `package.json` unchanged. | — | Owner 2026-12-18 |

## UI / Interaction Mock-ups

Upload list (v8), a row that became a version (UI-134-01):

```
┌ Upload ─────────────────────────────────────────────┐
│ ▣ IMG_1234.jpg          4.2 MB   ✓ New version       │
│ ▣ IMG_1235.jpg          3.9 MB   ✓ Completed         │
│ ▣ IMG_1236.jpg          4.0 MB   ↺ Duplicate         │
└─────────────────────────────────────────────────────┘
```

Photo header (v8), photo with versions, SE, user who may edit it (UI-134-06):

```
┌ ← IMG_1234 ─────────────────── ⤓ ✎ 💬 [ | ] ⓘ ⤴ ┐
```

`[ | ]` opens the versions drawer and the comparison (FR-134-18), pressed again closes both; it shows pressed while the drawer is open.

Versions drawer (v8), beside the photo on the end side, photo with three versions (UI-134-02):

```
┌ Versions ──────────────────────────────── ✕ ─┐
│  ┌──┐ Current  6000×4000  12.1 MB  RAW        │
│  └──┘                                         │
│  ┌──┐ 1        6000×4000  11.8 MB   ⇆ ⤓ ⟲ 🗑   │
│  └──┘                                         │
│  ┌──┐ 2        5472×3648   9.4 MB RAW ⇆ ⤓ ⟲ 🗑 │
│  └──┘                                         │
│ ⇆ compare  ⤓ download  ⟲ make current  🗑 delete│
└───────────────────────────────────────────────┘
```

Screen taller than wide and narrower than `lg`: the drawer comes up from the bottom, at most half the screen high (UI-134-02):

```
┌ ← IMG_1234 ─ [ | ] ⓘ ┐
│ [V1 ▾] ⬓ ✕ [Cur. ▾]  │
│ ┌─────────┃────────┐ │
│ │ version ┃ current│ │
│ │ 1       ┃        │ │
│ └─────────┃────────┘ │
├ Versions ──────── ✕ ─┤
│ ┌┐ Current           │
│ ┌┐ 1      ⇆ ⤓ ⟲ 🗑   │
│ ┌┐ 2      ⇆ ⤓ ⟲ 🗑   │
└──────────────────────┘
```

Photo view while comparing (UI-134-05), after `[ | ]` in the header (version 1 being the newest older version), the versions drawer beside it:

```
┌ ← IMG_1234 ───────────────────────────────── [▣] ⓘ ──────┐┌ Versions ───── ✕ ┐
│  [ Version 1 ▾ ]          ⬓  ✕ Close      [ Current ▾ ]  ││                  │
│ ┌──────────────────────────────┃───────────────────────┐ ││ ┌┐ Current       │
│ │                              ┃                       │ ││ ┌┐ 1  ⇆ ⤓ ⟲ 🗑   │
│ │   version 1                 ◀┃▶    current version   │ ││ ┌┐ 2  ⇆ ⤓ ⟲ 🗑   │
│ │   (left of the handle)       ┃  (right of the handle)│ ││                  │
│ │                              ┃                       │ ││                  │
│ └──────────────────────────────┃───────────────────────┘ ││                  │
└──────────────────────────────────────────────────────────┘└──────────────────┘
  ◀┃▶ handle: drag, tap, wheel, or arrows / Home / End / Page Up / Page Down
  ⬓ one above the other (the handle then lies across, the left select's version on top); pressed again, side by side
  ✕ Close (written next to the icon), Esc or [▣] (the header's `[ | ]`, pressed) end the comparison and close the drawer; zoom, swipe, wheel, dock, overlays and previous/next are off
  Each select lists the versions with an image, minus the one on the other side
  The pointer over the left side tints the row of version 1
```

Confirmation before make current (UI-134-03) and delete (UI-134-04):

```
┌ Make version 2 current? ─────────────────────┐
│ The current image becomes version 1.          │
│ Photo details are read again from its file.   │
│                       [ Cancel ] [ Confirm ]  │
└───────────────────────────────────────────────┘
┌ Delete version 2? ───────────────────────────┐
│ Its files are deleted. This cannot be undone. │
│                       [ Cancel ] [ Delete ]   │
└───────────────────────────────────────────────┘
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-134-01 | Setting off (or not SE), upload `IMG_1.jpg` into an album holding `IMG_1` → a second photo, as today. |
| S-134-02 | Setting on, same upload by the owner (trusted) → same photo id; previous variants at version 1, new variants at version 0 under new paths; album listing shows the new image; status `versioned`. |
| S-134-03 | Third upload of the same name → versions 0, 1, 2; no `MAX(` in the query log. |
| S-134-04 | Upload byte-identical to the current version → duplicate path, as today. |
| S-134-05 | No photo with that name in the album, or only `img_1` (other case) → a new photo. |
| S-134-06 | Target is Unsorted or a smart album → a new photo. |
| S-134-07 | Video `IMG_1.mov` into an album whose `IMG_1` is an image → a new photo (other media kind). |
| S-134-08 | Upload that pairs as a live partner → live-photo path, never a version. |
| S-134-09 | Matched photo is in the trash → not a candidate, a new photo. |
| S-134-10 | Generating the new variants fails → photo unchanged at its current version, no pending row or new file left, upload `failed`, photo not deleted. |
| S-134-11 | Photo with a RAW (`DSC1.NEF`), upload `DSC1.jpg` → the RAW stays at version 0 with the new variants; the old JPEG original and its variants at version 1. |
| S-134-12 | Photo with a RAW, upload `DSC1.NEF` again (other content) → every variant, RAW included, moves to version 1. |
| S-134-13 | Matched photo owned by another user, uploader not admin → a new photo. |
| S-134-14 | Admin uploads the same name into another user's album → a version of that user's photo. |
| S-134-15 | Upload with trust level other than `trusted` matching a photo → a new photo. |
| S-134-16 | Two photos in the album share the name → a new photo. |
| S-134-17 | Matched photo has a live video → the version replaces the still; the live video stays. |
| S-134-18 | New version: EXIF fields, checksums and dates come from the new file; title, description, tags, ratings, culling kept; faces and NSFW findings deleted; Lightroom edit replaced; colour palette made again. |
| S-134-19 | Delete a photo with three versions → every version's files removed after purge; a sold variant of version 1 keeps row and file. |
| S-134-20 | Album, timeline, search, map, RSS, covers, `/Asset`, ZIP download, MCP read only version 0. |
| S-134-21 | `lychee:ghostbuster` keeps the files of older and pending versions. |
| S-134-22 | Rotate after a new version → version 0 replaced in place, versions ≥ 1 untouched. |
| S-134-23 | Order item for a variant that became version 1 → still delivered. |
| S-134-24 | List versions as owner on SE → three entries, current first; as a viewer without edit right → 403; without SE → 402. |
| S-134-25 | Download version 2's original → the file of version 2. |
| S-134-26 | Make version 2 current → old 0 and 1 become 1 and 2, version 2 becomes 0; photo metadata read from it; a RAW at 0 stays at 0 when version 2 has none. |
| S-134-27 | Delete version 1 of three → old version 2 becomes 1; files of the deleted version removed; deleting version 0 → 422. |
| S-134-28 | Quota and album size statistics count every version. |
| S-134-29 | Upload while a rotate holds the file lock longer than 10 s → upload fails with the retry message; restore or delete → 409. |
| S-134-30 | Leftover pending rows (interrupted upload) → removed with their files before the next version of that photo. |
| S-134-31 | Migration up on a filled DB → every row `version = 0`; down after versions exist → older rows gone, unique index back on (`photo_id`, `type`). |
| S-134-32 | v8: upload row shows "New version"; the header shows `[ \| ]` only with more than one version, on SE, with edit right (a refused list hides it); the details drawer lists no versions. |
| S-134-33 | Version list `compare_variant`: `medium` for a version with a medium, `original` for an image version without one, null for every version of a video, null for a RAW version without a medium. |
| S-134-34 | v8: ⇆ on version 1 → the photo view shows version 1 left and the current version right, handle at 50 %; moving the handle (keys or pointer) moves the boundary; each select lists every version with a `compare_variant` but the other side's; switching a side loads that version's file; the wheel moves the handle; ⬓ puts version 1 on top and the current version below, the handle across, the selects named top and bottom, and holds for the next comparison. No ⇆ when the current version or that version has no `compare_variant`. |
| S-134-35 | v8: while comparing, arrows, space, zoom keys, wheel and swipe neither change photo nor zoom; Escape and ✕ Close end the comparison and close the versions drawer, and nothing else; ⇆ again on the version compared ends the comparison only, the drawer staying open; changing photo or leaving the view ends both; making a version current or deleting one ends the comparison. |
| S-134-36 | v8: `[ \| ]` opens the versions drawer and compares the newest older version having a `compare_variant` with the current one; pressed again it closes both; on a video (no `compare_variant`) it opens the drawer alone; the drawer's ✕, and Escape with no comparison shown, close it; opening the details or Lightroom drawer closes the versions drawer and ends the comparison, and opening the versions drawer closes them; the wheel over the drawer scrolls it and never changes photo; after a delete that leaves one version the drawer closes. |
| S-134-37 | v8: an editor opening a photo on SE asks its version list once; a guest, a user without edit right or the free edition asks nothing; an answer arriving after another photo was opened is ignored; a refused list hides `[ \| ]`. |
| S-134-38 | v8: a screen taller than wide and narrower than `lg` shows the drawer from the bottom, at most half the screen high, the comparison above it; otherwise it sits on the end side; turning the device moves it. |
| S-134-39 | v8: the pointer over the left (top) side of the comparison emphasises that version's row in the drawer, over the right (bottom) side the other row; the handle moved by wheel or keys past a pointer at rest moves the emphasis to the other row; leaving the comparison or closing it removes the emphasis; hovering a row leaves the comparison unchanged. |
| S-134-40 | Upload byte-identical to an older version (same name, same album, by the owner) → a new current version; the photo then holds the image twice, as version 0 and as the older version, each with its own files (N6, Q-134-18 B). |

## Test Strategy

- **Models / Actions (Unit, Feature_v2):** version shift helper (new version, restore, delete) on SQLite with RAW kept or not (S-134-03, 11, 12, 26, 27, 30); current-version scope and raw helper; delete and purge with several versions (S-134-19); `Ghostbuster` (S-134-21); rotate (S-134-22); orders (S-134-23); storage figures (S-134-28).
- **REST API:** upload through `POST /api/v2/Photo` with the setting on and off (S-134-01 … 18, 29); listing endpoints after a version (S-134-20); upload status query (S-134-02); version routes (S-134-24 … 27, 29, 33).
- **Guard:** `SizeVariantVersionGuardTest` (NFR-134-05).
- **Artisan commands:** `lychee:sync` re-run on a folder whose file changed → a version (FR-134-10).
- **Frontend (v8):** upload row status, Versions button and versions drawer (S-134-32, S-134-36 … 39, `PhotoVersionsDrawer.test.ts`, `PhotoHeader`/`PhotoPanel` cases); Vitest (`vp test`) for `ImageCompare.vue`, the comparison state, `PhotoVersionCompare.vue` and the paused panel shortcuts (S-134-34, 35); `vp run typecheck`, `vp check --fix` on the changed paths; manual browser pass (pointer, touch, narrow screen).
- **Migrations:** run up and down on the SQLite test DB (S-134-31), no migration test.

## Interface & Contract Catalogue

### Domain Objects

| ID | Description | Modules |
|----|-------------|---------|
| DO-134-01 | `size_variants.version`: signed integer, not null, default 0. `0` current, `n` ≥ 1 the n-th previous version, `-1` pending set of a running upload, values below `-1` only inside a shift transaction. Unique index (`photo_id`, `type`, `version`) replaces (`photo_id`, `type`); `version` added to the ratio covering index. `SizeVariant` fillable and cast. | migration, `SizeVariant`, `SizeVariants` |
| DO-134-02 | Config `photo_versioning_enabled` (bool, default `0`, level 1 = SE, Image Processing). | migration, `ConfigIntegrity` |
| DO-134-03 | `App\Models\Scopes\CurrentVersionScope`: global scope on `SizeVariant` (`version = 0`) with a static helper for raw joins. | models, actions |
| DO-134-04 | `App\Actions\Photo\Versions\VersionShifter` (name indicative): the shift statements for a new version, a restore and a delete (NFR-134-01). | actions |
| DO-134-05 | `UploadStatus::VERSIONED = 'versioned'`; `UploadStatusEntry` outcome from `Create`. | enum, DTO, TS types |
| DO-134-06 | `PhotoVersionResource` { `version`, `is_current`, `width`, `height`, `filesize`, `has_raw`, `thumb_url`, `compare_variant` (`'medium' \| 'original' \| null`, FR-134-15) } inside `PhotoVersionsResource` { `photo_id`, `versions[]` }. | resources, TS types |
| DO-134-07 | v8 `ImageCompare.vue` (generic before/after slider, NFR-134-08), `PhotoVersionCompare.vue` (the comparison in the photo view) and the Pinia store `PhotoVersionsState` (the version list of the open photo and the compared pair, shared by the drawer section and the photo view). | v8 components, stores |

### API Routes / Services

| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-134-01 | REST GET `/api/v2/Photo/{photo_id}/versions` | Version list (FR-134-15) | `support:pro`, `CAN_EDIT`; `PhotoVersionsResource` |
| API-134-02 | REST GET `/api/v3/Photo/{photo_id}/versions/{version}/{size_variant}` | A version's file (FR-134-15) | `support:pro`, `CAN_EDIT`; binary passthrough like `/Faces/{face_id}/photo/{variant}`, S3 as JSON URL |
| API-134-03 | REST POST `/api/v2/Photo::restoreVersion` | Make a version current (FR-134-16) | body `photo_id`, `version`, optional `from_id`; returns `PhotoResource` like `Photo::rotate` |
| API-134-04 | REST DELETE `/api/v2/Photo::version` | Delete an older version (FR-134-17) | body `photo_id`, `version`; 204 |

### CLI Commands / Flags

| ID | Command | Behaviour |
|----|---------|-----------|
| CLI-134-01 | `php artisan lychee:ghostbuster` | Counts every version's files as known (FR-134-06). |
| CLI-134-02 | `php artisan lychee:sync` | Creates versions like any upload channel (FR-134-10). |

### Telemetry Events

| ID | Event name | Fields / Redaction rules |
|----|-----------|---------------------------|
| TE-134-01 | span `photo.find_version_target` | Album id, candidate count. No file names. |
| TE-134-02 | span `photo.create_version` | Photo id. |
| TE-134-03 | span `photo.restore_version` | Photo id, version. |
| TE-134-04 | span `photo.delete_version` | Photo id, version. |

### Fixtures & Sample Data

| ID | Path | Purpose |
|----|------|---------|
| FX-134-01 | existing `tests/Samples` images | Two different files uploaded under the same name (copied to a temporary file with the shared name). |
| FX-134-02 | `tests/Samples/classic-car.heic` (`TestConstants::SAMPLE_FILE_HEIC`; HEIC is a convertible RAW format, stored as RAW plus a JPEG original) | RAW kept or replaced (S-134-11, 12); `ImageProcessing` suite, as `RawUploadImagickTest`. |

### UI States

| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-134-01 | Upload row "New version" | Upload status `versioned`; pending Q-134-12. |
| UI-134-02 | Versions drawer | `[ \| ]` in the photo header; beside the photo on the end side, from the bottom when taller than wide and narrower than `lg`. |
| UI-134-03 | Make-current confirmation | ⟲ on an older version. |
| UI-134-04 | Delete confirmation | 🗑 on an older version. |
| UI-134-05 | Comparison in the photo view | `[ \| ]` in the header or ⇆ on an older version; ✕ Close, Escape, `[ \| ]`, another photo, leaving the view, make current or delete end it. |
| UI-134-06 | Versions button in the photo header | SE, `can_edit`, more than one version; pressed while the drawer is open. |

## Telemetry & Observability

Four trace spans (TE-134-01 … 04) through `TraceService`, like the other pipes. No new log events beyond the existing failure logging.

## Documentation Deliverables

- Roadmap row; knowledge map entries for the `version` column, `CurrentVersionScope`, the version branch of `Create`, the version routes and the v8 comparison (`ImageCompare.vue`, `PhotoVersionsState`).
- ADR-134-01: version column with shift-on-insert, pending set, current-version read scope, RAW rule.
- `app/Actions/Photo/README.md`: the version branch of `Create`.

## Fixtures & Sample Data

No new binary fixtures (FX-134-01, FX-134-02).

## Spec DSL

```
domain_objects:
  - id: DO-134-01
    name: size_variants.version
    fields:
      - name: version
        type: integer
        constraints: "0 current, >= 1 older, -1 pending; unique with (photo_id, type)"
  - id: DO-134-02
    name: photo_versioning_enabled
    type: bool
    default: false
    level: se
  - id: DO-134-03
    name: CurrentVersionScope
  - id: DO-134-05
    name: UploadStatus::VERSIONED
  - id: DO-134-06
    name: PhotoVersionResource
  - id: DO-134-07
    name: ImageCompare / PhotoVersionCompare / PhotoVersionsState
routes:
  - id: API-134-01
    method: GET
    path: /api/v2/Photo/{photo_id}/versions
  - id: API-134-02
    method: GET
    path: /api/v3/Photo/{photo_id}/versions/{version}/{size_variant}
  - id: API-134-03
    method: POST
    path: /api/v2/Photo::restoreVersion
  - id: API-134-04
    method: DELETE
    path: /api/v2/Photo::version
cli_commands:
  - id: CLI-134-01
    command: php artisan lychee:ghostbuster
  - id: CLI-134-02
    command: php artisan lychee:sync
telemetry_events:
  - id: TE-134-01
    event: photo.find_version_target
  - id: TE-134-02
    event: photo.create_version
  - id: TE-134-03
    event: photo.restore_version
  - id: TE-134-04
    event: photo.delete_version
fixtures:
  - id: FX-134-01
    path: tests/Samples/
  - id: FX-134-02
    path: tests/Samples/classic-car.heic
ui_states:
  - id: UI-134-01
    description: Upload row "New version"
  - id: UI-134-02
    description: Versions drawer, beside the photo or from the bottom
  - id: UI-134-03
    description: Make-current confirmation
  - id: UI-134-04
    description: Delete confirmation
  - id: UI-134-05
    description: Comparison of two versions in the photo view
  - id: UI-134-06
    description: Versions button in the photo header
```

## Appendix

Code facts behind this spec (2026-12-15):

- `size_variants` unique index `size_variants_photo_id_type_unique` on (`photo_id`, `type`); covering index (`photo_id`, `type`, `ratio`, `filesize`, `width`, `height`).
- `SizeVariantGroupedWithRandomSuffixNamingStrategy::setPhoto()` reuses the random folder of the photo's current original: with the pending set installed as the photo's `size_variants` relation, it finds no original and draws a new folder.
- `SizeVariants::create()` inserts with fixed attributes; it gains the set's version.
- `Create::add()`: pre pipes end with `FindDuplicate` (checksum across the library), then `InitParentAlbum`, `LoadFileMetadata`, `FindLivePartner`; the version branch goes after these. `executePipeOnDTO()` deletes the photo on failure, so the version branch has its own failure handling.
- About 15 files join `size_variants` in raw SQL (`RecomputeAlbumSizeJob`, `Spaces`, `HasHeaderUrl`, `PhotosToBeDeletedDTO`, `SizeVariant\Delete`, `RSS\Generate`, `JoinsRatioSizeVariants`, `ResolveProtectedPhotos`, `OversizedOriginalsQuery`, `DuplicateFinder`, `DBIntegrityCheck`, `ResolvesSizeVariantAssetTrait`, `QueryPhotoPlaceholders`, `ComputeInsights`, `CountSizeVariantsCheck`), plus Eloquent relations (`HasManySizeVariants`, `HasAlbumThumb`, `Thumb`, `OrderItem`).
- `PhotoSaved` drives `RecomputeAlbumUserThumbsOnPhotoChange`, `RecomputeAlbumSizeOnPhotoMutation` and the managed-cache invalidation.
- Face cleanup on delete: `PhotosToBeDeletedDTO::collectFacesOfChunk()` (embeddings, person statistics).
- v7 never queries upload statuses (`resources/js/v8/utils/uploadList.ts` is the only reader).
