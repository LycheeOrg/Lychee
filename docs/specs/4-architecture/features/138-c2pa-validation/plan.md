# Feature Plan 138 – C2PA Validation

_Linked specification:_ [spec.md](spec.md)
_Linked tasks:_ [tasks.md](tasks.md)
_Status:_ Implemented (drift gate passed 2026-12-22)
_Last updated:_ 2026-12-22

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only once the spec's normative sections capture them.

## Vision & Success Criteria

A viewer the administrator allows sees, on a photo that carries Content Credentials, whether they hold, who signed them and how the file was made (G2). Success: every upload made while the validator is available gets a verdict taken on the uploaded file (G1); no import fails or reaches the network because of validation (G3); older photos can be checked and re-checked (G4).

## Scope Alignment

- **In scope:** FR-138-01 … 20, NFR-138-01 … 07, S-138-01 … 21.
- **Out of scope:** N1 … N9 of the spec (signing, refusing uploads, remote manifests, search and filters, v7, API v2, MCP, ingredient tree, leaving signed originals untouched, showing the verdict of older versions, edition gate).

## Dependencies & Interfaces

- **New dependency, approved by the owner on 2026-12-22 (Q-138-01 A):** `c2patool` 0.27.23 (contentauth/c2pa-rs, MIT / Apache-2.0) in both Docker images. Rationale: reference validator; no PHP implementation is trustworthy enough for a security verdict (ADR-138-01). amd64: release archive, SHA-256 `7b8a09f85eeb4c8fe96ce00ffb6985209ebbb05fc39d6c13224a8b33547ba2a4`. arm64: `cargo install c2patool --version 0.27.23 --locked` in the build-only image `rust:1.100.1-slim-trixie@sha256:bdf548b9314415469f081d13981d641e7720fb716ca288af2006993cdf8fd819`, with `make` and `perl` installed there (the crate compiles its own OpenSSL). No Composer or npm package is added; nothing but the binary reaches the runtime image.
- **Persistence change, approved with the answers (2026-12-22):** new table `photo_c2pa`; five new `configs` rows. No existing table is altered.
- **Trust lists shipped in the repository:** `c2pa-org/conformance-public` (CC-BY-4.0), interim list (Apache-2.0, `contentauth/verify-site`).
- Templates in the code base: Feature 132 (`StoreLightroomEdit`, `SaveLightroomEdit`, `ExtractXmpDataJob`, `Maintenance\LightroomEdits`, `lychee:extract_xmp_data`, `GetLightroomEditRequest`, `AlbumPolicy::canSeeLightroom`, `QueryPhotoDetails`), `ConfigManager::hasExiftool()`, `ExiftoolVersionCheck`, the `exiftool` Docker stage.
- ADRs reviewed: ADR-121-01, ADR-126-01, ADR-126-04 (per-photo file lock), ADR-132-01.

## Assumptions & Risks

- **Assumptions:** the scheduler runs on the instance (else the trust lists stay at the shipped snapshot); `storage/app` is writable.
- **Risks / Mitigations:**
  - The tool's error wording changes in a later release → the version is pinned in the images; unknown text becomes an `unreadable` failure, never a wrong state; the real-binary test catches it on a bump.
  - No file signed by a certificate of a real trust list was at hand → the trusted path is tested with the development certificate chain as anchors (FX-138-04); the operator checks one real file by hand (exit criteria).
  - arm64 build time of the Rust stage → measured in I12; the stage is cached by Docker layer.
  - Tests need the tool → logic is tested with `Process::fake`; only one class needs the binary and is skipped without it.

## Implementation Drift Gate

Run after the last task: map every FR and NFR to code and tests in a table appended to this plan, rerun the commands of each increment, record findings and lessons here.

## Increment Map

1. **I1 – Fixtures and trust files**
   - _Goal:_ FX-138-01 … 06; `resources/c2pa/settings.toml` and `resources/c2pa/trust/*` with their README (FR-138-06).
   - _Steps:_ make the fixtures with the spike binary (no time-stamp authority); record the tool's outputs; copy the lists fetched in the spike.
   - _Commands:_ `c2patool` runs listed in `tests/Samples/c2pa/README.md`.
   - _Exit:_ files in place, the four fixtures give `Valid`, `Invalid`, remote error and `Trusted` (with FX-138-04).
2. **I2 – Storage and settings**
   - _Goal:_ DO-138-01, DO-138-02, DO-138-05; `ConfigManager::hasC2patool()` (FR-138-02, FR-138-08).
   - _Steps:_ enums; migration for the table; migration for the configs; model; `config/c2pa.php`; `hasC2patool()` with its test; run both migrations up and down on a scratch SQLite database.
   - _Commands:_ `php artisan test --filter=ConfigManagerC2patoolTest`, `php artisan test --filter=ConfigTranslationKeysTest` (after I14), `make phpstan`.
3. **I3 – Report summary**
   - _Goal:_ `C2paReport` (FR-138-14 data, NFR-138-07, S-138-13).
   - _Steps:_ unit tests from FX-138-05 first, then the class.
   - _Commands:_ `php artisan test --filter=C2paReportTest`.
4. **I4 – Validator**
   - _Goal:_ `C2patool`, `TrustStore`, `C2paValidator`, `C2paVerdict` (FR-138-03, FR-138-06, D8, D9; S-138-01 … 09).
   - _Steps:_ `Process::fake` tests first (states, two runs, failures, commands asserted for NFR-138-02/03); real-binary test class, skipped without the tool; then the classes.
   - _Commands:_ `php artisan test --filter=C2paValidatorTest`, `--filter=TrustStoreTest`, `--filter=C2patoolRealBinaryTest`.
5. **I5 – Validation at import**
   - _Goal:_ `SaveC2paVerdict`, `Standalone\ValidateC2pa`, `Standalone\StoreC2paVerdict`, DTO field, `Create` pipelines (FR-138-04, FR-138-05 import part, NFR-138-01; S-138-01, 05, 07, 08, 10).
   - _Commands:_ `php artisan test --filter=ImportC2paTest`.
6. **I6 – Rewrites and purge**
   - _Goal:_ `MarkC2paFileModified` called by `EmbedMetadataJob`, `ResizeOriginal`, `Rotate`; purge (FR-138-05, FR-138-19; S-138-11, S-138-18).
   - _Commands:_ `php artisan test --filter=MarkC2paFileModifiedTest`, the existing `EmbedMetadataJobTest`, `ResizeOriginalTest`, rotate and purge tests.
7. **I7 – Rights**
   - _Goal:_ `C2paAccess`, `AlbumPolicy::CAN_SEE_C2PA`, `AlbumRightsResource`, `InitConfig` (FR-138-09, FR-138-10; S-138-19).
   - _Commands:_ `php artisan test --filter=C2paRightsTest`.
8. **I8 – Read endpoint and listing flag**
   - _Goal:_ `GetC2paRequest`, `C2paController`, `C2paResource`, `C2paResponse`, route; `has_c2pa` in `QueryPhotoDetails`, `PhotoDetailResource`, `PhotoResource`; cache flush on `c2pa_enabled` (FR-138-11, FR-138-12, FR-138-20, NFR-138-05; S-138-12, S-138-14).
   - _Commands:_ `php artisan test --filter=C2paReadTest`, `--filter=PhotoDetailsC2paFlagTest`.
9. **I9 – Backfill**
   - _Goal:_ `C2paBackfillCandidates`, `ValidateC2paJob`, `Maintenance\C2pa`, `C2paMaintenanceResource`, routes (FR-138-16; S-138-15).
   - _Commands:_ `php artisan test --filter=ValidateC2paJobTest`, `--filter=C2paMaintenanceTest`.
10. **I10 – Commands**
    - _Goal:_ `lychee:validate_c2pa`, `lychee:c2pa_trust_refresh`, schedule entry (FR-138-07, FR-138-18; S-138-16, S-138-17).
    - _Commands:_ `php artisan test --filter=ValidateC2paCommandTest`, `--filter=C2paTrustRefreshTest`.
11. **I11 – Diagnostics**
    - _Goal:_ `C2patoolCheck` (FR-138-17; S-138-21).
    - _Commands:_ `php artisan test --filter=C2patoolCheckTest`, `--filter=DiagnosticsTest`.
12. **I12 – Docker and CI**
    - _Goal:_ `c2patool` stage in `Dockerfile` and `Dockerfile-legacy`; the pinned binary installed in the CI test workflow (FR-138-01, NFR-138-04).
    - _Commands:_ hadolint on both files (`docker run --rm -i hadolint/hadolint hadolint --failure-threshold warning - < Dockerfile`); `docker build --target c2patool` for both files on amd64.
    - _Note:_ the arm64 branch is built by CI only (native arm runner).
13. **I13 – v8 badge and drawer section**
    - _Goal:_ types in `lychee.d.ts`, `c2pa-service.ts`, `v8/utils/c2pa.ts`, the badge, the drawer section (FR-138-10 v8 part, FR-138-13 … 15; S-138-20).
    - _Commands:_ `vp test run <files>`, `vp check --fix <changed paths>`, `vp run typecheck`.
14. **I14 – v8 Maintenance card and strings**
    - _Goal:_ `MaintenanceC2pa.vue`; strings in every locale (settings, gallery, maintenance, diagnostics) (FR-138-16 v8 part, NFR-138-06).
    - _Commands:_ `php artisan test --filter=LangTest`, `--filter=ConfigTranslationKeysTest`, Vitest, typecheck.
15. **I15 – Documentation and drift gate**
    - _Goal:_ knowledge map, roadmap, installation note, drift gate report here.
    - _Commands:_ full quality gate of AGENTS.md on the touched test classes; `php8.4 vendor/bin/phpstan`.
16. **I16 – Releases page of the tool from configuration** (owner request, 2026-12-23)
    - _Goal:_ `c2patool_releases_url` in `config/c2pa.php` (environment variable `C2PATOOL_RELEASES_URL`), read by `C2patoolCheck` in place of its constant (FR-138-17; S-138-21).
    - _Commands:_ `php artisan test --filter='C2patoolCheckTest|C2paConfigEnvTest'`, `make phpstan`, `php8.4 vendor/bin/phpstan`.
17. **I17 – Injection in place of `resolve()`** (owner request, 2026-12-23)
    - _Goal:_ no service location in the application code the feature added: constructor injection in `ResizeOriginal` and `Rotate`, `handle()` injection in `EmbedMetadataJob`, a container-called filter for the weekly refresh.
    - _Commands:_ the test classes of the touched code, PHPStan on both PHP versions.
18. **I18 – Translations** (owner request, 2026-12-23)
    - _Goal:_ NFR-138-06: the feature's strings translated in every locale.
    - _Commands:_ `php artisan test --filter='LangTest|ConfigTranslationKeysTest'`.
19. **I19 – One verdict per file** (Q-138-09 B, 2026-12-23, after the merge of Features 134, 136, 137)
    - _Goal:_ D16, D17: `photo_c2pa` keyed by the checked size variant (migration edited in place: the branch is unreleased); the version pipeline validates and stores like a new photo; every photo-level read through `C2paVerdictOfPhoto`; the backfill job takes a size variant (FR-138-04, 05, 11, 12, 16, 18, 19; S-138-11, 15, 18, 22 … 25).
    - _Steps:_ tests first (new `C2paVersionsTest`, the existing classes moved to rows keyed by variant), then storage and reader, then the writers (pipes, marks, Rotate, purge), then the readers (endpoint, flag, candidates, job, card, command).
    - _Commands:_ the C2PA test classes plus `PhotoVersionUploadTest`, `PhotoVersionManualUploadTest`, `PhotoVersionRawTest`, `PhotosToBeDeletedDTOTest`, `SizeVariantVersionGuardTest`; `vendor/bin/php-cs-fixer fix`, `make phpstan`, `php8.4 vendor/bin/phpstan`; the migration up and down on a scratch SQLite database.
    - _Risk:_ ValidateC2pa runs under the photo's file lock in the version pipeline (up to two runs of 60 s at worst): accepted, like the generation of the variants that already runs there.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-138-01 … 06, 09 | I4 / T-138-08 … 11 | `C2paValidatorTest`, `C2patoolRealBinaryTest` |
| S-138-07, 08, 10 | I5 / T-138-12 … 14 | `ImportC2paTest` |
| S-138-11, 18 | I6 / T-138-15 … 17 | `MarkC2paFileModifiedTest`, purge test |
| S-138-12, 14 | I8 / T-138-20 … 23 | `C2paReadTest`, `PhotoDetailsC2paFlagTest` |
| S-138-13 | I3 / T-138-06, 07 | `C2paReportTest` |
| S-138-15 | I9 / T-138-24 … 26 | `ValidateC2paJobTest`, `C2paMaintenanceTest` |
| S-138-16, 17 | I10 / T-138-27 … 30 | command tests |
| S-138-19 | I7 / T-138-18, 19 | `C2paRightsTest` |
| S-138-20 | I13, I14 / T-138-35 … 40 | Vitest |
| S-138-21 | I11 / T-138-31, 32 | `C2patoolCheckTest` |

## Analysis Gate

2026-12-22 (agent):
1. Specification completeness: pass (goals, FR-138-01 … 20, NFR-138-01 … 07, three mock-ups, answers folded in, no Clarifications section).
2. Open questions: pass (Q-138-01 … 08 resolved; ADR-138-01 written and indexed).
3. Plan alignment: pass (links, success criteria match G1 … G4).
4. Tasks coverage: pass (table below; tests before code in each increment; success, validation and failure branches listed in S-138-01 … 21).
5. Working agreements: pass. The new dependency and the new table were approved by the owner with the answers of 2026-12-22 and are recorded above; no fallback beyond what the owner chose (the interim list is Q-138-02 A); ADR-121-01, ADR-126-01, ADR-126-04 and ADR-132-01 reviewed. Deviation noted: no migration test (owner's standing rule), the migrations are run up and down by hand.
6. Tooling: pass (commands listed per increment).

| FR | Tasks |
|----|-------|
| FR-138-01 | T-138-33, T-138-34 |
| FR-138-02 | T-138-04, T-138-05 |
| FR-138-03 | T-138-08 … 11 |
| FR-138-04 | T-138-12 … 14 |
| FR-138-05 | T-138-13, T-138-15, T-138-16 |
| FR-138-06 | T-138-01, T-138-09 |
| FR-138-07 | T-138-29, T-138-30 |
| FR-138-08 | T-138-04, T-138-22, T-138-39 |
| FR-138-09 | T-138-18, T-138-19 |
| FR-138-10 | T-138-18, T-138-19, T-138-35 |
| FR-138-11 | T-138-20, T-138-21 |
| FR-138-12 | T-138-22, T-138-23, T-138-35 |
| FR-138-13 | T-138-36, T-138-37 |
| FR-138-14 | T-138-06, T-138-07, T-138-36, T-138-37 |
| FR-138-15 | T-138-36, T-138-37 |
| FR-138-16 | T-138-24 … 26, T-138-38 |
| FR-138-17 | T-138-31, T-138-32 |
| FR-138-18 | T-138-27, T-138-28 |
| FR-138-19 | T-138-17 |
| FR-138-20 | T-138-20, T-138-22 |

## Exit Criteria

- Every task of [tasks.md](tasks.md) is `[x]`; the touched PHP test classes, `LangTest`, `ConfigTranslationKeysTest`, Vitest and typecheck are green; PHPStan clean on PHP 8.6 and 8.4; php-cs-fixer and `vp check` applied to the changed paths.
- hadolint passes on both Dockerfiles and the `c2patool` stage builds on amd64 for both.
- Knowledge map, roadmap and ADR index updated; drift gate recorded here.
- Operator: full image build in CI (arm64 included); one upload of a file signed by a real device or application (for example a recent phone photo) showing `trusted`; a v8 browser pass (guest, user, owner, admin; narrow screen; RTL).

## Intent Log

- 2026-12-22: owner asked for "C2PA validation of photos" on branch `c2pa`. Agent surveyed the import pipeline, php-exif, ExifTool usage, the Docker build matrix and the places that rewrite originals; searched the web, GitHub and Packagist for validators and trust lists; wrote a draft spec and Q-138-01 … 08. Owner answered `A A A C A A A A`.
- 2026-12-22, spike after the answers: downloaded `c2patool` 0.27.23 (checksum verified against the GitHub release digest) into the session scratchpad, ran it with an isolated `HOME` on its own sample, on a Lychee sample signed with its development certificate, on a tampered copy, on a remote-only copy with a local listener, and on one public C2PA test file; fetched the trust lists with `c2patool init trust --legacy` and from GitHub. Results are in the spec ("Spike results"). Signing the first sample used the time-stamp authority named in the tool's sample manifest (one request to DigiCert); the fixtures are made without it.
- 2026-12-22, implementation, same session: I1 … I15 in order. Fixtures made with the spike binary (`tests/Samples/c2pa/README.md` has the commands). Tests ran against a scratch SQLite database (`DB_DATABASE=<scratchpad>/test138.sqlite`), never the shared one. The TypeScript transform was run once to read its output, the definitions file restored and the new types applied by hand. Docker: hadolint from the `hadolint/hadolint` image; stages built with the Dockerfile on standard input, so without build context. Local Docker images left behind: `lychee-c2patool-stage:{dockerfile,dockerfile-legacy,source}`, `lychee-c2patool-source-build:test`.
- Commands used for the survey: `gh api` on `contentauth/c2pa-rs`, `c2pa-org/conformance-public`, `c2pa-org/public-testfiles`; `curl` on Packagist and crates.io; `exiftool -JUMBF:all` on `tests/Samples`.
- 2026-12-23, after the merge of `master`: owner asked what happens without an internet connection, and for the releases page of `c2patool` to come from configuration, overridable by environment, instead of a constant in `C2patoolCheck`. Answer recorded in `docs/specs/3-reference/image-processing.md` (validation never uses the network; only the trust list refresh does, and a failed refresh keeps the lists in use). Change: FR-138-17, S-138-21 and DO-138-05 updated, increment I16 (T-138-43, T-138-44).
- 2026-12-23, same day: owner asked to avoid `resolve()` where injection is possible (I17: the four calls the feature had added in application code) and to translate the strings instead of leaving English copies (I18: 69 strings in 24 locales, applied by a script that only replaces values still equal to English and verified by reading the files back through PHP). French keeps `Source` and `Actions`, which are the French words. `AlbumPolicy::canSeeC2pa` keeps `app(ConfigManager::class)` like the rest of that class, which is also built with `new`.
- 2026-12-23, merge of `master` (Features 134, 136, 137 via #5145, Lightroom #5172) into `c2pa`: conflicts resolved, the C2PA pipes moved into `Create::importStandalone`, tests moved to `photo_version_checksums`, table-count tests bumped. Agent raised Q-138-09 (spec N8 had deferred versions); owner answered B: one verdict per file (I19).

## Implementation Drift Gate Report

2026-12-22 (agent). Every task of tasks.md is done; the commands of each increment were rerun at the end.

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-138-01, NFR-138-04 | `Dockerfile`, `Dockerfile-legacy` (stages `c2patool-amd64`, `c2patool-arm64`, `c2patool`), `.github/actions/install-c2patool` | hadolint on both files; `docker build --target c2patool` on both, and `--target c2patool-arm64` built on amd64; the binaries run |
| FR-138-02 | `ConfigManager::hasC2patool()`, `c2patoolBinary()`; `2026_12_22_000002_add_c2pa_configs` | `ConfigManagerC2patoolTest` |
| FR-138-03, NFR-138-02, NFR-138-03 | `App\Metadata\C2pa\{C2paValidator, C2patool, C2patoolRun, C2paVerdict}`, `resources/c2pa/settings.toml` | `C2paValidatorTest`, `C2patoolRealBinaryTest`, `TrustStoreTest` |
| FR-138-04, NFR-138-01 | `Standalone\ValidateC2pa`, `Standalone\StoreC2paVerdict`, `SaveC2paVerdict`, `Create` (both pipelines), `StandaloneDTO::$c2pa_verdict` | `ImportC2paTest`, `ImportC2paRealBinaryTest` |
| FR-138-05 | `MarkC2paFileModified`, called by `EmbedMetadataJob`, `ResizeOriginal`, `Rotate`; `StoreC2paVerdict::isCheckedFileRewritten()` | `MarkC2paFileModifiedTest`, `ImportC2paTest`, `ResizeOriginalTest`, `EmbedMetadataJobTest`, `PhotoRotateTest` |
| FR-138-06 | `TrustStore`, `resources/c2pa/trust/*` | `TrustStoreTest`, `C2patoolRealBinaryTest` |
| FR-138-07 | `TrustListRefresher`, `Console\Commands\C2paTrustRefresh`, `Console\Kernel`, `config/c2pa.php` | `C2paTrustRefreshTest` |
| FR-138-08 | the config migration, `SettingsController` (`V8_CONFIGS`, listing-cache keys), `lang/*/all_settings.php` | `ConfigTranslationKeysTest`, `PhotoDetailsC2paFlagTest` |
| FR-138-09, FR-138-10 | `AlbumPolicy::canSeeC2pa()`, `C2paAccess`, `AlbumRightsResource`, `InitConfig`; v8 `adaptAlbumChildTile.ts`, `adaptCategoryTile.ts`, `LycheeState.ts` | `C2paRightsTest`, `c2pa.test.ts` |
| FR-138-11, FR-138-20, NFR-138-07 | `GetC2paRequest`, `C2paController`, `C2paResource`, `C2paResponse`, `C2paReport`, route in `api_v3.php` | `C2paReadTest`, `C2paReportTest` |
| FR-138-12, NFR-138-05 | `QueryPhotoDetails::photosWithC2pa()`, `PhotoDetailResource`, `PhotoResource`; v8 `adaptPhotoTile.ts` | `PhotoDetailsC2paFlagTest`, `adaptPhotoTile.lightroom.test.ts` |
| FR-138-13 … 15 | `C2paBadge.vue`, `C2paPanel.vue`, `useC2pa()`, `v8/utils/c2pa.ts`, `c2pa-service.ts`, `PhotoHeader.vue`, `PhotoDetails.vue` | `C2paBadge.test.ts`, `C2paPanel.test.ts`, `c2pa.test.ts` |
| FR-138-16 | `C2paBackfillCandidates`, `ValidateC2paJob`, `Admin\Maintenance\C2pa`, `C2paMaintenanceResource`; v8 `MaintenanceC2pa.vue` | `ValidateC2paJobTest`, `C2paMaintenanceTest`, `MaintenanceC2pa.test.ts` |
| FR-138-17 | `Diagnostics\Pipes\Checks\C2patoolCheck` | `C2patoolCheckTest` |
| FR-138-18 | `Console\Commands\ImageProcessing\ValidateC2pa`, `C2paCheckMode` | `ValidateC2paCommandTest`, `ValidateC2paJobTest` |
| FR-138-19 | `PhotosToBeDeletedDTO`, the table's foreign key | `MarkC2paFileModifiedTest::testTrashKeepsTheRowAndThePurgeDeletesIt` |
| NFR-138-06 | `lang/<26 locales>/{gallery,maintenance,all_settings}.php` | `LangTest`, `ConfigTranslationKeysTest` |

**Results of the last runs.** PHP: the 16 test classes of the feature, 180 passed and, with `c2patool` on the `PATH`, the 13 of `C2patoolRealBinaryTest` and `ImportC2paRealBinaryTest` (a signed upload through the whole pipeline reads as valid, and so does its stored file checked later); with the touched classes of other features 500 passed. With the real tool on the `PATH`, every class under `Tests\ImageProcessing` (what the CI jobs now run with it): 566 passed, 20 skipped as before, and the four local failures already known on a clean tree (`PhotoEditTest` ×2, which pass with `TIMEZONE=UTC`; `PhotoZipUploadTest` ×2). PHPStan clean on PHP 8.6 and 8.4; php-cs-fixer clean. Frontend: 144 files, 1069 tests passed; `vp check --fix` on the changed paths and `vp run typecheck` clean. Both migrations were run down and up on a scratch SQLite database.

**Drift found and folded into the spec (low impact, no question raised).**
- The answer of the read endpoint is `{ verdict }`, not `{ credentials }`: the static analysis reads a parameter named "credentials" as a secret.
- The badge opens a popover with the summary panel instead of opening the details drawer: the drawer can be turned off on an instance, the credentials would then be unreachable. The drawer shows the same panel (FR-138-13, FR-138-14).
- `Rotate` marks the photo whatever its variants: it re-creates all of them (FR-138-05).
- `unsupported` is not logged: it is expected for media the tool does not know (TE-138-01).
- The arm64 build needs `make` and `perl` in the Rust stage (found by building it; FR-138-01).
- CI installs the tool on the ImageProcessing jobs only, where the real-binary class lives.
- `C2paCheckMode`, `TrustListRefresher` and `C2patoolRun` were added to the catalogue.

**Deviations from the working agreements, for the record.**
- For I9 and I10 the code and its tests were written in the same step, the code first; every other increment had its tests first.
- To validate the CI change, every class under `Tests\ImageProcessing` was run once locally through a namespace filter, which is that suite in all but name.
- The session's temporary folder was partly cleaned while the work was going on: the spike binary was lost and restored from the Docker stage built in I12 (same SHA-256 lineage: the pinned release archive). A first run "with the real tool" of the upload tests had in fact run without it and was redone.

**Not verified here.** The arm64 image build (CI only; its stage was built on amd64). A file signed by a certificate of the official or interim list. The v8 UI in a browser. MySQL and PostgreSQL runs of the new test classes (CI).

**Lessons.** Tests that depend on a tool outside the repository should say when they were skipped: a skipped class reads as green. Language files do not share one indentation (tabs in some locales): scripts that insert strings must take the indentation from the file.

**2026-12-23, I19 (Q-138-09 B, one verdict per file).** Code: migration edited in place (`size_variant_id`), `PhotoC2pa`, `SizeVariant::c2pa()`, `C2paVerdictOfPhoto` (new), `SaveC2paVerdict`, `MarkC2paFileModified` (`do()` by variant, `takeVerdict()`/`carryOver()` for `Rotate`), `StoreC2paVerdict`, `Create` (both pipelines), `Rotate`, `EmbedMetadataJob`, `ResizeOriginal`, `PhotosToBeDeletedDTO`, `C2paBackfillCandidates`, `ValidateC2paJob`, `Admin\Maintenance\C2pa`, `lychee:validate_c2pa`, `C2paController`, `QueryPhotoDetails`; `Photo::c2pa()` removed. Tests: new `C2paVersionsTest` (S-138-18, 22 … 24), `C2paVersionsRawTest` (S-138-25, Imagick), `C2paVerdictOfPhotoTest` (D17); eleven existing classes moved to rows keyed by variant. Runs (scratch SQLite): 468 passed in the C2PA, version, upload, details, purge and guard classes, 13 real-binary tests passed with `c2patool` 0.27.23 on the `PATH`; `SearchV3ParityTest::testTierTwoReproducesV2sPerPhotoScalars` fails with the local `TIMEZONE` and passes with `TIMEZONE=UTC` (known, not this change). The migration ran up, down and up on a scratch SQLite database. PHPStan 8.6 and 8.4 clean; php-cs-fixer. Drift: `StoreC2paVerdict` now runs after `CreateRawSizeVariant`, no longer before `SetParent`; the second `PhotoSaved` it sends for a manifest replaces that ordering (FR-138-04, FR-138-12, folded into the spec). Not verified: MySQL and PostgreSQL (CI); a development database that already ran the old migration must roll back the two C2PA migrations and run them again. Follow-up the same day (T-138-53): CI on PostgreSQL failed `testRecheckNeverJudgesAFileLycheeRewrote`, a 13-character test revision padded by `char(16)`; the tests now use 16 characters. Every C2PA class then ran green on a local `postgres:18` container, the 13 real-binary tests included.

**2026-12-24, I20 (review of PR #5169).** Prompt: "See comments and fix." Every finding of the review was checked against the code. Fixed: the 17 threads, the six smaller documentation and test remarks and the order of `StoreC2paVerdict` (T-138-54 … 60). Choices: a rewrite during the check is noticed by comparing the file before and after (`StoredFileState`) rather than by `PhotoFileLock`, which `EmbedMetadataJob` does not take and which would make an edit wait for a validation; a failed re-check gets no new column, the command goes past it. Not changed: `Rotate` keeps the verdict in memory while it re-creates the variants. Losing it needs the insert to fail right after the variant and its hashes were written, the hash of the upload is handed over the same way, and the photo is then unchecked, which the backfill picks up.

**2026-12-24, I22 (second review of PR #5169).** Prompt: "check comments". Fixed: T-138-62 … 64. Not changed: an owner who edits a photo while its import still runs on a queue could have metadata embedded before the verdict has its row, which would then miss the flag. The reviewer could not establish that such an edit is possible, and it takes embedding (off by default) within the seconds of one import.

## Follow-ups / Backlog

- Search token and album filter by state; badge on album tiles (N4).
- Leaving signed originals untouched (Q-138-06 B) and signing what Lychee changes (Q-138-06 C).
- The verdict of each version in the versions drawer of Feature 134 (N8).
- The ingredient tree (Q-138-07 C).
- A build of `c2patool` for installations outside Docker is theirs to install; the documentation names the release page.
