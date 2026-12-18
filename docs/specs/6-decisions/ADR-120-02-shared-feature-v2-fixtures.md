# ADR-120-02: Feature_v2 fixtures built once per PHPUnit process

- **Status:** Accepted
- **Date:** 2026-11-29
- **Related features/specs:** Feature 120 (docs/specs/4-architecture/features/120-test-suite-speedup/spec.md)
- **Related open questions:** Q-120-03, Q-120-04, Q-120-05, Q-120-06

## Context

`BaseApiWithDataTest::setUp()` builds the same fixture set for every Feature_v2 test: 7 users, 2 groups, 9 albums, 9 photos with size variants, permissions, statistics and the `owner_id` config. That takes 829 queries, 0.23 s with Xdebug off and 2.33 s under Xdebug coverage. About 215 classes (1,391 tests) extend it. Each test runs inside a transaction (`DatabaseTransactions`) that is rolled back afterwards. The `RequiresEmpty*` traits check, before every test, that their tables are empty. After every test they delete what remains.

Laravel's `setUpTraits()` begins the test's transaction, then runs the `setUp<Trait>()` hooks and registers the `tearDown<Trait>()` hooks. The rollback is registered first, so it runs before the trait teardowns.

A Feature_v2 run is a single PHPUnit process with a single database. Only 4 Feature_v2 classes do not extend `BaseApiWithDataTest`. One class (`WebAuthnCredentialMigrationTest`) changes the schema, which commits the open transaction on MariaDB. Other suites (Unit, Precomputing, …) also use `RequiresEmpty*` traits and may share a process with Feature_v2 in a local `--filter` run.

## Decision

1. **Build once.** A process-wide holder (`tests/Support/SharedFixtures.php`) builds the fixture set at most once per PHPUnit process, and commits it. Every subclass of `Tests\Feature_v2\Base\BaseApiWithDataTest` shares it, whatever its suite: Feature_v2, Feature_v3 (whose base extends it), ImageProcessing, Webshop, AssistedVision and 6 Unit classes (Q-120-05 A). The holder keys the set by the class that declares the builder, so another builder never reuses it. The build happens when the first test of a sharing class starts, before its transaction. The build empties the guarded tables first and runs on the real clock. The builder stays in `BaseApiWithDataTest`.
2. **Roll back per test.** Every test still runs in its own rolled-back transaction, so a test's changes to fixture rows never outlive it.
3. **Fresh instances.** A snapshot (`serialize()`) is taken right after the build. Each test restores its own copies (`unserialize()`), with no query and no instance shared between tests.
4. **Check before each sharing test.** Outside the test's transaction, the holder compares a signature of the guarded tables with the post-build signature. The signature is the row count per table, plus the highest `id` and the highest `updated_at` where the table has them. The highest `id` was added after CI run 46302962071: a same-count replacement in `photos_tags` had gone unnoticed. On a mismatch, the holder rebuilds and writes one STDERR line naming the previous test and the changed tables.
5. **Release for everyone else.** Before each test of a class that does not share (any suite), outside its transaction, the holder removes present fixtures and restores `owner_id`. `RequiresEmpty*` checks and exact counts behave as before. The next sharing test rebuilds.
6. **Opt-out.** A `BaseApiWithDataTest` subclass can opt out; `WebAuthnCredentialMigrationTest` is the first. It builds the fixtures per test inside its transaction and checks and cleans the guarded tables, as before.
7. **Process boundaries.**
   - On suite load, `LoadedSubscriber` empties the guarded tables, which covers interrupted runs.
   - When the run finishes, a PHPUnit subscriber releases the fixtures and prints `Shared fixtures: <n> builds, <m> after changes`.
8. **Hook point.** `AbstractTestCase::setUpTraits()` calls the holder (ensure or release) before Laravel begins the transaction. It is the one entry point shared by every suite.
9. **One process per job.** CI does not run PHPUnit in parallel (Q-120-04 A).

## Consequences

### Positive
- About 6 fixture builds per Feature_v2 run instead of 1,391. Each build costs 0.23 s with Xdebug off.
- A test that commits by accident no longer poisons later tests silently. The next sharing test detects the change, rebuilds and names the culprit.
- Local scoped runs gain the same speedup.

### Negative
- The fixtures are committed while the process runs. A run killed mid-way leaves them in the test database until the next suite load removes them.
- Changes that keep every row count and every `updated_at` are not detected, for example raw updates committed by an implicit commit. They are rare in Feature_v2, and the pre-feature design did not detect them either between tests.
- Rows created by a test get IDs above the fixture IDs for the whole process, instead of fresh per-test IDs.
- A new Feature_v2 class that changes the schema must opt out. This is documented in the coding conventions.
- Faker's `unique()` state lives in the test's container, which every test rebuilds, so it does not see the committed fixture rows. A factory column with a unique index therefore adds a random suffix to its Faker value (`UserFactory` username and email, `UserGroupFactory` name). Without one, a test that creates many users can draw a fixture user's email, as a CI run on 2026-12-17 did.
- Application code that commits a caller's transaction now leaks into the shared fixtures instead of being cleaned up silently. The first CI run found one such call, a stray `DB::commit()` in `PhotoController::tags()`, removed by FR-120-14 (Q-120-06 A).

## Alternatives Considered

- **Q-120-03 A: build once per test class.** Leaks stay inside one class, but the fixtures are built about 215 times (about 50 s more per job with Xdebug off).
- **Q-120-03 B: keep per-test fixtures and trim the reload queries.** No lifecycle change, but the gain is unknown and some sources sit in application code.
- **Q-120-04 B: parallel workers.** Each worker would need its own database and uploads directory. The owner deferred it: "we are using the same database, this would possibly create inter dependencies."

## Security / Privacy Impact

None. The test database only.

## Operational Impact

- Local and CI runs print the summary line, and a notice for every rebuild after a change.
- After an interrupted local run, the next run's suite load cleans the test database; no manual step is needed.

## Links

- Related spec sections: `docs/specs/4-architecture/features/120-test-suite-speedup/spec.md#functional-requirements` (FR-120-07..13), NFR-120-06..08, Appendix A.6, Appendix D
- Related ADRs: ADR-120-01
- Related issues / PRs: –
