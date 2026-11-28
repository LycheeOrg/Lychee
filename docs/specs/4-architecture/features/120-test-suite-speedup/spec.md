# Feature 120 – Test Suite Speedup

| Field | Value |
|-------|-------|
| Status | Draft |
| Last updated | 2026-11-28 |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) (after Q-120-01..04) |
| Linked tasks | [tasks.md](tasks.md) (after Q-120-01..04) |
| Roadmap entry | #120 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview

The `Integrate` workflow takes 96 minutes on a master push (run 45723620995, 2026-11-25). Two things set that time. The Feature_v2 job runs its tests for 73 minutes. The SQLite Feature_v2 job also waits 19 minutes in the queue, because the workflow creates 27 PHP test jobs and they cannot all run at once (owner request 2026-11-28: "Tests feature v2 are taking more than 1.5 h to run. We need to consider a new strategy.").

Measurements (Appendix A) show that the database is not the bottleneck. Queries take 2–3% of the time under CI conditions. The time goes on PHP execution under Xdebug coverage, which multiplies fixture creation by 11. Each Feature_v2 test rebuilds its fixtures with 829 queries, and test lifecycle work is duplicated. This feature changes CI configuration and test infrastructure only (`.github/workflows/php_tests.yml`, `Makefile`, `tests/` base classes and traits). No application code, REST API or frontend changes.

## Goals

- G1: The Feature_v2 test step takes at most 30 minutes on every database job (baseline 73.3 minutes).
- G2: The `Integrate` workflow finishes a master push in at most 45 minutes (baseline 96 minutes).
- G3: Local scoped runs (`php artisan test --filter=…`, `make test_*`) lose the per-test overhead that does not depend on the test itself (duplicate lifecycle hooks, the walk over leftover upload directories, Xdebug `develop` mode).
- G4: Coverage and correctness stay as they are. The same tests run on SQLite, MariaDB and PostgreSQL against a real database, with nothing removed, skipped or mocked.

## Non-Goals

- N1: Mocking the database or adding a repository layer. The coding conventions forbid mocking the database in tests ([coding-conventions.md](../../../3-reference/coding-conventions.md), "No mocking"), and queries are 2–3% of the time under CI coverage (Appendix A.3).
- N2: Removing, skipping or merging tests, or dropping a database or suite from the matrix.
- N3: Splitting Feature_v2 into more CI jobs (sharding). Each extra job adds about 1.5 minutes of setup and makes the queue longer (Appendix A.1).
- N4: Re-splitting Unit and integration tests. They are already separate suites (`Unit` vs `Feature_v2`, `Feature_v3`, …), so another split would only regroup the same work.
- N5: Fixture changes in Feature_v3, Webshop, ImageProcessing, Precomputing and AssistedVision. They benefit from the CI-level changes only; fixture work beyond Feature_v2 goes to a follow-up.
- N6: Changing eager loading or queries in application models or jobs, even where the fixture reload queries (Appendix A.4) come from them.

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-120-01 | Coverage driver for the CI jobs that collect coverage: pending Q-120-01. | Pending Q-120-01. | Pending Q-120-01. | Pending Q-120-01. | PHPUnit coverage summary in the job log. | Owner request 2026-11-28; Appendix A.2. |
| FR-120-02 | Which CI jobs collect coverage and upload it to Codecov: pending Q-120-02. | Pending Q-120-02. | Pending Q-120-02. | Pending Q-120-02. | Codecov upload step per job. | Owner request 2026-11-28. |
| FR-120-03 | Each `setUp<Trait>()` and `tearDown<Trait>()` hook of the `RequiresEmpty*` traits runs exactly once per test. Laravel already calls these hooks for every trait a test uses (`InteractsWithTestCaseLifecycle::setUpTraits()`), so the explicit calls in the 23 files listed in Appendix B are removed. | The setup checks run once inside `parent::setUp()`, before the fixtures are created. The teardown hooks run once, after the transaction rollback, and delete only rows that a test committed. | A test that needs setup or teardown work beyond what the trait hooks do keeps that work in its own `setUp()`/`tearDown()` and does not call the trait hook. | A setup check that finds a non-empty table fails the test, as today. | None. | Appendix A.2 (cleanup runs twice per test). |
| FR-120-04 | The upload cleanup (`RequiresEmptyPhotos::cleanPublicFolders()`) leaves `public/uploads/` as it found it before the test. It deletes the files tests created, except `index.html` and `.gitignore`. It removes empty directories two or more levels below `public/uploads/` (the hash buckets), and never removes `public/uploads/` or its direct children. It calls `chmod(02775)` only on directories owned by the runner whose mode differs. | After any test, the upload tree contains only the top-level directories, their `index.html` and `.gitignore`, and whatever directories still hold files. | Directories and files not owned by the runner are left untouched, as today. | A directory that cannot be removed (not empty, not owned, race) stays in place and the test does not fail. | None. | Appendix A.2 (54,698 leftover directories locally, 0.48 s per walk). |
| FR-120-05 | The `Makefile` test targets run PHP with Xdebug off unless the caller sets `XDEBUG_MODE`. | `make test_v2` runs with `XDEBUG_MODE=off`. | `XDEBUG_MODE=debug make test_v2` keeps step debugging. | None. | None. | Appendix A.2 (`develop` mode costs 1.5×). |
| FR-120-06 | The PHP test matrix starts the longest suites first: `test-suite` becomes the first matrix key, ordered Feature_v2, Feature_v3, AssistedVision, ImageProcessing, Webshop, Unit, Precomputing, Install. GitHub creates matrix jobs in key order, so the long jobs are the first to get runners. | The three Feature_v2 jobs start without waiting in the queue. | The job names and the required check `1️⃣ PHP tests result` do not change. | None. | Job `created_at`/`started_at` in the run. | Appendix A.1 (SQLite Feature_v2 queued 19 minutes). |
| FR-120-07 | Feature_v2 fixture lifecycle (the "seeded database" question): pending Q-120-03. | Pending Q-120-03. | Pending Q-120-03. | Pending Q-120-03. | None. | Owner question 2026-11-28 ("should we consider running the tests on a seeded database?"). |
| FR-120-08 | Parallel test processes within one CI job: pending Q-120-04. | Pending Q-120-04. | Pending Q-120-04. | Pending Q-120-04. | None. | Appendix A.5. |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-120-01 | The "Apply tests Feature_v2" step takes at most 30 minutes on SQLite, MariaDB and PostgreSQL. | G1. | Step duration on the feature's pull-request run and on the next master run, recorded in the plan against the baseline of 73.3 minutes. | FR-120-01, FR-120-02, FR-120-07. | Owner request 2026-11-28; target proposed in this spec. |
| NFR-120-02 | The `Integrate` workflow takes at most 45 minutes from creation to completion on a master push. | G2. | Run `created_at` to `updated_at`, against the baseline of 96 minutes. | FR-120-01, FR-120-02, FR-120-06. | Owner request 2026-11-28; target proposed in this spec. |
| NFR-120-03 | No test is lost. Every suite runs on SQLite, MariaDB and PostgreSQL, and each suite's test count on the feature's pull request equals master's at the merge base. | G4, N2. | `OK (N tests, …)` line of each job. | None. | AGENTS.md "Tests are compulsory". |
| NFR-120-04 | Line coverage reported for Feature_v2 stays within 1 percentage point of the baseline of 49.09% (13,928 of 28,367 lines, SQLite job, run 45723620995). | G4. | PHPUnit coverage summary in the job log. | FR-120-01, FR-120-02. | Proposed in this spec. |
| NFR-120-05 | No new Composer or npm dependency. `brianium/paratest` is already in `composer.json`. A CI coverage-driver change is a CI dependency change and needs owner approval through Q-120-01. | AGENTS.md "Dependencies". | `composer.json` / `package.json` diff empty. | None. | AGENTS.md. |
| NFR-120-06 | Tests stay independent of each other: a scoped run of any single class gives the same result as when that class runs inside its whole suite. | G4. | CI green on all three databases, plus scoped local runs of the changed base classes and of a sample class per Feature_v2 directory. | FR-120-03, FR-120-07. | AGENTS.md "Testing". |

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-120-01 | A test extending `BaseApiWithDataTest` runs each `RequiresEmpty*` setup hook once and each teardown hook once (FR-120-03). |
| S-120-02 | A test that commits rows to a table guarded by a `RequiresEmpty*` trait leaves that table empty for the next test, because the teardown hook runs after the rollback (FR-120-03). |
| S-120-03 | A test that writes files under `public/uploads/<variant>/ab/cd/` leaves no file and no empty `ab/cd/` or `ab/` directory behind. `public/uploads/<variant>/index.html` stays (FR-120-04). |
| S-120-04 | Leftover empty hash directories from earlier runs are removed by the first cleanup (FR-120-04). |
| S-120-05 | A directory a test made read-only is restored to `02775` by the cleanup. A directory already at `02775` is not touched (FR-120-04). |
| S-120-06 | A file or directory not owned by the runner is left in place and the test passes (FR-120-04). |
| S-120-07 | `make test_v2` runs with Xdebug off. `XDEBUG_MODE=debug make test_v2` keeps Xdebug in debug mode (FR-120-05). |
| S-120-08 | The three Feature_v2 jobs are the first PHP test jobs created in a run (FR-120-06). |
| S-120-09 | Coverage collection and upload behave as decided in Q-120-01 and Q-120-02 (FR-120-01, FR-120-02). |
| S-120-10 | Fixture lifecycle behaves as decided in Q-120-03 (FR-120-07). |
| S-120-11 | Parallel processes behave as decided in Q-120-04 (FR-120-08). |

## Test Strategy

- **Test infrastructure (Unit):** new test classes go under `tests/Unit` (owner directive 2026-11-28: no new Feature_v2 test class).
  - A hook-count test uses a `RequiresEmpty*` trait and counts the calls of each hook per test (S-120-01). It must fail against the current explicit calls before FR-120-03 is applied.
  - A cleanup test builds a tree under `public/uploads/<variant>/` with files, empty hash directories and a read-only directory, runs `cleanPublicFolders()`, and checks what remains (S-120-03..06).
- **REST API (v2/v3), Artisan commands, Frontend:** no change. The existing suites are the regression net for FR-120-03 and FR-120-07, run in full on CI on all three databases (NFR-120-03, NFR-120-06).
- **CI configuration:** verified on the feature's pull-request run. Record job creation and start times, step durations, test counts and the coverage summary in the plan (S-120-08, S-120-09, NFR-120-01..04).
- **Local:** scoped runs of the changed base classes and of one class per Feature_v2 directory, with `XDEBUG_MODE=off`. A full suite runs on CI only (AGENTS.md "Testing").

## Interface & Contract Catalogue

### Domain Objects
None.

### API Routes / Services
None.

### CLI Commands / Flags
| ID | Command | Behaviour |
|----|---------|-----------|
| CLI-120-01 | `make test_unit`, `make test_v2`, `make test_v3`, `make test_*` | Run with `XDEBUG_MODE=off` unless `XDEBUG_MODE` is set by the caller (FR-120-05). |

### CI Configuration
| ID | File | Contract |
|----|------|----------|
| CI-120-01 | `.github/workflows/php_tests.yml` | Matrix key order and suite order (FR-120-06); coverage driver and coverage jobs (FR-120-01, FR-120-02). |
| CI-120-02 | `phpunit.ci.xml` | Coverage reports (`clover.xml`, text summary) for the jobs that collect coverage (FR-120-02). |

### Test Infrastructure
| ID | Path | Contract |
|----|------|----------|
| TI-120-01 | `tests/Traits/RequiresEmpty*.php` | Hooks named `setUp<Trait>()`/`tearDown<Trait>()` are called by Laravel only, never explicitly (FR-120-03). |
| TI-120-02 | `tests/Traits/RequiresEmptyPhotos.php` | `cleanPublicFolders()` behaviour (FR-120-04). |
| TI-120-03 | `tests/Feature_v2/Base/BaseApiWithDataTest.php` | Fixture lifecycle (FR-120-07, pending Q-120-03). |

### Telemetry Events
None. CI timings and the PHPUnit coverage summary are the measurements.

### Fixtures & Sample Data
| ID | Path | Purpose |
|----|------|---------|
| FX-120-01 | `tests/Feature_v2/Base/BaseApiWithDataTest.php` | The shared fixture set: 7 users, 2 user groups, 9 albums (one tag album), 9 photos with size variants, a tag, a palette, 4 access permissions, album statistics and the `owner_id` config. Lifecycle pending Q-120-03. |

### UI States
None.

## Telemetry & Observability

No application telemetry. The plan records, for the baseline and for each increment's pull-request run:
- job `created_at`, `started_at` and `completed_at`, and the "Apply tests" step duration;
- the `OK (N tests, …)` line and the coverage summary of each job;
- total runner-minutes of the PHP test jobs (baseline 675).

## Documentation Deliverables

- Roadmap row #120.
- Knowledge map: a test-infrastructure entry covering the base classes, the trait hooks Laravel calls automatically, and which CI jobs collect coverage.
- [coding-conventions.md](../../../3-reference/coding-conventions.md) "Testing Conventions":
  - never call `setUp<Trait>()`/`tearDown<Trait>()` explicitly;
  - run scoped tests with `XDEBUG_MODE=off` unless debugging.
- ADR-120-01 for the coverage strategy once Q-120-01 and Q-120-02 are resolved. ADR-120-02 for the fixture lifecycle if Q-120-03 changes it.

## Fixtures & Sample Data

No new sample files. FX-120-01 changes only if Q-120-03 decides so.

## Spec DSL

```
cli_commands:
  - id: CLI-120-01
    command: make test_*
    env: XDEBUG_MODE (default off)
ci_configuration:
  - id: CI-120-01
    path: .github/workflows/php_tests.yml
    matrix_key_order: [test-suite, php-version, sql-versions]
    suite_order: [Feature_v2, Feature_v3, AssistedVision, ImageProcessing, Webshop, Unit, Precomputing, Install]
    coverage_driver: pending Q-120-01
    coverage_jobs: pending Q-120-02
  - id: CI-120-02
    path: phpunit.ci.xml
test_infrastructure:
  - id: TI-120-01
    path: tests/Traits/RequiresEmpty*.php
    rule: hooks called by Laravel setUpTraits() only
  - id: TI-120-02
    path: tests/Traits/RequiresEmptyPhotos.php
    rule: delete files, prune empty directories at depth >= 2, chmod only on mode mismatch
  - id: TI-120-03
    path: tests/Feature_v2/Base/BaseApiWithDataTest.php
    fixture_lifecycle: pending Q-120-03
fixtures:
  - id: FX-120-01
    path: tests/Feature_v2/Base/BaseApiWithDataTest.php
targets:
  feature_v2_step_minutes_max: 30
  workflow_minutes_max: 45
  feature_v2_line_coverage_baseline: 49.09
  feature_v2_line_coverage_tolerance_pp: 1
```

## Appendix A – Baseline measurements (2026-11-28)

### A.1 CI (run 45723620995, master, 2026-11-25)

| Measure | Value |
|---------|-------|
| Workflow, creation to completion | 96 min |
| PHP test jobs per run | 27 (8 suites × 3 databases on PHP 8.5, plus Install × 3 on PHP 8.4) |
| Runner-minutes, PHP test jobs | 675 |
| Feature_v2 job duration | SQLite 74.9 min, PostgreSQL 73.8 min, MariaDB 67.3 min |
| Feature_v2 queue wait (created → started) | SQLite 19 min, MariaDB 17 min, PostgreSQL 3 min |
| Feature_v2 SQLite steps | Tests 73.3 min (PHPUnit `Time: 01:13:00`, 1,387 tests, 78,010 assertions); all setup steps together about 1.5 min |
| Feature_v2 SQLite coverage | Lines 49.09% (13,928/28,367), methods 46.16%, classes 36.79% |
| Other long jobs | Feature_v3 37–55 min, AssistedVision 37–43 min, ImageProcessing 26–38 min |

Every job collects coverage with Xdebug (`coverage: xdebug`, `XDEBUG_MODE=coverage`, `phpunit.ci.xml` with clover and text reports), and every job uploads to Codecov.

### A.2 Per-test phases (local probe, PHP 8.4.27, Xdebug 3.5.3, SQLite on NVMe ext4)

A throwaway probe class extending `BaseApiWithDataTest` with empty test bodies. Medians of 5–8 tests.

| Phase | Xdebug off | Xdebug `develop` (local default) | Xdebug coverage (as in CI) |
|-------|-----------|------------------------|----------------------------|
| Laravel app boot (`AbstractTestCase`) | 0.02 s | – | 0.14 s |
| `BaseApiWithDataTest::setUp()` (fixtures) | 0.21 s | 0.55 s | 2.35 s |
| One `cleanPublicFolders()` walk, local tree of 54,698 directories | 0.48 s | 0.64 s | 1.92 s |
| `RequiresEmpty*` database deletes, transaction rollback | ~0 s | – | ~0.15 s |

- `BaseApiWithDataTest::tearDown()` runs every `tearDownRequiresEmpty*` hook, and Laravel's `setUpTraits()` registers the same hooks again as before-destroy callbacks. The walk therefore runs twice per test.
- `cleanupHelper()` deletes files but never directories. It calls `chmod` on every directory the runner owns.
- Factories write no files, so in CI the tree stays small and the walk is mainly a local cost.
- The teardown hooks that Laravel registers run after the rollback, so their deletes run outside the transaction. On SQLite they cost about 0.07 s per test together, against about 0 s for the explicit copies inside the transaction.
- `MoveGrant` (90 tests) with Xdebug off: 124 s, minimum 1.27 s per test. 72 s of it was system time, consistent with the walk's `scandir`/`chmod` calls.
- Relaxing the SQLite pragmas (`journal_mode=MEMORY`, `synchronous=OFF`) changed nothing: rollback costs nothing.

### A.3 SQL share (`DB::listen` sum of `QueryExecuted::$time`, SQLite)

| Phase | Queries | Total, Xdebug off | SQL | Total, Xdebug coverage | SQL |
|-------|---------|-------------------|-----|------------------------|-----|
| Fixture `setUp()` | 829 | 0.227 s | 0.032 s | 2.330 s | 0.068 s (3%) |
| `GET Albums` | 69 | 0.031 s | 0.005 s | 0.452 s | 0.009 s (2%) |
| `GET Album::head` | 29 | 0.012 s | 0.002 s | 0.135 s | 0.003 s (3%) |
| `GET Album::photos` | 14 | 0.008 s | 0.001 s | 0.125 s | 0.002 s (1%) |

All tests run inside a transaction that is rolled back, so nothing is committed or synced to disk. This is why the three engines take the same time (owner remark 2026-11-28). The remaining 97% under coverage is PHP: Eloquent query building, hydration, events and JSON serialisation.

### A.4 Fixture queries (829 per test)

657 selects, 135 inserts, 37 updates. Most of the selects reload the same relations over and over, for example:

| Count | Query |
|-------|-------|
| 81 | `photos where id in (?)` |
| 80 | `user_groups` through `users_user_groups` |
| 70 | `statistics where album_id in (?)` |
| 61 | `access_permissions where base_album_id in (?)` |
| 34 | `base_albums where id in (?)` |

### A.5 Parallel processes

`brianium/paratest` ^7.25 is already in `composer.json`. Laravel's parallel testing gives each worker its own database, including for `DatabaseTransactions` (`TestDatabases::ensureSchemaIsUpToDate()`). All workers share `public/uploads/`, so one worker's cleanup would delete another worker's files. GitHub-hosted Linux runners for public repositories have 4 vCPUs.

## Appendix B – Explicit `RequiresEmpty*` hook calls (FR-120-03)

`tests/Feature_v2/Base/BaseApiWithDataTest.php`, `tests/Feature_v2/Diagnostics/WebAuthnCredentialsCheckTest.php`, `tests/Feature_v2/LandingFeaturedItem/LandingFeaturedItemCrudTest.php`, `tests/Feature_v2/LandingFeaturedItem/LandingFeaturedItemReorderTest.php`, `tests/Feature_v2/LandingLink/LandingLinkBuiltInProtectionTest.php`, `tests/Feature_v2/LandingLink/LandingLinkCrudTest.php`, `tests/Feature_v2/LandingLink/LandingLinkReorderTest.php`, `tests/Feature_v2/LandingPageResource/LandingFeaturedItemsManualTest.php`, `tests/Feature_v2/LandingPageResource/LandingPageContentTest.php`, `tests/Feature_v2/WebAuthnCredentialMigrationTest.php`, `tests/Feature_v2/WebAuthTest.php`, `tests/Feature_v2/Webhook/WebhookDestroyTest.php`, `tests/Feature_v2/Webhook/WebhookIndexTest.php`, `tests/Feature_v2/Webhook/WebhookPatchTest.php`, `tests/Feature_v2/Webhook/WebhookShowTest.php`, `tests/Feature_v2/Webhook/WebhookStoreTest.php`, `tests/Feature_v2/Webhook/WebhookUpdateTest.php`, `tests/Precomputing/Base/BasePrecomputingTest.php`, `tests/Unit/Http/Requests/Album/MoveAlbumsRequestTest.php`, `tests/Unit/Listeners/WebhookListenerTest.php`, `tests/Unit/Models/ColourTest.php`, `tests/Unit/Policies/AlbumQueryPolicyTest.php`, `tests/Unit/Repositories/AlbumRepositoryTest.php`.

## Appendix C – Investigation log

- 2026-11-28, owner: "how to speed up the tests? Tests feature v2 are taking more than 1.5 h to run." Follow-up questions in the same session: seeded database, splitting Unit and integration, mocking queries, repository refactoring. Answers in N1, N4, FR-120-07 (Q-120-03).
- Read `phpunit.xml`, `phpunit.ci.xml`, `CICD.yml`, `php_tests.yml`, `AbstractTestCase`, `BaseApiTest`, `BaseApiWithDataTest`, the `RequiresEmpty*` traits, and `InteractsWithTestCaseLifecycle::setUpTraits()`.
- Probe classes, kept outside the repository in the session scratchpad: per-phase timers, per-hook teardown timers, SQLite pragma variant, before-destroy callback timers, `DB::listen` SQL totals, and query grouping.
- CI data from `gh run view` / `gh api` for run 45723620995 (job and step times, PHPUnit summary, coverage summary).
