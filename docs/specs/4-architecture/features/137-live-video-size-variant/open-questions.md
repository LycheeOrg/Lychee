# Open Questions – Feature 137

Open questions for [Feature 137](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-137-01~~ | 137 | High | The live video and versions, now that it has a `version` column: it stays at version `0` whatever happens to the still, as today (A); it belongs to the version it was current with and moves with it (B) | Resolved (A; owner 2026-12-21, spec FR-137-08, ADR-137-01) | 2026-12-21 | 2026-12-21 |
| ~~Q-137-02~~ | 137 | High | Shape of the API: `live_photo_url` and `live_photo_checksum` keep their place on the photo, filled from the row (A); the live video is an entry of `size_variants` like the others and the two fields go, v7 and v8 updated (B) | Resolved (B; owner 2026-12-21, spec FR-137-10, UI-137-01, ADR-137-01) | 2026-12-21 | 2026-12-21 |
| ~~Q-137-03~~ | 137 | Medium | Storage figures: the live video counts, as its own type (A); it has a row but is left out of the figures, as today (B) | Resolved (A; owner 2026-12-21, spec FR-137-11, DO-137-03, UI-137-02) | 2026-12-21 | 2026-12-21 |

## Question Details

### ~~Q-137-01~~ — The live video and versions

**Context.** Feature 134 decided that a new version replaces the still and the live video stays attached to the photo (Q-134-10 A, S-134-17); the live video was a column of the photo, so it had no version. As a `size_variants` row it has one. No version ever brings a live video: pairing never makes a version (S-134-08) and Motion Photo extraction is not applied to a version (FR-134-11).

**Option A (recommended): it stays at version `0`.**
- Idea: like a RAW when the upload brings none: the shifter leaves the LIVE row alone on a new version, a restore and a version delete.
- Spec impact: FR-137-08 as drafted; `VersionShifter` excludes the type.
- Pros: behaviour unchanged, Q-134-10 A stands; one rule, no new case.
- Cons: after a new version the motion can show something else than the still (true today).

**Option B: it belongs to its version.**
- Idea: the LIVE row shifts with the still. A new version has no live video, so the photo stops being live; restoring the older version brings the motion back; deleting that version deletes the video.
- Spec impact: FR-137-08 rewritten; Q-134-10 changes from A to B-like; FR-134-11, S-134-17; `ListPhotoVersions` shows which version has a motion.
- Pros: the motion always matches its still; versions are complete sets of files.
- Cons: a retouched export of a live photo silently loses its motion; reverses a decision of last week.

Owner selected A on 2026-12-21. Normative outcome: spec FR-137-08; Q-134-10 A stands.

### ~~Q-137-02~~ — Shape of the API

**Context.** `PhotoResource` returns `live_photo_url`, `live_photo_checksum`, `live_photo_content_id`; the V3 details return the same as arrays, and the V3 listings an `is_live_photos` flag. `SizeVariantsResouce` lists raw, original, medium, small, thumb and placeholder entries, each with a URL, dimensions and a file size. v7 and v8 read `live_photo_url` in the photo view, the dock, the tile hover and the download modal (twelve frontend files).

**Option A: the fields stay where they are.**
- Idea: only the storage changes; `live_photo_url` and `live_photo_checksum` are filled from the LIVE row.
- Spec impact: FR-137-10 as drafted. No frontend change.
- Pros: a backend refactor with no contract change; small and safe.
- Cons: the API still shows the live video as a property of the photo, not as one of its files; no file size for it.

**Option B (chosen): an entry of `size_variants`.**
- Idea: `size_variants.live` (URL, file size) like `size_variants.raw`, present only for full-photo viewers; `live_photo_url` and `live_photo_checksum` leave the photo; the V3 arrays follow. `live_photo_content_id` stays.
- Spec impact: FR-137-10 rewritten; `lychee.d.ts`; v7 and v8 photo view, dock, hover, download modal and their tests; MCP presenter.
- Pros: one model end to end; the client gets the size of the video.
- Cons: a contract change in v2 and v3 and two frontends for no visible gain; two or three more increments.

Owner selected B on 2026-12-21, against the recommendation. Normative outcome: spec FR-137-10 (v2 `size_variants.live`, V3 the same entry in the details; `live_photo_url`, `live_photo_checksum` and the V3 `live_photo_urls`, `live_photo_checksums` removed; `live_photo_content_id` and the `is_livephoto` / `is_live_photos` flags stay), UI-137-01; ADR-137-01.

### ~~Q-137-03~~ — Storage figures

**Context.** The live video has no file size anywhere today, so it is absent from the storage statistics, the album sizes and anything built on them. As a row it has a `filesize`. The migration reads no file (NFR-137-03): migrated rows start at `0` and the existing maintenance for missing file sizes fills them.

**Option A (recommended): it counts, as its own type.**
- Idea: the statistics gain a "live" entry beside raw, original and the others; album sizes include it.
- Spec impact: FR-137-11 as drafted; `Spaces`, `RecomputeAlbumSizeJob` and the statistics resource gain the type; one label in 25 locales; album size columns if they are per type.
- Pros: the figures say what is on disk; a library of live photos can be half video.
- Cons: totals rise after the upgrade, once the sizes are filled; a schema touch if album sizes are stored per type.

**Option B: left out.**
- Idea: the row exists, the figures ignore the type (as they ignore the placeholder).
- Spec impact: FR-137-11 rewritten; an exclusion in the statistics queries.
- Pros: figures unchanged; no label, no schema touch.
- Cons: the figures keep missing real disk use, now knowingly.

Owner selected A on 2026-12-21. Normative outcome: spec FR-137-11, DO-137-03 (`album_size_statistics.size_live`), UI-137-02.
