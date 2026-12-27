# Quality Gate – Usage & Troubleshooting

_Last updated: December 27, 2026_

The quality gate for Lychee enforces code style, static analysis, and test coverage standards across both backend (PHP/Laravel) and frontend (Vue3/TypeScript) code. Run the appropriate checks locally before committing changes, and rely on the CI workflow ([.github/workflows/CICD.yml](../../../.github/workflows/CICD.yml)) for enforcement on every push and pull request.

This guide is aligned with the coding conventions defined in [docs/specs/3-reference/coding-conventions.md](../3-reference/coding-conventions.md) and the quality requirements in [AGENTS.md](../../../AGENTS.md).

## Quick Reference

### Full Quality Gate (Both PHP and Frontend Modified)

```bash
vendor/bin/rector process      # Apply the Rector rules (before php-cs-fixer)
vendor/bin/php-cs-fixer fix    # Apply PHP code style fixes
vp check --fix                 # Format (Oxfmt) and lint (Oxlint) the frontend sources
vp run typecheck               # TypeScript type-check (vue-tsc)
php artisan test --filter=<ClassName>   # Tests touched by/related to the change
make phpstan                   # Run static analysis
```

### PHP-Only Changes

```bash
vendor/bin/rector process      # Apply the Rector rules (before php-cs-fixer)
vendor/bin/php-cs-fixer fix    # Apply PHP code style fixes
php artisan test --filter=<ClassName>   # Tests touched by/related to the change
make phpstan                   # Run static analysis (level from phpstan.neon)
```

### Frontend-Only Changes

```bash
vp check --fix                 # Format (Oxfmt) and lint (Oxlint) the frontend sources
vp run typecheck               # TypeScript type-check (vue-tsc)
```

## Commands in Detail

### PHP Backend Quality Checks

#### 1. Rector: `vendor/bin/rector process`

Applies the automated refactorings configured in `rector.php` (type declarations, dead code removal, code quality rules, and the custom `Scripts\Rector\VariableCasingRector`). CI runs `vendor/bin/rector process --dry-run` and fails when Rector would still change a file.

**When to run:**
- Before every commit that touches `.php` files
- Before php-cs-fixer: php-cs-fixer tidies Rector's output (for example it moves the license header back above `declare(strict_types=1);`)

**Configuration:** `rector.php` at repository root; custom rules live in `scripts/Rector/`

**Check only:** `vendor/bin/rector process --dry-run` prints the diff without writing it.

#### 2. Code Style Formatting: `vendor/bin/php-cs-fixer fix`

Applies PSR-4 coding standards and Lychee-specific formatting rules using PHP CS Fixer.

**When to run:**
- Before every commit that touches `.php` files
- After making any PHP code changes
- To fix automated formatting violations

**Configuration:** `.php-cs-fixer.php` at repository root

**Common fixes:**
- Line length adjustments
- Import statement organization
- Spacing and indentation
- Brace placement

#### 3. Tests: `php artisan test --filter=<ClassName>`

Run every test class touched by or related to the change. Never run `php artisan test` unfiltered or a whole `--testsuite=` locally; CI runs the full suite. Never run two test commands concurrently: they share the SQLite test database.

**Test structure:**
- `tests/Unit/` - Unit tests (extend `AbstractTestCase`)
- `tests/Feature_v2/` - Feature/integration tests (extend `Tests\Feature_v2\Base\BaseApiWithDataTest`)
- `tests/Feature_v3/` - v3 API feature tests (extend `Tests\Feature_v3\Base\BaseApiWithDataTest`)

**Coverage expectations:**
- All new code must include tests
- Critical paths require comprehensive test coverage

**Example:**
```bash
php artisan test --filter=AlbumTest
```

#### 4. Static Analysis: `make phpstan`

Runs PHPStan at the level configured in `phpstan.neon` to catch type errors, undefined variables, and other static analysis violations.

**Baseline:** `phpstan-baseline.neon` tracks accepted violations; new code must not add to it.

**When to run:**
- After implementing new features
- After refactoring existing code
- Before committing PHP changes

**Common issues:**
- Type mismatches
- Undefined properties/methods
- Invalid PHPDoc annotations
- Missing return types

**Troubleshooting:**
```bash
vendor/bin/phpstan analyse --memory-limit=2G    # If you need more memory
vendor/bin/phpstan analyse --debug              # For detailed error messages
```

### Frontend Quality Checks

#### 1. Format and lint: `vp check --fix`

Runs Oxfmt (formatting) and Oxlint (lint with safe fixes) through Vite+ on the toolchain scope: `resources/js/`, `resources/sass/`, `e2e/`, `vite.config.ts`, `vite.embed.config.ts`, `playwright.config.ts`. `vp check` without `--fix` only reports (this is what CI runs); `vp fmt` and `vp lint` run one of the two. The global CLI comes from https://viteplus.dev/guide/; without it, `npx vp …` runs the project-local binary.

**When to run:**
- Before every commit that touches frontend files
- After making Vue/TypeScript/CSS changes

**Configuration:** the `fmt`, `lint` and `staged` blocks of `vite.config.ts` (Feature 096, ADR-096-01). Oxlint lints the `<script>` blocks of Vue files; templates are covered by `vue-tsc` and the Vue compiler.

#### 2. Type-check: `vp run typecheck`

Runs `scripts/generate-js-types.sh` (regenerates `auto-imports.d.ts` and `components.d.ts`) and then `vue-tsc --noEmit` across the frontend.

#### 3. Toolchain upgrades: `vp migrate`

`vp migrate` bumps `vite-plus` and the `vite` alias (`@voidzero-dev/vite-plus-core`) to the same version; follow it with `vp check`, `vp run typecheck` and `vp run build`. Dependabot proposes both packages in one group.

## Standards & Conventions

Coding, Vue (v7/v8), and testing standards live only in [coding-conventions.md](../3-reference/coding-conventions.md). Do not restate them here.

## CI Integration

GitHub Actions runs the full quality gate on every push and pull request via `.github/workflows/CICD.yml`.

**CI checks include:**
- PHP CS Fixer (must pass with no changes)
- Rector dry run (must report no pending changes; same `1️⃣ PHP 8.4 - Code Style errors` job as PHP CS Fixer)
- PHPStan at the configured level (must pass with no new violations)
- Full PHPUnit test suite (all tests must pass)
- Frontend formatting and linting
- Frontend type-check

**Required status check for PHP tests:** the workflow runs on every pull request (no paths filter, so required checks always report), and the `1️⃣ PHP tests` job runs only when PHP sources, tests or PHP tooling change (the `php` filter of the `changes` job). When it is skipped, its matrix jobs (`1️⃣ PHP tests / <php> - <db> -- <suite>`) are never created, so branch protection must not require them: it requires `1️⃣ PHP tests result` instead. That job always runs and passes when the tests passed or were skipped because no PHP changed. It fails when they failed, were cancelled, or were skipped although PHP changed (for example after a syntax error), and when change detection failed.

**Before pushing:**
1. Run the appropriate quality checks locally
2. Fix all violations
3. Commit only when checks are green
4. Push to trigger CI validation

## Troubleshooting

### PHP CS Fixer Issues

**Problem:** "Files were modified by cs-fixer"
- **Solution:** Run `vendor/bin/php-cs-fixer fix` locally and commit the changes

**Problem:** Formatting conflicts with IDE
- **Solution:** Configure your IDE to use the project's `.php-cs-fixer.php` configuration

### Rector Issues

**Problem:** "1 file would have been changed (dry-run) by Rector"
- **Solution:** Run `vendor/bin/rector process`, then `vendor/bin/php-cs-fixer fix`, review the diff and commit it

**Problem:** Rector produces broken code (two rules rewriting the same node)
- **Solution:** Write the code in the form Rector already accepts, or skip the rule for that file in the `withSkip()` list of `rector.php` with a comment giving the reason

### PHPStan Issues

**Problem:** "Parameter type mismatch"
- **Solution:** Add proper type hints to method parameters and return types

**Problem:** "Access to undefined property"
- **Solution:** Add PHPDoc annotations or use proper accessor methods

**Problem:** "Memory limit reached"
- **Solution:** Increase memory limit: `vendor/bin/phpstan analyse --memory-limit=2G`

### Test Failures

**Problem:** Database-related test failures
- **Solution:** Reset only the test database: `rm database/database.sqlite && touch database/database.sqlite`, then rerun the scoped tests (migrations apply automatically). **Never** run `migrate:fresh`, `migrate:reset` or `db:wipe`—they destroy the development database.

**Problem:** Random test failures
- **Solution:** Ensure test isolation - each test should clean up after itself

**Problem:** "Class not found" in tests
- **Solution:** Run `composer dump-autoload` to rebuild autoload files

### Frontend Issues

**Problem:** TypeScript type errors
- **Solution:** Check generated types: `php artisan typescript:transform`

**Problem:** Oxfmt or Oxlint findings
- **Solution:** Run `vp check --fix`; a remaining lint error needs a code change

**Problem:** Vue component errors
- **Solution:** Ensure proper Composition API usage (no `await`, use `function` not arrow functions)

## Performance Tips

### Speed Up Local Development

- **Parallel test execution:** PHPUnit runs tests in parallel by default
- **Focused test runs:** Use `--filter` to run specific test classes
- **Cache warming:** Composer and npm cache dependencies automatically
- **Skip heavy tests:** During rapid iteration, focus on unit tests before running full suite

### Optimize CI Runs

- **Cached dependencies:** CI caches Composer and npm dependencies
- **Matrix builds:** Tests run in parallel across PHP versions
- **Fail fast:** CI stops on first failure to save time

## Related Documentation

- [Coding Conventions](../3-reference/coding-conventions.md) - Detailed PHP and Vue3 coding standards
- [Backend Architecture](../4-architecture/backend-architecture.md) - Laravel structure and patterns
- [API Design](../3-reference/api-design.md) - RESTful API conventions
- [AGENTS.md](../../../AGENTS.md) - Development workflow and commit protocol

---

*Last updated: December 27, 2026*
