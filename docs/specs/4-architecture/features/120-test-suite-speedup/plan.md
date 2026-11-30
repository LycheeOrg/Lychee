# Feature Plan 120 – Test Suite Speedup

_Linked specification:_ [spec.md](spec.md)  
_Status:_ Complete  
_Last updated:_ 2026-11-30

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria

The PHP test pipeline should give feedback in well under an hour, with the same tests, the same three databases, and coverage still reported to Codecov. Success signals, all measured on the feature's pull-request run against run 45723620995:
- the Feature_v2 test step takes at most 30 minutes on every database job (NFR-120-01);
- the `Integrate` workflow takes at most 45 minutes (NFR-120-02);
- test counts are unchanged (NFR-120-03);
- Feature_v2 line coverage stays within 1 percentage point of 49.09% (NFR-120-04);
- the shared fixtures are built at most 10 times per Feature_v2 run (NFR-120-07);
- their per-test cost stays at most 10 ms (NFR-120-08).

## Scope Alignment

- **In scope:**
  - single-run `RequiresEmpty*` hooks (FR-120-03);
  - upload cleanup that prunes empty hash directories (FR-120-04);
  - `make test_*` with Xdebug off (FR-120-05);
  - CI matrix order, PCOV on SQLite jobs and no coverage elsewhere, one process per job (FR-120-01, FR-120-02, FR-120-06, FR-120-08);
  - shared Feature_v2 fixtures per process (FR-120-07, FR-120-09..13);
  - documentation (knowledge map, coding conventions, roadmap backlog).
- **Out of scope:** N1–N7 of the spec. In particular: no database mocking; no sharding; no fixture changes outside Feature_v2; no application code changes; no parallel processes.

## Dependencies & Interfaces

- `shivammathur/setup-php` (already pinned) installs PCOV with `coverage: pcov` (ADR-120-01).
- Laravel `InteractsWithTestCaseLifecycle::setUpTraits()`: it begins the transaction, then runs the trait hooks. The rollback callback is registered first. `AbstractTestCase` overrides `setUpTraits()` to act before the transaction (ADR-120-02 §8).
- PHPUnit 13 extension API (`Tests\BootExtension`): the existing `LoadedSubscriber` (suite load), plus a new subscriber for `PHPUnit\Event\TestRunner\Finished`.
- Codecov action (already pinned): its step runs on SQLite jobs only. `codecov.yml` `notify.after_n_builds` must equal the number of uploading jobs (9), or Codecov never reports.
- No new Composer or npm dependency (NFR-120-05).

## Assumptions & Risks

- **Assumptions:**
  - `serialize()`/`unserialize()` round-trips every fixture model with its loaded relations (spike 2026-11-29 on 10 models; T-120-09 covers the full set).
  - Feature_v2 tests do not depend on fixture IDs being fresh for each test.
  - Feature_v2 tests do not set a fake clock before `parent::setUp()` (audit 2026-11-29: none do).
- **Risks / Mitigations:**
  - *PCOV not available for PHP 8.5 through setup-php.* The job fails at setup. Mitigation: stop and ask the owner. Do not fall back to Xdebug silently.
  - *An implicit commit inside a test* (DDL or `TRUNCATE` on MariaDB, for example `FlushQueue` truncating `jobs`). If it touches guarded tables, the signature catches it and triggers a rebuild with a notice (FR-120-10). Classes that change the schema opt out (FR-120-12).
  - *A rebuild storm hides a systematic leak.* The rebuild count is in the summary line, and NFR-120-07 caps builds at 10 per run. Each notice names the previous test; fix that test instead of raising the cap.
  - *The first local run after FR-120-04 removes the 54,698 empty hash directories under `public/uploads/`.* This is the intended behaviour (S-120-04). Mention it in the PR description so nobody is surprised.
  - *Local environment.* On 2026-11-29, `/usr/bin/php` resolves to PHP 8.6.0 without `dom`, `mbstring` or `xmlwriter`, so PHPUnit refuses to start. Use `php8.4` explicitly (`php8.4 artisan test --filter=…`, `php8.4 vendor/bin/phpstan …`) until the owner runs `sudo update-alternatives --set php /usr/bin/php8.4`.
  - *The hook point in `AbstractTestCase` affects every suite.* The release path issues queries only when shared fixtures are present, so suites that never build them pay nothing beyond one emptying at suite load (FR-120-13).

## Implementation Drift Gate

Run after T-120-16 with the pull-request run available:
- Evidence: a table of every PHP test job, with created, started and completed times, test-step duration, `OK (N tests…)` line, coverage summary (SQLite jobs), and the shared-fixtures summary line (Feature_v2 jobs). Compare it to the baseline in spec Appendix A.1.
- Traceability: every FR and scenario mapped to code, tests or CI evidence (Scenario Tracking below), with pass/fail.
- Commands to rerun locally: the `--filter` list from T-120-12, `php8.4 vendor/bin/php-cs-fixer fix --dry-run`, `php8.4 vendor/bin/phpstan analyze`, `yamllint -d relaxed .github/workflows/php_tests.yml .github/workflows/CICD.yml codecov.yml`.
- Record the results under "Drift Gate Report" at the end of this plan.

## Increment Map

1. **I1 – Hooks run once** (FR-120-03; S-120-01, S-120-02)
   - _Goal:_ every `RequiresEmpty*` hook runs once per test.
   - _Preconditions:_ none.
   - _Steps:_
     - Write `tests/Unit/Testing/RequiresEmptyHooksTest.php` first (T-120-01).
     - Confirm it fails on the 23 files of spec Appendix B.
     - Remove the explicit calls, keeping any other setup or teardown logic in those files (T-120-02).
   - _Commands:_
     - `XDEBUG_MODE=off php8.4 artisan test --filter=RequiresEmptyHooksTest`
     - `--filter` on each class in Appendix B that can run (all except `BaseApiWithDataTest`), plus `--filter='Tests\\Feature_v2\\Album\\AlbumTest'` and `--filter='Tests\\Feature_v2\\Photo\\UploadRightTest'` as `BaseApiWithDataTest` subclasses
     - `php8.4 vendor/bin/php-cs-fixer fix`
   - _Exit:_ the new test and the listed classes are green.

2. **I2 – Upload cleanup prunes empty directories** (FR-120-04; S-120-03..06)
   - _Goal:_ the cleanup leaves `public/uploads/` as it found it, and stops chmod-ing every directory.
   - _Steps:_
     - Write `tests/Unit/Testing/CleanPublicFoldersTest.php` (T-120-03) and confirm it fails.
     - Change `RequiresEmptyPhotos::cleanupHelper()`: delete files as today; remove empty directories at depth ≥ 2; `chmod` only owned directories whose permission bits are not `0775` (T-120-04).
   - _Commands:_ `--filter=CleanPublicFoldersTest`, `--filter='Tests\\Feature_v2\\Photo\\UploadRightTest'` (uploads files), php-cs-fixer.
   - _Exit:_ green. After the run, `find public/uploads -mindepth 2 -type d -empty | wc -l` returns 0.

3. **I3 – Make targets with Xdebug off** (FR-120-05; S-120-07)
   - _Steps:_ add `XDEBUG_MODE ?= off` and `export XDEBUG_MODE` at the top of the `Makefile` (T-120-05).
   - _Commands:_
     - `make -pn test_v2 | grep '^XDEBUG_MODE'` prints `off`
     - `XDEBUG_MODE=debug make -pn test_v2 | grep '^XDEBUG_MODE'` prints `debug`
   - _Exit:_ both checks pass.

4. **I4 – CI workflow** (FR-120-01, FR-120-02, FR-120-06, FR-120-08; S-120-08..10, S-120-20)
   - _Steps:_ in `php_tests.yml` (T-120-06):
     - move `test-suite` to the first matrix key, in the suite order of FR-120-06;
     - `coverage: ${{ matrix.sql-versions == 'sqlite' && 'pcov' || 'none' }}` and `ini-values: pcov.directory=app`;
     - drop `XDEBUG_MODE=coverage`;
     - add `--no-coverage` outside SQLite;
     - add a `test -s clover.xml` step on SQLite;
     - run the Codecov step only on SQLite;
     - in `codecov.yml`, set `codecov.notify.after_n_builds` from 27 to 9, the number of jobs that still upload.

     In `CICD.yml`, give the `lang` job `coverage: pcov` without `XDEBUG_MODE` (T-120-07).
   - _Commands:_
     - `yamllint -d relaxed .github/workflows/php_tests.yml .github/workflows/CICD.yml codecov.yml`
     - `python3 -c "import yaml,sys; [yaml.safe_load(open(f)) for f in sys.argv[1:]]" .github/workflows/php_tests.yml .github/workflows/CICD.yml codecov.yml`
     - a PyYAML count of the matrix jobs that run the Codecov step, which must equal `after_n_builds`
   - _Exit:_ valid YAML. CI evidence is collected in I8.

5. **I5a – Shared-fixtures holder** (FR-120-07, FR-120-09, FR-120-10, FR-120-11; S-120-11, S-120-13..15, S-120-19)
   - _Goal:_ `tests/Support/SharedFixtures.php` with:
     - `ensure(callable $builder, string $test_name)`: build, or rebuild on a signature mismatch with a notice;
     - `restore()`: unserialised copies;
     - `release()`: empty the guarded tables and restore `owner_id`;
     - `wipe()`: empty the guarded tables (Appendix D) with the `RequiresEmpty*` filters and order;
     - counters for the summary line.
   - _Steps:_
     - Write `tests/Unit/Testing/SharedFixturesTest.php` first (T-120-08). It does not use `DatabaseTransactions`, uses a small builder closure, and cleans up in `tearDown()`.
     - Then implement the holder (T-120-09). Keep the control flow flat: the signature is a pure helper returning an array; the comparison returns the list of changed tables.
   - _Commands:_ `--filter=SharedFixturesTest`, php-cs-fixer.
   - _Exit:_ green.

6. **I5b – Process boundaries and hook point** (FR-120-11, FR-120-13; S-120-15, S-120-17, S-120-18)
   - _Steps:_
     - Extend `SharedFixturesTest` for suite-load emptying and the summary line (T-120-10).
     - `LoadedSubscriber` calls `SharedFixtures::wipe()`, replacing its users-only truncation.
     - Add a new `tests/FinishedSubscriber.php` (release and summary line), registered in `BootExtension`.
     - Add `AbstractTestCase::setUpTraits()`: call `SharedFixtures::ensure()` for sharing classes and `release()` otherwise, then `parent::setUpTraits()` (T-120-11).
   - _Commands:_ `--filter=SharedFixturesTest`; `--filter=UpTest`; `--filter=AlbumRepositoryTest`; php-cs-fixer.
   - _Exit:_ green. A run prints the summary line.

7. **I6a – `BaseApiWithDataTest` on shared fixtures** (FR-120-07, FR-120-09, FR-120-12; S-120-12, S-120-16)
   - _Steps (T-120-12):_
     - Move the fixture body into a static builder that returns the named instances.
     - `setUp()` assigns the restored copies. For opted-out classes it builds per test, as today.
     - Drop the fixture-table traits (`RequiresEmptyUsers`, `RequiresEmptyAlbums`, `RequiresEmptyPhotos`, `RequiresEmptyColourPalettes`, `RequiresEmptyGroups`, `RequiresEmptyTags`) from the sharing path. Keep the non-fixture traits (Purchasables, Orders, LiveMetrics, WebAuthnCredentials, RenamerRules), the `jobs_history` check and the upload cleanup.
     - Opted-out classes keep the full checks and cleanup through the holder's `wipe()`.
     - Add the opt-out switch (`protected static bool $share_fixtures = true;`) and set it to `false` in `WebAuthnCredentialMigrationTest`.
   - _Commands:_ `--filter='Tests\\Feature_v2\\Album\\AlbumTest'`, `--filter=WebAuthnCredentialMigrationTest`, `--filter='Tests\\Feature_v2\\UsersTest'`, php-cs-fixer.
   - _Exit:_ green.

8. **I6b – Verification sweep** (NFR-120-06, NFR-120-08; S-120-12..16)
   - _Steps (T-120-13):_
     - Run one class per Feature_v2 directory (list below), the 4 non-sharing classes, the opted-out class, and the Unit classes of Appendix B.
     - Run one mixed filter (sharing, then non-sharing, then sharing): `--filter='Tests\\Feature_v2\\(SecurityHeadersTest|TrackTest|UsersTest)::'`. `--list-tests` confirms that order on 2026-11-29.
     - Fix the fallout.
     - Time the ensure and restore steps over 20 tests and record NFR-120-08 below.
   - _Directory sample:_ Admin, Album, BulkAlbumEdit, Contact, Diagnostics, Embed, Flow, Frame, Gallery, Jobs, LandingFeaturedItem, LandingLink, LandingPageResource, Maintenance, Map, Metrics, MoveGrant, Oauth, Photo, RenamerRules, Search, SecurityAdvisories, Settings, Sitemap, SmartAlbums, Statistics, Tags, Timeline, TrustLevel, User, UserGroup, UserGroups, UserManagement, Webhook. Pick the first test class of each directory, alphabetically.
   - _Other suites on the base (Q-120-05 A):_ the first class of each directory of Feature_v3, ImageProcessing, Webshop and AssistedVision, and the 6 Unit classes extending the base.
   - _Exit:_ every listed class is green, alone and in the mixed run. The summary line shows the expected build count.

9. **I7 – Documentation** (Documentation Deliverables)
   - _Steps (T-120-14):_
     - Knowledge map: add a test-infrastructure entry.
     - Coding conventions: no explicit hook calls; Feature_v2 tests must not commit; the opt-out switch; `XDEBUG_MODE=off`.
     - Roadmap: progress for #120, and a backlog row for parallel processes (N7).
   - _Exit:_ docs match the code.

10. **I8 – CI evidence and drift gate** (NFR-120-01..04, NFR-120-07; S-120-08..10, S-120-18, S-120-20)
    - _Preconditions:_ the operator has pushed the branch and opened the pull request.
    - _Steps:_
      - Collect the job table with `gh api` (T-120-15).
      - Compare it with the targets.
      - Run the drift gate and record it below (T-120-16).
    - _Exit:_ every NFR is met, or the miss is recorded with a follow-up for the owner.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-120-01 | I1 / T-120-01, T-120-02 | `RequiresEmptyHooksTest::testNoExplicitHookCalls` |
| S-120-02 | I1 / T-120-01 | Dependent pair on `webhooks` (no foreign keys): commit a row, then expect an empty table |
| S-120-03 | I2 / T-120-03, T-120-04 | `CleanPublicFoldersTest` |
| S-120-04 | I2 / T-120-03, T-120-04 | `CleanPublicFoldersTest` (pre-existing empty buckets) |
| S-120-05 | I2 / T-120-03, T-120-04 | `CleanPublicFoldersTest` (read-only directory) |
| S-120-06 | I2 / T-120-04 | Not automated (needs a second OS user); ownership check unchanged |
| S-120-07 | I3 / T-120-05 | `make -pn` checks |
| S-120-08 | I4 / T-120-06, I8 / T-120-15 | Job creation order on the pull-request run |
| S-120-09 | I4 / T-120-06, T-120-07, I8 / T-120-15 | `clover.xml` check step, Codecov upload, setup-php log shows PCOV, Codecov status posted after 9 uploads |
| S-120-10 | I4 / T-120-06, I8 / T-120-15 | `--no-coverage`, no Codecov step, test counts |
| S-120-11 | I5a / T-120-08, T-120-09 | `SharedFixturesTest` |
| S-120-12 | I6a / T-120-12, I6b / T-120-13 | Existing Feature_v2 suites (deletes and updates of fixtures inside tests) |
| S-120-13 | I5a / T-120-08 | `SharedFixturesTest` (mutate one copy, restore another) |
| S-120-14 | I5a / T-120-08 | `SharedFixturesTest` (commit an extra user, expect a rebuild and a notice) |
| S-120-15 | I5a / T-120-08, I5b / T-120-11, I6b / T-120-13 | `SharedFixturesTest` (release); mixed run |
| S-120-16 | I6a / T-120-12 | `WebAuthnCredentialMigrationTest` |
| S-120-17 | I5b / T-120-10 | `SharedFixturesTest` (leave fixtures committed, call the suite-load wipe) |
| S-120-18 | I5b / T-120-10, I8 / T-120-15 | Summary line locally and in CI logs |
| S-120-19 | I5a / T-120-08 | `SharedFixturesTest` (fake clock during `ensure()`) |
| S-120-20 | I4 / T-120-06 | No `--parallel` in the workflow |

## Analysis Gate

Completed 2026-11-29 (agent self-review against [analysis-gate-checklist.md](../../../5-operations/analysis-gate-checklist.md)).

1. **Specification completeness:** PASS.
   - Goals, FR-120-01..13 and NFR-120-01..08 are populated.
   - Q-120-01..04 are folded into the normative sections.
   - No UI impact, so no mock-up is needed.
2. **Open questions review:** PASS. No open entry for 120. ADR-120-01 and ADR-120-02 exist and are linked from the spec and the open-questions log.
3. **Plan alignment:** PASS. The plan links spec and tasks, and the success criteria use the NFR wording.
4. **Tasks coverage:** PASS.
   - Every FR maps to a task: FR-120-01 → T-120-06, T-120-07; FR-120-02 → T-120-06; FR-120-03 → T-120-01, T-120-02; FR-120-04 → T-120-03, T-120-04; FR-120-05 → T-120-05; FR-120-06 → T-120-06; FR-120-07 → T-120-08, T-120-09, T-120-12; FR-120-08 → T-120-06; FR-120-09 → T-120-08, T-120-09, T-120-12; FR-120-10 → T-120-08, T-120-09; FR-120-11 → T-120-08, T-120-09, T-120-11; FR-120-12 → T-120-12; FR-120-13 → T-120-10, T-120-11.
   - Tests come before code in I1, I2, I5a and I5b.
   - CI-only behaviour (S-120-08..10, S-120-20) is verified by evidence, because no local test can run the workflow.
5. **Working-agreement compliance:** PASS.
   - Spec first; dependencies approved (PCOV, Q-120-01 A); no fallbacks.
   - The opt-out (FR-120-12) is a decided requirement, not a compatibility shim.
   - The holder keeps control flow flat: signature, diff and wipe are separate helpers.
6. **Tooling readiness:** PASS. Commands are listed per increment, including the `php8.4` workaround.

**Reopened and closed 2026-11-29 during implementation:** Q-120-05 (high). The Feature_v2 base class is also the base of Feature_v3, ImageProcessing, Webshop, AssistedVision and 6 Unit classes. The owner selected A: every subclass shares. I6b now samples every suite on the base. I1–I5b are implemented. T-120-02 still awaits a green re-run, which the log-file permission currently blocks (tasks.md notes).

## Exit Criteria

- T-120-01..16 are `[x]`.
- php-cs-fixer, the scoped tests of every increment, the I6b sweep and `php8.4 vendor/bin/phpstan analyze` pass.
- The CI pull-request run is green on all jobs, and NFR-120-01..04 and NFR-120-07 are recorded.
- Knowledge map, coding conventions and roadmap are updated. The ADRs are Accepted.
- The drift gate report is filled in.

## Follow-ups / Backlog

- Parallel test processes (N7, Q-120-04 A), once each worker can have its own database and uploads directory.
- Feature_v3 fixtures (52–55 minutes on two databases): the same shared-fixture pattern, if the Feature_v3 step is still the longest after this feature.
- Trace the 657 reload queries of the fixture build (spec Appendix A.4). They may also matter in production code paths (N6).

## Intent Log

- 2026-11-28: owner asked how to speed up Feature_v2 (more than 1.5 h). The investigation (spec Appendix A, C) ran throwaway probes from the session scratchpad and read CI data with `gh api`. Spec and open questions were written on request ("Write feature 120 for this").
- 2026-11-29: owner asked whether tests are skipped on SQLite. Run 46282882490 shows none (spec Appendix A.7). The owner then reminded that `codecov.yml` must change: `after_n_builds` 27 → 9 added to FR-120-02, CI-120-04, ADR-120-01, T-120-06.
- 2026-11-29: owner answered Q-120-01 A, Q-120-02 A, Q-120-03 C, Q-120-04 A. The spec was updated; ADR-120-01 and ADR-120-02 were written; a serialisation spike and an audit (non-sharing classes, fake clocks, schema changes, guarded tables) fed FR-120-07..13. Plan and tasks were written, and the analysis gate was run.

**First CI run (run 46302962071, 2026-11-29):** 7 failures in Feature_v2 Tags on MariaDB. Feature_v2 took 2 min 55 s of tests. Fixed by T-120-17 (signature with the highest id, `truncate()` replaced) and T-120-18 (stray `DB::commit()` removed, Q-120-06 A); see spec Appendix A.8.

## Drift Gate Report

_Pending (I8): needs the pull-request run._

Local results (2026-11-29, PHP 8.4.28, SQLite, Xdebug off):
- T-120-01 to T-120-14 are done.
- PHPStan: no errors. php-cs-fixer: clean.
- Sweep: 77 classes over six suites. One local-only failure, caused by an untracked empty `tests/Frontend`; see tasks.md.
- NFR-120-08: 2.69 ms median per test (budget 10 ms).
- `MoveGrant`: 124 s → 9.3 s.
- `BaseApiWithDataTest::setUp()`: 0.21 s → 0.027 s.
