# Feature 138 Tasks – C2PA Validation

_Status: Done_
_Last updated: 2026-12-23_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.

## Checklist

### I1 – Fixtures and trust files
- [x] T-138-01 – Trust files and tool settings (FR-138-06, D1).
  _Intent:_ `resources/c2pa/settings.toml`; `resources/c2pa/trust/official-anchors.pem`, `legacy-anchors.pem`, `legacy-allowed.sha256.txt`, `legacy-store.cfg`, `README.md`.
  _Verification commands:_ `c2patool --settings resources/c2pa/settings.toml <signed> trust --trust_anchors resources/c2pa/trust/official-anchors.pem` exits 0.
- [x] T-138-02 – Fixtures (FX-138-01 … 04, FX-138-06).
  _Intent:_ `tests/Samples/c2pa/signed.jpg`, `tampered.jpg`, `remote.jpg`, `test-anchors.pem`, `README.md`.
  _Verification commands:_ the four runs listed in the README give `Valid`, `Invalid`, the remote error and `Trusted`.
- [x] T-138-03 – Recorded outputs (FX-138-05).
  _Intent:_ `tests/Samples/c2pa/reports/`: trusted, valid, invalid, AI-generated, hostile values; the three error texts.

### I2 – Storage and settings
- [x] T-138-04 – Enums, migrations, model, config file (DO-138-01, DO-138-02, DO-138-05, FR-138-08).
  _Intent:_ `C2paState`, `C2paTrustList`, `C2paFailure`, `C2paAccess`; `create_photo_c2pa_table`; `add_c2pa_configs`; `PhotoC2pa`; `config/c2pa.php`.
  _Verification commands:_ both migrations up and down on a scratch SQLite database; `make phpstan`.
- [x] T-138-05 – `ConfigManager::hasC2patool()` (FR-138-02).
  _Intent:_ test first (found, not found, cached value, path override), then the method.
  _Verification commands:_ `php artisan test --filter=ConfigManagerC2patoolTest`

### I3 – Report summary
- [x] T-138-06 – `C2paReportTest` (S-138-13, NFR-138-07), failing.
- [x] T-138-07 – `App\Metadata\C2pa\C2paReport`.
  _Verification commands:_ `php artisan test --filter=C2paReportTest`

### I4 – Validator
- [x] T-138-08 – `C2paValidatorTest` and `TrustStoreTest` with `Process::fake` (S-138-01 … 09, NFR-138-02, NFR-138-03), failing.
- [x] T-138-09 – `C2paVerdict`, `C2patool`, `TrustStore` (FR-138-06, D9, D14).
- [x] T-138-10 – `C2paValidator` (FR-138-03, D8).
  _Verification commands:_ `php artisan test --filter=C2paValidatorTest`, `php artisan test --filter=TrustStoreTest`
- [x] T-138-11 – `C2patoolRealBinaryTest` on FX-138-01 … 04, skipped without the binary.
  _Verification commands:_ `php artisan test --filter=C2patoolRealBinaryTest` (with the spike binary on `PATH`)

### I5 – Validation at import
- [x] T-138-12 – `ImportC2paTest` (S-138-01, 05, 07, 08, 10), failing.
- [x] T-138-13 – `SaveC2paVerdict` (upsert, fill-only backfill, pending check, flag change).
- [x] T-138-14 – `Standalone\ValidateC2pa`, `Standalone\StoreC2paVerdict`, DTO field, both pipelines of `Create` (FR-138-04, FR-138-05, NFR-138-01).
  _Verification commands:_ `php artisan test --filter=ImportC2paTest`

### I6 – Rewrites and purge
- [x] T-138-15 – `MarkC2paFileModifiedTest` (S-138-11), failing.
- [x] T-138-16 – `MarkC2paFileModified` and its calls in `EmbedMetadataJob`, `ResizeOriginal`, `Rotate` (FR-138-05).
  _Verification commands:_ `php artisan test --filter=MarkC2paFileModifiedTest` and the existing test classes of the three callers
- [x] T-138-17 – Purge deletes the row, with its test (FR-138-19, S-138-18).

### I7 – Rights
- [x] T-138-18 – `C2paRightsTest` (S-138-19) and `C2paAccess` unit test, failing.
- [x] T-138-19 – `AlbumPolicy::CAN_SEE_C2PA`, `AlbumRightsResource::$can_see_c2pa`, `InitConfig::$c2pa_visibility` (FR-138-09, FR-138-10).
  _Verification commands:_ `php artisan test --filter=C2paRightsTest`

### I8 – Read endpoint and listing flag
- [x] T-138-20 – `C2paReadTest` (S-138-12), failing.
- [x] T-138-21 – `GetC2paRequest`, `C2paController`, `C2paResource`, `C2paResponse`, route (FR-138-11).
  _Verification commands:_ `php artisan test --filter=C2paReadTest`
- [x] T-138-22 – `PhotoDetailsC2paFlagTest` (S-138-14, NFR-138-05), failing.
- [x] T-138-23 – `has_c2pa` in `QueryPhotoDetails`, `PhotoDetailResource`, `PhotoResource`; cache flush on `c2pa_enabled` (FR-138-12, FR-138-20).
  _Verification commands:_ `php artisan test --filter=PhotoDetailsC2paFlagTest`

### I9 – Backfill
- [x] T-138-24 – `ValidateC2paJobTest` and `C2paMaintenanceTest` (S-138-15), failing.
- [x] T-138-25 – `C2paBackfillCandidates`, `ValidateC2paJob` (FR-138-16).
- [x] T-138-26 – `Maintenance\C2pa`, `C2paMaintenanceResource`, three routes.
  _Verification commands:_ `php artisan test --filter=ValidateC2paJobTest`, `php artisan test --filter=C2paMaintenanceTest`

### I10 – Commands
- [x] T-138-27 – `ValidateC2paCommandTest` (S-138-16), failing.
- [x] T-138-28 – `lychee:validate_c2pa` (FR-138-18).
  _Verification commands:_ `php artisan test --filter=ValidateC2paCommandTest`
- [x] T-138-29 – `C2paTrustRefreshTest` with `Http::fake` (S-138-17), failing.
- [x] T-138-30 – `lychee:c2pa_trust_refresh` and its weekly schedule entry (FR-138-07).
  _Verification commands:_ `php artisan test --filter=C2paTrustRefreshTest`

### I11 – Diagnostics
- [x] T-138-31 – `C2patoolCheckTest` (S-138-21), failing.
- [x] T-138-32 – `C2patoolCheck`, registered with the other checks (FR-138-17).
  _Verification commands:_ `php artisan test --filter=C2patoolCheckTest`, `php artisan test --filter=DiagnosticsTest`

### I12 – Docker and CI
- [x] T-138-33 – `c2patool` stage in `Dockerfile` and `Dockerfile-legacy` (FR-138-01, NFR-138-04).
  _Verification commands:_ hadolint on both; `docker build --target c2patool` on both (amd64).
- [x] T-138-34 – The pinned binary installed in the CI test workflow so `C2patoolRealBinaryTest` runs there.

### I13 – v8 badge and drawer section
- [x] T-138-35 – TypeScript types, `c2pa-service.ts`, `v8/utils/c2pa.ts` with its Vitest, hand-built rights, `mergePhotoDetail()` (FR-138-10, FR-138-12).
- [x] T-138-36 – Vitest for the badge and the drawer section (S-138-20), failing.
- [x] T-138-37 – Badge in the photo header and section in `PhotoDetails.vue` (FR-138-13 … 15).
  _Verification commands:_ `vp test run <files>`, `vp check --fix <changed paths>`, `vp run typecheck`

### I14 – v8 Maintenance card and strings
- [x] T-138-38 – `MaintenanceC2pa.vue` with its Vitest, `maintenance-service.ts`, `Maintenance.vue` (FR-138-16).
- [x] T-138-39 – Strings in every locale: settings (`all_settings.php`), photo view, maintenance, diagnostics (NFR-138-06).
  _Verification commands:_ `php artisan test --filter=LangTest`, `php artisan test --filter=ConfigTranslationKeysTest`
- [x] T-138-40 – Frontend gate on the changed paths.
  _Verification commands:_ `vp check --fix <changed paths>`, `vp run typecheck`

### I15 – Documentation and drift gate
- [x] T-138-41 – Knowledge map, roadmap, installation note.
- [x] T-138-42 – Quality gate (php-cs-fixer, touched test classes, PHPStan on PHP 8.6 and 8.4) and drift gate report in plan.md.

### I16 – Releases page of the tool from configuration (owner request, 2026-12-23)
- [x] T-138-43 – Tests: the Diagnostics warning names `c2pa.c2patool_releases_url`; the value defaults to the c2pa-rs releases page and follows `C2PATOOL_RELEASES_URL` (FR-138-17, S-138-21).
  _Verification commands:_ `php artisan test --filter='C2patoolCheckTest|C2paConfigEnvTest'` (red before T-138-44)
- [x] T-138-44 – `c2patool_releases_url` in `config/c2pa.php`; `C2patoolCheck` reads it, its `RELEASES` constant goes.
  _Verification commands:_ `php artisan test --filter='C2patoolCheckTest|C2paConfigEnvTest'`, `vendor/bin/php-cs-fixer fix`, `make phpstan`, `php8.4 vendor/bin/phpstan`

### I17 – Injection in place of `resolve()` (owner request, 2026-12-23)
- [x] T-138-45 – `MarkC2paFileModified` reaches `ResizeOriginal` and `Rotate` by their constructors and `EmbedMetadataJob` by `handle()`; the scheduler hands `ConfigManager` to the filter of the weekly refresh. No behaviour change.
  _Verification commands:_ `php artisan test --filter='EmbedMetadataJobTest|C2paTrustRefreshTest|ResizeOriginal|PhotoRotateTest|MarkC2paFileModifiedTest|ImportC2pa'`, `make phpstan`, `php8.4 vendor/bin/phpstan`

### I18 – Translations (owner request, 2026-12-23)
- [x] T-138-46 – The 69 strings of the feature translated in the 24 locales besides English (NFR-138-06), with the wording each locale already uses for the Lightroom and XMP strings.
  _Verification commands:_ `php -l` on the 72 files, values read back through PHP and compared, `php artisan test --filter='LangTest|ConfigTranslationKeysTest'`

### I19 – One verdict per file (Q-138-09 B, 2026-12-23)
- [x] T-138-47 – Spec (D16, D17, FR-138-04, 05, 11, 12, 16, 18, 19, DO-138-01, S-138-22 … 25), ADR-138-01 decision 4, Q-138-09 resolved.
- [x] T-138-48 – Tests first: `C2paVersionsTest` (S-138-22 … 25); the existing C2PA test classes write and read rows keyed by size variant; the job and candidates by variant (S-138-15); Rotate carries the verdict (S-138-11); purge of every version (S-138-18).
  _Verification commands:_ `php artisan test --filter='C2paVersionsTest|ImportC2paTest|ValidateC2paJobTest|C2paMaintenanceTest|ValidateC2paCommandTest|MarkC2paFileModifiedTest|C2paReadTest|PhotoDetailsC2paFlagTest|PhotoRotateTest|ResizeOriginalTest|EmbedMetadataJobTest'` (red before T-138-49 … 51)
- [x] T-138-49 – Storage and reader: migration edited in place (`size_variant_id`), `PhotoC2pa::size_variant()`, `SizeVariant::c2pa()`, `Photo::c2pa()` removed, `C2paVerdictOfPhoto` (D17), `SaveC2paVerdict` by variant.
  _Verification commands:_ migration up and down on a scratch SQLite database, `make phpstan`
- [x] T-138-50 – Writers: `StoreC2paVerdict` after `CreateRawSizeVariant` in both pipelines and `ValidateC2pa` in the version pipeline (FR-138-04); `MarkC2paFileModified` by variant, `Rotate` carries the verdict (FR-138-05); purge (FR-138-19).
  _Verification commands:_ `php artisan test --filter='C2paVersionsTest|ImportC2paTest|MarkC2paFileModifiedTest|PhotoRotateTest|ResizeOriginalTest|EmbedMetadataJobTest|PhotosToBeDeletedDTOTest'`
- [x] T-138-51 – Readers: read endpoint, listing flag (FR-138-11, 12), candidates, job by variant, maintenance card, command (FR-138-16, 18).
  _Verification commands:_ `php artisan test --filter='C2paReadTest|PhotoDetailsC2paFlagTest|ValidateC2paJobTest|C2paMaintenanceTest|ValidateC2paCommandTest|SizeVariantVersionGuardTest'`
- [x] T-138-52 – Quality gate on every touched class (C2PA, version, purge, guard), PHPStan 8.6 and 8.4, php-cs-fixer; knowledge map; drift note in plan.md.
- [x] T-138-53 – CI on PostgreSQL (2026-12-23): `trust_revision` is `char(16)`, which PostgreSQL pads with spaces, so the 13-character test value `an-older-list` read back as `an-older-list   `. `ValidateC2paJobTest` and `ValidateC2paCommandTest` use a 16-character revision, as every real one is (D9).
  _Verification commands:_ `php artisan test --filter='ValidateC2paJobTest|ValidateC2paCommandTest'` on SQLite and on a local `postgres:18` container (`DB_CONNECTION=pgsql`), red before on PostgreSQL

### I20 – Review of PR #5169 (2026-12-24)
- [x] T-138-54 – Read endpoint: the photo must be in the listing this user gets (`IsPhotoListed`), so not one waiting for moderation nor a hidden reject (FR-138-11).
- [x] T-138-55 – `ValidateC2paJob` flags a file rewritten while it was checked, a re-check of one stores nothing (`StoredFileState`, FR-138-16); `EmbedMetadataJob` flags before it refreshes the statistics (FR-138-05); `StoreC2paVerdict` runs after `ReplaceOriginalWithBackup` (FR-138-04).
- [x] T-138-56 – Validator: the revision is that of the list used; a tool PHP cannot start is a failure (FR-138-03). Refresh: a cut certificate is refused (FR-138-07).
- [x] T-138-57 – `--recheck` goes past files it cannot check (FR-138-18); Diagnostics before the migrations and its advice (FR-138-17); `algorithmicMedia` is not AI; settings that flush the photo listings flush the search cache (FR-138-08).
- [x] T-138-58 – v8: badge for admins where no album is open, scrolling summary (FR-138-13); the button stub of `MaintenanceC2pa.test.ts` declares its event.
- [x] T-138-59 – Help of `c2pa_trust_refresh_enabled` in the 25 locales and the migration; documentation.
- [x] T-138-60 – Quality gate.
  _Verification commands:_ `php artisan test --filter='C2pa|C2patool|EmbedMetadataJobTest|PhotoRotateTest|ResizeOriginalTest|ManagedCacheSearchListingInvalidatorTest|UpdateSettingsTest|LangTest|ConfigTranslationKeysTest'`, `vp check --fix <changed paths>`, `vp run typecheck`, `make phpstan`, `php8.4 vendor/bin/phpstan`

### I21 – Korean (2026-12-24)
- [x] T-138-61 – The 69 strings of the feature in `lang/ko`, the locale master added with PR #5174 (NFR-138-06).
  _Verification commands:_ `php artisan test --filter='LangTest|ConfigTranslationKeysTest'`

### I22 – Second review of PR #5169 (2026-12-24)
- [x] T-138-62 – AI flag from any eligible action; failures of ingredients in the summary (seen on the real tool: a file altered inside an ingredient is `Invalid` with only `ingredient.manifest.mismatch`, listed under `ingredientDeltas`).
- [x] T-138-63 – Anchors told apart by file, not by content (`TrustStore::anchorsIdentity()`); `--recheck` reads one batch at a time (`recheckBatches()`); a failed refresh leaves no temporary file.
- [x] T-138-64 – v8 asks through the album that holds the photo (scoped search); documentation.
  _Verification commands:_ as T-138-60

## Notes / TODOs

- No migration test (owner's standing rule): run the migrations up and down on a scratch SQLite database.
- `C2patoolRealBinaryTest` is skipped where `c2patool` is absent, as the ExifTool-dependent tests are; it is not a quarantine.
- Pass changed paths to `vp check --fix`, never the whole tree.
- Never run two test commands at once (shared SQLite database).
