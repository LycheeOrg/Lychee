# Feature Plan 141 – Fix Ghostbuster Orphans

_Linked specification:_ [spec.md](spec.md)  
_Status:_ Complete  
_Last updated:_ 2026-12-26

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
`lychee:ghostbuster --dryrun 0` removes only files nothing references: watermarked copies, album tracks and face crops stay (FR-141-01 … 03), real orphans still go (FR-141-04). `GhostbusterTest` red before the fix, green after; no extra query per file (NFR-141-01).

## Scope Alignment
- **In scope:** the orphan check in `Ghostbuster::handle()`, a private `filesInUse()`, three tests, roadmap row.
- **Out of scope:** see the spec's Non-Goals.

## Dependencies & Interfaces
- `App\Console\Commands\Ghostbuster`; `SizeVariant::allVersions()` (ADR-134-01, Ghostbuster is already in `SizeVariantVersionGuardTest::OPT_OUTS`); `App\Models\Track`; `App\Models\Face`.
- Writers of the paths: `Watermarker::do()`, `Album::storeTrackFile()` and `AlbumTracksController::storeTrackFile()` (`tracks/` on the local disk), `UploadTrackToS3Job` (same name on S3), `FaceDetectionController` (crop on the `images` disk).

## Assumptions & Risks
- **Assumptions:** face crops are always written to the `images` disk, so an S3 walk never meets them and their lookup is harmless there.
- **Risks / Mitigations:** the crop path layout now lives in one more place (`ForgetImageData::cropPath()`, `FaceController`, `DestroyDismissedFaces`, `FaceDetectionController` have it too); a layout change must update every copy (backlog below). Decision: one load before the walk instead of an `orWhere` in the per-file query, because `short_path_watermarked` has no index (NFR-141-01).

## Implementation Drift Gate
2026-12-26, contributor self-review after T-141-01 … 03, all listed commands green.

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-141-01 | `filesInUse()`: `short_path_watermarked` of `SizeVariant::allVersions()` | `testKeepsWatermarkedCopies` |
| FR-141-02 | `filesInUse()`: `tracks.file_name` | `testKeepsTrackFiles` |
| FR-141-03 | `filesInUse()`: crop path of `faces.crop_token` | `testKeepsFaceCrops` |
| FR-141-04 | orphan branch unchanged apart from `!isset($in_use[$filename])` | the orphan in each new test; `testRemoveOrphanedFiles` |
| NFR-141-01/02 | three queries before the loop, `isset()` per file | code review; SQLite `EXPLAIN QUERY PLAN` |

Findings: none.

## Increment Map
1. **I1 – Failing tests** (T-141-01). _Commands:_ `php artisan test --filter=GhostbusterTest`. _Exit:_ the three new cases red, the four existing green.
2. **I2 – Fix** (T-141-02). _Commands:_ `php artisan test --filter=GhostbusterTest`, `--filter=SizeVariantVersionGuardTest`, `vendor/bin/php-cs-fixer fix`, `make phpstan`. _Exit:_ all green.
3. **I3 – Docs** (T-141-03). Roadmap row, drift gate.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-141-01 | I1, I2 / T-141-01, T-141-02 | `testKeepsWatermarkedCopies` |
| S-141-02 | I1, I2 / T-141-01, T-141-02 | `testKeepsTrackFiles` |
| S-141-03 | I1, I2 / T-141-01, T-141-02 | `testKeepsFaceCrops` |
| S-141-04 | I2 / T-141-02 | existing `GhostbusterTest` cases |

## Analysis Gate
2026-12-26, contributor self-review (maintainer review pending):
1. Specification completeness: **pass**. Goals, FR, NFR filled; no UI impact, no mock-up.
2. Open questions review: **pass**. None open, so no `open-questions.md`; no ADR (local fix inside one command, no contract or schema change).
3. Plan alignment: **pass**. Links and success criteria match the spec.
4. Tasks coverage: **pass**. FR-141-01 … 04 map to T-141-01/02; tests (T-141-01) precede code (T-141-02); kept-file and removed-orphan branches in each test.
5. Working-agreement compliance: **pass**. No dependency change; one private helper, one extra condition. ADR-134-01 reviewed (all-version read kept).
6. Tooling readiness: **pass**. Commands listed per increment.

## Exit Criteria
- All tasks `[x]`; `GhostbusterTest` and `SizeVariantVersionGuardTest` green; `php-cs-fixer` and `make phpstan` clean; roadmap updated.

## Intent Log
- 2026-12-26: fix of the Feature 112 side finding (PR #4997 review). Read `docs/Contribute.md`, the coding conventions, the templates, the analysis-gate checklist, Features 112, 114 and 137, `Ghostbuster`, `GhostbusterTest`, `SizeVariantVersionGuardTest`, the `tracks` migration, the track writers, `UploadTrackToS3Job`, `Watermarker`, the live-video migration, the face crop writers and `config/filesystems.php`. Every writer to the upload disks checked: size variants (the live video included since Feature 137), watermarked copies, tracks, face crops; the rotation backup in `PlacePhoto` is removed by its own pipeline. Query plans compared in SQLite. Tests in a throwaway `ghcr.io/lycheeorg/lychee` container (PHP 8.5): three new cases red (3 failed, 4 passed), then 7 passed.

## Follow-ups / Backlog
- One shared crop-path helper on `Face` for the five copies of the layout.
- `uploads/import/` files are listed as orphans (spec Non-Goals); decide whether the command should skip that folder.
