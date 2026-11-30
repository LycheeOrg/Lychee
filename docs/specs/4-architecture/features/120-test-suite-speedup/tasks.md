# Feature 120 Tasks – Test Suite Speedup

_Status: Complete_  
_Last updated: 2026-11-30_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

Local PHP note (2026-11-29): `/usr/bin/php` resolves to PHP 8.6.0 without `dom`, `mbstring` or `xmlwriter`. Every command below uses `php8.4` until the owner runs `sudo update-alternatives --set php /usr/bin/php8.4`. Always set `XDEBUG_MODE=off` for test runs.

## Checklist

### I1 – Hooks run once
- [x] T-120-01 – Failing tests for single-run hooks (FR-120-03, S-120-01, S-120-02).  
  _Intent:_ `tests/Unit/Testing/RequiresEmptyHooksTest.php`, extending `AbstractTestCase`, using `DatabaseTransactions` and `RequiresEmptyWebhooks`.
  - `testNoExplicitHookCalls` scans `tests/` (excluding `tests/Traits/`) for `->(setUp|tearDown)RequiresEmpty\w+\(` and lists the offending files. It is red with the 23 files of spec Appendix B.
  - `testCommittedRowIsRemoved` commits a `webhooks` row (`Webhook::factory()`, then `DB::commit()` and `DB::beginTransaction()` so the rollback still has a transaction to end).
  - `#[Depends]` `testNextTestStartsEmpty` asserts the table is empty.

  _Verification commands:_  
  - `XDEBUG_MODE=off php8.4 artisan test --filter=RequiresEmptyHooksTest` (red on `testNoExplicitHookCalls`)

- [x] T-120-02 – Remove the explicit hook calls (FR-120-03, S-120-01).  
  _Intent:_ delete every explicit `setUpRequiresEmpty*()`/`tearDownRequiresEmpty*()` call in the 23 files. Keep the rest of each `setUp()`/`tearDown()`, and drop methods left with only `parent::` calls. `BaseApiWithDataTest` keeps its fixture code for now (I6a changes it).  
  _Verification commands:_  
  - `XDEBUG_MODE=off php8.4 artisan test --filter=RequiresEmptyHooksTest`  
  - `XDEBUG_MODE=off php8.4 artisan test --filter=<Class>` for each runnable class of Appendix B, one at a time  
  - `XDEBUG_MODE=off php8.4 artisan test --filter='Tests\\Feature_v2\\Album\\AlbumTest'`  
  - `XDEBUG_MODE=off php8.4 artisan test --filter='Tests\\Feature_v2\\Photo\\UploadRightTest'`  
  - `php8.4 vendor/bin/php-cs-fixer fix`

### I2 – Upload cleanup
- [x] T-120-03 – Failing test for the upload cleanup (FR-120-04, S-120-03, S-120-04, S-120-05).  
  _Intent:_ `tests/Unit/Testing/CleanPublicFoldersTest.php`, using `RequiresEmptyPhotos`.
  - It creates `public/uploads/thumb/zz/yy/file.jpg`, an empty `public/uploads/small/zz/yy/`, and a `public/uploads/medium/zz/` set to `0555`.
  - It calls `cleanPublicFolders()`.
  - It asserts: the file is gone; no `zz` directory remains; `public/uploads/thumb/index.html` and every top-level variant directory still exist; the `0555` directory holding a file was restored (otherwise the file could not be deleted), then removed once empty.
  - The `chmod` decision is a pure helper, `needsPermissionReset(int $mode)`, checked with a data provider (`0775` and `02775` false; `0555`, `0755` and `0777` true). The planned `ctime` check was dropped: deleting entries also changes the directory's `ctime`.

  _Verification commands:_  
  - `XDEBUG_MODE=off php8.4 artisan test --filter=CleanPublicFoldersTest` (red)

- [x] T-120-04 – Prune empty hash directories, `chmod` only on mismatch (FR-120-04, S-120-03..06).  
  _Intent:_ `RequiresEmptyPhotos::cleanupHelper()` takes a depth argument.
  - Recurse first, then remove the directory when it is empty, owned by the runner, and at depth ≥ 2. A failed `rmdir` is ignored.
  - `chmod(02775)` only owned directories whose `fileperms() & 0777` is not `0775`. The setgid bit is ignored because the system clears it for a group the runner is not in.
  - Ownership checks stay unchanged (S-120-06).

  _Verification commands:_  
  - `XDEBUG_MODE=off php8.4 artisan test --filter=CleanPublicFoldersTest`  
  - `XDEBUG_MODE=off php8.4 artisan test --filter='Tests\\Feature_v2\\Photo\\UploadRightTest'`  
  - `find public/uploads -mindepth 2 -type d -empty | wc -l` (0)  
  - `php8.4 vendor/bin/php-cs-fixer fix`  
  _Notes:_ this run removes the 54,698 empty directories left by earlier local runs (S-120-04).

### I3 – Make targets
- [x] T-120-05 – `XDEBUG_MODE` defaults to `off` in the `Makefile` (FR-120-05, S-120-07).  
  _Intent:_ `XDEBUG_MODE ?= off` and `export XDEBUG_MODE` near the top of the `Makefile`.  
  _Verification commands:_  
  - `make -pn test_v2 | grep '^XDEBUG_MODE'` (shows `off`)  
  - `XDEBUG_MODE=debug make -pn test_v2 | grep '^XDEBUG_MODE'` (shows `debug`)

### I4 – CI workflow
- [x] T-120-06 – PHP test matrix: order, PCOV on SQLite, no coverage elsewhere (FR-120-01, FR-120-02, FR-120-06, FR-120-08, S-120-08, S-120-09, S-120-10, S-120-20).  
  _Intent:_ in `.github/workflows/php_tests.yml`:
  - Put `test-suite` first in the matrix, ordered Feature_v2, Feature_v3, AssistedVision, ImageProcessing, Webshop, Unit, Precomputing, Install, then `php-version` and `sql-versions`. Keep the `exclude` list.
  - setup-php: `coverage: ${{ matrix.sql-versions == 'sqlite' && 'pcov' || 'none' }}` and `ini-values: pcov.directory=app`.
  - Test step: `vendor/bin/phpunit --configuration phpunit.ci.xml --testsuite …`, with no `XDEBUG_MODE`, plus `--no-coverage` when not SQLite.
  - New step `Check coverage report` (`if:` SQLite) running `test -s clover.xml`.
  - Codecov step only when `matrix.sql-versions == 'sqlite'`.
  - No `--parallel`.
  - `codecov.yml`: `codecov.notify.after_n_builds` from 27 to 9, the number of jobs that run the Codecov step (8 suites on PHP 8.5 plus Install on PHP 8.4).

  _Verification commands:_  
  - `yamllint -d relaxed .github/workflows/php_tests.yml codecov.yml`  
  - `python3 -c "import yaml,sys; [yaml.safe_load(open(f)) for f in sys.argv[1:]]" .github/workflows/php_tests.yml codecov.yml`  
  - Count the matrix jobs that run the Codecov step with the same PyYAML script, expanding the matrix minus `exclude` and keeping `sql-versions == sqlite`; the count must equal `after_n_builds`.

- [x] T-120-07 – `lang` job on PCOV (FR-120-01, S-120-09).  
  _Intent:_ in `.github/workflows/CICD.yml`, the `lang` job uses `coverage: pcov` and drops `XDEBUG_MODE=coverage` from its test step.  
  _Verification commands:_  
  - `yamllint -d relaxed .github/workflows/CICD.yml`

### I5a – Shared-fixtures holder
- [x] T-120-08 – Failing tests for the holder (FR-120-07, FR-120-09, FR-120-10, FR-120-11, S-120-11, S-120-13, S-120-14, S-120-15, S-120-19).  
  _Intent:_ `tests/Unit/Testing/SharedFixturesTest.php`, extending `AbstractTestCase` without `DatabaseTransactions`. It uses a builder closure that creates 2 users, 1 album and sets `owner_id`, and calls `SharedFixtures::release()` in `tearDown()`. Cases:
  - `ensure()` twice builds once (counter 1);
  - two `restore()` copies are independent;
  - committing an extra user makes the next `ensure()` rebuild and write a notice naming the previous test and `users`;
  - `release()` leaves every guarded table empty and `owner_id` at its previous value;
  - `Carbon::setTestNow('2000-01-01')` during `ensure()` still gives `created_at` on the real clock, and test-now is restored afterwards.

  _Verification commands:_  
  - `XDEBUG_MODE=off php8.4 artisan test --filter=SharedFixturesTest` (red: class missing)

- [x] T-120-09 – `tests/Support/SharedFixtures.php` (FR-120-07, FR-120-09, FR-120-10, FR-120-11).  
  _Intent:_ static holder with:
  - `ensure(callable $builder, string $test_name)` and `restore()`;
  - `release()` and `wipe()`: guarded tables of spec Appendix D, using the filters and order of the `RequiresEmpty*` teardowns (`albums` by `_lft` desc, smart-album `access_permissions` kept), with foreign keys respected;
  - signature helper: a pure `array<string, array{count:int, max_updated_at:?string}>`;
  - diff helper returning the changed table names;
  - counters `builds` and `rebuilds_after_change`;
  - the build wrapped in one transaction and committed, with a failed build calling `wipe()` and rethrowing.

  _Verification commands:_  
  - `XDEBUG_MODE=off php8.4 artisan test --filter=SharedFixturesTest`  
  - `php8.4 vendor/bin/php-cs-fixer fix`

### I5b – Process boundaries and hook point
- [x] T-120-10 – Failing tests for suite load and summary (FR-120-13, S-120-17, S-120-18).  
  _Intent:_ add to `SharedFixturesTest`:
  - fixtures left committed, then the suite-load wipe used by `LoadedSubscriber`, leaves the guarded tables empty;
  - `SharedFixtures::summary()` returns `Shared fixtures: <n> builds, <m> after changes`.

  _Verification commands:_  
  - `XDEBUG_MODE=off php8.4 artisan test --filter=SharedFixturesTest` (red on the new cases)

- [x] T-120-11 – Wire the holder into the test lifecycle (FR-120-11, FR-120-13, S-120-15, S-120-17, S-120-18).  
  _Intent:_
  - `LoadedSubscriber` calls `SharedFixtures::wipe()` instead of truncating `users` alone.
  - New `tests/FinishedSubscriber.php` (`PHPUnit\Event\TestRunner\FinishedSubscriber`) boots an application, calls `release()` and writes `summary()` to STDERR. It is registered in `BootExtension`.
  - `AbstractTestCase::setUpTraits()` calls `SharedFixtures::ensure()` when `static::sharesFixtures()` is true (default `false` in `AbstractTestCase`), `release()` otherwise, then `parent::setUpTraits()`.

  _Verification commands:_  
  - `XDEBUG_MODE=off php8.4 artisan test --filter=SharedFixturesTest`  
  - `XDEBUG_MODE=off php8.4 artisan test --filter='Tests\\Feature_v2\\UpTest'`  
  - `XDEBUG_MODE=off php8.4 artisan test --filter=AlbumRepositoryTest`  
  - `php8.4 vendor/bin/php-cs-fixer fix`

### I6a – `BaseApiWithDataTest` on shared fixtures
- [x] T-120-12 – Switch the base class and add the opt-out (FR-120-07, FR-120-09, FR-120-12, S-120-12, S-120-16).  
  _Scope (Q-120-05 A, 2026-11-29):_ every subclass shares, whatever its suite: Feature_v3, ImageProcessing, Webshop, AssistedVision and 6 Unit classes also extend this base.  
  _Intent:_
  - The fixture body moves to `protected static function buildFixtures(): array` (name ⇒ model).
  - `sharesFixtures()` returns `static::$share_fixtures` (default `true`).
  - `setUp()` assigns the copies from `SharedFixtures::restore()` and calls `withoutVite()`.
  - Opted-out classes build per test and call `SharedFixtures::wipe()` after the rollback, as the old teardown hooks did.
  - The fixture-table `RequiresEmpty*` traits leave the class. The non-fixture traits, the `jobs_history` check and `cleanPublicFolders()` stay per test.
  - `WebAuthnCredentialMigrationTest` sets `$share_fixtures = false`.

  _Verification commands:_  
  - `XDEBUG_MODE=off php8.4 artisan test --filter='Tests\\Feature_v2\\Album\\AlbumTest'`  
  - `XDEBUG_MODE=off php8.4 artisan test --filter=WebAuthnCredentialMigrationTest`  
  - `XDEBUG_MODE=off php8.4 artisan test --filter='Tests\\Feature_v2\\UsersTest'`  
  - `php8.4 vendor/bin/php-cs-fixer fix`

### I6b – Verification sweep
- [x] T-120-13 – One class per Feature_v2 directory, mixed run, per-test cost (NFR-120-06, NFR-120-07, NFR-120-08, S-120-12..16).  
  _Intent:_
  - Run, one at a time, the first class of each directory listed in plan I6b, the 4 non-sharing classes, `WebAuthnCredentialMigrationTest`, and the Unit classes of Appendix B.
  - Same for the other suites on the base (Q-120-05 A): the first class of each directory of Feature_v3, ImageProcessing, Webshop and AssistedVision, and the 6 Unit classes extending the base.
  - Run the mixed filter of plan I6b and check that its summary line shows 2 builds.
  - Time `ensure()` plus `restore()` over 20 tests and record NFR-120-08 in the plan.
  - Fix any fallout. A fix that changes a test's assertions needs a note in the plan.

  _Verification commands:_  
  - `XDEBUG_MODE=off php8.4 artisan test --filter=<Class>` per class  
  - `XDEBUG_MODE=off php8.4 artisan test --filter='Tests\\Feature_v2\\(SecurityHeadersTest|TrackTest|UsersTest)::'`  
  - `php8.4 vendor/bin/phpstan analyze --memory-limit 512M`

### I7 – Documentation
- [x] T-120-14 – Knowledge map, coding conventions, roadmap (Documentation Deliverables, N7).  
  _Intent:_
  - Knowledge map: a test-infrastructure entry covering the lifecycle hooks, the shared fixtures and the coverage jobs.
  - `coding-conventions.md` Testing Conventions: no explicit hook calls; Feature_v2 tests must not commit; the opt-out switch; `XDEBUG_MODE=off`.
  - Roadmap: #120 progress, and a backlog row "Parallel test processes" (Q-120-04 A).

  _Verification commands:_ none (documentation).

### I7b – Fixes from the first CI run (run 46302962071)
- [x] T-120-17 – Signature with the highest id, `StatisticsIntegrityTest` without `truncate()` (FR-120-10, S-120-14).  
  _Intent:_
  - `SharedFixtures::signature()` adds `max_id` where the table has an `id` column. `SharedFixturesTest::testReplacedRowWithSameCountTriggersRebuild` was red before the change.
  - `StatisticsIntegrityTest` empties `statistics` with `delete()`: `truncate()` commits on MySQL and MariaDB.

  _Verification commands:_  
  - `XDEBUG_MODE=off php8.4 artisan test --filter='Tests\\Unit\\Testing\\'`  
  - the Tags directory and `StatisticsIntegrityTest` against MariaDB 11.4 (container `lychee-f120-mariadb`, `DB_CONNECTION=mysql DB_PORT=33306`)

- [x] T-120-18 – Remove the stray `DB::commit()` from `PhotoController::tags()` (FR-120-14, S-120-21, Q-120-06 A).  
  _Intent:_ new `tests/Feature_v3/Photo/PhotoTagsTransactionTest.php` (red: transaction level 0 after the request), then the one-line fix.  
  _Verification commands:_  
  - `XDEBUG_MODE=off php8.4 artisan test --filter='Tests\\Feature_v3\\Photo\\PhotoTagsTransactionTest::'`  
  - the 8 classes calling `Photo::tags`, the Tags directory and `StatisticsIntegrityTest`, on SQLite and MariaDB: green, 0 rebuilds after changes  
  - `php8.4 vendor/bin/phpstan analyze --memory-limit 512M`

### I8 – CI evidence and drift gate
- [x] T-120-15 – Collect the pull-request run evidence (NFR-120-01, NFR-120-02, NFR-120-03, NFR-120-04, NFR-120-07, S-120-08, S-120-09, S-120-10, S-120-18, S-120-20).  
  _Intent:_ once the operator has pushed and the run is complete, collect for every PHP test job: created, started and completed times; step durations; the `OK` line; the coverage summary (SQLite); the shared-fixtures summary line (Feature_v2). Compare with spec Appendix A.1.  
  _Verification commands:_  
  - `gh api repos/LycheeOrg/Lychee/actions/runs/<id>/jobs?per_page=100`  
  - `gh api repos/LycheeOrg/Lychee/actions/jobs/<job id>/logs`

- [x] T-120-16 – Drift gate report (Exit Criteria).  
  _Intent:_ fill "Drift Gate Report" in the plan, set the spec and roadmap status, and prepare the commit for the operator.  
  _Verification commands:_  
  - `php8.4 vendor/bin/php-cs-fixer fix --dry-run`  
  - `php8.4 vendor/bin/phpstan analyze --memory-limit 512M`

## Notes / TODOs

- 2026-11-29, T-120-13 sweep: 77 classes, one at a time, Xdebug off, SQLite.
  - The sample: the first class of every directory of Feature_v2, Feature_v3, ImageProcessing, Webshop and AssistedVision; the 4 non-sharing Feature_v2 classes; the opted-out class; the 6 Unit classes on the base.
  - 75 green, every sharing one with `Shared fixtures: 1 builds, 0 after changes`.
  - `Webshop\Checkout\BaseCheckoutControllerTest` has no tests of its own (phpunit.xml excludes it).
  - `ImageProcessing\Import\ImportFromServerBrowseTest::testBrowseEndpointAsOwner` fails locally only. It lists `tests/` and finds an empty, untracked `tests/Frontend` directory (created 2026-10-07) that git does not carry to CI. Not caused by this feature; the directory is left for the owner.
- 2026-11-29, NFR-120-08: `ensure()` plus `restore()` take a median of 2.69 ms and a maximum of 4.95 ms over 20 calls (budget 10 ms). The probe's `BaseApiWithDataTest::setUp()` went from 0.21 s to 0.027 s. `MoveGrant` (90 tests, Xdebug off) went from 124 s (2026-11-28, 72 s of system time) to 9.3 s (0.4 s of system time).

- 2026-11-29, as implemented in I5a and I5b:
  - `SharedFixtures::ensure()` takes a key: the class that declares `buildSharedFixtures()`, read by `AbstractTestCase` through reflection. Fixtures from another builder are never reused (`testDifferentBuilderRebuilds`).
  - `AbstractTestCase` declares `sharesFixtures()` (default `false`) and `buildSharedFixtures()`.
  - The hook tests are `SharedFixturesLifecycleTest` (S-120-15) and `SharedFixturesSharingTest` (S-120-11), both red before T-120-11.
  - `LoadedSubscriber` keeps its old users cleanup and calls `SharedFixtures::wipe()` after it.
  - `FinishedSubscriber` prints the summary line only in a run that built fixtures.
  - `wipe()` resets a dangling `owner_id` to `0` (FR-120-13).
- 2026-11-29: the mixed run `--filter='Tests\\Unit\\Testing\\'` (5 classes, sharing and non-sharing) is green, with 23 tests.

- 2026-11-29: `storage/logs/daily-2026-11-29.log` belongs to `www-data` (created by the local web server), and `biv` is not in that group. Every test that writes to the daily log fails with 507 ("Could not write in the logs"). All failures seen in the T-120-02 and T-120-04 runs were this one. Re-run the T-120-02 class list once the owner has fixed the permission (`sudo chown biv:www-data storage/logs/daily-2026-11-29.log`).
- 2026-11-29 (later): the owner fixed the log permission. The full T-120-02 list (25 classes) is green.
- 2026-11-29: the first green run of `CleanPublicFoldersTest` removed the 54,698 empty hash directories under `public/uploads/` (S-120-04). 13 directories remain.

- Commit protocol: docs first (this commit), then one commit per increment group (I1–I3, I4, I5a–I6b, I7–I8), each prepared for the operator.
- New test classes go under `tests/Unit/Testing/` (owner directive: no new Feature_v2 test class).
