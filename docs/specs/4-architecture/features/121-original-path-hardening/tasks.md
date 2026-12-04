# Feature 121 Tasks – Original Path Hardening

_Status: Done_  
_Last updated: 2026-12-04_

> Keep this checklist aligned with the feature plan increments. Stage tests before implementation, record verification commands beside each task, and prefer bite-sized entries (≤90 minutes).
> **Mark tasks `[x]` immediately** after each one passes verification—do not batch completions. Update the roadmap status when all tasks are done.
> When new high- or medium-impact questions arise during execution, add them to the feature's [open-questions.md](open-questions.md) instead of informal notes.

## Checklist

### I1 – `/image` on v8

- [x] T-121-01 – One rule for "a temporary link applies to this viewer" (FR-121-06, FR-121-07, S-121-23).  
  _Intent:_ `TemporaryLinkSigner::isRequiredFor(?User)`: disabled → false; guest → true; user → `temporary_image_link_when_logged_in`; admin → `temporary_image_link_when_admin`. `ResolvesSizeVariantAssetTrait::signatureRequired()` delegates to it.  
  _Verification commands:_ `php artisan test --filter=TemporaryLinkSignerTest`, `--filter=AssetMiddlewareV3Test`, `--filter=PhotoAssetV3Test`, `--filter=FacePhotoAssetTest`, `make phpstan`

- [x] T-121-02 – Legacy controller and route choice (FR-121-07, S-121-20).  
  _Intent:_ `SecurePathControllerLegacy` serves `image/{path}` when `features.v8` is off, `SecurePathController` when it is on (`routes/web_v2.php`). `ImageRouteTest` reloads the web routes for both flag values.  
  _Verification commands:_ `php artisan test --filter=SecurePathControllerLegacyTest`, `--filter=ImageRouteTest`, `make phpstan`

- [x] T-121-03 – v8 `SecurePathController` (FR-121-07, S-121-17..19, S-121-23).  
  _Intent:_ `SecureImagePathRequest` (code from `X-Mac`, else `x-mac`; 401 on failure), `SecurePathController` (decrypt, then `ResolvesLocalImagePathTrait`, shared with the legacy controller, then serve). `SecurePathControllerTest` uses `Storage::fake('images')` for the served file.  
  _Verification commands:_ `php artisan test --filter=SecurePathControllerTest`, `--filter=SecurePathControllerLegacyTest`, `make phpstan`

- [x] T-121-04 – `UrlGenerator` on v8 (FR-121-06, S-121-13, S-121-14, S-121-16, S-121-23).  
  _Intent:_ `UrlGenerator::v8Url()`: static URL, or `/image/<encrypted>` with `x-mac` when the code is required. v8 off keeps signed URLs.  
  _Verification commands:_ `php artisan test --filter=UrlGeneratorV8Test`, `--filter=UrlGeneratorTest`, `--filter=PhotoUrlsV3Test`, `make phpstan`

- [x] T-121-05 – End to end (FR-121-06, FR-121-07, S-121-16, S-121-20).  
  _Intent:_ `SecureImageLinksTest` (v8: URL from the API with the code, refused without it, secure links without code, the owner's original through `/image`) and `SecureImageLinksLegacyTest` (v8 off, web routes reloaded).  
  _Verification commands:_ `php artisan test --filter=SecureImageLinksTest`, `--filter=SecureImageLinksLegacyTest`, `vendor/bin/php-cs-fixer fix`, `make phpstan`

### I2 – Live photo gating

- [x] T-121-06 – v2 `PhotoResource` (FR-121-01, FR-121-02, S-121-01..06, S-121-08).  
  _Intent:_ `PhotoResource` nulls `live_photo_url` without full-photo access; `PreComputedPhotoData::$is_livephoto` follows it.  
  _Verification commands:_ `php artisan test --filter=LivePhotoAccessTest`, `make phpstan`

- [x] T-121-07 – v3 details, ratios, search (FR-121-01, FR-121-02, NFR-121-02, S-121-01..07).  
  _Intent:_ `ResolvesPhotoGrants::liveVideoIds()` resolves grants for rows with a video only; `QueryPhotoRatios` and `QuerySearchPhotos` use it, `QueryPhotoDetails` reuses its downgrade map. The tier caches are keyed per viewer.  
  _Verification commands:_ `php artisan test --filter=LivePhotoAccessV3Test`, `make phpstan`

- [x] T-121-08 – v8 still-photo rendering (FR-121-03, S-121-09).  
  _Intent:_ `DownloadPhoto.test.ts` covers the live video entry; `useMotionHover.test.ts` and `photoView.test.ts` cover hover and view mode. No frontend change.  
  _Verification commands:_ `vp test run <files>`, `vp check --fix <files>`, `vp run typecheck`

### I3 – Protected-photo URL rule

- [x] T-121-09 – Core rule (FR-121-04, S-121-13, S-121-21).  
  _Intent:_ `App\Assets\ProtectedPhoto` (`isProtected()`, `showsStem()`), `UrlGenerator::pathToUrl(..., bool $hide_path)` (v8, local disk only), `SizeVariant::urlFor(bool $is_protected)`.  
  _Verification commands:_ `php artisan test --filter=ProtectedPhotoTest`, `--filter=UrlGeneratorV8Test`, `make phpstan`

- [x] T-121-10 – C1 `SizeVariantsResouce` (FR-121-04, FR-121-08, S-121-10..12, S-121-14, S-121-15).  
  _Intent:_ `SizeVariantsResouce` passes the protected flag through `toDataResource(is_protected:)`; covers v3 details, v2 `PhotoResource`, embed and flow covers. `SearchV3ParityTest` compares decrypted paths.  
  _Verification commands:_ `php artisan test --filter=ProtectedPhotoUrlsTest`, `--filter=SearchV3ParityTest`, `make phpstan`

- [x] T-121-11 – `/Photos/urls` nulls (FR-121-05, S-121-10..12, S-121-23).  
  _Intent:_ `QueryPhotoUrls` returns `null` for protected photos; grants only when local tiles would be direct; `localFilesAreDirect()` uses `TemporaryLinkSigner::isRequiredFor()`.  
  _Verification commands:_ `php artisan test --filter=PhotoUrlsProtectedV3Test`, `--filter=PhotoUrlsV3Test`, `make phpstan`

### I4 – Album surfaces

- [x] T-121-12 – C2 album cover thumbs (FR-121-08, S-121-15).  
  _Intent:_ `Thumb` keeps its variants, `owner_id` and `has_medium`; `thumbUrl`/`thumb2xUrl` are get-hooks asking the request-scoped `App\Services\ThumbProtection` (protected unless decided). `decideForAlbums()` is called by `RootAlbumResource`, `PaginatedAlbumsResource`, `ResultsResource`, `GetTagWithPhotosAndAlbums` and `ListAlbums`.  
  _Verification commands:_ `php artisan test --filter=ProtectedCoverThumbsTest`, `--filter=TargetListAlbumsTest`, `make phpstan`

- [x] T-121-13 – C3 album headers (FR-121-08, S-121-15).  
  _Intent:_ `HasHeaderUrl::headerUrlOf()` through `ResolveProtectedPhotos::isProtectedById()`; used by the four `Head*AlbumResource`.  
  _Verification commands:_ `php artisan test --filter=ProtectedHeaderTest`, `--filter=AlbumHeadPhotoCostTest`, `make phpstan`

### I5 – Public surfaces

- [x] T-121-14 – C4 landing page (FR-121-08, S-121-15).  
  _Intent:_ `ResolveProtectedPhotos`; backgrounds through `displayUrlOf()`, featured items through `featuredResources()` and `LandingFeaturedContentResource::displayPhotoOf()`.  
  _Verification commands:_ `php artisan test --filter=ProtectedLandingTest`, `make phpstan`

- [x] T-121-15 – C5 frame (FR-121-08, S-121-15).  
  _Intent:_ `FrameController::get()` builds `src` and `srcset` through `urlFor()`.  
  _Verification commands:_ `php artisan test --filter=ProtectedFrameTest`, `--filter=FrameTest`, `make phpstan`

- [x] T-121-16 – C6 `og:image` (FR-121-08, S-121-15).  
  _Intent:_ `Meta`: album preview through `headerUrlOf()`, photo page and default card through `ResolveProtectedPhotos::isProtected()`. `MetaTest` mocks the resolver.  
  _Verification commands:_ `php artisan test --filter=ProtectedOpenGraphTest`, `--filter=MetaTest`, `make phpstan`

### I6 – Feeds and notifications

- [x] T-121-17 – C7 RSS enclosure (FR-121-08, S-121-15).  
  _Intent:_ `RSS\Generate` passes `ProtectedPhoto::isProtected()` as `hide_path` of the enclosure.  
  _Verification commands:_ `php artisan test --filter=RssTest`, `make phpstan`

- [x] T-121-18 – C8 shop order items (FR-121-08, S-121-15).  
  _Intent:_ `OrderResource` loads `medium` with the item photos, decides once per order and passes the flag to `OrderItemResource::fromModel()`.  
  _Verification commands:_ `php artisan test --filter=ProtectedOrderThumbTest`, `--filter=BasketControllerTest`, `make phpstan`

- [x] T-121-19 – C9 "photos added" e-mail (FR-121-08, S-121-15).  
  _Intent:_ `lychee:photos_added_notification` decides once per recipient (`ResolveProtectedPhotos::do($photos, $user)`).  
  _Verification commands:_ `php artisan test --filter=ProtectedPhotosAddedMailTest`, `make phpstan`

### I7 – Guard and documentation

- [x] T-121-20 – Architecture guard (NFR-121-04, S-121-22).  
  _Intent:_ `tests/Unit/ProtectedPhotoUrlGuardTest`: no unreviewed read of an image URL in `app/`; every allow-listed file still needs its entry; the scanner flags a new read and ignores `urlFor()`.  
  _Verification commands:_ `php artisan test --filter=ProtectedPhotoUrlGuardTest`

- [x] T-121-21 – Documentation.  
  _Intent:_ knowledge map entry "Image URLs on v8 and protected photos", ADR-102-01 note, spec, plan (drift gate, release notes), roadmap.  
  _Verification commands:_ none.

## Notes / TODOs
- Run PHP test classes one at a time (shared SQLite database).
- Pass changed paths to `vp check --fix` (whole-tree runs break both `EmbedCodeDialog.vue`).
