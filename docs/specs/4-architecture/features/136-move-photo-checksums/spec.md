# Feature 136 – Photo Checksums on the Original

| Field | Value |
|-------|-------|
| Status | Implemented 2026-12-21 after the owner's go; FR-136-08 changed 2026-12-23 (Q-136-04 D: no hash in the photo responses), implemented the same day. Left: T-136-02, `down()` of the migration not run on the development database |
| Last updated | 2026-12-23 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #136 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview
A photo's two file hashes live in two places since Feature 134: `photos.checksum` and `photos.original_checksum` for the current version, `photo_version_checksums` for older versions, and each switch of version copies the pair from one to the other ([Feature 134](../134-photo-versioning/spec.md) DO-134-09, Q-134-25 C). This feature moves the pair of every version into `photo_version_checksums`, keyed by the version's original size variant, and drops the two columns from `photos`.

Clarifications Q-136-01 (B), Q-136-02 (B) and Q-136-03 (B) are resolved (owner 2026-12-21), Q-136-04 (D) on 2026-12-23; their history is in [open-questions.md](open-questions.md). The decision that every file of a photo is a size variant with its hashes in one table is [ADR-137-01](../../../6-decisions/ADR-137-01-photo-files-are-size-variants.md).

Layers: one migration (copy, drop two columns and their indexes); `Photo`, `SizeVariant`, `PhotoVersionChecksum`; the create and version pipelines, `Rotate`, `ResizeOriginal`, `EmbedMetadataJob`, `RestoreVersion`, `PromoteVersion`, `VersionChecksums`; `FindDuplicate` and `DuplicateFinder`; `PhotoResource`, the V3 photo details, the duplicates resource; `PhotoFactory`; in v8, `adaptPhotoTile.ts` and the generated types. No visible UI change.

## Owner requirements (2026-12-21)

- R2: a RAW variant has a row too, with the RAW file's own hash, read by duplicate detection (Q-136-01 B).
- R3: a RAW already in the library is recognised before it is converted (Q-136-03 B).
- R1: the checksums are no longer both on `photos` and in `photo_version_checksums`: all of them are in `photo_version_checksums`, attached to the original/raw size variant.

## Goals
- G1: one place for the pair of hashes of a file, whatever the rank of its version.
- G2: a new version and a restore copy no hash.
- G3: duplicate detection, the duplicate finder, rotation and resize behave as before for the user. The API loses the hashes of a photo, which nothing read (FR-136-08).

## Non-Goals
- N1: `photos.live_photo_checksum` stays on `photos` in this feature: the live video becomes a size variant, and its hash a row of this table, in [Feature 137](../137-live-video-size-variant/spec.md).
- N2: no rename of the table or of its columns (Q-134-25 outcome).
- N3: no hash for the other size variants (thumbs, medium, placeholder).
- N4: RAW variants stored before this feature are not hashed (no backfill command); they get a row when uploaded again as a version.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-136-01 | Storage. `photo_version_checksums` holds one row per `ORIGINAL` size variant attached to a photo, of every version (current `0`, older ≥ 1, pending `-1`): `checksum` (file as stored) and `original_checksum` (file as received; for a convertible RAW upload, the converted JPEG, as before). A `RAW` size variant created from now on has a row too, both columns the hash of the RAW file as uploaded (Q-136-01 B). `photos.checksum`, `photos.original_checksum` and their indexes are gone. | — | — | — | — | R1 |
| FR-136-02 | Migration. `up()` writes, for every photo, its pair under its current original (rows of older versions stay as they are), then drops the two columns and their indexes. `down()` adds the columns back, fills them from the current original's row, deletes the rows of current originals and restores the indexes. Run on the development database, no migration test (owner convention). | — | — | — | — | R1 |
| FR-136-03 | New photo. The pipeline writes the row when the original size variant is created (`original_checksum` hashed from the upload before it is placed, `checksum` from the stored file), and the RAW variant's row when that variant is created. The pipe `SetChecksum` is removed: the stored hash is already in the pipeline state. | — | — | A failed upload deletes the photo, its variants and, by cascade, the row. | Span `photo.set_checksum` removed. | G3 |
| FR-136-04 | New version and restore. The pending original, and the pending RAW if the upload brings one, get their row when created. The switch (new version, FR-134-05; make current, FR-134-16) moves no hash: `VersionChecksums::keepCurrent()`, `kept()` and `forget()` are removed. A version restored without a row (made before Feature 134's Q-134-24) gets both hashes from its file, as today. | — | — | — | — | G2 |
| FR-136-05 | Writers. `Rotate` (the photo and the photos sharing its stored hash), `ResizeOriginal` (with `auto_resize_original_update_checksum`; compared under lock, FR-126-15) and `EmbedMetadataJob` write the current original's row. `Rotate` recreates the original's row: the new row takes the new `checksum` and keeps the old `original_checksum`. | — | — | — | — | G3 |
| FR-136-06 | Duplicate detection (`FindDuplicate`). An upload is a duplicate of a photo when its hash equals `photos.live_photo_checksum`, or a hash in a row of any version (≥ 0) of that photo, original or RAW; the upload is compared by its own hash and, for a convertible RAW, by the hash of the RAW file as well as of its conversion. Current rows are tried first; a match on a version ≥ 1 only is an older-version match (N6 of Feature 134). Pending rows (`-1`) match nothing. Order for a convertible RAW (Q-136-03 B): `DetectAndStoreRaw` hashes the RAW file and looks it up before converting; on a match the duplicate is set, no conversion runs and no JPEG is written, and `FindDuplicate` keeps that result. Without a match the RAW is converted and the conversion's hash is compared as for any upload. One exception: an import asking for `--resync_metadata` converts first, as before, because a resync reads the metadata of the converted file. A detached sold original matches nothing. | — | — | — | — | G3 |
| FR-136-07 | Duplicate finder. Groups, sorts and returns the stored hash of the current original. | — | — | — | — | G3 |
| FR-136-08 | API (Q-136-04 D). No photo response carries a hash: `PhotoResource` has no `checksum` and no `original_checksum`, the V3 details (`PhotoDetailResource`) no `checksums` and no `original_checksums`; neither frontend read them, and the two map endpoints, which load only the small variants, could not fill them. The duplicates `checksum` (the duplicate finder shows it) keeps its name and its `string` type, filled from the current original's row; `''` while the photo has no original row, which happens only during an upload or a rotation (Q-136-02). On the model, `Photo::$checksum` and `$original_checksum` are read-only derived attributes, for the server. | — | — | — | — | G3, Q-136-04 |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-136-01 | The rows of the originals come with `size_variants`: one extra query per load of the relation, never one per photo. The server's readers (the model attributes, rotation, resize, restore) find them there; no listing returns them any more (FR-136-08). | Hot path (NFR-134-03). | Query count in a listing test. | `Photo`, `CurrentVersionScope`. | — |

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-136-01 | Upload: the photo's original has a row with both hashes; `photos` has no such column. |
| S-136-02 | The same file uploaded again is a duplicate (as received and as stored). |
| S-136-03 | New version: the new original has its row, the replaced one keeps its own, unchanged. |
| S-136-04 | Make version `k` current: no row is written or deleted; the photo reads version `k`'s pair. |
| S-136-05 | Rotate: `checksum` changes, `original_checksum` stays; photos sharing the stored hash follow. |
| S-136-06 | Resize with checksum update: `checksum` changes on the row, `original_checksum` stays. |
| S-136-07 | Metadata embed with checksum update: both hashes are the rewritten file's. |
| S-136-08 | Photo delete: rows go with the originals; a sold original detached keeps its row and matches nothing. |
| S-136-09 | Duplicate finder lists two photos with the same stored hash. |
| S-136-11 | A convertible RAW upload: the RAW variant has a row with the RAW file's hash; the same RAW uploaded again is a duplicate even when its conversion differs. |
| S-136-12 | A RAW already in the library, uploaded again: a duplicate, and the converter is not called. With `--resync_metadata` it is converted, as before. |
| S-136-10 | An album listing of N photos loads the rows with a constant number of queries. |
| S-136-13 | A photo response (`PhotoResource`, V3 details) has no hash field; the duplicate finder still lists the stored hash. |

## Test Strategy
- **Models / Actions:** `PhotoVersionChecksumsTest` rewritten for S-136-01 … 08; `ResizeOriginalTest`, `EmbedMetadataJobTest`, `Photo360RotateTest` assert on the row.
- **REST API (v2/v3):** `PhotoDetailsV3Test` (no hash field in the details and in a v2 photo, S-136-13), `SearchV3ParityTest`, `DuplicateFinderTest`, a listing query-count test (S-136-10).
- **Frontend:** `adaptPhotoTile.test.ts` (the photo built from the tiers has no hash field).
- **Docs/Contracts:** `PhotoResource` and `PhotoDetailResource` lose the fields in the generated TypeScript types.
