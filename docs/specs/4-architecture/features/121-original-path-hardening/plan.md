# Feature Plan 121 – Original Path Hardening

_Linked specification:_ [spec.md](spec.md)  
_Linked tasks:_ [tasks.md](tasks.md)  
_Status:_ Implemented  
_Last updated:_ 2026-12-04

> Guardrail: Keep this plan traceable back to the governing spec. Reference FR/NFR/Scenario IDs from `spec.md` where relevant, log any new high- or medium-impact questions in the feature's [open-questions.md](open-questions.md), and assume clarifications are resolved only when the spec’s normative sections (requirements/NFR/behaviour/telemetry) and, where applicable, ADRs under `docs/specs/6-decisions/` have been updated.

## Vision & Success Criteria
A viewer without full-photo access never receives a path from which the original's URL can be derived:
- no live photo video URL, on any instance (FR-121-01..03);
- on v8, no readable path for any variant of a photo protected for them, on any surface (FR-121-04, FR-121-05, FR-121-08);
- on v8, no Laravel signed image URL: `/image/<encrypted>` with the `x-mac` code when a temporary link applies (FR-121-06, FR-121-07).

Quality bars: every scenario of the spec has a test; `make phpstan` clean; no extra query on pages without live photos (NFR-121-02); the architecture guard in place (NFR-121-04).

## Scope Alignment
- **In scope:** `/image` controller split and v8 URL generation; live photo gating; the protected-photo URL rule and its nine surfaces (Appendix A.2 C1..C9); `/Photos/urls` nulls; the architecture guard; knowledge map, ADR-102-01 note, release notes.
- **Out of scope:** instances with v8 off (N7); public S3 buckets (N5); renaming files (N4); download rights (N1).

## Dependencies & Interfaces
- `App\Services\UrlGenerator`, `App\Services\TemporaryLinkSigner`, `App\Http\Requests\Traits\ResolvesSizeVariantAssetTrait`.
- `App\Http\Controllers\SecurePathController`, `SecurePathControllerLegacy`, `Traits\ResolvesLocalImagePathTrait`, `App\Http\Requests\SecurePath\SecureImagePathRequest`, route `image` in `routes/web_v2.php`.
- `App\Actions\Photo\StructOfArrays\ResolvesPhotoGrants` (full-photo grants, OR across albums), `App\Actions\Photo\ResolveProtectedPhotos`, `App\Assets\ProtectedPhoto`, `App\Services\ThumbProtection`.
- `App\Image\Watermarker::get_path()` and the watermark naming strategy (A.2 X1).
- The surfaces of Appendix A.2.
- ADRs: ADR-121-01, ADR-121-02, ADR-0008, ADR-102-01.

## Assumptions & Risks
- **Assumptions:**
  - The test suite runs with `V8_ENABLED=true` (`phpunit.xml`), so routes load with `SecurePathController`; the legacy controller is covered by its unit test and by `SecureImageLinksLegacyTest`, which reloads the web routes with v8 off.
  - `TemporaryLinkSigner::sign()` is cheap enough to call once per URL.
- **Risks / Mitigations:**
  - *Octane workers keep static state across requests:* no static memo; `ThumbProtection` is a scoped binding.
  - *Encrypted URLs change on every response (random IV):* browser caches miss; tests compare decrypted paths.
  - *Cached responses under temporary links:* server-side tier caches and the v8 client cache hold URLs whose code expires after one to two time steps, as signed URLs did.
  - *Local PHP 8.6, CI 8.4:* `Thumb` uses property hooks (8.4).

## Increment Map

1. **I1 – `/image` on v8** (FR-121-06, FR-121-07; S-121-16..20, S-121-23): T-121-01..05.
2. **I2 – Live photo gating** (FR-121-01..03; S-121-01..09; NFR-121-01, NFR-121-02): T-121-06..08.
3. **I3 – Protected-photo URL rule** (FR-121-04, FR-121-05; S-121-10..14, S-121-21): T-121-09..11.
4. **I4 – Album surfaces** (FR-121-08 C2, C3; S-121-15): T-121-12, T-121-13.
5. **I5 – Public surfaces** (FR-121-08 C4..C6; S-121-15): T-121-14..16.
6. **I6 – Feeds and notifications** (FR-121-08 C7..C9; S-121-15): T-121-17..19.
7. **I7 – Guard and documentation** (NFR-121-04; S-121-22): T-121-20, T-121-21.

Commands per increment: the test classes listed in tasks.md (`php artisan test --filter=<ClassName>`, one at a time), `vendor/bin/php-cs-fixer fix`, `make phpstan`; `vp test run`, `vp check --fix` and `vp run typecheck` for the Vitest file.

## Scenario Tracking

| Scenario ID | Increment / Task reference | Notes |
|-------------|---------------------------|-------|
| S-121-01..08 | I2 / T-121-06, T-121-07 | `LivePhotoAccessTest`, `LivePhotoAccessV3Test` |
| S-121-09 | I2 / T-121-08 | Vitest |
| S-121-10..12 | I3 / T-121-10, T-121-11 | `ProtectedPhotoUrlsTest`, `PhotoUrlsProtectedV3Test` |
| S-121-13 | I1, I3 / T-121-04, T-121-09 | `UrlGeneratorV8Test` |
| S-121-14 | I1, I3 / T-121-04, T-121-10 | `UrlGeneratorV8Test`, `SecureImageLinksTest` |
| S-121-15 | I3..I6 / T-121-10, T-121-12..19 | one test per surface |
| S-121-16 | I1 / T-121-04, T-121-05 | `SecureImageLinksTest` |
| S-121-17..19 | I1 / T-121-03 | `SecurePathControllerTest` |
| S-121-20 | I1 / T-121-02, T-121-05 | `SecurePathControllerLegacyTest`, `ImageRouteTest`, `SecureImageLinksLegacyTest` |
| S-121-21 | I3 / T-121-09, T-121-10 | `ProtectedPhotoTest`, `ProtectedPhotoUrlsTest` |
| S-121-22 | I7 / T-121-20 | `ProtectedPhotoUrlGuardTest` |
| S-121-23 | I1, I3 / T-121-01, T-121-03, T-121-11 | `TemporaryLinkSignerTest`, `SecurePathControllerTest`, `PhotoUrlsProtectedV3Test` |

## Analysis Gate
Passed: the spec, plan and tasks agree, no question is open, every requirement maps to tasks with tests, and the relevant ADRs (121-01, 121-02, 0008, 102-01) are linked.

## Implementation Drift Gate
Passed. Every task is checked, each increment closed with php-cs-fixer, full `make phpstan` and its test classes green.

| Requirement | Code | Tests |
|-------------|------|-------|
| FR-121-01, FR-121-02 | `PhotoResource`, `PreComputedPhotoData`, `QueryPhotoDetails`, `QueryPhotoRatios`, `QuerySearchPhotos`, `ResolvesPhotoGrants::liveVideoIds()` | `LivePhotoAccessTest`, `LivePhotoAccessV3Test` |
| FR-121-03 | none (frontends key on the flags) | `DownloadPhoto.test.ts`, `useMotionHover.test.ts`, `photoView.test.ts` |
| FR-121-04 | `ProtectedPhoto`, `UrlGenerator::pathToUrl(..., $hide_path)`, `SizeVariant::urlFor()` | `ProtectedPhotoTest`, `UrlGeneratorV8Test`, `ProtectedPhotoUrlsTest` |
| FR-121-05 | `QueryPhotoUrls` | `PhotoUrlsProtectedV3Test`, `PhotoUrlsV3Test` |
| FR-121-06 | `UrlGenerator::v8Url()`, `TemporaryLinkSigner::isRequiredFor()` | `UrlGeneratorV8Test`, `TemporaryLinkSignerTest`, `SecureImageLinksTest`, `AssetMiddlewareV3Test` |
| FR-121-07 | `routes/web_v2.php`, `SecurePathController`, `SecureImagePathRequest`, `ResolvesLocalImagePathTrait`, `SecurePathControllerLegacy` | `SecurePathControllerTest`, `ImageRouteTest`, `SecurePathControllerLegacyTest`, `SecureImageLinksLegacyTest` |
| FR-121-08 C1 | `SizeVariantsResouce`, `SizeVariantResource` | `ProtectedPhotoUrlsTest` |
| FR-121-08 C2 | `Thumb`, `ThumbProtection`, the five list sites | `ProtectedCoverThumbsTest` |
| FR-121-08 C3 | `HasHeaderUrl::headerUrlOf()`, `Head*AlbumResource` | `ProtectedHeaderTest`, `AlbumHeadPhotoCostTest` |
| FR-121-08 C4 | `LandingPageResource`, `LandingFeaturedContentResource` | `ProtectedLandingTest` |
| FR-121-08 C5 | `FrameController::get()` | `ProtectedFrameTest` |
| FR-121-08 C6 | `View\Components\Meta` | `ProtectedOpenGraphTest`, `MetaTest` |
| FR-121-08 C7 | `RSS\Generate` | `RssTest` |
| FR-121-08 C8 | `OrderResource`, `OrderItemResource` | `ProtectedOrderThumbTest` |
| FR-121-08 C9 | `PhotosAddedNotification` command | `ProtectedPhotosAddedMailTest` |
| NFR-121-01 | `?? true` at every decision site, `ProtectedPhoto::showsStem()`, `ResolveProtectedPhotos::isProtectedById()`, `ThumbProtection::isProtected()` | `ProtectedPhotoTest`; `downgradeMap()` (Feature 070) |
| NFR-121-02 | `ResolvesPhotoGrants::liveVideoIds()` | `LivePhotoAccessV3Test` |
| NFR-121-03 | static URLs for unprotected photos | static cases of the surface tests |
| NFR-121-04 | allow-list | `ProtectedPhotoUrlGuardTest` |

Known limits of the implementation:
- Landing backgrounds take one decision each (at most two per page); the other surfaces are grouped.
- Live metrics (owners and admins) does not decide on its album covers, so they use `/image/<encrypted>` on v8.
- The description of `temporary_image_link_life_in_seconds` is generic; the release notes explain its v8 meaning.

## Exit Criteria
- All tasks checked, every touched test class green (one at a time), `make phpstan` clean, `vendor/bin/php-cs-fixer fix` applied, frontend checks green.
- Knowledge map, ADR-102-01, roadmap and release notes updated.

## Follow-ups / Backlog
- Instances with v8 off (N7): revisit when v8 becomes the default.
- Public S3 buckets (N5): streaming protected variants through PHP would cover them.
- A test confirming that insights and v2 live metrics only reach owners and admins (A.2 N4).

## Release Notes
- Viewers without full-photo access no longer receive the live photo video and see live photos as still photos (every instance).
- On v8, images of photos protected for a viewer (no full-photo access, not a video, with a medium) are served through PHP from `/image/<encrypted>`; viewers with full-photo access, videos and photos without medium keep static URLs.
- On v8, temporary links no longer produce Laravel signed URLs: image URLs carry the temporary-link code (`?x-mac=`) and stop working one to two `temporary_image_link_life_in_seconds` steps after they were built. `/image/<plain path>` URLs no longer work on v8.
- Instances with v8 off can turn on `secure_image_link_enabled`, or enable v8.
- Private S3 buckets are recommended.
- Rebuild the route cache after toggling `V8_ENABLED`.
