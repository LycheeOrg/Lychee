# Feature 141 Tasks – Fix Ghostbuster Orphans

_Status: Complete_  
_Last updated: 2026-12-26_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist
- [x] T-141-01 – Failing tests for files in use (FR-141-01, FR-141-02, FR-141-03, FR-141-04, S-141-01, S-141-02, S-141-03).  
  _Intent:_ `GhostbusterTest`: `testKeepsWatermarkedCopies`, `testKeepsTrackFiles`, `testKeepsFaceCrops`, each with an orphan next to the file in use.  
  _Verification commands:_  
  - `php artisan test --filter=GhostbusterTest` (3 failed, 4 passed before T-141-02)

- [x] T-141-02 – Keep files in use (FR-141-01, FR-141-02, FR-141-03, FR-141-04, NFR-141-01, NFR-141-02, S-141-01, S-141-02, S-141-03, S-141-04).  
  _Intent:_ `Ghostbuster::filesInUse()` loads the watermarked paths (all versions), track names and crop paths once; the orphan branch skips a file found there.  
  _Verification commands:_  
  - `php artisan test --filter=GhostbusterTest`  
  - `php artisan test --filter=SizeVariantVersionGuardTest`  
  - `vendor/bin/php-cs-fixer fix`  
  - `make phpstan`

- [x] T-141-03 – Docs and drift gate.  
  _Intent:_ roadmap row, drift gate in the plan.  
  _Verification commands:_ —

- [x] T-141-04 – Failing index test, face-layout orphan (NFR-141-02, S-141-03, S-141-05).  
  _Intent:_ `testLookupColumnsAreIndexed`; `testKeepsFaceCrops` also writes a file in the crop layout without a face row.  
  _Verification commands:_  
  - `php artisan test --filter=GhostbusterTest` (1 failed, 7 passed before T-141-05)

- [x] T-141-05 – Per-file indexed lookups (FR-141-01, FR-141-02, FR-141-03, NFR-141-01, NFR-141-02, S-141-01, S-141-02, S-141-03, S-141-05).  
  _Intent:_ `filesInUse()` replaced by `isInUse()` (one `exists()` query for a file without a `short_path` row); index migration (DO-141-01).  
  _Verification commands:_  
  - `php artisan test --filter=GhostbusterTest`  
  - `php artisan test --filter=SizeVariantVersionGuardTest`  
  - `php artisan migrate`, `php artisan migrate:rollback --step=1`, `php artisan migrate` (SQLite test database)  
  - `vendor/bin/php-cs-fixer fix`  
  - `make phpstan`

## Notes / TODOs
- None.
