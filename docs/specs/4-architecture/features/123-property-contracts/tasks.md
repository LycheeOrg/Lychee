# Feature 123 Tasks – Property Contracts

_Status: In progress_  
_Last updated: 2026-11-30_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When referencing requirements, keep feature IDs (`F-`), non-goal IDs (`N-`), and scenario IDs (`S-<NNN>-`) inside the same parentheses immediately after the task title (omit categories that do not apply).
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes, and treat a task as fully resolved only once the governing spec sections (requirements/NFR/behaviour/telemetry) and, when required, ADRs under `docs/specs/6-decisions/` reflect the clarified behaviour.

## Checklist

- [x] T-123-01 – Spec approved, ADR-123-01, plan, tasks, analysis gate, FR-123-09 audit (F-123-09, S-123-08).  
  _Intent:_ fold Q-123-01 A and Q-123-02 A into the spec, accept ADR-123-01, record the gate.  
  _Verification commands:_ none (docs).  
  _Notes:_ spec Appendix A.5 holds the audit.

- [x] T-123-02 – `RequestContractsTest`, failing (F-123-01, F-123-02, S-123-01, S-123-02).  
  _Intent:_ `tests/Unit/Http/Requests/RequestContractsTest.php` (extends `AbstractTestCase`): contracts declare properties and no methods; implementing requests expose them public and `protected(set)` or hooked; `Traits/` holds only the behaviour traits.  
  _Verification commands:_  
  - `php artisan test --filter=RequestContractsTest` (red until T-123-10)  
  _Notes:_ 2026-11-30, 3 of 3 red for the intended reasons: 58 contract methods and 55 contracts without a property; no contract property to check yet (the method asserts at least one was checked, so it cannot pass vacuously); 53 extra traits. The violation lists shrink with each family increment.

- [x] T-123-03 – `AbstractAlbumPropertiesTest`, failing (F-123-07, F-123-11, S-123-09, S-123-10, S-123-11).  
  _Intent:_ `tests/Unit/Models/AbstractAlbumPropertiesTest.php`: `id`, `title` and `thumb` on `Album`, `TagAlbum`, `PersonAlbum` and a smart album; `TypeError` on a fresh `Album`; `fill`, dirty tracking, `newFromBuilder`, `ArrayAccess`, save and `serialize` unchanged.  
  _Verification commands:_  
  - `php artisan test --filter=AbstractAlbumPropertiesTest` (2 red until T-123-11, 5 green that must stay green)  
  _Notes:_ 2026-11-30. Red: contract shape, `TypeError` on a fresh `Album`. Green and pinned: the 4 value tests (smart albums already answer through `MimicModel::__get()`) and the Eloquent behaviour test. `replicate()` and `attributesToArray()` are left out: both already throw on `Album` before this feature (spec S-123-11). The `Album` case sets an explicit `cover_id`, because the eager `thumb` relation reads the job-computed `auto_cover_id_*` columns.

- [x] T-123-04 – Codemod script (F-123-03, F-123-08).  
  _Intent:_ scratchpad script described in plan I3; dry run on the album family.  
  _Verification commands:_ dry-run diff review.  
  _Notes:_ 2026-11-30, `codemod123.py` (Python, scratchpad). Dry runs on all five families exit 0. They found 26 hand-written getters in 21 requests (spec A.1), which the script converts too, and `HasPublishedAtTrait`'s `private` properties. A getter `@return` that says more than the native type (`[]`, `<>`, `{}` or a description) is carried over as `@var` when the property has none (4 cases, settings and photo families). `PurchasableAlbumRequest` has no `@use` template argument, so it gets the bound `\App\Contracts\Models\AbstractAlbum`.

- [x] T-123-05 – Album family (F-123-01..05, F-123-08, S-123-01, S-123-03, S-123-06).  
  _Intent:_ `HasAbstractAlbum`, `HasBaseAlbum`, `HasAlbum`, `HasTagAlbum`, `HasPersonAlbum`, `HasAlbums`, `HasAlbumIds`, `HasParentAlbum`, `HasFromAlbum`, `HasTimelineAlbum`, `HasAlbumSortingCriterion`; 11 traits deleted (approved, Q-123-03 A).  
  _Verification commands:_  
  - `vendor/bin/php-cs-fixer fix`  
  - `make phpstan`  
  - `php artisan test --filter=<class>` for each test class of a controller whose call sites changed (list recorded in Notes)  
  _Notes:_ 2026-11-30. `codemod123.py <repo> album --write`: 106 files, 11 traits deleted, 95 call sites, 6 hand-written getters converted (`GetAlbumBucketsRequest`, `BulkScanRequest`, `ScanPhotosRequest`, `SetAsCoverRequest`, `FullTreeUpdateRequest`, `GetSearchV3Request`). No call site left for PHPStan or by hand. php-cs-fixer fixed 15 files (import order), `make phpstan` clean. Tests, one namespace filter at a time: `Tests\Unit\Http\` (112 passed, 2 = `RequestContractsTest`, expected); Feature_v2 `Album|Photo|Search|Map|Embed|Frame|Statistics|RenamerRules|SmartAlbums|Maintenance|Admin|Tags|Gallery|BulkAlbumEdit|MoveGrant|Timeline` (872 passed); Feature_v3 `Album|Photo|Search|Map|Frame|Gallery|GalleryPassword|Timeline|Tags|Moderation|Maintenance|Insights` (801 passed); `Webshop|AssistedVision` (1027 passed); `ImageProcessing` (383 passed, 3 local-only: `ImportFromServerBrowseTest` from the empty untracked `tests/Frontend`, and 2 `PhotoZipUploadTest` cases that fail only on the local PHP 8.6 runtime and pass with `php8.4 artisan test --filter=PhotoZipUploadTest`).

- [x] T-123-06 – Photo family (F-123-01..05, F-123-08).  
  _Intent:_ `HasPhoto`, `HasPhotos`, `HasPhotoIds`, `HasPhotoSortingCriterion`, `HasPhotoLayout`, `HasTimelinePhoto`, `HasSizeVariant`, `HasTakenAt`, `HasUploadDate`, `HasFromId`, `HasAspectRatioTrait`; 11 traits deleted.  
  _Verification commands:_ as T-123-05.  
  _Notes:_ 2026-11-30. `codemod123.py <repo> photo --write`: 65 files, 11 traits deleted. It also converted the 12 hand-written getters of this family (`photoIds()` in `ScanPhotosRequest`, `GetPhotoDetailsRequest`, `GetPhotoRatiosRequest`, `GetPhotoUrlsRequest`, `GetUploadStatusRequest`, `GetSearchV3DetailsRequest`, the two moderation requests and `DeleteNsfwFindingsByPhotosRequest`; `sizeVariant()` in `GetPhotoAssetRequest` and `GetFacePhotoAssetRequest`; `photoSortingCriterion()` in `GetSearchV3Request`). The docblock above `GetPhotoAssetRequest::sizeVariant()` described `$signature_check_failed`. It moved to that property in `ResolvesSizeVariantAssetTrait`, and the codemod now warns when it drops a getter docblock with prose. php-cs-fixer fixed 5 files, `make phpstan` clean. Tests: `Tests\Unit\` (1732 passed, 4 = the two guard tests, expected, 3 `SafeZipExtractorTest` cases that fail only on the local PHP 8.6 runtime and pass with `php8.4`); Feature_v2 `Album|Photo|Search|Timeline|Gallery|Metrics|RenamerRules|RenamerTest|TrustLevel|SmartAlbums|Embed|Frame|Maintenance|BulkAlbumEdit|Map|Tags|Admin` (868 passed); Feature_v3 `Album|Photo|Search|Timeline|Gallery|Moderation|Metrics|Frame|Flow|Map` (735 passed); `Webshop|AssistedVision|Precomputing` (1253 passed); `ImageProcessing` (383 passed, the same 3 local-only failures as T-123-05).

- [x] T-123-07 – Album settings family (F-123-01..03, F-123-08).  
  _Intent:_ `HasTitle`, `HasDescription`, `HasCopyright`, `HasLicense`, `HasHeaderFocus`, `HasTitleCustomization`, `HasDateScrubber`, `HasPublishedAt`, `HasIsPinned`, `HasCompactBoolean`; 10 traits deleted.  
  _Verification commands:_ as T-123-05.  
  _Notes:_ 2026-11-30. `codemod123.py <repo> settings --write`: 36 files, 10 traits deleted, `title()` and `description()` hand-written in `UploadPhotoRequest` converted. The dry run showed that the codemod edited a request with two hand-written getters through stale offsets (it mangled `apply_watermark()`); the script now removes all getters before it rewrites the declarations, and the photo and album families had at most one per request. `HasPublishedAt`'s `{@see self::publishedAt()}` now points at `$published_at`. php-cs-fixer fixed 1 file, `make phpstan` clean. Tests: `Tests\Unit\` (1732 passed, the same 4 expected and 3 local-only failures as T-123-06); Feature_v2 `Album|Photo|Admin|UserGroup|RenamerRules|RenamerTest|Gallery|BulkAlbumEdit|Timeline|Tags|SmartAlbums|Settings|Embed|Frame` (793 passed); Feature_v3 `Album|Photo|Gallery|Settings|Flow` (549 passed); `Webshop` (288 passed); `ImageProcessing` (383 passed, the same 3 local-only failures).

- [x] T-123-08 – Users and access family (F-123-01..03, F-123-08).  
  _Intent:_ `HasUser`, `HasUsername`, `HasPassword`, `HasEmail`, `HasRole`, `HasQuotaKB`, `HasUserIds`, `HasUserGroup`, `HasUserGroupIds`, `HasOwnerId`, `HasAccessPermission`, `HasAccessPermissionResource`, `HasNote`; 13 traits deleted.  
  _Verification commands:_ as T-123-05, plus `php artisan test --filter=AuthControllerTest`.  
  _Notes:_ `AuthControllerTest` stubs `username()` and `password()` on 11 `Mockery::mock(LoginRequest::class)`; the codemod does not rewrite `shouldReceive()`. Set the two properties with `ReflectionProperty::setValue()` instead (plan, Assumptions & Risks).  
  2026-11-30. `codemod123.py <repo> users --write`: 47 files, 13 traits deleted, hand-written getters converted in `UpdateProfileRequest` (`username()`, `email()`) and `LoginOptionsRequest` (`username()`). The codemod warned that it dropped the prose docblock of `UpdateProfileRequest::username()`; it now sits on `$username`. `AuthControllerTest`: the 11 `username`/`password` stub pairs became `setCredentials()`, a helper that writes both properties through `ReflectionProperty::setValue()`. `app/Http/Controllers/Install/README.md` reads `$request->username` and `$request->password`. php-cs-fixer fixed 2 files, `make phpstan` clean. Tests: `AuthControllerTest` (15 passed); `Tests\Unit\` (1732 passed, the same 4 expected and 3 local-only failures as T-123-06); Feature_v2 `Album|Photo|User|UserGroup|UserGroups|UserManagement|UsersTest|AuthTest|EmailLoginTest|LdapAuthTest|WebAuthTest|WebAuthnCredentialMigrationTest|Statistics|Settings|TrustLevel|MoveGrant|Admin|Oauth` (784 passed); Feature_v3 `Album|Photo|User|GalleryPassword|Insights|Moderation` (621 passed); `Install\AdminSetupTest` (4 passed); `Precomputing|Webshop` (514 passed).

- [x] T-123-09 – Tags, search, faces, configs family (F-123-01..03, F-123-08).  
  _Intent:_ `HasName`, `HasTag`, `HasTags`, `HasSearchTokens`, `HasIsAnd`, `HasEditableConfigs`, `HasFace`, `HasPerson`; 8 traits deleted.  
  _Verification commands:_ as T-123-05.  
  _Notes:_ 2026-11-30. `codemod123.py <repo> tags --write`: 41 files, 8 traits deleted, `name()` hand-written in `StorePersonRequest` and `UpdatePersonRequest` converted. php-cs-fixer fixed 2 files, `make phpstan` clean. Tests: `Tests\Unit\` (1733 passed; `RequestContractsTest` (c) is now green, (a) and the two `AbstractAlbumPropertiesTest` reds remain as expected, plus the 3 local-only `SafeZipExtractorTest` failures); Feature_v2 `Settings|UserGroup|UserGroups|Album|Photo|Search|Tags|AlbumTagsControllerTest|Admin|SmartAlbums|Gallery|BulkAlbumEdit` (726 passed); Feature_v3 `Settings|Album|Photo|Search|Tags|Gallery` (616 passed); `AssistedVision|Webshop` (1027 passed).

- [x] T-123-10 – Behaviour traits and `HasTerms` (F-123-06, F-123-10, S-123-04, S-123-07).  
  _Intent:_ `$basket` (trait and 3 hand-written requests, non-null `Order` in `FinalizeRequest` and `CancelRequest`), `$viewport`; `visitorId()` stays (Q-123-05), `RequestContractsTest` exempts `HasVisitorId`; delete `HasTerms`.  
  _Verification commands:_  
  - `vendor/bin/php-cs-fixer fix`  
  - `make phpstan`  
  - `php artisan test --filter=RequestContractsTest` (green)  
  - Shop, Map and statistics test classes (list in Notes)
  _Notes:_ 2026-11-30. `HasBasket` declares `public ?Order $basket { get; }`. `HasBasketTrait` and `GetBasketRequest` declare `public protected(set) ?Order $basket = null`, `FinalizeRequest` and `CancelRequest` `public protected(set) Order $basket` (S-123-04), and the backing field `$order` is renamed in the 11 basket and checkout requests (not in `Order/*` or `Renamer/*`, whose `$order` is another value). 12 `$request->basket()` calls in `BasketController` and `CheckoutController`. `HasMapViewportTrait` declares `public protected(set) MapViewport $viewport`, with 2 calls in `MapListingController`. `HasVisitorIdTrait` is unchanged (Q-123-05); `AlbumController` dropped its unused `use`. `HasTerms.php` deleted. `RequestContractsTest` exempts `HasVisitorId` through `METHOD_CONTRACTS` and asserts that the exemption list matches what it skipped, so a stale entry fails. php-cs-fixer fixed 1 file, `make phpstan` clean. Tests: `RequestContractsTest` (3 passed); `Tests\Unit\` (1734 passed, the 2 expected `AbstractAlbumPropertiesTest` reds and the 3 local-only `SafeZipExtractorTest` failures); `Webshop` (288 passed); Feature_v2 `Map|Album|Statistics|Metrics` (327 passed); Feature_v3 `Map|Album|Metrics|Insights` (358 passed).

- [x] T-123-11 – `AbstractAlbum` properties (F-123-07, F-123-11, S-123-09, S-123-10, S-123-11).  
  _Intent:_ fresh-model review; hooks in `HasAbstractAlbumProperties` with the unsaved-album check and a hook-free `__sleep()` (Q-123-06 D); `BaseSmartAlbum` `protected(set)` and `thumb` hook over `computeThumb()`; interface; 64 call sites; `get_photos()` stays (Q-123-06).  
  _Verification commands:_  
  - `vendor/bin/php-cs-fixer fix`  
  - `make phpstan`  
  - `php artisan test --filter=AbstractAlbumPropertiesTest` (green)  
  - `php artisan test --filter=MetaTest`  
  - album, smart album, tag album, person album, maintenance test classes (list in Notes)  
  _Notes:_ `MetaTest` needs rewriting first: Mockery 1.6.15 cannot mock an interface that declares properties (fatal error), so the 4 `Mockery::mock(AbstractAlbum::class)` become `$this->createStub(AbstractAlbum::class)` with `PropertyHook::get('title')`, and the `get_photos` stubs go. Its `Album` mocks stub `get_title()`; with the hook, `title` reads `getAttribute()`, so stub that or use a real `Album` (plan, Assumptions & Risks).  
  2026-11-30. The interface declares `id`, `title` and `thumb` and keeps `get_photos()` (Q-123-06). `HasAbstractAlbumProperties` holds the hooks, with the unsaved-album check on `id` and `title` and a hook-free `__sleep()` (Q-123-06 D). `BaseSmartAlbum` declares `public protected(set)` `id` and `title`, and a `thumb` hook caching `computeThumb()` (the former `getThumbAttribute()`). 66 `get_id()`, `get_title()` and `get_thumb()` calls rewritten in 29 files. PHPStan found the reads that relied on a nullable value: `?->id ?? 'root'` in `MapListingController` (3), `?->title ??` in `ProcessImageJob`, `->title ??` in `OrderItemFactory`. The first run found three Laravel paths that read the hooks on albums that are not saved (Q-123-06): `BelongsTo` constraints while a fresh album resolves `base_class`, `Model::__sleep()` through `get_object_vars()` (including the `thumb` relation, which broke the shared test fixtures), and `Mockery::mock(BaseAlbum::class)` in `UnlockWithPasswordTest` (now mocks `Album`). `MetaTest`: 4 interface mocks became `createStub()` with `PropertyHook::get('title')`, `get_title` stubs became `getAttribute('title')`, and the header case stubs `getAttribute('id')`. `AbstractAlbumPropertiesTest` gained `testSerializeDoesNotRunTheHooks`, and its fresh-album test now pins the `''` and the `FailedModelAssumptionException` (S-123-10). `app/SmartAlbums/README.md` and two doc references updated. php-cs-fixer clean, `make phpstan` clean. Tests: `AbstractAlbumPropertiesTest`, `MetaTest`, `RatingSmartAlbumsTest`, `UnlockWithPasswordTest`, `RequestContractsTest` (75 passed after restoring `get_photos()`); `Tests\Unit\` (1737 passed, 3 local-only `SafeZipExtractorTest`); Feature_v2 `Album|Photo|Search|Timeline|Gallery|SmartAlbums|Tags|Map|Frame|Embed|Maintenance|BulkAlbumEdit|MoveGrant|Statistics|Metrics|Admin|Sitemap|RssTest|PagesTest|LandingTest|TrustLevel|Renamer` (1005 passed); Feature_v3 `Album|Photo|Search|Timeline|Gallery|Map|Frame|Maintenance|Tags|Flow|ClientCache|Insights|GalleryPassword|Moderation|Metrics` (832 passed); `Webshop|AssistedVision|Precomputing` (1253 passed); `ImageProcessing` (383 passed, the 3 known local-only failures).
  2026-12-01, PHP 8.4 fix (Q-123-07): on `php8.4` (CI, composer platform 8.4.24) loading `Album`, `TagAlbum` or `PersonAlbum` was a fatal error, because 8.4 cannot compose a trait's hooked property with the same interface property. Every earlier run used the local PHP 8.6. The hooks, `get_photos()`, `__sleep()` and `unsavedAlbumValue()` moved into `BaseAlbum`, and `HasAbstractAlbumProperties.php` was deleted (approved). All 451 classes under `app/Http/Requests`, `app/Models`, `app/SmartAlbums`, `app/Contracts` and `app/ModelFunctions` load on `php8.4`. `make phpstan` clean. Broad sweep with `php8.4 artisan test`: `Tests\Unit\` 1740 passed; Feature_v2 (union of all family filters) 1214 passed; Feature_v3 859 passed; `Webshop|AssistedVision|Precomputing` 1253 passed; `ImageProcessing` 385 passed, 1 failure (`ImportFromServerBrowseTest`, local `tests/Frontend`); `Install\AdminSetupTest` 4 passed.

- [x] T-123-12 – Docs and drift gate.  
  _Intent:_ coding conventions, knowledge map, `app/SmartAlbums/README.md`, roadmap, drift gate in plan.  
  _Verification commands:_ `vendor/bin/php-cs-fixer fix --dry-run`, `make phpstan`.
  _Notes:_ 2026-11-30. Coding conventions (request values are properties, `AbstractAlbum` properties, test doubles), knowledge map (request contracts, `AbstractAlbum` properties), `app/SmartAlbums/README.md` (done in T-123-11), roadmap. Drift gate recorded in plan.md: all FR and NFR PASS, NFR-123-04 with a note (receiver-scoped textual rewrite). `vendor/bin/php-cs-fixer fix --dry-run` 0 files, `make phpstan` clean, `RequestContractsTest` and `AbstractAlbumPropertiesTest` green (11 passed).

- [x] T-123-13 – Guard: no trivial getter in a request, failing (FR-123-12, S-123-12).  
  _Intent:_ `RequestContractsTest::testRequestsDeclareNoTrivialGetter`: every concrete or abstract class under `app/Http/Requests` (reflection, methods declared in the class) has no method whose source body is a single `return $this-><property>;`.  
  _Verification commands:_  
  - `php8.4 artisan test --filter=RequestContractsTest` (the new test red with the 90 getters, the 3 others green)  
  _Notes:_ 2026-12-01. Red with exactly the 90 getters of spec A.7 (including `CleaningRequest::path()` and `GetInsightsRequest::period()`); the 3 other checks green. Kept out of the commits until T-123-14 makes it green, as T-123-02 was.

- [x] T-123-14 – Convert the 90 request getters no contract declares (FR-123-12, FR-123-03, FR-123-09, S-123-12).  
  _Intent:_ codemod in per-class name mode (spec A.7), skipping `path`; `Admin\Maintenance\Cleaning` edited by hand; `SetAlbumTrackRequest::$file` to `protected(set)`; `shouldReceive()` stubs on request mocks replaced by `ReflectionProperty::setValue()`; drift gate re-run.  
  _Verification commands:_  
  - `vendor/bin/php-cs-fixer fix` (scoped), `make phpstan`  
  - `php8.4 artisan test --filter=RequestContractsTest` (green)  
  - `php8.4 artisan test` over the namespaces of every touched controller (list in Notes)
  _Notes:_ 2026-12-01. `codemod123.py <repo> others --write` (per-name mode over every request): 73 names, 87 files, `path` skipped. `CleaningRequest::path()` removed by hand (6 callers in `Admin\Maintenance\Cleaning`; the request gets Laravel's `path()` back). `InsightsController` keeps the computed `GetInsightsRequest::scope()`. `SetAlbumTrackRequest::$file` tightened to `protected(set)`. 10 prose docblocks moved to their properties and 11 were already covered by the property's own. The 11 `rememberMe` stubs in `AuthControllerTest` were dropped (the property defaults to `false`); the `getId`/`status` stubs in `PaypalGatewayTest` and `DeleteFaceEmbeddingsJobTest` mock non-request classes and stay. No bare `$request->x` read of these names targets a converted request (spec A.7). php-cs-fixer fixed 41 files (blank lines), `make phpstan` clean. Tests on `php8.4`: `RequestContractsTest` (4 passed), `AuthControllerTest`, `GetAlbumPhotosRequestTest` (30 passed with it). The broad sweep was covered by the full CI suite on [#5050](https://github.com/LycheeOrg/Lychee/pull/5050), merged 2026-12-01; ticked 2026-12-04.

## Notes / TODOs

- PHPStan does not analyse `tests/`: grep test call sites and run the tests.
