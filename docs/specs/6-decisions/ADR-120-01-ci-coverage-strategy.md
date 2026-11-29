# ADR-120-01: CI coverage with PCOV, collected on the SQLite jobs only

- **Status:** Accepted
- **Date:** 2026-11-29
- **Related features/specs:** Feature 120 (docs/specs/4-architecture/features/120-test-suite-speedup/spec.md)
- **Related open questions:** Q-120-01, Q-120-02

## Context

The PHP test matrix runs 27 jobs: 8 suites on SQLite, MariaDB and PostgreSQL on PHP 8.5, plus Install on PHP 8.4. Every job installs Xdebug (`coverage: xdebug`), runs PHPUnit with `XDEBUG_MODE=coverage` against `phpunit.ci.xml` (clover and text reports), and uploads to Codecov.

Xdebug coverage instruments every executed PHP line. On a local probe it multiplied `BaseApiWithDataTest::setUp()` by 11 (0.21 s to 2.35 s) and the whole probe run by 5.5. The SQL share stayed at 2–3% (Feature 120 spec, Appendix A.2 and A.3). The Feature_v2 test step took 73.3 minutes on master (run 45723620995). The three databases took about the same time, so the cost is PHP instrumentation, not the database.

CI reports line coverage only; branch and path coverage are not used. The three databases run mostly the same lines; only code that branches on the database driver differs.

## Decision

1. **PCOV.** Every job that collects coverage installs PCOV (`coverage: pcov`, `ini-values: pcov.directory=app`), and Xdebug is not loaded. The test step no longer sets `XDEBUG_MODE=coverage`. This covers the PHP test jobs and the `lang` job in `CICD.yml`. The owner approved PCOV as a CI dependency (Q-120-01 A). No Composer change.
2. **SQLite jobs only.** The SQLite jobs collect coverage and upload `clover.xml` to Codecov. The MariaDB and PostgreSQL jobs use `coverage: none`, run PHPUnit with `--no-coverage`, and skip the Codecov step. They still run every test. `codecov.yml` waits for the 9 uploads that remain (`codecov.notify.after_n_builds`, previously 27): 8 suites on PHP 8.5 plus Install on PHP 8.4. The SQLite jobs skip no test that another database runs (spec Appendix A.7).
3. **Fail loudly.** On a job that collects coverage, a missing or empty `clover.xml` after the test step fails the job, so a broken driver setup cannot pass unnoticed.

## Consequences

### Positive
- Coverage overhead drops from Xdebug's instrumentation to PCOV's line recording on the SQLite jobs, and to nothing on the other two thirds of the jobs.
- Codecov still receives every suite once, with the same report format.
- Shorter jobs also shorten the queue for the rest of the matrix.

### Negative
- Lines reached only on MariaDB or PostgreSQL are no longer counted, so Codecov's project figure may drop slightly. These are the non-SQLite branches of 57 driver checks in 17 files of `app/`.
- `codecov.notify.after_n_builds` must change whenever the set of uploading jobs changes. A value that is too high means Codecov never reports.
- PCOV and Xdebug can count slightly different lines as executable. The Feature_v2 total may shift (NFR-120-04 allows 1 percentage point).
- No branch or path coverage is available in CI. It was not used before.

## Alternatives Considered

- **Q-120-01 B: keep Xdebug.** Coverage produced exactly as before, but the coverage jobs stay about 5× slower.
- **Q-120-02 B: all jobs collect coverage.** Codecov unchanged; the overhead stays on every job.
- **Q-120-02 C: coverage on master pushes only.** Fastest pull requests, but no patch coverage or Codecov status on pull requests, and master stays slow.

## Security / Privacy Impact

None. Coverage reports contain source line hits only. The Codecov token handling does not change; fewer jobs use it.

## Operational Impact

- Fewer runner-minutes (baseline 675 per run for the PHP test jobs). Shorter queue waits.
- A developer who needs coverage locally installs PCOV (`php8.4-pcov`) or runs with `XDEBUG_MODE=coverage`. `phpunit.ci.xml` works with either driver.

## Links

- Related spec sections: `docs/specs/4-architecture/features/120-test-suite-speedup/spec.md#functional-requirements` (FR-120-01, FR-120-02), NFR-120-04, NFR-120-05, Appendix A
- Related ADRs: ADR-120-02
- Related issues / PRs: –
