# Feature Plan 122 – Album EXIF Statistics

_Linked specification:_ [spec.md](spec.md)  
_Status:_ Implementation complete (awaiting commit)  
_Last updated:_ 2026-11-30

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
The v8 album statistics drawer shows the lens, shutter, aperture, ISO and model counts of the whole album again, from one request, with the labels it had before Feature 109. Success: S-122-01 to S-122-15 green, PHPStan and the v8 type-check clean.

## Scope Alignment
- **In scope:** API-122-01 (request, action, resources, route), the label helpers on `PreformattedPhotoData`, the v8 drawer and its service call, generated TypeScript types, docs.
- **Out of scope:** N-122-01 to N-122-06 (sub-albums, v7, caching, non-regular albums, new fields, raw values of the `details` tier).

## Dependencies & Interfaces
- `ResolvesPhotoSource::resolvePhotoQuery()` (Feature 064) for the photo set and its visibility filter.
- `FileExtensionService::SUPPORTED_IMAGE_MIME_TYPES` to keep images only.
- `PreformattedPhotoData` label formatting (shutter, aperture, ISO).
- `support:se` middleware (`LycheeVerify`), `AlbumPolicy::CAN_ACCESS`.
- `PhotoChildrenV3Service` (front end) and `StatisticsService::getTotalAlbumSpace()` (unchanged).

## Assumptions & Risks
- **Assumptions:** The `photo_album.album_id` index serves the five grouped queries.
- **Risks / Mitigations:** Grouping on the raw column then formatting could split or merge keys differently from the browser count. Mitigated by merging formatted keys (FR-122-04, S-122-05).

## Implementation Drift Gate
2026-11-30, agent self-review. All tasks T-122-01 … T-122-07 done; last run of every command green (`PhotoStatisticsV3Test` 15/15, `PhotoDetailsV3Test` 22/22, `PhotoResourceRatingTest` 5/5, `make phpstan` clean, `php-cs-fixer` 0 fixes, Vitest `AlbumStatistics.test.ts` 5/5, `vp check --fix` on the changed files clean, `vue-tsc` exit 0).

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-122-01 | `PhotoChildrenController::statistics()`, `GetPhotoStatisticsRequest`, `ExifCountsResource::fromCounts()` | `testCountsEachFieldMostFrequentFirst`, `testTiesAreOrderedByKey`, `testTagAlbumIsNotFound`, `testSmartAlbumIsUnprocessable` |
| FR-122-02 | `QueryPhotoExifCounts` via `resolvePhotoQuery()` | `testSubAlbumPhotosAreNotCounted`, `testPhotosAwaitingValidationAreCountedForAdminsOnly` |
| FR-122-03 | `QueryPhotoExifCounts::countField()` filters | `testVideosAndRawFilesAreNotCounted`, `testEmptyValuesAreNotCounted` |
| FR-122-04 | `PreformattedPhotoData::format*()`, merge in `countField()` | `testCountsEachFieldMostFrequentFirst`, `testRawValuesWithTheSameLabelAreMerged` |
| FR-122-05 | `QueryPhotoExifCounts::do()` | `testNothingIsCountedWhenExifIsHidden` |
| FR-122-06 | route `support:se`, `GetPhotoStatisticsRequest::authorize()` | `testWithoutSupporterEditionPaymentIsRequired`, `testGuestIsUnauthenticated`, `testUserWithoutAccessIsForbidden`, `testFlagOffIsForbidden` |
| FR-122-07 | `AlbumStatistics.vue` watcher and `load()`, `PhotoChildrenV3Service.getStatistics()` | Vitest: nothing while closed, counts once opened, again on each opening, nothing outside regular albums, hides the previous results on reopening, ignores the responses of an earlier opening |
| FR-122-08 | `AlbumStatistics.vue` template, `toTable(…, "ƒ / ")` | Vitest: five tables once each, aperture prefix |
| NFR-122-01 | one `groupBy()` query per field, album loaded without default eager loads in `GetPhotoStatisticsRequest` | `testOneGroupedQueryPerField`, `testAlbumIsLoadedWithoutItsCovers` |
| NFR-122-02 | standard `GROUP BY`, no driver-specific SQL | Ran on SQLite locally; MySQL/PostgreSQL left to CI |

Low-impact drift fixed in place: tie-break specified as natural key order (`strnatcmp`) instead of plain ascending, since PHP turns numeric keys into integers; FR-122-07 failure path now names the global axios error handling actually used; T-122-04 command corrected to `php artisan typescript:transform`. No high- or medium-impact gaps.

Not verified: the drawer in a running app (browser), and MySQL/PostgreSQL (CI).

## Increment Map

1. **I1 – Label helpers** (FR-122-04)
   - _Steps:_ extract `PreformattedPhotoData::formatShutter()`, `formatAperture()`, `formatIso()` as static helpers used by its constructor; no behaviour change.
   - _Commands:_ `php artisan test --filter=PhotoResourceTest` (or the closest existing test of preformatted values), `make phpstan`.
   - _Exit:_ existing tests green.
2. **I2 – Endpoint tests** (S-122-01 … S-122-14)
   - _Steps:_ write `tests/Feature_v3/Photo/PhotoStatisticsV3Test.php`; confirm it fails (route missing).
   - _Commands:_ `php artisan test --filter=PhotoStatisticsV3Test`.
3. **I3 – Endpoint** (FR-122-01 … FR-122-06, NFR-122-01)
   - _Steps:_ `GetPhotoStatisticsRequest`, `QueryPhotoExifCounts`, `ExifCountsResource`, `AlbumExifStatisticsResource`, `PhotoChildrenController::statistics()`, route with `support:se`.
   - _Commands:_ `php artisan test --filter=PhotoStatisticsV3Test`, `vendor/bin/php-cs-fixer fix`, `make phpstan`.
4. **I4 – v8 drawer** (FR-122-07, FR-122-08, S-122-15)
   - _Steps:_ regenerate `lychee.d.ts`; rewrite the Vitest drawer test against a mocked `PhotoChildrenV3Service.getStatistics()` and confirm it fails; add the service call; rewrite the drawer (fetch on open, five tables, revert the earlier `loadPhotoDetails()` attempt).
   - _Commands:_ `vp test run resources/js/tests/v8/components/drawers/AlbumStatistics.test.ts`, `vp check --fix <changed files>`, `vp run typecheck`.
5. **I5 – Docs** — knowledge map, roadmap, drift gate.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-122-01 … S-122-14 | I2, I3 / T-122-02, T-122-03 | `PhotoStatisticsV3Test` |
| S-122-15 | I4 / T-122-05, T-122-06 | `AlbumStatistics.test.ts` |
| S-122-16, S-122-17 | I4 / T-122-08, T-122-09 | `AlbumStatistics.test.ts` (PR #5032 review) |

## Analysis Gate
2026-11-30, agent self-review against `docs/specs/5-operations/analysis-gate-checklist.md`:
1. Specification completeness: pass. FRs, NFRs and an ASCII mock-up are present; Q-122-01 to Q-122-03 are folded into FR-122-01/02 and N-122-02.
2. Open questions: pass. None open. ADR-122-01 records the endpoint decision.
3. Plan alignment: pass. Links to spec and tasks; dependencies match the spec.
4. Tasks coverage: pass. Every FR maps to a task; tests come before code in I2/I3 and I4.
5. Working agreements: pass. No new dependency; label formatting extracted into small static helpers instead of being copied. Related ADRs reviewed: ADR-0009 (v3 response shape), ADR-109-01, ADR-120-02 (shared fixtures: the tests build their own albums).
6. Tooling readiness: pass. Commands listed per increment.

## Exit Criteria
- `php artisan test --filter=PhotoStatisticsV3Test` and the touched existing tests green.
- `make phpstan`, `vendor/bin/php-cs-fixer fix`, `vp check --fix` (scoped), `vp run typecheck` clean.
- `lychee.d.ts` regenerated; knowledge map, roadmap and tasks updated.

## Follow-ups / Backlog
- The v3 `details` tier returns raw `aperture`/`shutter`/`iso` (for example `f/2`, `1/320 s`, `100`) that `mergePhotoDetail()` writes into `preformatted.*`, so the v8 photo panel likely shows `ƒ / f/2`. Separate fix (N-122-06).

## Intent log
- 2026-11-30: Bug report "statistics per album no longer works" in the v8 drawer. A first client-only fix (fetch `details` for every tile on open) was replaced at the owner's request by a server endpoint. Owner answers: Q-122-01 A, Q-122-02 A, Q-122-03 B.
- 2026-11-30: PR #5032 review (CodeRabbit). Fixed: the drawer hides the previous results while a new opening loads and drops responses of earlier openings with a load generation counter (T-122-08, T-122-09). Declined by the owner: exact-value grouping of lens and model on MySQL/MariaDB collations; recorded under FR-122-04.
- 2026-11-30: Owner review: `Album::query()->findOrFail()` eager-loaded the covers, thumb, owner and statistics the endpoint never reads. The request now restricts the eager loads to `base_class` with its access permissions (T-122-10).
