# Feature 141 – Fix Ghostbuster Orphans

| Field | Value |
|-------|-------|
| Status | Implemented |
| Last updated | 2026-12-26 |
| Owners | Siddo987 |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #141 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
`lychee:ghostbuster` walks every file of the active upload disk and treats a file as an orphan unless a `size_variants` row (any version) has it as `short_path`. With `--dryrun 0` it deletes files that are still in use: watermarked copies (`size_variants.short_path_watermarked`), album track files (`tracks.file_name`, user uploads under `tracks/`) and, on a local upload disk, face crops (`faces.crop_token`, stored as `faces/<2>/<2>/<token>.jpg`). Their rows stay and point to missing files. Found in the PR #4997 review and logged as a side finding of Feature 112 (plan, Intent Log 2026-11-23). The live video is a size variant since Feature 137 and is already covered. Layer: one artisan command.

## Goals
- A file in use (FR-141-01 … 03) survives `lychee:ghostbuster --dryrun 0` and is no longer listed by the dry run.
- A file nothing names is still removed.
- The per-file loop gets no slower on large installs.

## Non-Goals
- Dead-symlink and zombie handling: unchanged.
- Walking the local disk of an S3 install: unchanged (Feature 112).
- Files under `uploads/import/` (a server-import source folder, no row): still treated as orphans, as before.
- Schema changes (no index on `short_path_watermarked`).

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-141-01 | A file equal to `short_path_watermarked` of a size variant of any version is not an orphan. | Kept, not listed, not counted. | — | — | — | PR #4997 review, Feature 112 Intent Log 2026-11-23 |
| FR-141-02 | A file equal to `tracks.file_name` is not an orphan, whatever the track's disk (`UploadTrackToS3Job` keeps the name on S3). | As FR-141-01. | — | — | — | Same |
| FR-141-03 | A file at the crop path of a `faces.crop_token` (`faces/<first 2>/<next 2>/<token>.jpg`, as `FaceDetectionController` writes it) is not an orphan. | As FR-141-01. | — | — | — | Stored-path check for this feature |
| FR-141-04 | Any other file without a `short_path` row is removed as before (dry run: listed and counted). | Removed. | — | — | Unchanged output. | Existing behaviour |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-141-01 | No extra query per file: the paths of FR-141-01 … 03 are loaded once before the walk (three queries) and looked up by key. | `short_path_watermarked` has no index: an `orWhere` on it in the per-file query scans `size_variants` for every file (SQLite query plan `SCAN size_variants`, against `SEARCH … USING INDEX size_variants_short_path_index` today). | Code review, query plan. | — | Large installs |
| NFR-141-02 | Memory grows by one string per watermarked copy, track and face crop, the same order as the file list the command already holds. | Large installs. | Code review. | — | — |

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-141-01 | A watermarked copy and an orphan next to it: the copy stays, the orphan goes. |
| S-141-02 | A track file and an orphan next to it: the track stays, the orphan goes. |
| S-141-03 | A face crop and an orphan next to it: the crop stays, the orphan goes. |
| S-141-04 | Existing cases unchanged: orphaned photo files removed, zombie photos, files of older versions (S-134-21). |

## Test Strategy
- **Artisan commands:** `GhostbusterTest` gains `testKeepsWatermarkedCopies`, `testKeepsTrackFiles` and `testKeepsFaceCrops` (S-141-01 … 03), red before the fix. The four existing cases cover S-141-04.
- **Unit:** `SizeVariantVersionGuardTest` (Ghostbuster stays a reviewed all-version reader, ADR-134-01).

## Interface & Contract Catalogue

### CLI Commands / Flags
| ID | Command | Behaviour |
|----|---------|-----------|
| CLI-141-01 | php artisan lychee:ghostbuster | Same flags and output; files in use per FR-141-01 … 03 are neither listed nor removed. |

## Telemetry & Observability
No change.

## Documentation Deliverables
- Roadmap row 141.
- Knowledge map: no change (no new module or contract).

## Fixtures & Sample Data
None: the tests write small files on the `images` disk and use the shared Feature_v2 fixtures (`photo1`, `album1`).
