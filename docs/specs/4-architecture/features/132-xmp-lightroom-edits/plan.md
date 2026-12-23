# Feature Plan 132 – XMP Import and Lightroom Edits

_Linked specification:_ [spec.md](spec.md)
_Linked tasks:_ [tasks.md](tasks.md)
_Status:_ Complete (#5114 merged 2026-12-13, #5117 merged 2026-12-14, owner closed the feature 2026-12-18)
_Last updated:_ 2026-12-18

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria

Every imported photo keeps its Lightroom develop edit (G1); SE instances show it in a v8 drawer and export it as a preset to the users two settings name (G2); the XMP rating and colour label become Lychee values on every edition (G3); old photos catch up through a maintenance card (G4). Success: S-132-01 … 25 covered by green tests; `make phpstan`, `php-cs-fixer`, `vp check`, `vp run typecheck`, `LangTest`, `ConfigIntegrityTest`, `ConfigTranslationKeysTest` green; no photo lost because of XMP data (NFR-132-01); no extra query on ratios or buckets tiers (NFR-132-02).

## Scope Alignment

- **In scope:** FR-132-01 … 18; ADR-132-01; Feature 129 amendments (purple).
- **Out of scope:** N1 … N7 (writing back to files, rendering edits, other XMP fields, v7/MCP, artisan backfill, sidecars in the backfill, custom label sets).

## Dependencies & Interfaces

- `lychee-org/php-exif` ^2.0 (already upgraded, commit 3f018176f): `Reader::factory(type, path, xmpSidecar, logger)`, `Exif::$xmp`, `Xmp::$rating`/`$label`/`$lightroomEdit`, `LightroomEdit::__construct(array $rawSettings)`, `toPreset()`. No new dependency.
- Feature 129: `photo_album.cull_status`/`colour_label`, `ColourLabel`, `CullStatus`, `PhotoCullingChanged`, `RecomputeAlbumStatsJob`, v8 `culling.ts` constants (`COLOUR_LABELS`, `COLOUR_LABEL_BG/TEXT/FRAME/SHADOW`), `PhotoThumbPanelControl.vue` filter labels.
- Ratings (Feature 009/059): `photo_ratings`, `statistics.rating_sum/count`, `photos.rating_avg`, `RecomputePhotoBucketsJob`, `PhotoRatingChanged`; `App\Actions\Photo\Rating`.
- Photo create pipeline: `App\Actions\Photo\Create` (standalone, live-partner and duplicate paths), `Shared\SaveStatistics`, `Shared\SetParent`.
- v3 details tier: `QueryPhotoDetails`, `PhotoDetailResource`, `mergePhotoDetail()` (`resources/js/v8/utils/adaptPhotoTile.ts`), managed cache invalidators (`PhotoSaved`).
- Album rights: `App\Http\Resources\Rights\AlbumRightsResource`, `AlbumPolicy`, v8 `adaptAlbumChildTile.ts`, `adaptCategoryTile.ts`.
- Maintenance: `MaintenanceRequest`, `maintenance_processing_limit`, `resources/js/services/maintenance-service.ts`, `resources/js/v8/views/admin/Maintenance.vue`, `MaintenanceRow.vue`.
- Settings: `BaseConfigMigration`, `config_categories`, `ConfigIntegrity::SE_FIELDS`, `lang/*/all_settings.php`.

## Assumptions & Risks

- **Assumptions:** exiftool is available locally to build fixtures FX-132-01 … 03 (`/usr/bin/exiftool`); `fin de journée.jpg` (270 KB, edit with crop) is a valid base for them.
- **Risks / Mitigations:**
  - Existing upload tests using `night.jpg`, `jxl.jxl`, `undefined-exif-tag.jpg` start creating owner ratings → run the upload suites after I6 and adjust assertions that count ratings (record each change in the tasks notes).
  - `xmpSidecar: true` changes EXIF filling without exiftool (Q-132-06 A) → covered by the sidecar fixture test; the exiftool path keeps its merge.
  - `Rating::do` side effects (embed job, exception that deletes the photo) → extract the rating write into a helper shared with `Rating::do`, without the embed and without throwing out of the pipe (NFR-132-01).
  - Managed cache serving a stale `has_lightroom_edits` → `PhotoSaved` after a backfilled edit; `lightroom_enabled` change flushes photo listings (FR-132-18).
  - Translations in 22 locales → English copies, `LangTest`; purple named by hand where obvious.
  - Purple widens Feature 129 → all colour constants live in `culling.ts`, typed `Record<App.Enum.ColourLabel, …>`, so `vp run typecheck` finds every missing entry once types are regenerated.

## Implementation Drift Gate

Run after T-132-* are all `[x]`: map each FR/S to classes and tests in a table appended here, rerun the commands of the Exit Criteria, log divergences in open-questions.md.

### Drift gate report – 2026-12-13 (agent)

Commands rerun: `vendor/bin/php-cs-fixer fix` (1 file realigned), `make phpstan` (no errors), `vp check --fix` on the changed frontend files, `vp run typecheck` (green), `vp test` (93 files, 682 tests), `php artisan test` on the new and related classes (387 + 455 tests, incl. 37 `Album::head` classes and the upload suites), the 13 new classes again on `php8.4` (127 tests).

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-132-01 | `Metadata\Extractor` (`xmpSidecar: true`, `$xmp_rating`, `$xmp_label`, `$lightroom_settings`) | `ExtractorXmpTest`, `ImportXmpMappingTest::testServerImportReadsTheSidecar` |
| FR-132-02, 15, 16 | `Pipes\Shared\StoreLightroomEdit`, `XmpData\SaveLightroomEdit`, `Create` (3 paths), migration `000001` | `ImportLightroomEditTest` |
| FR-132-03, 04 | `Pipes\Shared\ApplyXmpData`, `XmpData\ApplyXmpMapping`, `WriteRating` (from `Rating`), `ColourLabel::fromXmpLabel()` | `ImportXmpMappingTest`, `ColourLabelTest`, rating classes unchanged and green |
| FR-132-05, 06 | migrations `000002`, `000003`, `ConfigIntegrity::SE_FIELDS`, `lang/*/all_settings.php` | `ConfigIntegrityTest`, `ConfigTranslationKeysTest`, `LangTest`, edition cases in the classes above and below |
| FR-132-07 … 09 | `AlbumPolicy::canSeeLightroom` / `canExportLightroomPreset`, `LightroomAccess`, `AlbumRightsResource`, v8 adapters | `LightroomRightsTest`, `LightroomAccessTest` |
| FR-132-10 | `LightroomController::show`, `GetLightroomEditRequest`, `LightroomEditResource`, `LightroomEditResponse` | `LightroomEditTest`, `LightroomEditResourceTest` |
| FR-132-11 | `LightroomController::preset`, `GetLightroomPresetRequest` | `LightroomPresetTest` |
| FR-132-12, 14 | `Maintenance\LightroomEdits`, `ExtractXmpDataJob`, `MaintenanceLightroomEdits.vue`, `maintenance-service.ts` | `LightroomEditsMaintenanceTest`, `ExtractXmpDataJobTest` |
| FR-132-13 | `LightroomEditDrawer.vue`, `LightroomToneCurve.vue`, `v8/utils/lightroomEdit.ts`, `composables/photo/lightroom.ts`, `Dock.vue`, `PhotoPanel.vue`, Escape in 4 views, `KeybindingsHelp.vue` | `lightroomEdit.test.ts` (groups, formats, controls) |
| FR-132-17 | `ColourLabel::PURPLE`, `culling.ts`, `PhotoThumbPanelControl.vue`, `gallery.php` | `ColourLabelTest`, `PhotoColourLabelTest`, `SearchCullingTokensTest`, `culling.test.ts`, `PhotoThumbPanelControl.test.ts`, `PhotoRatingOverlay.test.ts` |
| FR-132-18 | `QueryPhotoDetails`, `PhotoDetailResource`, `PhotoResource`, `mergePhotoDetail()`, `SettingsController::PHOTO_LISTING_COARSE_FLUSH_CONFIGS` | `PhotoDetailsLightroomFlagTest`, `adaptPhotoTile.lightroom.test.ts` |

Divergences, low impact, fixed in the spec: FR-132-10 (own membership rule instead of the asset request's), DO-132-04 (groups as snake_case arrays), FR-132-18 and NFR-132-02 (one query per page instead of an `EXISTS` per row). No high- or medium-impact divergence.

Coverage gaps (follow-ups, no automated test): the drawer and maintenance card components are not mounted in a Vitest; the D9 mutual exclusion watchers and the Escape order are untested; nothing checked in a browser (SE and free, smart album, preset import into Lightroom).

Unrelated finding: `PhotoZipUploadTest` fails on local PHP 8.6 only (`Safe\fclose()` on a zip entry stream in `SafeZipExtractor`), green on PHP 8.4.

## Increment Map

1. **I1 – Schema, enum, settings**
   - _Goal:_ `photo_lightroom_edits` (DO-132-01), `PhotoLightroomEdit` model and `Photo::lightroom_edit()`, `LightroomAccess` (DO-132-02), six settings in `Image Processing` (FR-132-06), `ConfigIntegrity::SE_FIELDS`, `lang/*/all_settings.php`.
   - _Steps:_ unit test for the `LightroomAccess` ladder first; migrations (no migration tests, run on the dev DB); integrity and translation keys.
   - _Commands:_ `php artisan test --filter=LightroomAccessTest`, `--filter=ConfigIntegrityTest`, `--filter=ConfigTranslationKeysTest`, `--filter=LangTest`, `make phpstan`.
2. **I2 – Purple and label names (backend)**
   - _Goal:_ `ColourLabel::PURPLE`, `ColourLabel::fromXmpLabel()` (Appendix A) (FR-132-04, FR-132-17, DO-132-06).
   - _Steps:_ unit test for the mapping (case, trim, localised, unknown) and a v2 `Photo::colourLabel` + `label:purple` search case first; then enum; `php artisan typescript:transform`.
   - _Commands:_ `--filter=ColourLabelTest`, the Feature 129 colour label and search test classes, `make phpstan`.
3. **I3 – Purple in v8 (Feature 129 surfaces)**
   - _Goal:_ UI-132-05: `culling.ts` constants, filter label map, `gallery.php` keys in every locale (FR-132-17).
   - _Commands:_ Vitest for `culling.ts`, `vp check --fix` on changed files, `vp run typecheck`, `--filter=LangTest`.
4. **I4 – Extractor reads XMP and sidecars**
   - _Goal:_ FR-132-01: `xmpSidecar: true` on every reader, `Extractor::$xmp_rating`, `$xmp_label`, `$lightroom_settings`; fixtures FX-132-01 … 03.
   - _Steps:_ build fixtures with exiftool (personal data checked); unit tests on `Extractor::createFromFile()` first.
   - _Commands:_ `--filter=ExtractorXmpTest`, `make phpstan`.
5. **I5 – Store the edit at import**
   - _Goal:_ FR-132-02, FR-132-16, NFR-132-01, NFR-132-03: pipe `Shared\StoreLightroomEdit` on the standalone, live-partner and duplicate-resync paths.
   - _Steps:_ ImageProcessing tests S-132-01, 02, 10 (edit part), 11, 21, 22 first.
   - _Commands:_ `--filter=ImportLightroomEditTest`, `make phpstan`.
6. **I6 – Apply rating, reject and label at import**
   - _Goal:_ FR-132-03, FR-132-04: one `App\Actions\Photo\XmpData\ApplyXmpMapping` (owner rating through a rating helper shared with `Rating::do`, reject, label), called by a pipe after `StoreLightroomEdit`.
   - _Steps:_ tests S-132-03 … 10 first; extract the rating helper (no embed job), keep `Rating::do` behaviour (its tests green); then the existing upload suites with rated samples.
   - _Commands:_ `--filter=ImportXmpMappingTest`, `--filter=PhotoRatingSyncTest`, `--filter='PhotoAddTest|PhotosAddHandlerImagickTest|PhotosAddHandlerGDTest|RawUploadImagickTest|ImportFromServerTest|SyncTest'`, `make phpstan`.
7. **I7 – Abilities and album rights**
   - _Goal:_ FR-132-07, FR-132-08, FR-132-09: `AlbumPolicy::CAN_SEE_LIGHTROOM`, `CAN_EXPORT_LIGHTROOM_PRESET`, `AlbumRightsResource` fields, v8 adapters.
   - _Steps:_ tests for each level × user kind, smart album at `owner`, `none`, not SE, disabled (S-132-18) first.
   - _Commands:_ `--filter=LightroomRightsTest`, `make phpstan`, `vp run typecheck`.
8. **I8 – Lightroom endpoint**
   - _Goal:_ FR-132-10, DO-132-04: `GetLightroomEditRequest`, `LightroomEditResource` (+ value-object resources), `LightroomEditResponse`, route `support:se`.
   - _Steps:_ Feature_v3 tests S-132-12 … 15 first.
   - _Commands:_ `--filter=LightroomEditTest`, `make phpstan`.
9. **I9 – Preset endpoint**
   - _Goal:_ FR-132-11, NFR-132-05: `GetLightroomPresetRequest`, controller, route without JSON middleware.
   - _Steps:_ tests S-132-16, 17 first.
   - _Commands:_ `--filter=LightroomPresetTest`, `make phpstan`.
10. **I10 – Details-tier flag**
    - _Goal:_ FR-132-18, DO-132-07: `PhotoDetailResource::$has_lightroom_edits`, `PhotoResource::$has_lightroom_edit`, `mergePhotoDetail()`, cache flush on `lightroom_enabled` change.
    - _Steps:_ tests S-132-25 first; Vitest for the merge.
    - _Commands:_ `--filter=PhotoDetailsLightroomFlagTest`, the existing details-tier test classes, `make phpstan`, Vitest, `vp run typecheck`.
11. **I11 – Maintenance backfill**
    - _Goal:_ FR-132-12, FR-132-14: `Maintenance\LightroomEdits` (check/do), `ExtractXmpDataJob`, route, v8 card, service, `maintenance.php` strings.
    - _Steps:_ tests S-132-19, 20 first.
    - _Commands:_ `--filter=LightroomEditsMaintenanceTest`, `--filter=ExtractXmpDataJobTest`, `make phpstan`, `vp run typecheck`, `--filter=LangTest`.
12. **I12 – v8 Lightroom drawer**
    - _Goal:_ FR-132-13, UI-132-01, UI-132-02: service call, `LightroomEditDrawer.vue` (groups, zero values omitted, tone curve SVG), dock button, `d` key, mutual exclusion with details, keybindings help row, preset download, strings.
    - _Steps:_ Vitest for grouping/omission and button/key rules (S-132-24) first.
    - _Commands:_ Vitest, `vp check --fix` on changed files, `vp run typecheck`, `--filter=LangTest`.
13. **I13 – Docs and drift gate**
    - _Goal:_ knowledge map, roadmap, drift gate report; full quality gate.

14. **I14 – One `Verify` per request (owner approval 2026-12-13, "then let's do that")**
    - _Goal:_ `Verify::class` becomes a `scoped` binding and `VerifyInterface` its alias, so a constructor that injects it before the route middleware run (`QueryPhotoDetails` through `PhotoChildrenController`) shares the instance `ResolveVerify` stores, instead of building a second one (three queries). Octane and queue workers flush it after each operation (`FlushTemporaryContainerInstances`), like `ConfigManager`. `ResolveVerify` reuses the container's instance; `QueryPhotoDetails` takes `VerifyInterface` in its constructor.
    - _Steps:_ failing `ResolveVerifyTest` cases first (same instance before and after the middleware; a new one after `forgetScopedInstances()`), then the binding, the middleware and the injection; rerun every class that swaps the edition (`RequireSE`, `RequirePro`, `VerifyInterface` instances, `LoadedSubscriber`).
    - _Commands:_ `php artisan test --filter=ResolveVerifyTest`, the edition-swapping classes, `make phpstan`.

15. **I15 – Label names from the translations (owner directive 2026-12-13)**
    - _Goal:_ `ColourLabel::fromXmpLabel()` matches the label against `gallery.filter.colour_<colour>` in every locale of `config('app.supported_locale')` instead of a table in code; `colour_purple` and `label_purple` translated in every locale (English copies so far), so purple matches in every language.
    - _Steps:_ `ColourLabelTest` first (localised words from the lang files, a language added at run time is matched), then the enum and the translations.
    - _Commands:_ `php artisan test --filter='ColourLabelTest|ImportXmpMappingTest|ExtractXmpDataJobTest|LangTest'`, `make phpstan`.

16. **I16 – Backfill failures (Q-132-11 A)**
    - _Goal:_ `photo_lightroom_edits.failure` (`XmpReadFailure`) set by `ExtractXmpDataJob` when it cannot read the file; `check` returns `{ unchecked, failed }`; `POST Maintenance::lightroomEditsRetry`; card shows both and a retry button.
    - _Steps:_ failing `LightroomEditsMaintenanceTest` and `ExtractXmpDataJobTest` cases first; `failure` added to migration `000001` (owner: merged, not a migration of its own; dev and test DBs synced by scratch script); enum, model, `SaveLightroomEdit`, job, controller, route, resource; v8 card, service, strings.
    - _Commands:_ `php artisan test --filter='LightroomEditsMaintenanceTest|ExtractXmpDataJobTest|ImportLightroomEditTest|LangTest'`, `make phpstan`, `vp run typecheck`.

22. **I22 – PR #5114 review (CodeRabbit review 6321817615 on 2c1929abd)** (I17 … I21 are in tasks.md)
    - _Goal:_ 16 of the 19 findings fixed (T-132-64 … 73): rating write against the database and fill-only under lock; backfill fills only, maps before the row, detects reads php-exif reports to its logger, rotates retries, leaves out trashed photos, no `failed()` helper; resync announces a gained or lost edit; preset route without Accept check; settings test in Unit; channel radio group keyboard; stale drawer replies ignored; mobile overlay marked for the wheel guard; maintenance card errors without response; histogram after the details arrive. The other 3 were decided by the owner (T-132-74 … 76): Q-132-18 A (v8 applies the visibility level per photo in smart albums, the level in `InitConfig`), Q-132-19 C (the album's owner when v2 sends no photo owner; `HeadAlbumResource::$owner_id`), Q-132-20 A (narrow screens keep Nuxt UI's closed start, documented).
    - _Steps:_ every fix test first (red cases listed per task), then code; spec FR-132-03, 11 … 14, 18, UI-132-01, S-132-27 … 31.
    - _Commands:_ `vendor/bin/php-cs-fixer fix`, `make phpstan`, `vp check --fix <changed files>`, repo-wide `vp check`, `vp run typecheck`, full `vp test`, `php artisan test --filter='WriteRatingTest|ImportXmpMappingTest|ExtractXmpDataJobTest|ImportLightroomEditTest|LightroomEditsMaintenanceTest|LightroomPresetTest|LightroomSettingsTest|PhotoRating…|Rating…|LightroomEditTest|LightroomRightsTest|PhotoDetailsLightroomFlagTest'`.

25. **I25 – Backfill command (owner 2026-12-13, Q-132-23 … 25 A)**
    - _Goal:_ `lychee:extract_xmp_data {batches=1} {--retry}` (FR-132-20, CLI-132-01): sync queue checks `batches` × `maintenance_processing_limit` candidates itself, any other driver queues them all; candidate queries moved out of `Maintenance\LightroomEdits` into `Actions\Photo\XmpData\XmpBackfillCandidates`, used by both.
    - _Steps:_ failing `ExtractXmpDataCommandTest` (factory photos, no files: the job records `missing_file`, no upload) first; candidates class (controller tests stay green); command; docs (`1-concepts/photos.md`, knowledge map).
    - _Commands:_ `php artisan test --filter='ExtractXmpDataCommandTest|LightroomEditsMaintenanceTest|ExtractXmpDataJobTest'`, `make phpstan`, `vendor/bin/php-cs-fixer fix`.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-132-01, 02 | I5 / T-132-12, 13 | `ImportLightroomEditTest` |
| S-132-03 | I4, I6 / T-132-10, 11, 17 | sidecar fixture, server import |
| S-132-04 … 09 | I6 / T-132-15, 16 | `ImportXmpMappingTest` |
| S-132-10 | I5, I6 / T-132-12, 17 | duplicate resync |
| S-132-11 | I5, I6 / T-132-12, 15 | failing writer |
| S-132-12 … 15 | I8 / T-132-21 … 23 | `LightroomEditTest` |
| S-132-16, 17 | I9 / T-132-24, 25 | `LightroomPresetTest` |
| S-132-18 | I7 / T-132-18 … 20 | `LightroomRightsTest` |
| S-132-19, 20 | I11 / T-132-29, 30 | `LightroomEditsMaintenanceTest`, `ExtractXmpDataJobTest` |
| S-132-21, 22 | I5 / T-132-12 | edition loss, cascade |
| S-132-23 | I2, I3 / T-132-05 … 09 | purple |
| S-132-24 | I12 / T-132-32, 34 | Vitest |
| S-132-25 | I10 / T-132-26 … 28 | `PhotoDetailsLightroomFlagTest` |
| S-132-27 | I22 / T-132-66 | `ExtractXmpDataJobTest` |
| S-132-28 | I22 / T-132-65 | `LightroomEditsMaintenanceTest` |
| S-132-29 | I22 / T-132-67 | `ImportLightroomEditTest` |
| S-132-30 | I22 / T-132-64 | `WriteRatingTest` |
| S-132-31 | I22 / T-132-68 | `LightroomPresetTest` |
| S-132-32 | I22 / T-132-74 | `LightroomRightsTest`, `lightroomEdit.test.ts` |
| S-132-33 | I22 / T-132-75 | `LightroomRightsTest`, `lightroomEdit.test.ts` |
| S-132-34 | I24 / T-132-79, 80 | `ImportLightroomEditTest` |
| S-132-35 … 37 | I25 / T-132-83 … 85 | `ExtractXmpDataCommandTest` |

## Analysis Gate

Run 2026-12-13 by the agent (spec, plan, tasks, open questions, ADR-129-01 … 03, ADR-132-01, AGENTS.md).

1. Specification completeness — **pass**: goals, FR-132-01 … 18, NFR-132-01 … 05 filled; Q-132-01 … 10 folded into the normative sections; ASCII mock-ups UI-132-01 … 05.
2. Open questions review — **pass**: no `Open` row; ADR-132-01 covers the cross-feature decision (Feature 129 write gate, purple) and is linked from the spec and open questions. D1/D2 (raw storage, NULL marker) stay lightweight decisions inside this feature.
3. Plan alignment — **pass**: plan links spec and tasks; dependencies and success criteria use the spec's IDs.
4. Tasks coverage — **pass**: every FR maps to at least one task (FR-132-01 T-132-10/11; 02 T-132-12/13; 03/04 T-132-15 … 17; 05 T-132-13, 16, 30; 06 T-132-03; 07/08 T-132-18/19; 09 T-132-20; 10 T-132-21 … 23; 11 T-132-24/25; 12 T-132-29/30; 13 T-132-32 … 35; 14 T-132-31; 15/16 T-132-12; 17 T-132-05 … 09; 18 T-132-26 … 28); tests precede implementation in every increment; success, validation and failure branches listed per scenario.
5. Working-agreement compliance — **pass**: spec first, questions logged before asking, test-first tasks, no new dependency (php-exif upgrade already approved and committed), helpers keep control flow flat (`LightroomAccess::allows()`, `ColourLabel::fromXmpLabel()`, `ApplyXmpMapping` steps). ADR-129-01 … 03 reviewed: the import writes on `photo_album` rows only (ADR-129-01), never touches grants (ADR-129-02), and rejects go through the same hide scope (ADR-129-03).
6. Tooling readiness — **pass**: commands listed per increment; results recorded here.

Findings: none blocking.

## Exit Criteria

- All T-132-* `[x]`; S-132-01 … 25 covered by green tests.
- `vendor/bin/php-cs-fixer fix`, `make phpstan`, `vp check --fix` (changed files only), `vp run typecheck`, scoped `php artisan test --filter=…` for every touched class, `LangTest`, `ConfigIntegrityTest`, `ConfigTranslationKeysTest` green.
- `php artisan typescript:transform` rerun after resource changes.
- Knowledge map and roadmap updated; drift gate report appended.

## Follow-ups / Backlog

- Confirm the CJK label names of Appendix A with real Lightroom exports.
- An artisan command for very large backfills (N5) if the maintenance card proves too slow.

## Intent Log

- 2026-12-13: owner asked for XMP and Lightroom support after the php-exif 2.0 upgrade. Agent ran three Explore sweeps (ratings/labels/import pipeline; rights/SE/settings; v3 routes/maintenance/v8 UI), read php-exif `Xmp`, `LightroomEdit`, `Reader`, drafted spec and Q-132-01 … 08. Owner answers: 01 B (+ edit stored on every edition), 02 A, 03 C + B, 04 B, 05 A, 06 A, 07 B (rating optional), 08 D (own drawer). Follow-ups Q-132-09 (A + B, key `d`) and Q-132-10 (A + card description). ADR-132-01 written; Feature 129 FR-129-03, N1, N2 amended.
- 2026-12-13: owner asked why the pipes used `resolve()`. Switched `StoreLightroomEdit` and `ApplyXmpData` to constructor injection (readonly, like `ExtractColourPalette`) and `ExtractXmpDataJob::handle()` to method injection; its tests run it with `dispatchSync`. Import, backfill and upload classes green, phpstan clean.
- 2026-12-13: owner asked why `QueryPhotoDetails` resolved `Verify` instead of injecting it, then about Octane; approved I14 (scoped `Verify`, alias `VerifyInterface`, `ResolveVerify` reuses it, `QueryPhotoDetails` injects it). Owner also asked that `has_lightroom_edits` always be sent, all false while edits are not shown (FR-132-18 updated).
- 2026-12-13: owner: the label names must come from the localisation, not a hardcoded table, so new languages work (I15).
- 2026-12-13: owner: count the photos the backfill could not read, apart from those without data; Q-132-11 answered A (I16).
- 2026-12-13: owner: no abstract base for the two Lightroom requests, keep two standalone request files. `AbstractLightroomRequest` left unused, awaiting approval to delete.
- 2026-12-13: owner: merge the `failure` column into migration `000001`. `2026_12_13_000004` removed; dev MySQL and SQLite test DB keep the column, their `migrations` row for 000004 deleted by scratch script (`migrate:status`: nothing pending).
- 2026-12-13: owner: the Lightroom requests work with ids, no photo or album load. Photo never loaded (policy takes the photo id, reads `owner_id` only at level `owner` in an album without owner; preset reads the title column); album loaded lean for non-admins only, for `CAN_ACCESS` (as `GetPhotoAssetRequest`). Unknown photo id: 403 (not in the album) instead of 404.
- 2026-12-13: owner: no `Mod Lightroom` category, the settings go in `Image Processing`. Migration `2026_12_13_000002_create_lightroom_category` removed, `000003` files the six settings under `Image Processing` (orders 47–52); `Mod Lightroom` names dropped from `lang/*/all_settings.php`. SQLite test DB synced (settings moved, category and migration rows deleted). The dev MySQL DB had meanwhile been taken back to batch 208 (Feature 129 and 132 migrations pending), not by the agent: left untouched.
- 2026-12-13: owner: "see comments" on PR #5114 (CodeRabbit review 6321817615 on 2c1929abd, 19 inline findings). Agent read each finding against the code (php-exif 2.0 `EmbeddedXmp::read()`, Nuxt UI `Sidebar.vue`, Laravel `CallQueuedHandler::failed()`, `AcceptContentType`), probed php-exif with crafted files in the scratchpad (a truncated PNG makes it log and return no XMP), and fixed 16 test-first (I22). Three need a decision and are logged: Q-132-18 (smart-album per-photo right), Q-132-19 (owner on the v2 loader for the preview), Q-132-20 (narrow-screen drawers after Escape). Threads not answered; nothing committed.
- 2026-12-13: owner answered Q-132-18 A, Q-132-19 C ("photo owner cannot differ from owner of the album"), Q-132-20 A. The album head had no owner id (only `owner_name`, a display name, not unique), so C needed `HeadAlbumResource::$owner_id`, sent to logged-in users only like `owner_name`. T-132-74 … 76 done test-first.
- 2026-12-13: owner asked that deleting photos delete the XMP / Lightroom data, then that it be done explicitly. The only path deleting photo rows is the trash purge (`PhotosToBeDeletedDTO`); it listed the photo's tables but not `photo_lightroom_edits`, which only the cascade removed. I23 / T-132-77: explicit delete added, tests through trash and purge (the trash keeps the edit).
- 2026-12-13: owner: "rename feature into 132". Renumbered from 131: folder `132-xmp-lightroom-edits`, every ID (FR, NFR, Q, T, S, UI, DO, API, TE, FX), `ADR-132-01`, roadmap row and ADR index, Feature 129 references, knowledge map and the `Feature 132` code comments (111 files, checked to differ only by the number). Commits before the rename (3f018176f … 260f39744) still say 131.
- 2026-12-13: owner: "see" PR #5114 (CodeRabbit review 6322140599 on 260f39744, 5 findings; head now 0ee130874, owner's formatting commit). Fixed test-first (I24, T-132-78 … 80): no-SE tests pinned to the free edition, edit stored before `SetParent` announces the photo, resync write as one upsert. Verified `MoveOrDuplicate` keeps `owner_id`, which breaks Q-132-19 C's premise: logged Q-132-21. Dispatch failures after commit: logged Q-132-22. Threads not answered.
- 2026-12-13: owner answered Q-132-21 and Q-132-22 "A A" first with A = send `owner_id` for every photo; on hearing it would reach guests, refused it and had the code reset. Q-132-21 rewritten without that option; owner then chose A (keep the album-owner fallback, documented) and Q-132-22 A (documented). No code for either. Separately found that the v3 ratios and search tiers already send `owner_ids` to guests (`QueryPhotoRatios`): offered as a session of its own, not touched.
- 2026-12-13: owner asked for a command: with the sync queue, check the next x batches; with the database queue, queue every unprocessed photo (amends N5). Q-132-23 … 25 logged (batch unit, other drivers, failed photos), answered A A A. I25 planned.
