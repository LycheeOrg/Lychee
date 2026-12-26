# Feature Plan 141 – Fix Ghostbuster Orphans

_Linked specification:_ [spec.md](spec.md)  
_Status:_ Complete  
_Last updated:_ 2026-12-26

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
`lychee:ghostbuster --dryrun 0` removes only files nothing references: watermarked copies, album tracks and face crops stay (FR-141-01 … 03), real orphans still go (FR-141-04). `GhostbusterTest` red before the fix, green after; memory flat, and only a file without a `short_path` row gets one more query, by an index (NFR-141-01/02).

## Scope Alignment
- **In scope:** the orphan check in `Ghostbuster::handle()`, a private `isInUse()`, one index migration, four tests, roadmap row.
- **Out of scope:** see the spec's Non-Goals.

## Dependencies & Interfaces
- `App\Console\Commands\Ghostbuster`; `SizeVariant::allVersions()` (ADR-134-01, Ghostbuster is already in `SizeVariantVersionGuardTest::OPT_OUTS`); `App\Models\Track`; `App\Models\Face`.
- Writers of the paths: `Watermarker::do()`, `Album::storeTrackFile()` and `AlbumTracksController::storeTrackFile()` (`tracks/` on the local disk), `UploadTrackToS3Job` (same name on S3), `FaceDetectionController` (crop on the `images` disk).

## Assumptions & Risks
- **Assumptions:** face crops are always written to the `images` disk, so an S3 walk never meets them and their lookup is harmless there.
- **Risks / Mitigations:** the crop path layout now lives in one more place, as a pattern (`ForgetImageData::cropPath()`, `FaceController`, `DestroyDismissedFaces`, `FaceDetectionController` build it too); a layout change must update every copy (backlog below).
- **Decision (PR #5184 review):** the first version loaded every path in use before the walk; the maintainer pointed out that this list grows with the size variants (about 700 000 rows for 100 000 photos). Now each file without a `short_path` row gets one `exists()` query, and the three columns get an index (DO-141-01). The persistence change follows that review and the contributor's go-ahead.

## Implementation Drift Gate
2026-12-26, contributor self-review after T-141-01 … 03, all listed commands green.

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-141-01 | `isInUse()`: `short_path_watermarked` of `SizeVariant::allVersions()` | `testKeepsWatermarkedCopies` |
| FR-141-02 | `isInUse()`: `tracks.file_name` for a `tracks/` file | `testKeepsTrackFiles` |
| FR-141-03 | `isInUse()`: `faces.crop_token` for a file in the crop layout | `testKeepsFaceCrops` |
| FR-141-04 | orphan branch unchanged apart from `!$this->isInUse($filename)` | the orphans in each new test; `testRemoveOrphanedFiles` |
| NFR-141-01 | one `exists()` per file without a `short_path` row, nothing loaded up front | code review |
| NFR-141-02 | migration `2026_12_26_000001_add_orphan_lookup_indexes` | `testLookupColumnsAreIndexed`; SQLite query plans; up, rollback, up |

Findings: none.

## Increment Map
1. **I1 – Failing tests** (T-141-01). _Commands:_ `php artisan test --filter=GhostbusterTest`. _Exit:_ the three new cases red, the four existing green.
2. **I2 – Fix** (T-141-02). _Commands:_ `php artisan test --filter=GhostbusterTest`, `--filter=SizeVariantVersionGuardTest`, `vendor/bin/php-cs-fixer fix`, `make phpstan`. _Exit:_ all green.
3. **I3 – Docs** (T-141-03). Roadmap row, drift gate.
4. **I4 – Review: flat memory** (T-141-04, T-141-05). _Commands:_ as I2, plus `php artisan migrate`, `migrate:rollback --step=1`, `migrate` on the SQLite test database. _Exit:_ the index test red before the migration, then all green.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-141-01 | I1, I2 / T-141-01, T-141-02 | `testKeepsWatermarkedCopies` |
| S-141-02 | I1, I2 / T-141-01, T-141-02 | `testKeepsTrackFiles` |
| S-141-03 | I1, I2 / T-141-01, T-141-02 | `testKeepsFaceCrops` |
| S-141-04 | I2 / T-141-02 | existing `GhostbusterTest` cases |
| S-141-05 | I4 / T-141-04, T-141-05 | `testLookupColumnsAreIndexed`, migration up/down/up |

## Analysis Gate
2026-12-26, contributor self-review (maintainer review pending):
1. Specification completeness: **pass**. Goals, FR, NFR filled; no UI impact, no mock-up.
2. Open questions review: **pass**. None open, so no `open-questions.md`; no ADR (local fix inside one command, no contract or schema change).
3. Plan alignment: **pass**. Links and success criteria match the spec.
4. Tasks coverage: **pass**. FR-141-01 … 04 map to T-141-01/02; tests (T-141-01) precede code (T-141-02); kept-file and removed-orphan branches in each test.
5. Working-agreement compliance: **pass**. No dependency change; one private helper, one extra condition. ADR-134-01 reviewed (all-version read kept).
6. Tooling readiness: **pass**. Commands listed per increment.

Rerun 2026-12-26 after the PR #5184 review (memory), same reviewer: items 1, 3, 4 and 6 pass with the NFR, scenario and task updates above. Item 2: none open; no ADR, three plain indexes on columns that already exist. Item 5: the schema change follows the maintainer's review and the contributor's go-ahead; ADR-134-01 checked again (an index on one more column clashes with no unique or version rule).

## Exit Criteria
- All tasks `[x]`; `GhostbusterTest` and `SizeVariantVersionGuardTest` green; `php-cs-fixer` and `make phpstan` clean; roadmap updated.

## Intent Log
- 2026-12-26: fix of the Feature 112 side finding (PR #4997 review). Read `docs/Contribute.md`, the coding conventions, the templates, the analysis-gate checklist, Features 112, 114 and 137, `Ghostbuster`, `GhostbusterTest`, `SizeVariantVersionGuardTest`, the `tracks` migration, the track writers, `UploadTrackToS3Job`, `Watermarker`, the live-video migration, the face crop writers and `config/filesystems.php`. Every writer to the upload disks checked: size variants (the live video included since Feature 137), watermarked copies, tracks, face crops; the rotation backup in `PlacePhoto` is removed by its own pipeline. Query plans compared in SQLite. Tests in a throwaway `ghcr.io/lycheeorg/lychee` container (PHP 8.5): three new cases red (3 failed, 4 passed), then 7 passed.

- 2026-12-26: maintainer review on PR #5184 (`Ghostbuster.php`, `filesInUse()`): the loaded list can blow up memory on large galleries. Replaced by `isInUse()`, one `exists()` query per file without a `short_path` row, chosen by folder (`tracks/`, the crop layout, else the watermarked copies, which live in the size variant folders per `WatermarkGroupedWithRandomSuffixNamingStrategy`). Index migration on the three columns, after checking that none had one and that the Feature 134 indexes (unique `photo_id, type, version`) do not clash. Index test red (1 failed, 7 passed), then 8 passed; SQLite query plans read the new indexes; migration up, rollback, up.

## Follow-ups / Backlog
- One shared crop-path helper on `Face` for the five copies of the layout.
- `uploads/import/` files are listed as orphans (spec Non-Goals); decide whether the command should skip that folder.
