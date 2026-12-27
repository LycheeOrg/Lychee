# Feature Plan 141 – Sitemap Photos

_Linked specification:_ [spec.md](spec.md)  
_Linked tasks:_ [tasks.md](tasks.md)  
_Status:_ Complete  
_Last updated:_ 2026-12-26

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
An admin switches on photos, and images if wanted, and search engines get every photo page a guest can open. Success: S-141-01 … S-141-20 are green, the document is unchanged with both settings off, phpstan and php-cs-fixer are clean.

## Scope Alignment
- **In scope:** two settings with translations, photo query, image rule, entries and view, cache keys, amendments to spec 117.
- **Out of scope:** N-141-01 … N-141-06.

## Dependencies & Interfaces
- `ListSitemapAlbums` (listed albums), `NotTrashedScope`, `RejectedPhotosScope`, `CurrentVersionScope`.
- `access_permissions` rows without user and group, for the guests' full-photo grant.
- `UrlGenerator::pathToUrl()`, `FileExtensionService::isSupportedVideoMimeType()`.
- `ManagedCacheService`, `CacheKeyProvider`.

## Assumptions & Risks
- **Checked with a throwaway test on SQLite:** the query returns the photos of listed albums in one statement and leaves out trashed, unvalidated and hidden rejected photos.
- **Risk:** `Watermarker::get_path()` and `UrlGenerator` read the logged-in user. **Mitigation:** the watermark rule is evaluated for a guest in the photo query. `pathToUrl()` runs only while no user needs a temporary code (FR-141-07). S-141-16 compares both documents.
- **Risk:** `LYCHEE_UPLOADS_URL` may be relative, but `<image:loc>` must be absolute. **Mitigation:** pass the result through `URL::to()`.
- **Risk:** 50,000 rows make a cache entry of about 15 MB. **Mitigation:** the managed cache logs a failed write and serves the computed value.
- **Risk:** the cap cannot be reached in a test. **Mitigation:** constructor parameter, as in `ListSitemapAlbums`.

## Implementation Drift Gate
Run 2026-12-26 by the agent, after T-141-07.

| Spec row | Implementation | Evidence |
|----------|----------------|----------|
| FR-141-01, FR-141-02 | `2026_12_26_000001_add_sitemap_photos_configs.php`, 26 language files | `SitemapTest::testPhotoConfigRows`, `testImagesWithoutPhotosChangeNothing`, `ConfigTranslationKeysTest`, `LangTest` |
| FR-141-03 | `ListSitemapPhotos::do()` takes the rows of `ListSitemapAlbums` | `SitemapPhotosTest` (tree order, locked, link-only, root only, sensitive) |
| FR-141-04 | `NotTrashedScope`, `RejectedPhotosScope`, `is_validated` | `testTrashedPhotoIsLeftOut`, `testUnvalidatedPhotoIsLeftOut`, `testRejectedPhoto` |
| FR-141-05 | rows keyed by photo ID, `SitemapEntries::photos()` | `testPhotoInTwoAlbumsIsListedOnce`, `testPhotoAlsoInAPrivateAlbum`, `testAlbumSlugIsTheKey`, `SitemapTest::testPhotos` |
| FR-141-06 | `fullAccessAlbums()`, `IMAGE_TYPES`, `SitemapImages::url()` | `testImageVariantOrder`, `testNoImageWithoutFullPhotoAccess`, `testNoImageWithoutFullPhotoAccessNorMedium`, `testUserGrantIsNotAGuestGrant`, `testVideoHasNoImage`, `SitemapTest::testImages`, `testRelativeUploadsUrlBecomesAbsolute` |
| FR-141-07 | `SitemapImages::isEnabled()`, bucket check in `url()` | `SitemapTest::testNoImagesWithSecureOrTemporaryLinks`, `testS3Images` |
| FR-141-08 | `SitemapImages::isWatermarked()` | `testWatermarkedFile`, `SitemapTest::testWatermarkedImage` |
| FR-141-09 | `SitemapLastmod::ofPhoto()` | `SitemapEntriesTest::testPhotos`, `SitemapTest::testPhotos` |
| FR-141-10 | cap in `ListSitemapPhotos::collect()` | `testCap`, `testNoWarningAtTheCap` |
| FR-141-11 | `sitemap.blade.php` | `SitemapViewTest::testImage` |
| NFR-141-01, NFR-141-04 | chunks of 500 albums, `toBase()` | `testOneQuery`, load test (spec) |
| NFR-141-02, NFR-141-03 | `CacheKeyProvider::sitemapPhotosKey()` | `testRowsAreCachedUntilAPhotoIsAdded`, `testRowsFollowTheVisibilityOfRejects`, `testRowsBelongToTheirAlbums` |

Findings:
1. The first version filtered `is_validated` in SQL and needed 24 s for 50,000 URLs on SQLite without table statistics. The check moved into the reading loop (NFR-141-01).
2. The full-photo grant is read apart from the photos instead of joined to them (ADR-141-01 point 2).
3. Review of the pull request: the photo rows did not follow the settings that hide rejects, and could outlive a change of the listed albums. Tag and key extended (NFR-141-02).

Outcome: pass.

## Increment Map

1. **I1 – Settings** (FR-141-01, FR-141-02)
   - _Steps:_ config row tests in `SitemapTest` (red). Migration with orders 105 and 106, 26 language files, new `sitemap_enable` details text.
   - _Commands:_ `php artisan test --filter=SitemapTest`, `vendor/bin/phpunit --testsuite Unit --filter Lang`
2. **I2 – Photo rows** (FR-141-03 … FR-141-06, FR-141-08, FR-141-10, NFR-141-01)
   - _Steps:_ `SitemapPhotosTest` (red). Then `App\DTO\SitemapPhotoRow` and `App\Actions\Sitemap\ListSitemapPhotos`: album IDs in chunks, one query per chunk, duplicates dropped by photo ID, stop at the cap.
   - _Commands:_ `php artisan test --filter=SitemapPhotosTest`
3. **I3 – Cache** (NFR-141-02, NFR-141-03)
   - _Steps:_ cache and flush tests (red). Then `CacheKeyProvider::sitemapPhotosKey()` and `remember()`.
   - _Commands:_ `php artisan test --filter=SitemapPhotosTest`, `php artisan test --filter=ManagedCacheAlbumListingInvalidatorTest`
4. **I4 – Entries, image URLs, view, controller** (FR-141-05 … FR-141-07, FR-141-09, FR-141-11)
   - _Steps:_ unit and HTTP tests (red). Then `App\Actions\Sitemap\SitemapImages` (allowed or not, URL of a row), `SitemapEntry::$image`, `SitemapEntries`, `sitemap.blade.php`, `SitemapController`, allow-list entry in `ProtectedPhotoUrlGuardTest`.
   - _Commands:_ `php artisan test --filter=Sitemap`, `php artisan test --filter=ProtectedPhotoUrlGuardTest`
5. **I5 – Docs and gates**
   - _Steps:_ spec 117, roadmap, knowledge map, drift gate.
   - _Commands:_ `make formatting`, `make phpstan`, every test class above.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-141-01, S-141-17 | I4 / T-141-06 | `SitemapTest` |
| S-141-02 … S-141-08 | I2 / T-141-02 | `SitemapPhotosTest` |
| S-141-09, S-141-20 | I4 / T-141-05 | `SitemapEntriesTest`, `SitemapViewTest` |
| S-141-10 … S-141-12, S-141-15 | I2 / T-141-02 | `SitemapPhotosTest` |
| S-141-13, S-141-14, S-141-16 | I4 / T-141-06 | `SitemapTest` |
| S-141-18 | I2 / T-141-02 | small cap |
| S-141-19 | I3 / T-141-04, I4 / T-141-06 | flush in I3, secure links in I4 |

## Analysis Gate
Run 2026-12-26 after the contributor approved spec, plan and tasks: every FR maps to a task, tests are queued before code, no open question, no new dependency. Outcome: pass.

## Exit Criteria
- All tasks `[x]`, drift gate recorded, roadmap and knowledge map updated.
- `make formatting` and `make phpstan` clean, all listed test classes green.

## Follow-ups / Backlog
- A sitemap index for galleries above 50,000 URLs (Q-141-03 B).
