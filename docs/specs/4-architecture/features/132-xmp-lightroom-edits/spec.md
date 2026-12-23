# Feature 132 – XMP Import and Lightroom Edits

| Field | Value |
|-------|-------|
| Status | Implemented (#5114, #5117; ADR-132-01) |
| Last updated | 2026-12-18 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #132 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview

php-exif 2.0 (commit 3f018176f) reads the XMP packet of every file, whatever the reader: the star rating (`xmp:Rating`), the colour label (`xmp:Label`) and the Lightroom / Camera Raw develop settings (`crs:*`, `PHPExif\LightroomEdit`). Lychee drops all three today. This feature keeps them. The develop edit is always stored, on every edition, in a new table; on Supporter Edition (SE) it is shown in a v8 drawer and exported as a Lightroom preset, for the users two settings name. The rating becomes the owner's star rating or a Feature 129 reject, and the label the photo's Feature 129 colour label (purple added), each behind its own setting, on every edition. A maintenance endpoint fills the same data for photos imported before. Layers: metadata extraction (XMP sidecars included), the photo create pipeline, a migration and settings, `AlbumPolicy` and the album rights resource, two API v3 read endpoints, one v2 maintenance endpoint, the v8 photo view, album view and maintenance page. v7 is unchanged.

All clarifications (Q-132-01 … 25) are resolved; their history is in [open-questions.md](open-questions.md).

## Goals

- G1: every imported photo keeps its Lightroom develop edit, whatever the edition and settings ("we always keep the XMP data", Q-132-02).
- G2: on SE, the users the visibility setting names see the edit in a v8 drawer; the users the export setting names download it as a Lightroom preset.
- G3: on every edition, the XMP rating becomes the owner's star rating (or a reject) and the XMP label the photo's colour label, each behind its own setting.
- G4: an admin fills the same data for photos imported before this feature from the v8 Maintenance page.
- G5: the album rights tell v8 whether the user may see the edit and export the preset.

## Non-Goals

- N1: writing ratings, labels or develop settings back to files (`EmbedMetadataJob` stays as it is).
- N2: applying the develop settings to the image (no rendering of the edit).
- N3: other XMP data (hierarchical keywords, Lightroom collections, history); the EXIF fields php-exif fills from XMP already reach `HydrateMetadata`.
- N4: v7 UI, API v2 photo resources, MCP tools.
- N5: ~~an artisan command for the backfill~~: requested by the owner on 2026-12-13, now FR-132-20.
- N6: importing a preset or an edit from a user upload of a `.xmp` file; reading sidecars in the backfill (Lychee does not keep them).
- N7: colours beyond purple, custom label sets ("To Do", "Approved").

## Design decisions (lightweight, noted here per AGENTS.md)

- D1: the table stores the raw `crs` settings as php-exif returns them (`LightroomEdit::$rawSettings`), JSON; the display structure and the preset are built at read time with `new LightroomEdit($raw)`. Lossless, and a later php-exif release improves the display without a backfill.
- D2: a photo checked by the import or the backfill always gets a row; `settings` is `NULL` when its file has no develop edit. "Not yet checked" is "no row", so the backfill count shrinks to zero. A backfill that could not read the file sets `failure` (`missing_file`, `unreadable`, Q-132-11 A): the photo is counted apart and can be retried.
- D3: the preset is named after the photo title (`Untitled` when empty), group `Lychee`; the file is `<title>.xmp`, the title reduced to letters, digits, space, `-` and `_`.
- D4: export level `none` stops everyone, admins included, as `culling_enabled` off does (FR-129-21).
- D5: the star rating (1–5) is not imported while `rating_enabled` is off; a reject (-1) does not depend on it.
- D6: import and backfill only fill: an existing owner rating, colour label or non-unflagged cull status is never overwritten. A duplicate upload that resyncs metadata (`shall_resync_metadata`) replaces the stored edit (the file is the source of truth) and fills the rest the same way.
- D7: the settings live in the existing category `Image Processing`, after the auto-resize settings (orders 47–52; owner 2026-12-13, no category of their own).
- D8: `lightroom_enabled` governs display and export only (rights, endpoints, drawer), not storage (G1).
- D9: the Lightroom drawer opens on the side of the details drawer; the two never show together (opening one closes the other). Its key is `d`, free in the photo view: the album's date scrubber key only acts while no photo is open (`Album.vue`, as `i`).

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-132-01 | `Extractor` exposes the XMP rating, label and raw develop settings, sidecars included. | Every reader `Extractor::createFromFile()` builds, the native fallback included, is created with `xmpSidecar: true`: php-exif reads `photo.jpg.xmp` or `photo.xmp` next to the file, the sidecar winning over the embedded XMP, and fills the EXIF fields the adapter left empty. `Extractor::$xmp_rating` (`?int`, -1 … 5), `$xmp_label` (`?string`, as written) and `$lightroom_settings` (`?array`, `LightroomEdit::$rawSettings`) come from `$exif->xmp`. The existing exiftool merge of `<file>.xmp` for `prefer_available_xmp_metadata` is unchanged. | Values outside -1 … 5 are dropped (php-exif already clamps). | php-exif recovers from an unreadable XMP or sidecar: the three fields are `null`, the import goes on. | php-exif warnings reach the Laravel log through the reader's PSR-3 logger. | Owner 2026-12-13; Q-132-06 A. |
| FR-132-02 | Develop settings are stored at import, always. | On every edition and whatever the settings (D8), a pipe right after the first `Shared\Save` and before `Shared\SetParent` (standalone and live-partner paths), so the announcement `SetParent` dispatches already sees the edit (FR-132-18), upserts `photo_lightroom_edits (photo_id, settings)` in one statement (a row the backfill inserts meanwhile is replaced, never collided with), `settings` `NULL` when the file has none (D2). The duplicate resync path replaces the row (D6). | Raw settings whose JSON exceeds 1 MiB are not stored (`settings` `NULL`). | Any exception in the pipe is caught and logged; the photo is kept (NFR-132-01). | TE-132-01. | Owner 2026-12-13; Q-132-01 B; Q-132-02 A. |
| FR-132-03 | XMP rating becomes the owner's star rating, or a reject. | When `xmp_import_rating` is on: **1 … 5** — when `rating_enabled` is on (D5) and the photo owner (`photos.owner_id`, which `SetOwnership` sets to the album owner for an upload into an album) has no rating of the photo, decided under the rating lock (`WriteRating::fill()`) so a rating committed meanwhile is kept, the owner gets that rating, with `statistics.rating_sum`/`rating_count` and `photos.rating_avg` updated (written against the stored average read under lock, never the caller's model, which may predate another rating), `RecomputePhotoBucketsJob` and `PhotoRatingChanged` dispatched as `Rating::do` does, but no `EmbedMetadataJob` (the value came from the file). **-1** — when the upload target is a regular album, its `photo_album` row gets `cull_status = -1` (rejected) if it is unflagged (D6), then `PhotoCullingChanged` and `RecomputeAlbumStatsJob` are dispatched as `SetCullStatus` does for a reject; written whatever the edition and `culling_enabled`, which only govern display and hiding (FR-129-15, FR-129-21, ADR-132-01). **0** — nothing. | Unsorted, root and smart-album targets get no reject. | As FR-132-02. | TE-132-01. | Owner 2026-12-13; Q-132-02 A; Q-132-04 B. |
| FR-132-04 | XMP colour label becomes the photo's colour label. | When `xmp_import_colour_label` is on and the upload target is a regular album (the only case with a `photo_album` row), `ColourLabel::fromXmpLabel()` maps the label (trimmed, case-insensitive, Lychee's name of each colour in every shipped locale, Appendix A) onto `red`, `yellow`, `green`, `blue` or `purple`, written on that row when it has no label (D6), then `PhotoCullingChanged` is dispatched. Written whatever the edition and `culling_enabled` (ADR-132-01). | A label with no match is ignored. Unsorted, root and smart-album targets get no label. | As FR-132-02. | TE-132-01. | Owner 2026-12-13; Q-132-02 A; Q-132-03 C + B. |
| FR-132-05 | Edition. | Storage of the edit (FR-132-02), rating and label import (FR-132-03, FR-132-04) and the backfill (FR-132-12) run on every edition. Seeing the edit (FR-132-07, FR-132-10, FR-132-13) and exporting it (FR-132-08, FR-132-11) need SE. | — | — | — | Owner 2026-12-13; Q-132-01 B. |
| FR-132-06 | Settings. | Category `Image Processing` (D7). SE (level 1, added to `ConfigIntegrity::SE_FIELDS`): `lightroom_enabled` (`0\|1`, default `1`, D8); `lightroom_visibility` (`guest\|authenticated\|owner\|admin`, default `owner`); `lightroom_preset_export` (`none\|guest\|authenticated\|owner\|admin`, default `owner`); the last two carry `required_keys = lightroom_enabled`. Every edition (level 0): `xmp_import_rating` (`0\|1`, default `1`); `xmp_import_colour_label` (`0\|1`, default `1`); `xmp_backfill_rating` (`0\|1`, default `0`: whether the backfill applies the XMP rating, 1 … 5 and -1). Visibility is not a settings precondition of export: both are set independently, and FR-132-08 combines them at run time. The three Lightroom settings and `xmp_backfill_rating` are in `SettingsController::V8_CONFIGS` (hidden while `features.v8` is off: drawer, endpoints and backfill card are v8 only); the two import settings show everywhere, the import runs whatever the frontend. | `type_range` validated by `Configs::sanity()`. | — | — | Owner 2026-12-13; Q-132-01 B; Q-132-10 A. |
| FR-132-07 | Who may see the edit in album X (`AlbumPolicy::CAN_SEE_LIGHTROOM`). | SE, `lightroom_enabled` on, the user may access X (`CAN_ACCESS`), and the level of `lightroom_visibility` (enum `App\Enum\LightroomAccess`) passes: `guest` anyone; `authenticated` logged-in users; `owner` the owner of X (person and tag albums included); `admin` admins. Admins always pass while SE and `lightroom_enabled` hold. In an album without an owner (smart albums, Unsorted), `owner` means the photo owner: the album ability passes for any logged-in user, and the per-photo check is made by FR-132-10/11 and by v8, which applies the level to each photo of a smart album as the server does (`lightroomLevelAllows()` in `v8/utils/lightroomEdit.ts` mirrors `LightroomAccess::allows()`, with `InitConfig::$lightroom_visibility`, the photo's `owner_id` and `may_administrate`; admins and the guest / authenticated levels therefore see other users' edits there too, Q-132-18 A). | An unknown stored value reads as `owner`. | — | — | Owner 2026-12-13; Q-132-05 A. |
| FR-132-08 | Who may export the preset in album X (`AlbumPolicy::CAN_EXPORT_LIGHTROOM_PRESET`). | FR-132-07 holds **and** the level of `lightroom_preset_export` passes (same ladder, same owner rule; `none` nobody, admins included, D4). | An unknown stored value reads as `owner`. | — | — | Owner 2026-12-13; Q-132-05 A. |
| FR-132-09 | Album rights carry both abilities. | `App\Http\Resources\Rights\AlbumRightsResource` gains `can_see_lightroom` (FR-132-07) and `can_export_lightroom_preset` (FR-132-08), for every album kind; v8 builds rights by hand in `adaptAlbumChildTile.ts` and `adaptCategoryTile.ts`, which gain both as `false`. | — | — | — | Owner 2026-12-13. |
| FR-132-10 | `GET /api/v3/Albums/{album_id}/{photo_id}/lightroom` returns the edit for display. | 200 `LightroomEditResponse { edit: LightroomEditResource \| null, can_export_preset: bool }`; `edit` is built from the stored raw settings (D1); `null` when the photo has no stored edit or was never checked. | `album_id` per `AlbumIDRule` (smart albums allowed), `photo_id` per `RandomIDRule`; the requests work with ids (owner 2026-12-13): the photo is never loaded, the album only for the access check, lean (`findAbstractAlbumForAccessCheckOrFail`), and not at all for admins, as `GetPhotoAssetRequest`; for everyone else the photo must be listed in the album: a `photo_album` row for a regular album, the album's own photo query otherwise (smart, tag, person albums) (`GetLightroomEditRequest` and `GetLightroomPresetRequest`, each standalone; the asset request's rule is not reused: its cover and thumb exceptions serve images, and it is a tuned hot path, Feature 102); in an album without an owner at level `owner`, the user must own the photo (FR-132-07); v8 only (`features.v8`). | 402 when the instance is not SE (`support:se`); 401/403 when FR-132-07 fails or the photo is not in the album (an unknown photo id included); 404 for an unknown album (admins: `edit: null`, nothing is loaded for them). | — | Owner 2026-12-13. |
| FR-132-11 | `GET /api/v3/Albums/{album_id}/{photo_id}/preset` downloads the preset. | 200, `Content-Type: application/rdf+xml`, `Content-Disposition: attachment` per D3, body `LightroomEdit::toPreset(name, 'Lychee')`. | As FR-132-10, with FR-132-08 instead of FR-132-07. The route drops the JSON content-type and accept middleware and checks no `Accept` header: one representation, served to RDF/XML and wildcard clients alike. | 402 as FR-132-10; 401/403 when FR-132-08 fails; 404 when the photo has no stored edit. | — | Owner 2026-12-13. |
| FR-132-12 | Maintenance backfill. | On every edition (FR-132-05): `GET /api/v2/Maintenance::lightroomEdits` returns the number of photos without a `photo_lightroom_edits` row; `POST` dispatches `ExtractXmpDataJob` for up to `maintenance_processing_limit` of them. The job reads the RAW size variant when there is one, else the ORIGINAL (a temporary local copy for non-local disks, as `lychee:extract_motion_photos`), embedded XMP only (N6), and: when `xmp_import_colour_label` is on, writes the mapped label (FR-132-04) on every `photo_album` row of the photo that has none; when `xmp_backfill_rating` is on (off by default), rating 1 … 5 (owner rating, as FR-132-03, `rating_enabled` on) and -1 (reject on every unflagged `photo_album` row of the photo, then `RecomputeAlbumStatsJob` for those albums); then writes the row as FR-132-02, last, so a mapping step that failed leaves the photo unchecked (or failed) for the next run. The backfill only fills (`SaveLightroomEdit::backfill()`): a new row, or the row of a photo that could not be read, each in one statement; a row without failure, completed by an import or a duplicate resync after the job was queued, is never replaced, and a photo already checked when the job starts is skipped. After storing an edit it dispatches `PhotoSaved` for the photo, which flushes the cached photo tiers (FR-132-18). | Admin only (`MaintenanceRequest`). | A file that cannot be read gets a row with `settings` `NULL` and `failure` set (`missing_file`: no RAW or ORIGINAL variant, or its file is gone; `unreadable`: present but not readable, reading it threw, or php-exif reported a read error to its logger, as it returns "no XMP" for a file it failed to read), no rating or label applied, and a warning; the job never throws, and none of its helpers is named `failed` (Laravel calls a job's `failed()` when it finally fails). A write that commits but whose follow-up dispatch then fails (bucket or album stats recomputation, queue unreachable) is not repaired by a later run, which finds the value stored and only fills: Maintenance "Timeline Buckets" (`lychee:recompute-buckets`) and `lychee:recompute-album-stats` repair it, as for any other write (Q-132-22 A). `GET` returns `{ unchecked, failed }` (`LightroomEditsMaintenanceResource`); `POST /api/v2/Maintenance::lightroomEditsRetry` re-queues up to `maintenance_processing_limit` failed photos, those tried least recently first (each try stamps `updated_at`, so photos that keep failing never hold back the others), and a successful read clears `failure` (Q-132-11 A). Counts and retry leave out photos in the trash. | TE-132-01 per failed photo. | Owner 2026-12-13; Q-132-07 B; Q-132-10 A. |
| FR-132-13 | v8 Lightroom drawer. | A drawer of its own (`LightroomEditDrawer.vue`, D9) shows the edit (UI-132-01): fetched by FR-132-10 when it opens and on photo change while open, and kept per user, album and photo for the page's lifetime (the 300 most recent; a failed request is asked again when the photo is shown again), so coming back to a photo asks the server no more; while open it also loads ahead the edits of the 3 next photos and the previous one in grid order that have one the user may see (those the dock shows its button for: `has_lightroom_edit`, FR-132-18, and in a smart album the per-photo level), so moving to them shows the edit at once; a request made ahead shows no error overlay, and a failed one is asked again when its photo is shown (owner 2026-12-23); groups the edit has, zero values omitted; an "Export preset" button when `can_export_preset`, which downloads FR-132-11. A dock button opens it when the photo has an edit (`has_lightroom_edit`, FR-132-18). The `d` key toggles it in the photo view whenever the user may see the edit; the drawer then shows the empty state of UI-132-02 when `edit` is `null`. Neither works without `can_see_lightroom` (and, in a smart album, the per-photo level of FR-132-07). The keybindings help lists `d` in its photo section on SE instances. Escape never closes this drawer nor the details drawer: in Album, Timeline, Tag and Search it goes back to the album (after closing an open dialog), the drawers staying as the user left them for the next photo (Q-132-17 A). On narrow screens (below `lg`) the drawers are overlays, which Nuxt UI starts closed: a photo opened from the album starts with them closed, while moving from photo to photo keeps them (Q-132-20 A). The drawer shows the entry of the photo and album open: a reply for a photo or album the user has left, or after the drawer closed, is kept for that photo but changes nothing on screen (edit, error and loading state). | — | Error line in the drawer on a failed request (no toast, UI-132-02). | — | Owner 2026-12-13; Q-132-08 D; Q-132-09 A + B. |
| FR-132-14 | v8 Maintenance page gets a card. | `MaintenanceLightroomEdits.vue` shows when either count of `check` is above 0, on every edition, with the photos not checked yet and, apart, those that could not be read, a description saying that colour labels are applied when `xmp_import_colour_label` is on and ratings and rejects only when `xmp_backfill_rating` is on (off by default), a "Check photos" button that runs `do` and a "Retry failed" button that runs the retry (UI-132-03, Q-132-11 A). | — | Toast on error, with the server's message or, when no response came, the request's own; the spinner always stops. | — | Owner 2026-12-13; Q-132-10 A. |
| FR-132-15 | Stored data survives a change of edition or setting. | Losing SE or turning `lightroom_enabled` off keeps every row and keeps storing new ones (G1); the rights are false and the endpoints answer 402/403 until it is back. Ratings, labels and rejects written at import are ordinary values. | — | — | — | G1. |
| FR-132-16 | Deleting a photo deletes its edit. | The trash keeps the row, so a restored photo keeps its edit; the purge deletes it explicitly with the photo's other rows (`PhotosToBeDeletedDTO::deleteRowsOfChunk()`, owner 2026-12-13), and `photo_lightroom_edits.photo_id` also references `photos.id` with `ON DELETE CASCADE` (as `photo_ratings`). | — | — | — | — |
| FR-132-17 | `purple` joins the Feature 129 colour labels. | `App\Enum\ColourLabel::PURPLE = 'purple'` (fits `photo_album.colour_label` varchar(8), no migration). Every Feature 129 surface lists it after blue: the TS type, the photo view colour buttons, the context-menu "Colour label" submenu (filled purple dot), the album filter toggles (six: five colours and no label), the thumbnail shadow and the photo frame, the `label:purple` search token, `SetPhotosColourLabelRequest` (through the enum). No key, as in Lightroom (`6`–`9` stay red to blue); the keybindings help is unchanged. Set by hand under Feature 129's rules (Pro, `culling_enabled`, cull right). | — | — | — | Owner 2026-12-13; Q-132-03 B; ADR-132-01; amends FR-129-03. |
| FR-132-18 | v8 knows which photos have an edit. | The v3 details tier (`PhotoDetailResource`) gains `has_lightroom_edits` (`bool[]`, aligned with `ids`, always sent; all `false` unless the instance is SE and `lightroom_enabled` is on, owner 2026-12-13): while on, one query per page (`photo_lightroom_edits` ids among the page's photos with `settings IS NOT NULL`), the main photo query untouched; search details share it. `mergePhotoDetail()` copies it into `PhotoResource.has_lightroom_edit` (PHP `PhotoResource` gains `bool $has_lightroom_edit = false`, never computed by v2). The tier is in the managed cache: storing an edit after the photo was listed (backfill) dispatches `PhotoSaved` (FR-132-12), so does a duplicate resync that gives the photo an edit or takes it away (it may stop at "skip duplicate", before `SetParent` announces the photo), and changing `lightroom_enabled` flushes the photo listing caches, as `rejected_photos_visibility` does. | — | — | — | Owner 2026-12-13; Q-132-09 A. |
| FR-132-19 | SE preview of the drawer. | When `is_se_preview_enabled` (not SE, `enable_se_preview` on), a logged-in user on a photo they own (the photo's `owner_id`; when a v2 listing of a regular album does not send it, the album's `owner_id` from the album head, as a regular album's photos are its owner's, Q-132-19 C; a photo moved or copied into another user's album keeps its owner, so on that loader the album's owner gets the preview of such a photo: generated values only, accepted, Q-132-21 A) gets the dock button and `d` (keybindings help lists `d` for them), on every such photo (Q-132-15 A). The drawer then never calls FR-132-10: it shows an edit generated in the browser (`v8/utils/lightroomPreview.ts`), seeded by the photo id so a photo keeps its values while browsing, every panel populated (Q-132-16 A); a banner at the top says it is a preview of Lychee SE with random data; the histogram is the photo's own (Q-132-12 A); the Preset button shows, disabled, with an "SE" tooltip (UI-132-06). | — | — | — | Owner 2026-12-13; Q-132-15 A; Q-132-16 A. |
| FR-132-20 | Backfill from the command line. | `php artisan lychee:extract_xmp_data {batches=1} {--retry}`, every edition, runs `ExtractXmpDataJob` (FR-132-12) on the photos not checked yet, or with `--retry` on the photos whose file could not be read (out of the trash, as the card's "Retry failed"; Q-132-25 A). When `queue.default` is `sync` the command checks them itself: `batches` batches of `maintenance_processing_limit` photos (Q-132-23 A), the ids taken up front (unchecked by id, failed least recently tried first), so a photo that stays unchecked is never taken twice in a run, one line per batch. With any other driver (database, redis, sqs, …; Q-132-24 A, as `FulfillPreCompute`) it queues one job per candidate, all of them, read lazily by id, and `batches` is ignored. Ends with what it checked or queued and the counts left (`unchecked`, `failed`). The candidate queries are the card's (`XmpBackfillCandidates`, shared with `Maintenance\LightroomEdits`). | `batches` below 1: error, exit code 1. | Never stops on a photo: the job never throws. | — | Owner 2026-12-13 (amends N5); Q-132-23 A; Q-132-24 A; Q-132-25 A. |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-132-01 | XMP handling never fails an import. | `Create::executePipeOnDTO` deletes the photo on any `LycheeException`; `Rating::do` wraps errors in one. | The new pipe catches `\Throwable`; a test with a failing writer keeps the photo. | `app/Actions/Photo/Create.php` | AGENTS.md |
| NFR-132-02 | No extra query on album listings or v3 photo tiers. | Listings are hot paths (Features 102, 103, 124). | The edit is fetched only by FR-132-10; the rights add two policy checks on the album head only; the details tier gains one primary-key query per page, only while SE and `lightroom_enabled` hold (FR-132-18); ratios and buckets tiers are unchanged. | `AlbumRightsResource` | Feature 103 |
| NFR-132-03 | Raw settings stored losslessly (D1). | Display improves with php-exif without a backfill. | Round trip test: stored JSON → `new LightroomEdit()` equals the edit read from the file. | php-exif ^2.0 | D1 |
| NFR-132-04 | Translations in every locale. | `LangTest`, `ConfigTranslationKeysTest`. | Both green; every string translated in all 23 locales (2026-12-13, owner request; field labels follow each language's Lightroom terms where Lightroom exists in it); `purple` named in every locale. | `lang/*/all_settings.php`, `lang/*/gallery.php`, `lang/*/maintenance.php`, `lang/*/dialogs.php` | translating-lychee.md |
| NFR-132-05 | Preset generation is the library's. | No hand-written XML. | `toPreset()` only; the endpoint never echoes request input into the file. | php-exif `XmpWriter` | — |

## UI / Interaction Mock-ups

### UI-132-01 – Lightroom drawer in the v8 photo view

```
Dock (photo view):   [★] [✎] [ⓘ] [◐ Lightroom] [⋯]      ← ◐ only when has_lightroom_edit and can_see_lightroom
Key:                 d  toggles the drawer whenever can_see_lightroom (empty state when no edit)
```

```
+----------------------------------------------+--------------------------------------+
|                                              | ┌──────────────────────────────────┐ |  ← no title bar; histogram
|                                              | │  ▂▅█▆▃▂ ▂▃▅▇▅▂ ▁▂▃▆█▅▂           │ |    first (Q-132-13 B): R, G, B
|                                              | └──────────────────────────────────┘ |    overlaid, overlaps yellow /
|                                              | Process 15.4 · Adobe Color           |    magenta / cyan / grey
|                                              | [◯ Show all]               [⇩ Preset]|  ← switch: zero values too;
|                                              |                              Basic ▾ |    Preset only when can_export_preset
|                                              | White balance              As Shot   |
|                                              | Temperature  [blue━━━━━━━━yellow] 6000 K
|                                              |                     ▴                 |  ← triangle under value
|                                              | Tint         [green━━━━━━magenta]  +13 |
|                 photo                        | Exposure     ────────┼━────────  +0.20 |  ← line, notch at 0,
|                                              | Highlights   ───────━┼─────────     −7 |    primary fill 0→value
|                                              |                    ▴                 |    triangle under every value
|                                              | Saturation   [grey━━━━━━━colours]   +8 |
|                                              |─────────────────────────────────────|
|                                              |                         Tone curve ◂ |  ← closed by the user
|                                              |                             Colour ▾ |
|                                              |                     Colour grading ▾ |
|                                              |  Shadows   Midtones   Highlights     |  ← one line, dark to light
|                                              |   ( ◉ )     ( ◉ )      ( ◉ )         |    hue disk, dot at hue
|                                              |  283° · 7   0° · 0    47° · 12       |    angle, saturation
|                                              |  ──┼─ +3    ──┼─ 0    ──┼─ 0         |    = radius; luminance
|                                              | Blending     ──────────▌───     50 |
|                                              |                             Detail ◂ |
|                                              |               Optics · … · Masks ◂ |
+----------------------------------------------+--------------------------------------+
  Same side as the details drawer (D9); opening one closes the other.
  No title header (owner 2026-12-13); the drawer is named for screen readers (aria-label).
  The wheel over the drawer scrolls it and never changes photo (owner 2026-12-13), on narrow screens too:
  below `lg` the drawer is an overlay without the root's id, marked by a class instead (`wheelTarget.ts`).
  Escape goes back to the album and leaves the drawer (and the details) open (Q-132-17 A).
  Histogram at the very top of the drawer, above the summary and the panels, whatever the edit state
  (owner 2026-12-13, Q-132-13 B): red, green and
  blue counts of the photo (256 levels each) overlaid as filled areas, where they overlap yellow
  (red + green), magenta (red + blue), cyan (green + blue) and grey (all three), as Lightroom draws
  it; no clipping triangles, no EXIF row. Computed in the browser from the photo's `medium` variant
  (else `small`) drawn at most 512 px wide, in TypeScript on the main thread (Q-132-12 A, Q-132-14 A),
  once per photo while the photo view stays open, as soon as its URL is known (the v3 details may bring it after the
  drawer opened; a photo without a URL yet is not remembered as having none); hidden for videos and when the image cannot be read (remote
  disk without CORS). Lightly smoothed; scaled on the levels 1–254 so a spike at pure black or white
  does not flatten the rest (it is cut at the top). Transparent background (owner 2026-12-13); the
  channels in pure red, green and blue blended additively among themselves so overlaps read yellow,
  magenta, cyan and grey, the same in both themes.
  Hovering the histogram behaves as in Lightroom (owner 2026-12-13): it is split into five regions,
  Blacks (levels 0–25), Shadows (26–84), Exposure (85–170), Highlights (171–229) and Whites (230–255),
  an approximation of Lightroom's; the region under the pointer lights up, its name and the edit's
  value for it ("Shadows +21", the name alone without a value) show in the histogram's top corner, and
  the matching row of the Basic panel lights up. Pointer only (no touch, no keyboard): a reading aid.
  Panels as in Lightroom (owner 2026-12-13): the title at the end of the header with a filled
  triangle (◂ closed, ▾ open; mirrored in RTL), a rule between panels. Only panels the edit has
  are listed, only the values it sets (zero omitted). Every panel is open by default; a panel the user
  closes stays closed through closing and reopening the drawer and from photo to photo, until the page
  reloads (owner 2026-12-13). Rows come in Lightroom's clusters, no vertical gap inside a cluster and
  a gap between clusters (owner 2026-12-13): Basic white balance · temperature · tint, exposure ·
  contrast, highlights · shadows · whites · blacks, texture · clarity · dehaze, vibrance · saturation;
  Tone curve name, regions (highlights · lights · darks · shadows), splits; every HSL channel and the
  B&W mix; Colour grading blending · balance; Detail sharpening, luminance noise, colour noise; Optics
  profile, chromatic aberration, distortion · vignetting, defringe; Geometry upright, transform, crop
  angle · crop; Effects vignette, grain; Calibration shadows tint, then each primary. Inside a cluster
  the first row names the tool and the others drop its name, as in Lightroom (owner 2026-12-13): Detail
  Sharpening · Radius · Detail · Masking, Luminance · Detail · Contrast, Noise reduction (colour) ·
  Detail · Smoothness; Effects Grain · Size · Roughness; Calibration Red hue · Red saturation, and so on
  for green and blue (no "primary"). A "Show all" switch at
  the top (owner 2026-12-13, off by default, kept like the closed panels until the page reloads) also lists the values
  at 0, every panel holding one, and all four colour grading wheels; values the edit does not hold
  (null) stay out.
  Every number with a known range is a read-only gauge between label and value (owner 2026-12-13):
  a line marking the value, never interactive, always left to right. Ranges: Exposure ±5;
  Temperature 2000–50000 K on a log scale; Tint ±150; Sharpening 0–150; Radius 0.5–3; Defringe
  0–20; Rotate ±10; Scale 50–150 (from 100); Crop angle ±45; the 0–100 amounts of Detail, Effects,
  the curve splits and Blending; ±100 for every other slider. Every gauge marks its value with a small
  triangle under the line; a plain line also has a notch at its origin and its active part, from the
  origin to the value, in the primary colour (owner 2026-12-13). Coloured tracks
  instead of the plain line, as in Lightroom:
  Temperature blue → yellow; Tint and Shadows tint green → magenta; Saturation and Vibrance grey →
  colours; per HSL colour and per Calibration primary, in muted colours (60% saturation, owner 2026-12-13), the hue
  across its neighbours, saturation grey → colour, luminance dark → light colour (B&W mix likewise).
  Colour (HSL) splits into Hue, Saturation and Luminance, a row per adjusted colour, then the B&W mix.
  Colour grading shows the Lightroom wheels (owner 2026-12-13): Shadows, Midtones and Highlights side by
  side on one line, Global after them only when it is set; a hue disk (red at 3 o'clock, hues counter-
  clockwise, grey centre) with a dot at the hue angle and at the saturation as radius (0 centre,
  100 rim) and, unless hue and saturation are both 0, a dashed line from the centre toward the hue
  (owner 2026-12-13), the hue and saturation below it, then its luminance gauge; Blending and Balance follow.
  The tone curves are drawn smooth through their points (monotone cubic spline, no overshoot; owner
  2026-12-13) on a quarter grid; their control points show, small, only while the graph is hovered. A selector on the panel's header line,
  shown while the panel is open, picks All, Red, Green or Blue (owner 2026-12-13): All overlays every curve the edit bends; a colour shows only its
  curve (a straight line when the edit leaves it) over a diagonal tint, the colour top left and its
  complement bottom right (red / cyan, green / magenta, blue / yellow), neutral along the diagonal.
  Behind the curves, the photo's histogram (owner 2026-12-13): All shows the three channels together in
  grey; Red, Green or Blue shows only that channel's histogram (the red pixels for Red), faint and in
  its colour, under the grid.

  Tone curve panel:  [◐ All] [● R] [● G] [● B]       Tone curve ▾   ← radio group on the header line, All by default;
                                                                        one tab stop, arrows move selection and focus
                                                                        (left / right mirrored in RTL), never the photo
                         ┌───────┬───────┬───────┬───────┐
                         │ red   ·       ·       ·    ●  │  ← Red selected: only the red curve,
                         ├───────┼───────┼─────●─┼───────┤    red tint above the diagonal,
                         │       ·       ·●      ·       │    cyan tint below
                         ├───────┼─────●─┼───────┼───────┤
                         │  ●    ·       ·       ·  cyan │
                         └───────┴───────┴───────┴───────┘
```

### UI-132-02 – Loading and error states

```
| Lightroom edit                          ✕  |
|  ⟳ Loading…                                |   ← while FR-132-10 runs
| Lightroom edit                          ✕  |
|  ⚠ The Lightroom edit could not be loaded. |   ← request failed (no toast)
| Lightroom edit                          ✕  |
|  No Lightroom edit for this photo.         |   ← opened with `d`, `edit` is null
```

### UI-132-03 – Maintenance card (every edition)

```
+--------------------------------------------------------------+
| XMP data                                                     |
| 1 254 photos have not been checked for XMP data.             |
| Their Lightroom edit is stored; colour labels are applied    |
| when "Import XMP colour label" is on; ratings and rejects    |
| only when "Backfill XMP rating" is on (off by default).      |
| Each run checks up to `maintenance_processing_limit` photos. |
| 12 photos could not be read (file missing or unreadable).    |
|                          [ Retry failed ]  [ Check photos ]  |
+--------------------------------------------------------------+
```

### UI-132-04 – Settings (admin, category "Image Processing")

```
| Show Lightroom edits                  [■ on ]        SE     |
| Who sees Lightroom edits              [ owner     ▾ ] SE    |   guest / authenticated / owner / admin
| Who exports Lightroom presets         [ owner     ▾ ] SE    |   none / guest / authenticated / owner / admin
| Import XMP rating                     [■ on ]               |   1–5 → owner's stars, -1 → rejected
| Import XMP colour label               [■ on ]               |
| Backfill XMP rating                   [□ off]               |   maintenance backfill: 1–5 and -1
```

### UI-132-06 – SE preview of the drawer (FR-132-19)

```
| ┌──────────────────────────────────┐ |  ← the photo's own histogram
| │  ▂▅█▆▃▂ ▂▃▅▇▅▂ ▁▂▃▆█▅▂           │ |
| └──────────────────────────────────┘ |
| This is a preview of the Lightroom   |  ← banner: preview of SE,
| panel of Lychee SE. The values are   |    random values
| randomly generated.                  |
| Process 15.4 · Adobe Color           |
| [◯ Show all]            [⇩ Preset]░░ |  ← disabled, tooltip "Available in the
|                              Basic ▾ |    Supporter Edition"
| … every panel, values generated from the photo id (stable per photo) …
```

### UI-132-05 – Purple in the Feature 129 controls

```
Photo view, bottom zone:   ★★★★☆   ( ● ● ● ● ● )        red yellow green blue purple
Context menu:              Colour label ▸ ● Red  ● Yellow  ● Green  ● Blue  ● Purple
                                          Clear colour label
Album filters:             [● ][● ][● ][● ][● ][○ no label]
```

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-132-01 | Upload of a file with a develop edit stores a row with its raw settings, on SE and on a free instance, `lightroom_enabled` on or off. |
| S-132-02 | Upload of a file without an edit stores a row with `settings` `NULL`. |
| S-132-03 | Server import of a raw file with a `photo.xmp` sidecar stores the sidecar's edit, rating and label (sidecar wins over embedded). |
| S-132-04 | XMP rating 1 … 5: the photo owner gets that rating; `rating_avg` and statistics follow; no embed job. |
| S-132-05 | XMP rating -1 into a regular album: the row is rejected, album stats recomputed; into Unsorted: nothing. Rating 0: nothing. |
| S-132-06 | `xmp_import_rating` off: no rating, no reject; `rating_enabled` off: no rating, reject still written. |
| S-132-07 | Upload into a regular album with label `Red` (or `rot`, `Rouge`): the row gets `red`, on a free instance with `culling_enabled` off too. |
| S-132-08 | Upload into Unsorted with a label: nothing written, import succeeds. |
| S-132-09 | Label `Purple` → `purple`; custom text ("To Do") ignored. |
| S-132-10 | Duplicate resync: the edit row is replaced; an existing rating, label or cull status is kept. |
| S-132-11 | A failure while writing XMP data keeps the photo and logs a warning. |
| S-132-12 | `lightroom` endpoint, each visibility level × guest / logged-in / album owner / admin. |
| S-132-13 | `lightroom` endpoint at level `owner` in a smart album and in Unsorted: photo owner 200, other logged-in user 403. |
| S-132-14 | `lightroom` endpoint, photo not in the album → 403; not SE → 402; `lightroom_enabled` off → 403. |
| S-132-15 | `lightroom` endpoint, photo never checked or without edit → 200 `edit: null`. |
| S-132-16 | `preset` endpoint, each export level; `none` refuses admins; visibility failing refuses export. |
| S-132-17 | `preset` endpoint returns an `.xmp` attachment that php-exif parses back as a preset with the edit's settings. |
| S-132-18 | Album rights carry `can_see_lightroom` / `can_export_lightroom_preset` matching S-132-12 / 16, optimistic at `owner` in smart albums. |
| S-132-19 | Maintenance `check` counts unchecked photos on every edition; `do` processes up to the limit. |
| S-132-20 | Backfill writes the label on every unlabelled row of the photo; rating and reject only with `xmp_backfill_rating` on (off: none written). |
| S-132-21 | Losing SE keeps the rows and keeps storing new ones; regaining it serves them again. |
| S-132-22 | Deleting a photo: the trash keeps its row, the purge deletes it with an explicit query (the cascade as backstop). |
| S-132-23 | `purple` set by hand (Pro, `culling_enabled`), filtered, searched with `label:purple`, shown on thumbnails. |
| S-132-24 | Dock button shown only for a photo with an edit; `d` opens the drawer on any photo while the right holds, with the empty state when there is no edit; neither without the right. |
| S-132-26 | A backfill that cannot read the file records `missing_file` or `unreadable`, applies nothing, is counted under failed; "Retry failed" re-queues it and a successful read clears the failure. |
| S-132-25 | Details tier sends `has_lightroom_edits`, all `false` unless SE with `lightroom_enabled` on; a backfilled edit shows after `PhotoSaved` flushes the cached tier. |
| S-132-27 | Backfill: a check completed after the job was queued is never replaced nor turned into a failure; a failed mapping step leaves the photo unchecked; a read php-exif reports only to its logger is `unreadable`; a repeated failure stamps the row; a job that finally fails is reported without a second error. |
| S-132-28 | Maintenance: the failed count and the retry leave out trashed photos; the retry takes the photos tried least recently first. |
| S-132-29 | A duplicate resync that gives the photo an edit dispatches `PhotoSaved`; one that keeps it announces nothing. |
| S-132-30 | Rating writes: the average follows the database, not a stale model; the fill-only write keeps an existing rating, decided under the lock. |
| S-132-31 | Preset endpoint served to a client sending `Accept: application/rdf+xml` or `*/*`. |
| S-132-32 | Smart album: the drawer opens for admins on any photo, for anyone at level guest, for logged-in users at level authenticated, only for the photo owner at level owner; never without the album right. |
| S-132-33 | SE preview in a regular album listed by v2 (no photo `owner_id`): offered to the album's owner, not to others; the album head sends `owner_id` to logged-in users only. |
| S-132-34 | Upload: the first `PhotoSaved` already sees the stored edit; a resync stores its edit even when the backfill inserted the row between the resync's read and its write. |
| S-132-35 | Command, sync queue: checks `batches` × the limit unchecked photos in id order and no more, each once even when the job leaves it unchecked; `batches` below 1 is an error. |
| S-132-36 | Command, other queue drivers (database, redis): queues every unchecked photo once, checked and trashed ones not. |
| S-132-37 | Command with `--retry`: sync takes the failed photos least recently tried first, async queues every failed photo out of the trash; unchecked ones are left. |
| S-132-38 | Drawer open: an edit already shown is not asked again; the edits of the 3 next photos and the previous one that have one the user may see are loaded ahead, silently (no error overlay), none while closed or in the SE preview; a failed edit is asked again when its photo is shown again. |

## Test Strategy

- **Unit:** `LightroomSettingsTest` (V8 and SE setting lists, static arrays: Unit suite); `LightroomAccess` ladder; `ColourLabel::fromXmpLabel()` (Appendix A, case, trimming, unknown words); settings JSON round trip (NFR-132-03); `Extractor` exposes the three XMP fields and reads a sidecar.
- **ImageProcessing (upload pipeline):** S-132-01 … 11 with `fin de journée.jpg` (edit, crop), `undefined-exif-tag.jpg` (rating 5, no edit) and the new fixtures FX-132-01 … 03. Existing upload tests that use `night.jpg`, `jxl.jxl` or `undefined-exif-tag.jpg` now create owner ratings while `xmp_import_rating` is on: re-check their rating assertions.
- **Feature_v3:** endpoints S-132-12 … 18 and the details-tier flag S-132-25, with `requireSe()`/`resetSe()` and `assertSupporterRequired()`.
- **Feature_v2:** maintenance S-132-19, 20, 28; rating writes S-132-30 (`WriteRatingTest`); album head rights S-132-18; colour label endpoint and search with `purple` S-132-23.
- **Unit (governance):** `ConfigIntegrityTest`, `ConfigTranslationKeysTest`, `LangTest`.
- **Frontend (v8):** Vitest for the drawer's grouping and zero-value omission, the dock button and `d` rules (S-132-24, S-132-32, S-132-33), `mergePhotoDetail()` copying the flag, and purple in the culling composable; `vp check`, `vp run typecheck`.
- **Docs/Contracts:** `php artisan typescript:transform` for the new resources, rights fields and the enum case.

## Interface & Contract Catalogue

### Domain Objects

| ID | Description | Modules |
|----|-------------|---------|
| DO-132-01 | Table `photo_lightroom_edits`: `photo_id` char(24) primary key, FK `photos.id` cascade; `settings` JSON nullable (raw `crs` settings, D1/D2); `failure` string(20) nullable (enum `App\Enum\XmpReadFailure`: `missing_file`, `unreadable`, Q-132-11 A); `created_at`, `updated_at`. Model `App\Models\PhotoLightroomEdit`, relation `Photo::lightroom_edit()` (HasOne). | migration, models |
| DO-132-02 | Enum `App\Enum\LightroomAccess`: `GUEST='guest'`, `AUTHENTICATED='authenticated'`, `OWNER='owner'`, `ADMIN='admin'`, `NONE='none'`. | enums, policies |
| DO-132-03 | `Extractor::$xmp_rating`, `$xmp_label`, `$lightroom_settings`. | metadata |
| DO-132-04 | `LightroomEditResource` (Spatie Data, `#[TypeScript()]`): the Basic-panel values of `PHPExif\LightroomEdit` typed (`process_version`, `exposure`, `contrast`, …, `has_local_adjustments`); every value-object group (`look`, `tone_curves`, `parametric_curve`, `hsl`, `gray_mixer`, `color_grading`, `sharpening`, `noise_reduction`, `vignette`, `grain`, `lens_corrections`, `transform`, `calibration`, `crop`, `local_adjustments`) the php-exif object turned into an array with snake_case keys, recursively, `null` when absent; each group carries its exact TypeScript type (`#[LiteralTypeScriptType]`, no `any` in `lychee.d.ts`). Neither `settings` nor `rawSettings` is exposed. `LightroomEditResponse { edit, can_export_preset }`. | resources |
| DO-132-05 | `AlbumRightsResource::$can_see_lightroom`, `$can_export_lightroom_preset`. | resources, v8 |
| DO-132-06 | `App\Enum\ColourLabel::PURPLE`; `ColourLabel::fromXmpLabel(string): ?self` (Appendix A). | enums, Feature 129 |
| DO-132-07 | `PhotoDetailResource::$has_lightroom_edits` (`bool[]`, always sent); `PhotoResource::$has_lightroom_edit` (`bool`, default `false`). | resources, v8 |
| DO-132-08 | `InitConfig::$lightroom_visibility` (`LightroomAccess`, an unknown stored value read as `owner`; Q-132-18 A); `HeadAlbumResource::$owner_id` (`?int`, logged-in users only, as `owner_name`; Q-132-19 C). | resources, v8 |

### API Routes / Services

| ID | Transport | Description | Notes |
|----|-----------|-------------|-------|
| API-132-01 | REST GET `/api/v3/Albums/{album_id}/{photo_id}/lightroom` | Edit for display (FR-132-10). | `support:se`; `GetLightroomEditRequest`; `LightroomEditResponse`. |
| API-132-02 | REST GET `/api/v3/Albums/{album_id}/{photo_id}/preset` | Preset download (FR-132-11). | `support:se`; JSON middleware dropped; `GetLightroomPresetRequest`. |
| API-132-03 | REST GET/POST `/api/v2/Maintenance::lightroomEdits`, POST `/api/v2/Maintenance::lightroomEditsRetry` | Backfill counts (`{ unchecked, failed }`), run, retry of failures (FR-132-12). | `MaintenanceRequest`; `ExtractXmpDataJob`; `LightroomEditsMaintenanceResource`. |

### CLI Commands / Flags

| ID | Command | Notes |
|----|---------|-------|
| CLI-132-01 | `php artisan lychee:extract_xmp_data {batches=1} {--retry}` | FR-132-20: sync checks `batches` × `maintenance_processing_limit` photos, any other queue driver queues every candidate; `--retry` takes the failed photos. |

### Telemetry Events

| ID | Event name | Fields / Redaction rules |
|----|-----------|---------------------------|
| TE-132-01 | `Log::warning` "XMP data could not be imported" | photo id, step (edit, rating, reject, label), exception class and message; no file path of the original. |

### Fixtures & Sample Data

| ID | Path | Purpose |
|----|------|---------|
| FX-132-01 | `tests/Samples/xmp-label.jpg` | Small JPEG with `xmp:Rating=4`, `xmp:Label=Red` and a develop edit, made from an existing sample with exiftool (personal data checked). |
| FX-132-02 | `tests/Samples/xmp-rejected.jpg` | Small JPEG with `xmp:Rating=-1` and `xmp:Label=Purple`. |
| FX-132-03 | `tests/Samples/xmp-sidecar/` | A small image and its `.xmp` sidecar carrying a different edit, rating and label, for server import. |

### UI States

| ID | State | Trigger / Expected outcome |
|----|-------|---------------------------|
| UI-132-01 | Lightroom drawer | Dock button (photo with an edit) or `d`; edit loaded. |
| UI-132-02 | Loading / error | Request pending / failed. |
| UI-132-03 | Maintenance card | `check` > 0. |
| UI-132-04 | Settings rows | Admin settings, category `Image Processing`. |
| UI-132-05 | Purple in culling controls | Feature 129 surfaces. |

## Telemetry & Observability

Warnings only (TE-132-01); no new events, metrics or traces.

## Documentation Deliverables

- Roadmap row; knowledge map entry (import pipe, table, rights, endpoints, drawer).
- ADR-132-01 (XMP label and reject written at import outside the Feature 129 write gate; purple).
- Feature 129 spec: FR-129-03, N1, N2 amended to point at FR-132-04, FR-132-17 and ADR-132-01.
- `lang/en` strings plus copies in every locale.

## Spec DSL

```
domain_objects:
  - id: DO-132-01
    name: photo_lightroom_edits
    fields:
      - { name: photo_id, type: char(24), constraints: "primary, fk photos.id on delete cascade" }
      - { name: settings, type: json, constraints: "nullable; null = checked, no edit" }
  - id: DO-132-02
    name: LightroomAccess
    values: [guest, authenticated, owner, admin, none]
  - id: DO-132-06
    name: ColourLabel
    values: [red, yellow, green, blue, purple]
settings:
  - { key: lightroom_enabled, type_range: "0|1", default: "1", level: 1 }
  - { key: lightroom_visibility, type_range: "guest|authenticated|owner|admin", default: owner, level: 1 }
  - { key: lightroom_preset_export, type_range: "none|guest|authenticated|owner|admin", default: owner, level: 1 }
  - { key: xmp_import_rating, type_range: "0|1", default: "1", level: 0 }
  - { key: xmp_import_colour_label, type_range: "0|1", default: "1", level: 0 }
  - { key: xmp_backfill_rating, type_range: "0|1", default: "0", level: 0 }
routes:
  - { id: API-132-01, method: GET, path: "/api/v3/Albums/{album_id}/{photo_id}/lightroom", middleware: "support:se" }
  - { id: API-132-02, method: GET, path: "/api/v3/Albums/{album_id}/{photo_id}/preset", middleware: "support:se" }
  - { id: API-132-03, method: "GET|POST", path: "/api/v2/Maintenance::lightroomEdits" }
fixtures:
  - { id: FX-132-01, path: tests/Samples/xmp-label.jpg }
  - { id: FX-132-02, path: tests/Samples/xmp-rejected.jpg }
  - { id: FX-132-03, path: tests/Samples/xmp-sidecar/ }
ui_states:
  - { id: UI-132-01, description: Lightroom drawer }
  - { id: UI-132-03, description: Maintenance card }
  - { id: UI-132-05, description: Purple in culling controls }
```

## Appendix A – Label names matched by `ColourLabel::fromXmpLabel()`

Lightroom writes the *name* of the label from the active label set, in the language of its interface. The match trims the text and compares it case-insensitively (`mb_strtolower`) with Lychee's own name of each colour, `gallery.filter.colour_<colour>`, in every locale Lychee ships (`config('app.supported_locale')`, the folders of `lang/`). No table in code: a new language folder takes part as soon as it exists, and its translators decide the words (owner directive 2026-12-13). Anything else is ignored.

## Appendix B – References

- php-exif 2.0 API: `Exif::$xmp` (`PHPExif\Xmp`: `rating` -1 … 5, `label`, `lightroomEdit`); `Reader::factory(type, path, xmpSidecar, logger)`; `LightroomEdit::__construct(array $rawSettings)` rebuilds every property; `toPreset(string $name, string $group = '', ?string $uuid = null): string` leaves out settings tied to the photo (crop, brush/gradient/range masks, spots, Upright guides, exact lens profile, As Shot white balance) and keeps AI masks.
- Existing samples: `fin de journée.jpg` (process 11.0, crop), `night.jpg` and `jxl.jxl` (rating 2, edit), `undefined-exif-tag.jpg` (rating 5, no edit). None carries `xmp:Label`.
- Sidecars reach Lychee only through server import; web uploads send single files.
