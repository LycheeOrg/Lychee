# Feature 120 – Test Suite Speedup

| Field | Value |
|-------|-------|
| Status | In Progress |
| Last updated | 2026-11-29 (Q-120-01..06 resolved) |
| Owners | ildyria |
| Linked plan | [plan.md](plan.md) |
| Linked tasks | [tasks.md](tasks.md) |
| Roadmap entry | #120 |

> Guardrail: This specification is the single normative source of truth for the feature. Track high- and medium-impact questions in the feature's [open-questions.md](open-questions.md), encode resolved answers directly in the Requirements/NFR/Behaviour/UI/Telemetry sections below (no per-feature `## Clarifications` sections), and use ADRs under `docs/specs/6-decisions/` for architecturally significant clarifications (referencing their IDs from the relevant spec sections).

## Overview

The `Integrate` workflow takes 96 minutes on a master push (run 45723620995, 2026-11-25). Two things set that time. The Feature_v2 job runs its tests for 73 minutes. The SQLite Feature_v2 job also waits 19 minutes in the queue, because the workflow creates 27 PHP test jobs and they cannot all run at once (owner request 2026-11-28: "Tests feature v2 are taking more than 1.5 h to run. We need to consider a new strategy.").

Measurements (Appendix A) show that the database is not the bottleneck. Queries take 2–3% of the time under CI conditions. The time goes on PHP execution under Xdebug coverage, which multiplies fixture creation by 11. Each Feature_v2 test also rebuilds its fixtures with 829 queries, and some test lifecycle work is done twice.

The owner decided on 2026-11-29 (ADR-120-01, ADR-120-02):
- coverage moves to PCOV and is collected on the SQLite jobs only;
- the Feature_v2 fixtures are built once per PHPUnit process and shared by every test, each test still rolled back;
- parallel test processes are deferred.

This feature changes CI configuration and test infrastructure: `.github/workflows/`, `Makefile`, and the base classes, traits and PHPUnit extension under `tests/`. The only application change is one line: a stray `DB::commit()` the shared fixtures exposed (FR-120-14, Q-120-06). No REST API, behaviour or frontend change.

## Goals

- G1: The Feature_v2 test step takes at most 30 minutes on every database job (baseline 73.3 minutes).
- G2: The `Integrate` workflow finishes a master push in at most 45 minutes (baseline 96 minutes).
- G3: Local scoped runs (`php artisan test --filter=…`, `make test_*`) drop the per-test overhead that does not depend on the test itself:
  - fixtures rebuilt for every test;
  - duplicate lifecycle hooks;
  - the walk over leftover upload directories;
  - Xdebug `develop` mode.
- G4: Coverage and correctness stay as they are. The same tests run on SQLite, MariaDB and PostgreSQL against a real database, with nothing removed, skipped or mocked.

## Non-Goals

- N1: Mocking the database or adding a repository layer. The coding conventions forbid mocking the database in tests ([coding-conventions.md](../../../3-reference/coding-conventions.md), "No mocking"), and queries are 2–3% of the time under CI coverage (Appendix A.3).
- N2: Removing, skipping or merging tests, or dropping a database or suite from the matrix.
- N3: Splitting Feature_v2 into more CI jobs (sharding). Each extra job adds about 1.5 minutes of setup and makes the queue longer (Appendix A.1).
- N4: Re-splitting Unit and integration tests. They are already separate suites (`Unit` vs `Feature_v2`, `Feature_v3`, …), so another split would only regroup the same work.
- N5: Changing the content of any fixture set. FX-120-01 keeps its rows. Precomputing keeps its own base and per-test fixtures. Feature_v3's base extends the Feature_v2 base, and so do ImageProcessing, Webshop, AssistedVision and 6 Unit classes, so they all get the shared lifecycle of FR-120-07 (Q-120-05 A).
- N6: Changing eager loading or queries in application models or jobs, even where the fixture reload queries (Appendix A.4) come from them. The one exception is FR-120-14.
- N7: Parallel test processes (paratest, `--parallel`), deferred to the backlog (Q-120-04 A). Owner, 2026-11-29: "not yet: we are using the same database, this would possibly create inter dependencies."

## Functional Requirements

| ID | Requirement | Success path | Validation path | Failure path | Telemetry & traces | Source |
|----|-------------|--------------|-----------------|--------------|--------------------|--------|
| FR-120-01 | Jobs that collect coverage use PCOV: `coverage: pcov` with `ini-values: pcov.directory=app`, no `XDEBUG_MODE=coverage` on the test step, and Xdebug not loaded. This covers the PHP test jobs and the `lang` job. | PHPUnit uses PCOV and writes `clover.xml` and the text summary as today. | None (configuration). | On a job that collects coverage, a missing or empty `clover.xml` after the test step fails the job, so a missing driver cannot pass unnoticed. | PHPUnit coverage summary in the job log. | Q-120-01 A, ADR-120-01. |
| FR-120-02 | Only the SQLite jobs collect coverage and upload it to Codecov. MariaDB and PostgreSQL jobs use `coverage: none`, run PHPUnit with `--no-coverage`, and skip the Codecov step. `codecov.yml` waits for 9 uploads instead of 27 (`codecov.notify.after_n_builds`): one per SQLite job, 8 suites on PHP 8.5 plus Install on PHP 8.4. | Every suite uploads coverage once, from its SQLite job (Install twice: PHP 8.4 and 8.5). Codecov reports once the 9th upload arrives. MariaDB and PostgreSQL jobs still run every test. | `after_n_builds` equals the number of matrix jobs that run the Codecov step. A higher value means Codecov never reports; a lower one means it reports on partial coverage. | See FR-120-01. | Codecov step present on SQLite jobs only. | Q-120-02 A, ADR-120-01; owner reminder 2026-11-29 (`codecov.yml`). |
| FR-120-03 | Each `setUp<Trait>()` and `tearDown<Trait>()` hook of the `RequiresEmpty*` traits runs exactly once per test. Laravel already calls these hooks for every trait a test uses (`InteractsWithTestCaseLifecycle::setUpTraits()`), so the explicit calls in the 23 files listed in Appendix B are removed. | The setup checks run once inside `parent::setUp()`. The teardown hooks run once, after the transaction rollback, and delete only rows that a test committed. | A test that needs setup or teardown work beyond what the trait hooks do keeps that work in its own `setUp()`/`tearDown()` and does not call the trait hook. | A setup check that finds a non-empty table fails the test, as today. | None. | Appendix A.2 (cleanup runs twice per test). |
| FR-120-04 | The upload cleanup (`RequiresEmptyPhotos::cleanPublicFolders()`) leaves `public/uploads/` as it found it before the test. It deletes the files tests created, except `index.html` and `.gitignore`. It removes empty directories two or more levels below `public/uploads/` (the hash buckets), and never removes `public/uploads/` or its direct children. It calls `chmod(02775)` only on directories owned by the runner whose permission bits differ from `0775`. The setgid bit is not compared: the system clears it when the runner is not in the directory's group (here `www-data`), so comparing it would `chmod` every directory every time. | After any test, the upload tree contains only the top-level directories, their `index.html` and `.gitignore`, and whatever directories still hold files. | Directories and files not owned by the runner are left untouched, as today. | A directory that cannot be removed (not empty, not owned, race) stays in place and the test does not fail. | None. | Appendix A.2 (54,698 leftover directories locally, 0.48 s per walk). |
| FR-120-05 | The `Makefile` test targets run PHP with Xdebug off unless the caller sets `XDEBUG_MODE`. | `make test_v2` runs with `XDEBUG_MODE=off`. | `XDEBUG_MODE=debug make test_v2` keeps step debugging. | None. | None. | Appendix A.2 (`develop` mode costs 1.5×). |
| FR-120-06 | The PHP test matrix starts the longest suites first. `test-suite` becomes the first matrix key, ordered Feature_v2, Feature_v3, AssistedVision, ImageProcessing, Webshop, Unit, Precomputing, Install. GitHub creates matrix jobs in key order, so the long jobs are the first to get runners. | The three Feature_v2 jobs start without waiting in the queue. | The job names and the required check `1️⃣ PHP tests result` do not change. | None. | Job `created_at`/`started_at` in the run. | Appendix A.1 (SQLite Feature_v2 queued 19 minutes). |
| FR-120-07 | Shared fixtures. `Tests\Feature_v2\Base\BaseApiWithDataTest` builds the fixture set FX-120-01 at most once per PHPUnit process, and commits it. Every subclass shares it, whatever its suite (Feature_v2, Feature_v3, ImageProcessing, Webshop, AssistedVision, Unit), except opted-out classes (FR-120-12). The build happens when the first test of a sharing class starts, before that test's transaction. The build first empties the guarded tables (Appendix D). It runs on the real clock: any `Carbon::setTestNow()` value is cleared during the build and restored afterwards. Every test still runs inside its own transaction, rolled back afterwards. The per-test checks and cleanup of tables outside the fixture set (`jobs_history`, orders, purchasables, renamer rules, live metrics, WebAuthn credentials) and the upload cleanup (FR-120-04) still run for every test. | Later sharing tests start without a single fixture query. The holder keeps one fixture set at a time, keyed by the class that declares the builder: fixtures from another builder are never reused, and a different key triggers a build. | None. | If the build throws, that test fails with the build's exception and the guarded tables are emptied. The next sharing test tries again. | Build count in the summary line (FR-120-13). | Q-120-03 C, Q-120-05 A, ADR-120-02. |
| FR-120-08 | Each CI job runs its suite in one PHPUnit process (`vendor/bin/phpunit`, never `--parallel`). The shared fixtures (FR-120-07) live in the job's single database. | None. | None. | None. | None. | Q-120-04 A, N7. |
| FR-120-09 | Fresh instances. Each test's fixture properties (`$this->admin`, `$this->album1`, …) are new instances restored from a snapshot taken right after the build (`serialize()`/`unserialize()`), with the relations loaded at build time. No instance is shared between tests, and restoring them runs no query. | In-memory changes in one test are invisible in the next. | None. | None. | None. | Q-120-03 C; spike 2026-11-29 (0.4 ms, 0 queries, independent copies, relations kept). |
| FR-120-10 | Integrity check. Before each sharing test, outside its transaction, a signature of the guarded tables is compared with the signature taken after the build. The signature is the row count per table, plus the highest `id` and the highest `updated_at` where the table has those columns. The highest `id` catches a committed replacement that keeps the count in a table without `updated_at` (CI run 46302962071: `photos_tags`). | Equal: the test runs on the shared fixtures. | None. | Different (a previous test's writes were committed, for example by an implicit commit on MariaDB): the fixtures are rebuilt (FR-120-07), and one STDERR line names the previous test and the changed tables. The test then runs normally. | STDERR notice; rebuild count in the summary line. | Q-120-03 C (mitigates "one test that leaks committed state breaks every later class"), ADR-120-02. |
| FR-120-11 | Release. Before each test of a class that does not share the fixtures (any suite, including opted-out classes), outside its transaction, shared fixtures that are present are removed. The guarded tables are emptied and committed, and `owner_id` goes back to its value from before the build. | `RequiresEmpty*` checks and exact row counts behave as today. The next sharing test rebuilds. | None. | None. | Build count in the summary line. | Q-120-03 C, ADR-120-02. |
| FR-120-12 | Opt-out. A class extending `BaseApiWithDataTest` can declare that it does not share. The first such class is `WebAuthnCredentialMigrationTest`: its migrations change the schema, which commits the open transaction on MariaDB. An opted-out class builds FX-120-01 for each test inside the transaction and checks and cleans the guarded tables, as today. | Same results as before this feature. | None. | None. | None. | Q-120-03 C. |
| FR-120-13 | Process boundaries. When the suite loads (`LoadedSubscriber`), the guarded tables are emptied, so fixtures committed by an interrupted run (Ctrl-C, fatal error) never reach the next run. An `owner_id` left pointing to a user that no longer exists goes back to the migration default `0`. When the PHPUnit run finishes, shared fixtures that are present are removed, and, in a run that built them, one line reports the number of builds and rebuilds. | The test database holds no fixture rows after a run. | None. | If removal fails at the end, the next run's suite load removes them. | Summary line `Shared fixtures: <n> builds, <m> after changes`. | ADR-120-02. |
| FR-120-14 | `PhotoController::tags()` (`PATCH /api/v2/Photo::tags`) no longer calls `DB::commit()` inside its `DB::transaction()` closure. `DB::transaction()` commits by itself, and `PhotoTagsChanged` is dispatched after it as before. The stray call committed the caller's transaction: in a test, the test's own, leaking its rows into the shared fixtures. | The response and the stored tags are unchanged, and a caller's open transaction stays open. | None. | An exception inside the closure rolls the transaction back, as `DB::transaction()` does. | None. | Q-120-06 A; CI run 46302962071 (Appendix A.8). |

## Non-Functional Requirements

| ID | Requirement | Driver | Measurement | Dependencies | Source |
|----|-------------|--------|-------------|--------------|--------|
| NFR-120-01 | The "Apply tests Feature_v2" step takes at most 30 minutes on SQLite, MariaDB and PostgreSQL. | G1. | Step duration on the feature's pull-request run and on the next master run, recorded in the plan against the 73.3-minute baseline. | FR-120-01, FR-120-02, FR-120-07. | Owner request 2026-11-28; target proposed in this spec. |
| NFR-120-02 | The `Integrate` workflow takes at most 45 minutes from creation to completion on a master push. | G2. | Run `created_at` to `updated_at`, against the 96-minute baseline. | FR-120-01, FR-120-02, FR-120-06. | Owner request 2026-11-28; target proposed in this spec. |
| NFR-120-03 | No test is lost. Every suite runs on SQLite, MariaDB and PostgreSQL, and each suite's test count on the feature's pull request equals master's at the merge base. | G4, N2. | The `OK (N tests, …)` line of each job. | None. | AGENTS.md "Tests are compulsory". |
| NFR-120-04 | Line coverage reported for Feature_v2 stays within 1 percentage point of the baseline: 49.09%, 13,928 of 28,367 lines, SQLite job of run 45723620995. | G4. | PHPUnit coverage summary in the job log. | FR-120-01, FR-120-02. | Proposed in this spec. |
| NFR-120-05 | No new Composer or npm dependency. PCOV is a CI-installed PHP extension, approved by the owner through Q-120-01 A. | AGENTS.md "Dependencies". | `composer.json` and `package.json` diffs are empty. | None. | Q-120-01 A. |
| NFR-120-06 | Tests stay independent of each other. A scoped run of any single class gives the same result as when that class runs inside its whole suite, and a run mixing sharing and non-sharing classes gives the same result as each class run alone. | G4. | CI green on all three databases, plus the scoped and mixed local runs listed in the plan. | FR-120-03, FR-120-07, FR-120-10, FR-120-11. | AGENTS.md "Testing". |
| NFR-120-07 | A Feature_v2 run builds the shared fixtures at most 10 times. Expected: 1, plus 1 after each run of non-sharing classes (5 such classes today), plus any rebuild after a change. Each other job on the base (Feature_v3, ImageProcessing, Webshop, AssistedVision, Unit) records its count in the plan; any rebuild after a change is investigated. | ADR-120-02. | Summary line (FR-120-13) of each job. | FR-120-07, FR-120-10, FR-120-11. | Proposed in this spec. |
| NFR-120-08 | The per-test cost of the shared fixtures (integrity check plus restoring the snapshot) is at most 10 ms with Xdebug off. | G3. | Local timing recorded in the plan. | FR-120-09, FR-120-10. | Proposed in this spec. |

## Branch & Scenario Matrix

| Scenario ID | Description / Expected outcome |
|-------------|--------------------------------|
| S-120-01 | No file under `tests/` calls a `setUp<Trait>()` or `tearDown<Trait>()` hook of a `RequiresEmpty*` trait explicitly, so each hook runs once per test (FR-120-03). |
| S-120-02 | A test that commits a row to a table guarded by a `RequiresEmpty*` trait leaves that table empty for the next test, because the teardown hook runs after the rollback (FR-120-03). |
| S-120-03 | A test that writes files under `public/uploads/<variant>/ab/cd/` leaves no file and no empty `ab/cd/` or `ab/` directory behind. `public/uploads/<variant>/index.html` stays (FR-120-04). |
| S-120-04 | Leftover empty hash directories from earlier runs are removed by the first cleanup (FR-120-04). |
| S-120-05 | A directory a test made read-only is restored by the cleanup, so the files inside can be deleted. A directory whose permission bits are already `0775` is not touched (FR-120-04). |
| S-120-06 | A file or directory not owned by the runner is left in place and the test passes (FR-120-04). |
| S-120-07 | `make test_v2` runs with Xdebug off. `XDEBUG_MODE=debug make test_v2` keeps Xdebug in debug mode (FR-120-05). |
| S-120-08 | The three Feature_v2 jobs are the first PHP test jobs created in a run (FR-120-06). |
| S-120-09 | SQLite jobs collect coverage with PCOV, find a non-empty `clover.xml` and upload it to Codecov. Xdebug is not loaded. Codecov reports after the 9th upload (FR-120-01, FR-120-02). |
| S-120-10 | MariaDB and PostgreSQL jobs run without a coverage driver, with `--no-coverage` and no Codecov upload, and keep the same test count (FR-120-02, NFR-120-03). |
| S-120-11 | The first sharing test of a process builds the shared fixtures. Later sharing tests run without building them (FR-120-07). |
| S-120-12 | A test that changes or deletes fixture rows inside its transaction leaves them intact for the next test (FR-120-07). |
| S-120-13 | An in-memory change to `$this->album1` in one test is not visible in the next test (FR-120-09). |
| S-120-14 | A test whose writes to a guarded table get committed changes the signature. The next sharing test rebuilds the fixtures and writes a notice naming the previous test and the changed tables (FR-120-10). |
| S-120-15 | A non-sharing class running after sharing classes (`UpTest`, or a Unit test using `RequiresEmptyUsers`) finds the guarded tables empty and `owner_id` restored (FR-120-11). |
| S-120-16 | An opted-out class (`WebAuthnCredentialMigrationTest`) builds the fixtures for each test, as today (FR-120-12). |
| S-120-17 | Shared fixtures committed by an interrupted run are removed when the next run's suite loads (FR-120-13). |
| S-120-18 | At the end of a run, the shared fixtures are removed and the summary line reports builds and rebuilds (FR-120-13). |
| S-120-19 | The fixtures are built on the real clock even when a fake clock is set when the build starts (FR-120-07). |
| S-120-20 | Each CI job runs a single PHPUnit process (FR-120-08). |
| S-120-21 | After `PATCH Photo::tags`, the test's transaction is still open (`DB::transactionLevel()` is 1), and no `Photo::tags` test leaks into the shared fixtures (FR-120-14). |

## Test Strategy

- **Test infrastructure (Unit):** new test classes go under `tests/Unit/Testing/` (owner directive 2026-11-28: no new Feature_v2 test class).
  - A convention test fails while any explicit hook call remains (S-120-01). A pair of dependent tests commits a row and then checks that it is gone (S-120-02).
  - A cleanup test builds a tree under `public/uploads/<variant>/` with files, empty hash directories and a read-only directory, runs `cleanPublicFolders()`, and checks what remains (S-120-03..05). S-120-06 needs a second OS user and keeps the unchanged ownership check; it is not automated.
  - A shared-fixtures test runs without `DatabaseTransactions` because it exercises committed state, and removes everything it builds. It covers build-once, independence of snapshot copies, signature mismatch with rebuild and notice, release with `owner_id` restore, suite-load removal, and building on the real clock (S-120-11, S-120-13..15, S-120-17..19).
- **Existing suites:** the regression net for FR-120-03 and FR-120-07..12 (S-120-12, S-120-16). They run in full on CI on all three databases (NFR-120-03, NFR-120-06). Locally, scoped runs of one class per Feature_v2 directory and one class per directory of Feature_v3, ImageProcessing, Webshop and AssistedVision, plus the Unit classes on the base and one mixed run (sharing, then non-sharing, then sharing).
- **CI configuration:** verified on the feature's pull-request run. The plan records job creation and start times, step durations, test counts, the coverage summary and the shared-fixtures summary line (S-120-08..10, S-120-18, S-120-20, NFR-120-01..04, NFR-120-07).
- **Local:** always `XDEBUG_MODE=off`. The whole suite runs only on CI (AGENTS.md "Testing").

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
| CI-120-01 | `.github/workflows/php_tests.yml` | Matrix key and suite order (FR-120-06). PCOV on SQLite jobs and no coverage driver elsewhere (FR-120-01, FR-120-02). `clover.xml` check and Codecov step on SQLite jobs only. One PHPUnit process (FR-120-08). |
| CI-120-02 | `.github/workflows/CICD.yml` (`lang` job) | PCOV instead of Xdebug (FR-120-01). |
| CI-120-03 | `phpunit.ci.xml` | Coverage reports (`clover.xml`, text summary), unchanged. Disabled by `--no-coverage` on MariaDB and PostgreSQL. |
| CI-120-04 | `codecov.yml` | `codecov.notify.after_n_builds: 9`, the number of jobs that upload (FR-120-02). |

### Test Infrastructure
| ID | Path | Contract |
|----|------|----------|
| TI-120-01 | `tests/Traits/RequiresEmpty*.php` | Hooks named `setUp<Trait>()`/`tearDown<Trait>()` are called by Laravel only, never explicitly (FR-120-03). |
| TI-120-02 | `tests/Traits/RequiresEmptyPhotos.php` | `cleanPublicFolders()` behaviour (FR-120-04). |
| TI-120-03 | `tests/Feature_v2/Base/BaseApiWithDataTest.php` | Builds FX-120-01 through the shared-fixtures holder and restores the snapshot per test. Keeps the `RequiresEmpty*` traits of tables outside the fixture set and the upload cleanup. Opt-out switch for classes that commit (FR-120-07, FR-120-09, FR-120-12). |
| TI-120-04 | `tests/Support/SharedFixtures.php` (new) | Process-wide holder: build, snapshot, signature, rebuild, release, `owner_id` restore, build counters (FR-120-07, FR-120-09..11, FR-120-13). |
| TI-120-05 | `tests/AbstractTestCase.php` | Before the test's transaction begins (`setUpTraits()`), asks the holder to ensure the shared fixtures for sharing classes or release them for every other class (FR-120-10, FR-120-11). |
| TI-120-06 | `tests/LoadedSubscriber.php`, `tests/BootExtension.php`, new PHPUnit subscriber for the end of the run | Empty the guarded tables on suite load; release and print the summary line when the run finishes (FR-120-13). |

### Telemetry Events
None. CI timings, the PHPUnit coverage summary, the shared-fixtures STDERR notice and the summary line are the measurements.

### Fixtures & Sample Data
| ID | Path | Purpose |
|----|------|---------|
| FX-120-01 | `tests/Feature_v2/Base/BaseApiWithDataTest.php` | The shared fixture set: 7 users, 2 user groups, 9 albums (one tag album), 9 photos with size variants, a tag, a palette, 4 access permissions, album and photo statistics, and the `owner_id` config. Built once per process (FR-120-07). |

### UI States
None.

## Telemetry & Observability

No application telemetry. The plan records, for the baseline and for the feature's pull-request run:
- job `created_at`, `started_at` and `completed_at`, and the "Apply tests" step duration;
- the `OK (N tests, …)` line and the coverage summary of each job;
- the shared-fixtures summary line of each Feature_v2 job (FR-120-13) and every rebuild notice (FR-120-10);
- total runner-minutes of the PHP test jobs (baseline 675).

## Documentation Deliverables

- Roadmap row #120, and a backlog row for parallel test processes (N7).
- Knowledge map: a test-infrastructure entry covering:
  - the base classes and the trait hooks Laravel calls automatically;
  - the shared Feature_v2 fixtures and their lifecycle;
  - which CI jobs collect coverage.
- [coding-conventions.md](../../../3-reference/coding-conventions.md) "Testing Conventions":
  - never call `setUp<Trait>()`/`tearDown<Trait>()` explicitly;
  - a Feature_v2 test must not commit;
  - opt out of the shared fixtures when a test changes the schema;
  - run scoped tests with `XDEBUG_MODE=off` unless debugging.
- ADR-120-01 (coverage strategy) and ADR-120-02 (shared Feature_v2 fixtures), both Accepted 2026-11-29.

## Fixtures & Sample Data

No new sample files. FX-120-01 keeps its content and changes lifecycle (FR-120-07).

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
    coverage:
      sqlite: pcov (pcov.directory=app), clover.xml required, codecov upload
      mariadb: none (--no-coverage), no upload
      postgresql: none (--no-coverage), no upload
    processes_per_job: 1
  - id: CI-120-02
    path: .github/workflows/CICD.yml
    job: lang
    coverage: pcov
  - id: CI-120-03
    path: phpunit.ci.xml
  - id: CI-120-04
    path: codecov.yml
    after_n_builds: 9
test_infrastructure:
  - id: TI-120-01
    path: tests/Traits/RequiresEmpty*.php
    rule: hooks called by Laravel setUpTraits() only
  - id: TI-120-02
    path: tests/Traits/RequiresEmptyPhotos.php
    rule: delete files, prune empty directories at depth >= 2, chmod only when (mode & 0777) != 0775
  - id: TI-120-03
    path: tests/Feature_v2/Base/BaseApiWithDataTest.php
    fixture_lifecycle: once per process, snapshot restored per test, opt-out per class
  - id: TI-120-04
    path: tests/Support/SharedFixtures.php
  - id: TI-120-05
    path: tests/AbstractTestCase.php
    hook: setUpTraits() before the transaction
  - id: TI-120-06
    path: [tests/LoadedSubscriber.php, tests/BootExtension.php]
fixtures:
  - id: FX-120-01
    path: tests/Feature_v2/Base/BaseApiWithDataTest.php
    guarded_tables: [users, user_groups, users_user_groups, tags, base_albums, albums, tag_albums, tag_albums_tags, photos, photo_album, photos_tags, size_variants, palettes, statistics, access_permissions]
    config: owner_id
targets:
  feature_v2_step_minutes_max: 30
  workflow_minutes_max: 45
  feature_v2_line_coverage_baseline: 49.09
  feature_v2_line_coverage_tolerance_pp: 1
  shared_fixture_builds_per_feature_v2_run_max: 10
  shared_fixture_per_test_overhead_ms_max: 10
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

657 selects, 135 inserts, 37 updates. The inserts go to 15 tables (Appendix D). Most of the selects reload the same relations over and over, for example:

| Count | Query |
|-------|-------|
| 81 | `photos where id in (?)` |
| 80 | `user_groups` through `users_user_groups` |
| 70 | `statistics where album_id in (?)` |
| 61 | `access_permissions where base_album_id in (?)` |
| 34 | `base_albums where id in (?)` |

### A.5 Parallel processes

`brianium/paratest` ^7.25 is already in `composer.json`. Laravel's parallel testing gives each worker its own database, including for `DatabaseTransactions` (`TestDatabases::ensureSchemaIsUpToDate()`). All workers share `public/uploads/`, so one worker's cleanup would delete another worker's files. GitHub-hosted Linux runners for public repositories have 4 vCPUs.

### A.6 Shared-fixture spike (2026-11-29, PHP 8.4.28)

- `serialize()` of 10 fixture models (users, albums, a photo with its palette, a tag album, a permission, a group, a tag) takes 0.5 ms and gives 86 KB. `unserialize()` in the next test, on a new application instance, takes 0.4 ms and runs 0 queries.
- The restored models exist, are not dirty, and keep their loaded relations. Two restored copies are independent of each other.
- Only 4 Feature_v2 test classes do not extend `BaseApiWithDataTest`: `TrackTest`, `AlbumTrackRelationsTest`, `UpTest`, `User/AdminSetupTest`.
- No Feature_v2 class re-uses a fixture-table `RequiresEmpty*` trait or sets a fake clock before `parent::setUp()`.
- Schema changes happen in `WebAuthnCredentialMigrationTest` only. `FlushQueue` truncates `jobs`, which commits on MariaDB; `jobs` is not a guarded table.

### A.7 Skipped tests per database (run 46282882490, master, 2026-11-29)

| Suite | SQLite | MariaDB | PostgreSQL |
|-------|--------|---------|------------|
| Feature_v2 (1,418 tests) | 0 | 0 | 1 (`PhotoRatingConcurrencyTest::testUniqueConstraintPreventsDuplicateRatings`, skipped on `pgsql` on purpose) |
| ImageProcessing (393 tests) | 20 | 20 | 20 |
| Unit, Feature_v3, Webshop, Precomputing, AssistedVision, Install | 0 | 0 | 0 |

- The SQLite jobs skip no test that another database runs, so collecting coverage there only (FR-120-02) loses no test.
- The 20 ImageProcessing skips are the same on all three databases. They come from the environment: the test code skips only on missing tools or extensions (Imagick, FFmpeg, exiftool, JPEG XL, lossless WebP in GD) and on file ownership.
- What FR-120-02 does lose is the lines in `app/` that branch on the database driver: 57 checks in 17 files (`DBSupportCheck`, `BucketScheme`, `Timeline`, `DefaultConfig`, `SystemInfo`, `QueryLiveMetrics`, …). Their non-SQLite branches still run on MariaDB and PostgreSQL but are no longer counted.

### A.8 First CI run of the implementation (run 46302962071, PR #5027, 2026-11-29)

- Feature_v2 on MariaDB: 2 min 55 s of tests (against 67 min). 2 errors and 5 failures, all in `tests/Feature_v2/Tags/`. 11 builds, 6 after changes.
- The other jobs were cancelled by fail-fast. Those that finished: Feature_v3 4.0 min (against 37–55), AssistedVision 2.1–3.4 min (against 37–43), Unit 3.8 min, Webshop 1.8–2.3 min, Install 1.6–1.9 min.
- Causes:
  - `PhotoController::tags()` calls `DB::commit()` inside `DB::transaction()`, which commits the test's transaction on every engine (Q-120-06).
  - `StatisticsIntegrityTest` used `truncate()`, which commits on MySQL and MariaDB. It now uses `delete()`.
  - The signature lacked the highest `id`, so a same-count replacement in `photos_tags` went unnoticed. It now has it (FR-120-10).

## Appendix B – Explicit `RequiresEmpty*` hook calls (FR-120-03)

`tests/Feature_v2/Base/BaseApiWithDataTest.php`, `tests/Feature_v2/Diagnostics/WebAuthnCredentialsCheckTest.php`, `tests/Feature_v2/LandingFeaturedItem/LandingFeaturedItemCrudTest.php`, `tests/Feature_v2/LandingFeaturedItem/LandingFeaturedItemReorderTest.php`, `tests/Feature_v2/LandingLink/LandingLinkBuiltInProtectionTest.php`, `tests/Feature_v2/LandingLink/LandingLinkCrudTest.php`, `tests/Feature_v2/LandingLink/LandingLinkReorderTest.php`, `tests/Feature_v2/LandingPageResource/LandingFeaturedItemsManualTest.php`, `tests/Feature_v2/LandingPageResource/LandingPageContentTest.php`, `tests/Feature_v2/WebAuthnCredentialMigrationTest.php`, `tests/Feature_v2/WebAuthTest.php`, `tests/Feature_v2/Webhook/WebhookDestroyTest.php`, `tests/Feature_v2/Webhook/WebhookIndexTest.php`, `tests/Feature_v2/Webhook/WebhookPatchTest.php`, `tests/Feature_v2/Webhook/WebhookShowTest.php`, `tests/Feature_v2/Webhook/WebhookStoreTest.php`, `tests/Feature_v2/Webhook/WebhookUpdateTest.php`, `tests/Precomputing/Base/BasePrecomputingTest.php`, `tests/Unit/Http/Requests/Album/MoveAlbumsRequestTest.php`, `tests/Unit/Listeners/WebhookListenerTest.php`, `tests/Unit/Models/ColourTest.php`, `tests/Unit/Policies/AlbumQueryPolicyTest.php`, `tests/Unit/Repositories/AlbumRepositoryTest.php`.

## Appendix C – Investigation log

- 2026-11-28, owner: "how to speed up the tests? Tests feature v2 are taking more than 1.5 h to run." Follow-up questions in the same session: seeded database, splitting Unit and integration, mocking queries, repository refactoring. Answers in N1, N4 and FR-120-07.
- Read `phpunit.xml`, `phpunit.ci.xml`, `CICD.yml`, `php_tests.yml`, `AbstractTestCase`, `BaseApiTest`, `BaseApiWithDataTest`, the `RequiresEmpty*` traits, and `InteractsWithTestCaseLifecycle::setUpTraits()`.
- Probe classes, kept outside the repository in the session scratchpad: per-phase timers, per-hook teardown timers, SQLite pragma variant, before-destroy callback timers, `DB::listen` SQL totals, query grouping, and the serialisation spike.
- CI data from `gh run view` / `gh api` for run 45723620995: job and step times, PHPUnit summary, coverage summary.
- 2026-11-29, owner answers: Q-120-01 A, Q-120-02 A, Q-120-03 C, Q-120-04 A ("not yet: we are using the same database, this would possibly create inter dependencies").

## Appendix D – Guarded tables (FR-120-07, FR-120-10, FR-120-11)

The tables the fixture build writes to (Appendix A.4): `users`, `user_groups`, `users_user_groups`, `tags`, `base_albums`, `albums`, `tag_albums`, `tag_albums_tags`, `photos`, `photo_album`, `photos_tags`, `size_variants`, `palettes`, `statistics`, `access_permissions`. In `access_permissions`, the rows of the smart albums (`base_album_id` in `SmartAlbumType::values()`) are not part of the fixture set and are never deleted, as in `RequiresEmptyAlbums`. The build also sets the `owner_id` config, which release restores. They are emptied in an order the foreign keys allow, with `albums` by descending `_lft` as in `RequiresEmptyAlbums`.
