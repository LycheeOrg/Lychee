# Open Questions – Feature 120

Open questions for [Feature 120](spec.md). Log every high- and medium-impact question here (table row + Question Details entry) before asking the user; see [open-questions-format.md](../../spec-guidelines/open-questions-format.md). Once answered, fold the outcome into [spec.md](spec.md) (and an ADR when architecturally significant), then mark the entry resolved.

## Active Questions

| Question ID | Feature | Priority | Summary | Status | Opened | Updated |
|-------------|---------|----------|---------|--------|--------|---------|
| ~~Q-120-01~~ | 120 | High | Coverage driver in CI: PCOV (A) or Xdebug (B) | Resolved (A, owner 2026-11-29, spec FR-120-01, NFR-120-05, ADR-120-01) | 2026-11-28 | 2026-11-29 |
| ~~Q-120-02~~ | 120 | High | Which CI jobs collect coverage: SQLite only (A), all (B), master pushes only (C) | Resolved (A, owner 2026-11-29, spec FR-120-02, ADR-120-01) | 2026-11-28 | 2026-11-29 |
| ~~Q-120-03~~ | 120 | High | Feature_v2 fixture lifecycle ("seeded database"): once per class (A), trim the queries (B), once per process (C) | Resolved (C, owner 2026-11-29, spec FR-120-07, FR-120-09..13, NFR-120-07, NFR-120-08, ADR-120-02) | 2026-11-28 | 2026-11-29 |
| ~~Q-120-04~~ | 120 | Medium | Parallel test processes in CI: defer until measured (A), now (B), never (C) | Resolved (A, owner 2026-11-29: "not yet: we are using the same database", spec N7, FR-120-08, roadmap backlog) | 2026-11-28 | 2026-11-29 |
| ~~Q-120-05~~ | 120 | High | Which suites share the fixtures: every subclass of the Feature_v2 base (A), Feature_v2 and Feature_v3 (B), Feature_v2 only (C) | Resolved (A, owner 2026-11-29, spec N5, FR-120-07, NFR-120-07, ADR-120-02) | 2026-11-29 | 2026-11-29 |
| ~~Q-120-06~~ | 120 | High | Stray `DB::commit()` in `PhotoController::tags()` commits the test transaction: fix the app (A), rely on the signature (B), opt out the classes (C) | Resolved (A, owner 2026-11-29, spec FR-120-14, N6, S-120-21, ADR-120-02) | 2026-11-29 | 2026-11-29 |

## Question Details

### ~~Q-120-01~~ — Coverage driver in CI

**Context.** Every PHP test job installs Xdebug (`coverage: xdebug`) and runs PHPUnit with `XDEBUG_MODE=coverage`. On the probe, Xdebug coverage multiplies fixture creation by 11 and the whole probe run by 5.5 (spec Appendix A.2). CI reports line coverage only (`clover.xml` plus the text summary). PCOV is a PHP extension that records line coverage only. `shivammathur/setup-php` installs it with `coverage: pcov`, which also leaves Xdebug unloaded. No Composer change is needed. It is still a change to CI dependencies, so it needs owner approval (NFR-120-05).

**Option A (recommended): PCOV.** `coverage: pcov` with `ini-values: pcov.directory=app`, and `XDEBUG_MODE=coverage` removed from the test step. PHPUnit picks PCOV up automatically.
- Pros: removes most of the coverage overhead in the jobs that collect coverage. Same reports, same Codecov upload.
- Cons: no branch or path coverage (not used today). Drivers can count slightly different lines as executable, so the totals may shift a little (NFR-120-04 allows 1 percentage point). The gain is an estimate until the first pull-request run measures it.

**Option B: keep Xdebug.**
- Pros: coverage numbers are produced exactly as today.
- Cons: the jobs that collect coverage stay about 5× slower. NFR-120-01 can then only be reached through Q-120-03 and Q-120-04.

Owner selected A on 2026-11-29. Normative outcome: spec FR-120-01, NFR-120-05, ADR-120-01.

### ~~Q-120-02~~ — Which CI jobs collect coverage

**Context.** Coverage is collected and uploaded to Codecov by all 27 PHP test jobs: every suite on SQLite, MariaDB and PostgreSQL. Codecov merges the uploads. The three databases mostly run the same lines; only code that branches on the database driver differs.

**Option A (recommended): SQLite jobs only.** MariaDB and PostgreSQL jobs use `coverage: none` and `--no-coverage`, and skip the Codecov step. They still run every test (NFR-120-03).
- Pros: two thirds of the jobs run without coverage overhead. Codecov still receives every suite once.
- Cons: lines reached only on MariaDB or PostgreSQL are no longer counted, so Codecov's project figure may drop slightly.

**Option B: all jobs (as today).**
- Pros: Codecov unchanged.
- Cons: the overhead stays on every job; smaller with Q-120-01 A, but still there.

**Option C: master pushes only.** Pull requests run without coverage; master pushes and tags collect it as today.
- Pros: fastest pull requests.
- Cons: no patch coverage or Codecov status on pull requests. Master runs stay slow.

Owner selected A on 2026-11-29. Normative outcome: spec FR-120-02, ADR-120-01.

### ~~Q-120-03~~ — Feature_v2 fixture lifecycle ("seeded database")

**Context.** `BaseApiWithDataTest::setUp()` rebuilds the same fixture set (FX-120-01) for every test. That is 829 queries: 657 selects (mostly the same relations reloaded), 135 inserts and 37 updates. It costs 0.23 s with Xdebug off and 2.33 s under Xdebug coverage, against 0.03–0.07 s of SQL (spec Appendix A.3, A.4). About 215 classes extend it, 1,391 tests in all. Each test already runs inside a transaction that is rolled back. The `RequiresEmpty*` setup checks assert that the guarded tables are empty before the fixtures are built.

**Option A (recommended): seed once per test class.** The first test of a class builds FX-120-01 in one committed transaction. Every test then runs in its own rolled-back transaction, as today. Each test gets fresh model instances, so in-memory changes cannot leak to the next test. After the last test of the class (`tearDownAfterClass`, also after a failure), the rows, the files and the `owner_id` config are removed, so the `RequiresEmpty*` checks still hold between classes. Inside a seeded class those checks compare against the fixture rows instead of zero. Classes that commit, change the schema or replace the connection opt out and keep building fixtures per test (for example `WebAuthnCredentialMigrationTest`; the plan lists the others).
- Pros: fixtures are built about 215 times instead of 1,391. That saves about 4.5 minutes per job with Xdebug off, and about 45 minutes under Xdebug coverage. A leak stays inside one class. The tests and their assertions do not change.
- Cons: touches the base class of about 215 classes. Committed fixtures on MariaDB and PostgreSQL need careful removal (nested set `_lft`/`_rgt`, foreign keys). Tests that depend on fixture timestamps (`created_at` against `Carbon::setTestNow()`) may need attention. Larger review.

**Option B: keep per-test fixtures, cut the reload queries.** Trace where the 657 selects come from (factories, `RecomputeAlbumStatsJob`, relations loaded by default), and avoid them in the test factories and the fixture code.
- Pros: no lifecycle change, lowest risk.
- Cons: the gain is unknown until the sources are traced. Some sources may sit in application models or jobs, which N6 excludes.

**Option C: seed once per process.** FX-120-01 is built once for the whole PHPUnit run.
- Pros: largest gain. Fixtures are built once per job.
- Cons: one test that leaks committed state breaks every later class, and failures then depend on test order. It saves only about 50 seconds more than A (215 builds × 0.23 s).

Owner selected C on 2026-11-29. Normative outcome: spec FR-120-07, FR-120-09..13, NFR-120-07, NFR-120-08, ADR-120-02. The order-dependence risk is handled by the integrity check before each sharing test (FR-120-10), the release before every non-sharing test (FR-120-11), the per-class opt-out (FR-120-12), and the cleanup at suite load and at the end of the run (FR-120-13).

### ~~Q-120-04~~ — Parallel test processes in CI

**Context.** `brianium/paratest` ^7.25 is already a dev dependency. `php artisan test --parallel` gives each worker its own database, including for `DatabaseTransactions`. All workers share `public/uploads/`, and `cleanPublicFolders()` deletes every file under it after each test. `LoadedSubscriber` migrates and cleans only the base database. GitHub-hosted Linux runners for public repositories have 4 vCPUs (spec Appendix A.5).

**Option A (recommended): defer until measured.** Implement the answers to Q-120-01..03 first, record the timings, and move parallel runs to the backlog if NFR-120-01 and NFR-120-02 are already met.
- Pros: avoids the shared-state work if it is not needed. The measurements decide.
- Cons: a second round of CI changes if the targets are missed.

**Option B: include now.** CI runs `php artisan test --parallel --processes=4`. Each worker gets its own uploads directory (`LYCHEE_UPLOADS_DIR` keyed on `TEST_TOKEN`), and the cleanup reads that path from configuration. Paratest merges the coverage.
- Pros: up to about 3× faster on top of the other changes.
- Cons: shared state to hunt down (uploads, `storage/`, `LoadedSubscriber` on the base database only), probable flaky failures at first, more memory, and CI then runs tests differently from local runs.

**Option C: not pursued.**
- Pros: simplest.
- Cons: leaves the largest remaining lever unused if the targets are missed.

Owner selected A on 2026-11-29: "not yet: we are using the same database, this would possibly create inter dependencies." Normative outcome: spec N7, FR-120-08 (one PHPUnit process per job), backlog row in the roadmap. A later feature that takes this up must give each worker its own database and uploads directory, and must decide how the shared fixtures (FR-120-07) are built per worker.

### ~~Q-120-05~~ — Which suites share the fixtures

**Context.** Found while implementing T-120-12. `Tests\Feature_v2\Base\BaseApiWithDataTest` is not used by Feature_v2 alone. `tests/Feature_v3/Base/BaseApiWithDataTest.php` extends it (line 36), and so do these classes:

| Suite | Classes on the Feature_v2 base | CI duration (run 45723620995) |
|-------|-------------------------------|-------------------------------|
| Feature_v2 | about 215 | 67–75 min |
| Feature_v3 | 82, through its own base | 37–55 min |
| AssistedVision | 41 | 37–43 min |
| ImageProcessing | 35, plus 4 through `BaseImageHandler` | 26–38 min |
| Webshop | 15, plus 8 through `BaseCheckoutControllerTest` | 12–16 min |
| Unit | 6 | 12–14 min |

Spec N5 assumed the other suites had their own fixtures; they do not. Switching the base class (FR-120-07) therefore changes every one of these suites unless the switch is limited. The holder, the integrity check, the release before non-sharing tests and the opt-out are already implemented and tested (T-120-08..11), so the choice comes down to the condition in `BaseApiWithDataTest::sharesFixtures()`.

**Option A (recommended): every subclass shares.** `sharesFixtures()` returns `true` for all subclasses, except opted-out classes (FR-120-12). N5 is narrowed to "no fixture *content* changes": every suite using the base gets the shared lifecycle.
- Pros:
  - Fixture creation is removed from about 400 classes instead of 215.
  - Feature_v3 (up to 55 min) and AssistedVision (up to 43 min) would otherwise become the longest jobs once Feature_v2 is fast, so NFR-120-02 (workflow ≤ 45 min) depends on them.
  - One lifecycle for every API test, with no namespace special case.
- Cons:
  - Wider blast radius. ImageProcessing processes files and runs commands; Webshop and AssistedVision have their own setups. More classes may need the opt-out.
  - The verification sweep (T-120-13) covers six suites instead of one.
  - More rebuilds are possible. Each costs 0.23 s, so this is about time, not correctness.

**Option B: Feature_v2 and Feature_v3.** `sharesFixtures()` returns `true` only for classes under `Tests\Feature_v2\` and `Tests\Feature_v3\`. The other suites build per test as today (the opt-out path).
- Pros: covers the two API suites, including the second-longest job. Keeps the file-processing suites on today's lifecycle.
- Cons: a namespace list in the base class. AssistedVision (37–43 min) and ImageProcessing keep paying per-test fixtures.

**Option C: Feature_v2 only.** `sharesFixtures()` returns `true` only under `Tests\Feature_v2\`, as the spec assumed.
- Pros: smallest blast radius. Matches the spec as written.
- Cons: Feature_v3 (up to 55 min) likely becomes the longest job, and NFR-120-02 is probably out of reach. Two lifecycles under one base class.

Owner selected A on 2026-11-29. Normative outcome: spec N5 (narrowed to fixture contents), FR-120-07 (every subclass of the Feature_v2 base shares, opted-out classes excepted), NFR-120-07 (builds per job), Test Strategy (sweep over six suites), ADR-120-02 §1.

### ~~Q-120-06~~ — Stray `DB::commit()` in `PhotoController::tags()`

**Context.** The first CI run on PR #5027 (run 46302962071) failed on MariaDB: Feature_v2 took 2 min 55 s (against 67 min) with 2 errors and 5 failures, all in `tests/Feature_v2/Tags/`. They reproduce locally against MariaDB 11.4 in a container. The other jobs were cancelled by fail-fast; those that finished took 2–4 minutes (Feature_v3 4.0 min against 37–55 min).

Cause:
- `PhotoController::tags()` (`app/Http/Controllers/Gallery/PhotoController.php:437`) calls `DB::commit()` inside a `DB::transaction()` closure.
- In a test, the closure runs at transaction level 2. The stray `commit()` drops the level to 1, then `DB::transaction()` commits at level 1, which commits the test's own transaction. This happens on every database engine.
- Before Feature 120, the post-rollback teardown hooks deleted the leaked rows, so nobody noticed. With committed shared fixtures the leak stays.
- `DeleteTagsTest::testDeleteTagAdvanced` then left `photos_tags` with the same row count but another link. `photos_tags` has no `updated_at`, so the signature missed it and the next Tags tests failed.

Already fixed in the test infrastructure, and in scope:
- The signature now also compares the highest `id` (test `testReplacedRowWithSameCountTriggersRebuild`), so this kind of leak triggers a rebuild.
- `StatisticsIntegrityTest` used `truncate()`, which commits on MySQL and MariaDB; it now uses `delete()`.

With these two changes the Tags directory passes on MariaDB, with 5 rebuilds after changes. 24 calls to `Photo::tags` in 8 test files (Feature_v2, Feature_v3, ImageProcessing) go through the stray commit.

**Option A (recommended): remove the stray `DB::commit()`.** A one-line application change. `DB::transaction()` commits on its own, and `PhotoTagsChanged` is still dispatched after the transaction.
- Pros:
  - The leak goes at the source on every engine, so no rebuilds come from `Photo::tags`, and NFR-120-07 (at most 10 builds per Feature_v2 job) stays reachable.
  - It also fixes a latent production bug: called inside an outer transaction, the endpoint would commit the caller's work.
- Cons: an application change in a feature scoped to CI and tests. The spec's overview and N6 need a narrow exception for this line.

**Option B: keep the app code as is, rely on the signature.** Already in place.
- Pros: no application change.
- Cons:
  - Each test calling `Photo::tags` triggers a rebuild and a notice: about 5–7 per Feature_v2 job, plus Feature_v3 and ImageProcessing. NFR-120-07 would need a higher cap.
  - The notices stop being signals, and the latent bug stays.

**Option C: opt out the 8 classes calling `Photo::tags`.**
- Pros: no application change, no rebuilds.
- Cons: those classes pay per-test fixtures again. Every new test using `Photo::tags` must remember to opt out. The bug stays hidden.

Owner selected A on 2026-11-29. Normative outcome: spec FR-120-14 (the one application change), N6 (exception), S-120-21 (`Tests\Feature_v3\Photo\PhotoTagsTransactionTest`, red before the fix), ADR-120-02 consequences. After the fix, the Tags directory and the other 7 classes calling `Photo::tags` pass on MariaDB 11.4 and SQLite with 0 rebuilds after changes.
